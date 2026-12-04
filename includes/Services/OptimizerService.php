<?php
/**
 * Core image optimization orchestrator.
 *
 * @package NexImage\Services
 */

declare(strict_types=1);

namespace NexImage\Services;

use NexImage\Engines\EngineInterface;
use NexImage\Engines\GdEngine;
use NexImage\Engines\ImagickEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OptimizerService {

	private CapabilityService $capabilities;
	private BackupService $backups;
	private StatsService $stats;

	public function __construct(
		CapabilityService $capabilities,
		BackupService $backups,
		StatsService $stats
	) {
		$this->capabilities = $capabilities;
		$this->backups      = $backups;
		$this->stats        = $stats;
	}

	/**
	 * Select the best available image engine.
	 *
	 * @return EngineInterface|null
	 */
	public function get_engine(): ?EngineInterface {
		$caps = $this->capabilities->get_capabilities();
		if ( 'imagick' === $caps['active_engine'] ) {
			return new ImagickEngine();
		}
		if ( 'gd' === $caps['active_engine'] ) {
			return new GdEngine();
		}
		return null;
	}

	/**
	 * Check if an attachment is excluded from optimization.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $file_path     File path.
	 * @return bool
	 */
	public function is_excluded( int $attachment_id, string $file_path ): bool {
		if ( get_post_meta( $attachment_id, '_neximage_excluded', true ) ) {
			return true;
		}

		$ext_list = array_filter(
			array_map( 'trim', explode( ',', strtolower( (string) Settings::get( 'excluded_extensions', '' ) ) ) )
		);
		$ext      = strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) );
		if ( $ext && in_array( $ext, $ext_list, true ) ) {
			return true;
		}

		$dir_list = array_filter(
			array_map( 'trim', explode( "\n", (string) Settings::get( 'excluded_directories', '' ) ) )
		);
		$norm     = wp_normalize_path( $file_path );
		foreach ( $dir_list as $dir ) {
			if ( '' !== $dir && str_contains( $norm, wp_normalize_path( $dir ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Optimize a WordPress attachment and all its thumbnails.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array{success: bool, message: string}
	 */
	public function optimize_attachment( int $attachment_id ): array {
		$file = get_attached_file( $attachment_id );
		if ( ! $file || ! is_readable( $file ) ) {
			return array( 'success' => false, 'message' => __( 'Attachment file not found.', 'neximage-optimizer' ) );
		}

		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return array( 'success' => false, 'message' => __( 'Attachment is not an image.', 'neximage-optimizer' ) );
		}

		if ( $this->is_excluded( $attachment_id, $file ) ) {
			update_post_meta( $attachment_id, '_neximage_status', 'excluded' );
			return array( 'success' => true, 'message' => __( 'Image excluded.', 'neximage-optimizer' ) );
		}

		if ( ! $this->capabilities->has_sufficient_disk_space( $file ) ) {
			return array( 'success' => false, 'message' => __( 'Insufficient disk space.', 'neximage-optimizer' ) );
		}

		$engine = $this->get_engine();
		if ( ! $engine ) {
			return array( 'success' => false, 'message' => __( 'No image processing engine (Imagick/GD) available.', 'neximage-optimizer' ) );
		}

		$options          = Settings::all();
		$per_image_mode   = get_post_meta( $attachment_id, '_neximage_compression_mode', true );
		if ( is_string( $per_image_mode ) && '' !== $per_image_mode ) {
			$options['compression_mode'] = $per_image_mode;
		}

		$files_to_process = array( $file );
		$meta             = wp_get_attachment_metadata( $attachment_id );

		if ( ! empty( $options['optimize_thumbnails'] ) && is_array( $meta ) && ! empty( $meta['sizes'] ) ) {
			$dir = trailingslashit( dirname( $file ) );
			foreach ( $meta['sizes'] as $size_data ) {
				if ( ! empty( $size_data['file'] ) ) {
					$thumb = $dir . $size_data['file'];
					if ( is_readable( $thumb ) ) {
						$files_to_process[] = $thumb;
					}
				}
			}
		}

		$original_total  = 0;
		$optimized_total = 0;
		$webp_count      = 0;
		$avif_count      = 0;
		$caps            = $this->capabilities->get_capabilities();

		foreach ( $files_to_process as $path ) {
			if ( ! $this->capabilities->has_sufficient_memory_for_image( $path ) ) {
				continue;
			}

			$orig_size       = (int) filesize( $path );
			$original_total += $orig_size;

			if ( ! empty( $options['backup_enabled'] ) ) {
				if ( ! $this->backups->backup( $path ) ) {
					return array( 'success' => false, 'message' => __( 'Backup failed; optimization aborted.', 'neximage-optimizer' ) );
				}
			}

			$engine->optimize( $path, $options );
			clearstatcache( true, $path );
			$optimized_total += (int) filesize( $path );

			if ( ! empty( $options['webp_enabled'] ) && $caps['webp_supported'] ) {
				if ( $engine->convert_to_webp( $path, $path . '.webp', (int) $options['webp_quality'] ) ) {
					++$webp_count;
					if ( function_exists( 'wp_cache_delete' ) ) {
						wp_cache_delete( 'var_' . md5( wp_normalize_path( $path . '.webp' ) ), 'neximage' );
					}
				}
			}

			if ( ! empty( $options['avif_enabled'] ) && $caps['avif_supported'] ) {
				if ( $engine->convert_to_avif( $path, $path . '.avif', (int) $options['avif_quality'] ) ) {
					++$avif_count;
					if ( function_exists( 'wp_cache_delete' ) ) {
						wp_cache_delete( 'var_' . md5( wp_normalize_path( $path . '.avif' ) ), 'neximage' );
					}
				}
			}
		}

		$saved = max( 0, $original_total - $optimized_total );
		$ratio = $original_total > 0 ? round( ( $saved / $original_total ) * 100, 2 ) : 0.0;

		$this->stats->save_attachment_stats(
			$attachment_id,
			array(
				'engine'          => $engine->get_name(),
				'original_bytes'  => $original_total,
				'optimized_bytes' => $optimized_total,
				'saved_bytes'     => $saved,
				'saved_percent'   => $ratio,
				'webp_variants'   => $webp_count,
				'avif_variants'   => $avif_count,
				'optimized_at'    => current_time( 'mysql' ),
			)
		);

		return array( 'success' => true, 'message' => __( 'Optimized successfully.', 'neximage-optimizer' ) );
	}
}
