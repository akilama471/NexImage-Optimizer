<?php
/**
 * Custom folder image optimization service (outside Media Library).
 *
 * @package NexImage\Services
 */

declare(strict_types=1);

namespace NexImage\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CustomFolderService {

	private OptimizerService $optimizer;
	private CapabilityService $capabilities;
	private BackupService $backups;

	public function __construct(
		OptimizerService $optimizer,
		CapabilityService $capabilities,
		BackupService $backups
	) {
		$this->optimizer    = $optimizer;
		$this->capabilities = $capabilities;
		$this->backups      = $backups;
	}

	/**
	 * Optimize all supported images in configured custom folders under WP_CONTENT_DIR.
	 *
	 * @return array{processed: int, saved_bytes: int}
	 */
	public function optimize_custom_folders(): array {
		$raw_folders = (string) Settings::get( 'custom_folders', '' );
		$folders     = array_filter( array_map( 'trim', explode( "\n", $raw_folders ) ) );
		$engine      = $this->optimizer->get_engine();

		if ( empty( $folders ) || ! $engine ) {
			return array( 'processed' => 0, 'saved_bytes' => 0 );
		}

		$options     = Settings::all();
		$caps        = $this->capabilities->get_capabilities();
		$content_dir = wp_normalize_path( trailingslashit( WP_CONTENT_DIR ) );
		$processed   = 0;
		$saved_bytes = 0;

		foreach ( $folders as $rel ) {
			$clean_rel    = ltrim( wp_normalize_path( $rel ), '/' );
			$real_content = realpath( WP_CONTENT_DIR );
			$real_dir     = realpath( $content_dir . $clean_rel );

			// Restrict to WP_CONTENT_DIR using realpath() to prevent ../ traversal.
			if ( false === $real_content || false === $real_dir || ! is_dir( $real_dir ) ) {
				continue;
			}
			if ( ! str_starts_with( wp_normalize_path( $real_dir ), wp_normalize_path( $real_content ) ) ) {
				continue;
			}
			$dir_path = $real_dir;

			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $dir_path, \FilesystemIterator::SKIP_DOTS )
			);

			foreach ( $iterator as $file_info ) {
				if ( ! $file_info->isFile() ) {
					continue;
				}
				$path = $file_info->getPathname();
				$ext  = strtolower( $file_info->getExtension() );
				if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png', 'gif' ), true ) ) {
					continue;
				}
				if ( ! $this->capabilities->has_sufficient_memory_for_image( $path ) ) {
					continue;
				}

				$orig_size = (int) filesize( $path );
				if ( ! empty( $options['backup_enabled'] ) ) {
					$this->backups->backup( $path );
				}

				$engine->optimize( $path, $options );
				clearstatcache( true, $path );
				$saved_bytes += max( 0, $orig_size - (int) filesize( $path ) );

				if ( ! empty( $options['webp_enabled'] ) && $caps['webp_supported'] ) {
					$engine->convert_to_webp( $path, $path . '.webp', (int) $options['webp_quality'] );
				}
				if ( ! empty( $options['avif_enabled'] ) && $caps['avif_supported'] ) {
					$engine->convert_to_avif( $path, $path . '.avif', (int) $options['avif_quality'] );
				}

				++$processed;
			}
		}

		return array(
			'processed'   => $processed,
			'saved_bytes' => $saved_bytes,
		);
	}
}
