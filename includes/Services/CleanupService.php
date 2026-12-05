<?php
/**
 * Orphaned WebP/AVIF and backup cleanup service.
 *
 * @package NexImage\Services
 */

declare(strict_types=1);

namespace NexImage\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CleanupService {

	private BackupService $backups;

	public function __construct( BackupService $backups ) {
		$this->backups = $backups;
	}

	/**
	 * Delete WebP, AVIF, and backup files when an attachment is deleted.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return void
	 */
	public function handle_delete_attachment( int $attachment_id ): void {
		$file = get_attached_file( $attachment_id );
		if ( ! $file ) {
			return;
		}

		$this->delete_variants_and_backup( $file );

		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( is_array( $meta ) && ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			$dir = trailingslashit( dirname( $file ) );
			foreach ( $meta['sizes'] as $size_data ) {
				if ( ! empty( $size_data['file'] ) ) {
					$this->delete_variants_and_backup( $dir . $size_data['file'] );
				}
			}
		}
	}

	/**
	 * Scan wp-content/uploads for orphaned .webp and .avif files whose source no longer exists.
	 *
	 * @return int Number of orphaned files removed.
	 */
	public function clean_orphaned_variants(): int {
		$upload_dir = wp_upload_dir();
		$basedir    = (string) $upload_dir['basedir'];
		if ( ! is_dir( $basedir ) ) {
			return 0;
		}

		$removed  = 0;
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $basedir, \FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file_info ) {
			if ( ! $file_info->isFile() ) {
				continue;
			}
			$path = $file_info->getPathname();
			if ( str_ends_with( $path, '.webp' ) || str_ends_with( $path, '.avif' ) ) {
				$source = substr( $path, 0, -5 );
				if ( ! file_exists( $source ) ) {
					wp_delete_file( $path );
					if ( ! file_exists( $path ) ) {
						++$removed;
					}
				}
			}
		}

		return $removed;
	}

	/**
	 * Delete .webp, .avif, and backup for a single file path.
	 *
	 * @param string $file_path Original file path.
	 * @return void
	 */
	private function delete_variants_and_backup( string $file_path ): void {
		foreach ( array( '.webp', '.avif' ) as $ext ) {
			$variant = $file_path . $ext;
			if ( file_exists( $variant ) ) {
				wp_delete_file( $variant );
			}
		}

		$backup = $this->backups->get_backup_path( $file_path );
		if ( file_exists( $backup ) ) {
			wp_delete_file( $backup );
		}
	}
}
