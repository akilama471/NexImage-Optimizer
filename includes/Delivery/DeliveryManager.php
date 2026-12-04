<?php
/**
 * Frontend WebP/AVIF delivery with native srcset and lazy-loading compatibility.
 *
 * @package NexImage\Delivery
 */

declare(strict_types=1);

namespace NexImage\Delivery;

use NexImage\Services\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DeliveryManager {

	/**
	 * Register delivery hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( is_admin() ) {
			return;
		}

		$method = (string) Settings::get( 'delivery_method', 'picture' );
		if ( 'none' === $method ) {
			return;
		}

		if ( 'accept_header' === $method ) {
			add_filter( 'wp_get_attachment_image_src', array( $this, 'filter_attachment_src' ), 10, 4 );
			add_filter( 'wp_calculate_image_srcset', array( $this, 'filter_srcset' ), 10, 5 );
		} elseif ( 'picture' === $method ) {
			add_filter( 'wp_content_img_tag', array( $this, 'wrap_img_in_picture' ), 20, 3 );
		}
	}

	/**
	 * Replace image URL with AVIF or WebP if supported by browser Accept header.
	 *
	 * @param array|false $image Image data.
	 * @return array|false
	 */
	public function filter_attachment_src( array|false $image ): array|false {
		if ( ! is_array( $image ) || empty( $image[0] ) ) {
			return $image;
		}
		$image[0] = $this->get_best_url_for_browser( (string) $image[0] );
		return $image;
	}

	/**
	 * Replace srcset URLs with AVIF or WebP if supported by browser Accept header.
	 *
	 * @param array $sources Srcset sources.
	 * @return array
	 */
	public function filter_srcset( array $sources ): array {
		foreach ( $sources as &$source ) {
			if ( ! empty( $source['url'] ) ) {
				$source['url'] = $this->get_best_url_for_browser( (string) $source['url'] );
			}
		}
		return $sources;
	}

	/**
	 * Wrap <img> tags in <picture> with AVIF/WebP <source> elements, preserving srcset and loading="lazy".
	 *
	 * @param string $filtered_image Full img tag.
	 * @param string $context        Context.
	 * @param int    $attachment_id  Attachment ID.
	 * @return string
	 */
	public function wrap_img_in_picture( string $filtered_image, string $context, int $attachment_id ): string {
		if ( str_contains( $filtered_image, '<picture' ) || ! preg_match( '/src=["\']([^"\']+)["\']/i', $filtered_image, $m ) ) {
			return $filtered_image;
		}

		$src     = $m[1];
		$sources = '';

		if ( $this->variant_exists_for_url( $src . '.avif' ) ) {
			$sources .= '<source srcset="' . esc_url( $src . '.avif' ) . '" type="image/avif">';
		}
		if ( $this->variant_exists_for_url( $src . '.webp' ) ) {
			$sources .= '<source srcset="' . esc_url( $src . '.webp' ) . '" type="image/webp">';
		}

		if ( '' === $sources ) {
			return $filtered_image;
		}

		return '<picture>' . $sources . $filtered_image . '</picture>';
	}

	/**
	 * Resolve best URL based on HTTP_ACCEPT header.
	 *
	 * @param string $url Original image URL.
	 * @return string
	 */
	private function get_best_url_for_browser( string $url ): string {
		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) : '';

		if ( str_contains( $accept, 'image/avif' ) && $this->variant_exists_for_url( $url . '.avif' ) ) {
			return $url . '.avif';
		}
		if ( str_contains( $accept, 'image/webp' ) && $this->variant_exists_for_url( $url . '.webp' ) ) {
			return $url . '.webp';
		}

		return $url;
	}

	/**
	 * Check if a local variant file exists for an upload URL.
	 *
	 * @param string $variant_url Variant URL.
	 * @return bool
	 */
	private function variant_exists_for_url( string $variant_url ): bool {
		$upload_dir = wp_upload_dir();
		$baseurl    = (string) $upload_dir['baseurl'];
		$basedir    = (string) $upload_dir['basedir'];

		if ( ! str_starts_with( $variant_url, $baseurl ) ) {
			return false;
		}

		$relative = substr( $variant_url, strlen( $baseurl ) );
		$path     = wp_normalize_path( $basedir . $relative );

		$driver = (string) Settings::get( 'object_cache_driver', 'auto' );
		if ( 'disabled' !== $driver && function_exists( 'wp_cache_get' ) ) {
			$cache_key = 'var_' . md5( $path );
			$cached    = wp_cache_get( $cache_key, 'neximage' );
			if ( false !== $cached ) {
				return '1' === $cached;
			}
			$exists = file_exists( $path );
			wp_cache_set( $cache_key, $exists ? '1' : '0', 'neximage', 3600 );
			return $exists;
		}

		return file_exists( $path );
	}
}
