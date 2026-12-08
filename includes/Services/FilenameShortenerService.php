<?php
/**
 * Shorten long image filenames on upload before WordPress saves them.
 *
 * @package NexImage\Services
 */

declare(strict_types=1);

namespace NexImage\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FilenameShortenerService {

	/**
	 * Register upload prefilter hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'maybe_shorten_filename' ) );
	}

	/**
	 * Shorten long image filenames before upload processing.
	 *
	 * @param array<string, mixed> $file Uploaded file array.
	 * @return array<string, mixed>
	 */
	public function maybe_shorten_filename( array $file ): array {
		if ( ! Settings::get( 'shorten_filenames', false ) || empty( $file['name'] ) ) {
			return $file;
		}

		$original_name = (string) $file['name'];
		$ext           = strtolower( pathinfo( $original_name, PATHINFO_EXTENSION ) );
		$allowed       = array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif' );

		if ( ! in_array( $ext, $allowed, true ) ) {
			return $file;
		}

		$max_len = max( 20, min( 150, (int) Settings::get( 'max_filename_length', 50 ) ) );
		$base    = pathinfo( $original_name, PATHINFO_FILENAME );
		$clean   = sanitize_title( $base );

		if ( '' === $clean ) {
			$clean = 'image';
		}

		if ( strlen( $clean ) > $max_len ) {
			$hash         = substr( md5( $original_name . uniqid( '', true ) ), 0, 6 );
			$truncated    = rtrim( substr( $clean, 0, max( 10, $max_len - 7 ) ), '-' );
			$file['name'] = $truncated . '-' . $hash . '.' . $ext;
		}

		return $file;
	}
}
