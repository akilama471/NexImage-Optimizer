<?php
/**
 * Runtime capability detection and preflight checks.
 *
 * @package NexImage\Services
 */

declare(strict_types=1);

namespace NexImage\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CapabilityService {

	/**
	 * Detect available image engines and format support.
	 *
	 * @return array<string, mixed>
	 */
	public function get_capabilities(): array {
		$imagick_loaded = extension_loaded( 'imagick' ) && class_exists( '\Imagick' );
		$imagick_webp   = false;
		$imagick_avif   = false;

		if ( $imagick_loaded ) {
			try {
				$formats      = \Imagick::queryFormats();
				$imagick_webp = in_array( 'WEBP', $formats, true );
				$imagick_avif = in_array( 'AVIF', $formats, true );
			} catch ( \Throwable ) {
				$imagick_loaded = false;
			}
		}

		$gd_loaded = extension_loaded( 'gd' ) && function_exists( 'gd_info' );
		$gd_webp   = false;
		$gd_avif   = false;

		if ( $gd_loaded ) {
			$gd_info = gd_info();
			$gd_webp = ! empty( $gd_info['WebP Support'] ) && function_exists( 'imagewebp' );
			$gd_avif = ! empty( $gd_info['AVIF Support'] ) && function_exists( 'imageavif' );
		}

		return array(
			'php_version'    => PHP_VERSION,
			'imagick_loaded' => $imagick_loaded,
			'imagick_webp'   => $imagick_webp,
			'imagick_avif'   => $imagick_avif,
			'gd_loaded'      => $gd_loaded,
			'gd_webp'        => $gd_webp,
			'gd_avif'        => $gd_avif,
			'active_engine'  => $imagick_loaded ? 'imagick' : ( $gd_loaded ? 'gd' : 'none' ),
			'webp_supported' => $imagick_webp || $gd_webp,
			'avif_supported' => $imagick_avif || $gd_avif,
		);
	}

	/**
	 * Check if there is enough free disk space (default 50 MB minimum).
	 *
	 * @param string $path      Directory or file path.
	 * @param int    $min_bytes Minimum required bytes.
	 * @return bool
	 */
	public function has_sufficient_disk_space( string $path, int $min_bytes = 52428800 ): bool {
		$dir = is_dir( $path ) ? $path : dirname( $path );
		if ( ! is_dir( $dir ) || ! function_exists( 'disk_free_space' ) ) {
			return true;
		}
		$free = @disk_free_space( $dir );
		if ( false === $free ) {
			return true;
		}
		return $free >= $min_bytes;
	}

	/**
	 * Estimate whether loading an image into memory is safe.
	 *
	 * @param string $file_path Path to image.
	 * @return bool
	 */
	public function has_sufficient_memory_for_image( string $file_path ): bool {
		if ( ! is_readable( $file_path ) ) {
			return false;
		}
		$info = @getimagesize( $file_path );
		if ( false === $info ) {
			return true;
		}

		$width    = (int) ( $info[0] ?? 0 );
		$height   = (int) ( $info[1] ?? 0 );
		$channels = (int) ( $info['channels'] ?? 4 );
		$needed   = (int) ( $width * $height * $channels * 1.8 );

		$limit_str = (string) ini_get( 'memory_limit' );
		if ( '-1' === $limit_str || '' === $limit_str ) {
			return true;
		}

		$limit_bytes = wp_convert_hr_to_bytes( $limit_str );
		$available   = $limit_bytes - memory_get_usage( true );

		return $available > $needed;
	}

	/**
	 * Detect active third-party image optimization plugins that may conflict.
	 *
	 * @return array<int, string> List of active conflicting plugin names.
	 */
	public function get_conflicting_plugins(): array {
		$known = array(
			'wp-smushit/wp-smush.php'                       => 'Smush',
			'wp-smush-pro/wp-smush.php'                     => 'Smush Pro',
			'shortpixel-image-optimiser/wp-shortpixel.php'  => 'ShortPixel Image Optimizer',
			'imagify/imagify.php'                           => 'Imagify',
			'ewww-image-optimizer/ewww-image-optimizer.php' => 'EWWW Image Optimizer',
			'optimole-wp/optimole-wp.php'                   => 'Optimole',
			'tiny-compress-images/tiny-compress-images.php' => 'TinyPNG (Compress JPEG & PNG images)',
			'webp-express/webp-express.php'                 => 'WebP Express',
			'webp-converter-for-media/webp-converter-for-media.php' => 'Converter for Media',
			'robin-image-optimizer/robin-image-optimizer.php' => 'Robin Image Optimizer',
		);

		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$network_active = array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) );
			$active         = array_merge( $active, $network_active );
		}

		$conflicts = array();
		foreach ( $known as $plugin_file => $label ) {
			if ( in_array( $plugin_file, $active, true ) ) {
				$conflicts[] = $label;
			}
		}

		return $conflicts;
	}

	/**
	 * Detect Redis, Memcached, and WordPress external object cache availability.
	 *
	 * @return array{redis: bool, memcached: bool, wp_ext_cache: bool}
	 */
	public function get_cache_capabilities(): array {
		return array(
			'redis'        => extension_loaded( 'redis' ) && class_exists( '\Redis' ),
			'memcached'    => ( extension_loaded( 'memcached' ) && class_exists( '\Memcached' ) ) || ( extension_loaded( 'memcache' ) && class_exists( '\Memcache' ) ),
			'wp_ext_cache' => function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache(),
		);
	}

	/**
	 * Check whether WooCommerce is active.
	 *
	 * @return bool
	 */
	public function is_woocommerce_active(): bool {
		return class_exists( 'WooCommerce' );
	}
}
