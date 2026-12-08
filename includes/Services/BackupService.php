<?php
/**
 * Atomic backup and restore service for original images.
 *
 * @package NexImage\Services
 */

declare(strict_types=1);

namespace NexImage\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BackupService {

	/**
	 * Get the base backup directory for the current site.
	 *
	 * @return string
	 */
	public function get_backup_base_dir(): string {
		$upload_dir = wp_upload_dir();
		$base       = trailingslashit( $upload_dir['basedir'] ) . 'neximage-backups';
		if ( is_multisite() ) {
			$base .= '/site-' . get_current_blog_id();
		}
		return $base;
	}

	/**
	 * Compute the backup path for a given upload file path.
	 *
	 * @param string $source_path Absolute path to original file.
	 * @return string
	 */
	public function get_backup_path( string $source_path ): string {
		$upload_dir = wp_upload_dir();
		$basedir    = wp_normalize_path( trailingslashit( $upload_dir['basedir'] ) );
		$normalized = wp_normalize_path( $source_path );

		$relative = str_starts_with( $normalized, $basedir )
			? substr( $normalized, strlen( $basedir ) )
			: basename( $normalized );

		return wp_normalize_path( trailingslashit( $this->get_backup_base_dir() ) . ltrim( $relative, '/' ) );
	}

	/**
	 * Backup a file before optimization. Returns true if backup exists or was created.
	 *
	 * @param string $source_path Absolute path to file.
	 * @return bool
	 */
	public function backup( string $source_path ): bool {
		if ( ! is_readable( $source_path ) ) {
			return false;
		}

		$backup_path = $this->get_backup_path( $source_path );
		if ( file_exists( $backup_path ) ) {
			return true;
		}

		$backup_dir = dirname( $backup_path );
		if ( ! wp_mkdir_p( $backup_dir ) ) {
			return false;
		}

		// Protect backup directory from direct listing.
		$index_file = trailingslashit( $this->get_backup_base_dir() ) . 'index.php';
		if ( ! file_exists( $index_file ) ) {
			@file_put_contents( $index_file, "<?php\n// Silence is golden.\n" );
		}

		$tmp = $backup_path . '.tmp';
		if ( ! @copy( $source_path, $tmp ) ) {
			return false;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		global $wp_filesystem;

		if ( ! $wp_filesystem || ! $wp_filesystem->move( $tmp, $backup_path, true ) ) {
			wp_delete_file( $tmp );
			return false;
		}

		return true;
	}

	/**
	 * Restore an attachment's original file and thumbnails from backup.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public function restore_attachment( int $attachment_id ): bool {
		$file = get_attached_file( $attachment_id );
		if ( ! $file ) {
			return false;
		}

		$restored_any = false;
		$backup_main  = $this->get_backup_path( $file );

		if ( file_exists( $backup_main ) ) {
			if ( @copy( $backup_main, $file ) ) {
				wp_delete_file( $backup_main );
				$restored_any = true;
			}
		}

		// Remove generated WebP/AVIF for main file.
		$this->remove_modern_variants( $file );

		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( is_array( $meta ) && ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			$dir = trailingslashit( dirname( $file ) );
			foreach ( $meta['sizes'] as $size_data ) {
				if ( empty( $size_data['file'] ) ) {
					continue;
				}
				$thumb_path   = $dir . $size_data['file'];
				$thumb_backup = $this->get_backup_path( $thumb_path );
				if ( file_exists( $thumb_backup ) && @copy( $thumb_backup, $thumb_path ) ) {
					wp_delete_file( $thumb_backup );
					$restored_any = true;
				}
				$this->remove_modern_variants( $thumb_path );
			}
		}

		delete_post_meta( $attachment_id, '_neximage_stats' );
		delete_post_meta( $attachment_id, '_neximage_status' );

		return $restored_any;
	}

	/**
	 * Calculate total size of backup directory in bytes.
	 *
	 * @return int
	 */
	public function get_backup_size_bytes(): int {
		$backup_dir = $this->get_backup_base_dir();
		if ( ! is_dir( $backup_dir ) ) {
			return 0;
		}

		$bytes    = 0;
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $backup_dir, \FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file_info ) {
			if ( $file_info->isFile() ) {
				$bytes += $file_info->getSize();
			}
		}

		return $bytes;
	}

	/**
	 * Delete all original backup files for the current site.
	 *
	 * @return bool
	 */
	public function clear_all_backups(): bool {
		$backup_dir = $this->get_backup_base_dir();
		if ( ! is_dir( $backup_dir ) ) {
			return true;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		global $wp_filesystem;

		if ( $wp_filesystem ) {
			return (bool) $wp_filesystem->delete( $backup_dir, true );
		}

		return false;
	}

	/**
	 * Remove .webp and .avif variants for a given file path.
	 *
	 * @param string $file_path Original image path.
	 * @return void
	 */
	private function remove_modern_variants( string $file_path ): void {
		foreach ( array( '.webp', '.avif' ) as $ext ) {
			$variant = $file_path . $ext;
			if ( file_exists( $variant ) ) {
				wp_delete_file( $variant );
			}
			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( 'var_' . md5( wp_normalize_path( $variant ) ), 'neximage' );
			}
		}
	}
}
