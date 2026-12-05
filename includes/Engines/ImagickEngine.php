<?php
/**
 * Imagick primary image processing engine.
 *
 * @package NexImage\Engines
 */

declare(strict_types=1);

namespace NexImage\Engines;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ImagickEngine implements EngineInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'imagick';
	}

	/**
	 * {@inheritDoc}
	 */
	public function optimize( string $file_path, array $options ): bool {
		if ( ! extension_loaded( 'imagick' ) || ! is_readable( $file_path ) ) {
			return false;
		}

		$tmp_path = $file_path . '.nex.tmp';

		try {
			$imagick = new \Imagick( $file_path );
			$format  = strtoupper( (string) $imagick->getImageFormat() );

			// Preserve animated GIFs if configured.
			if ( 'GIF' === $format && $imagick->getNumberImages() > 1 ) {
				if ( ! empty( $options['preserve_animated_gif'] ) ) {
					$imagick = $imagick->coalesceImages();
					foreach ( $imagick as $frame ) {
						if ( ! empty( $options['strip_metadata'] ) ) {
							$frame->stripImage();
						}
					}
					$imagick = $imagick->deconstructImages();
					$imagick->writeImages( $tmp_path, true );
					$imagick->clear();
					$imagick->destroy();
					return $this->replace_if_smaller( $file_path, $tmp_path );
				}
			}

			// Auto-orient before stripping EXIF so rotation is preserved.
			if ( method_exists( $imagick, 'autoOrient' ) ) {
				$imagick->autoOrient();
			}

			// Resize if oversized.
			if ( ! empty( $options['resize_enabled'] ) ) {
				$max_w = (int) ( $options['max_width'] ?? 2560 );
				$max_h = (int) ( $options['max_height'] ?? 2560 );
				$w     = $imagick->getImageWidth();
				$h     = $imagick->getImageHeight();
				if ( $max_w > 0 && $max_h > 0 && ( $w > $max_w || $h > $max_h ) ) {
					$imagick->resizeImage( $max_w, $max_h, \Imagick::FILTER_LANCZOS, 1, true );
				}
			}

			if ( ! empty( $options['strip_metadata'] ) ) {
				$imagick->stripImage();
			}

			$mode    = (string) ( $options['compression_mode'] ?? 'smart' );
			$quality = (int) ( $options['jpeg_quality'] ?? 82 );

			if ( 'lossless' === $mode ) {
				$quality = 100;
			} elseif ( 'smart' === $mode ) {
				$quality = min( $quality, 82 );
			}

			if ( in_array( $format, array( 'JPEG', 'JPG' ), true ) ) {
				$imagick->setImageCompression( \Imagick::COMPRESSION_JPEG );
				$imagick->setImageCompressionQuality( $quality );
				$imagick->setInterlaceScheme( \Imagick::INTERLACE_PLANE );
			} elseif ( 'PNG' === $format ) {
				$imagick->setImageCompressionQuality( 9 );
			}

			$imagick->writeImage( $tmp_path );
			$imagick->clear();
			$imagick->destroy();

			return $this->replace_if_smaller( $file_path, $tmp_path );
		} catch ( \Throwable ) {
			if ( file_exists( $tmp_path ) ) {
				wp_delete_file( $tmp_path );
			}
			return false;
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function convert_to_webp( string $source_path, string $target_path, int $quality ): bool {
		return $this->convert_format( $source_path, $target_path, 'WEBP', $quality );
	}

	/**
	 * {@inheritDoc}
	 */
	public function convert_to_avif( string $source_path, string $target_path, int $quality ): bool {
		return $this->convert_format( $source_path, $target_path, 'AVIF', $quality );
	}

	/**
	 * Convert image to target format using Imagick.
	 *
	 * @param string $source_path Source path.
	 * @param string $target_path Target path.
	 * @param string $format      Target format ('WEBP' or 'AVIF').
	 * @param int    $quality     Quality (1-100).
	 * @return bool
	 */
	private function convert_format( string $source_path, string $target_path, string $format, int $quality ): bool {
		if ( ! extension_loaded( 'imagick' ) || ! is_readable( $source_path ) ) {
			return false;
		}

		$tmp_path = $target_path . '.tmp';

		try {
			$imagick = new \Imagick( $source_path );
			if ( method_exists( $imagick, 'autoOrient' ) ) {
				$imagick->autoOrient();
			}
			$imagick->stripImage();
			$imagick->setImageFormat( $format );
			$imagick->setImageCompressionQuality( max( 1, min( 100, $quality ) ) );
			$imagick->writeImage( $tmp_path );
			$imagick->clear();
			$imagick->destroy();

			if ( ! file_exists( $tmp_path ) || filesize( $tmp_path ) >= filesize( $source_path ) ) {
				wp_delete_file( $tmp_path );
				return false;
			}

			return $this->move_file( $tmp_path, $target_path );
		} catch ( \Throwable ) {
			if ( file_exists( $tmp_path ) ) {
				wp_delete_file( $tmp_path );
			}
			return false;
		}
	}

	/**
	 * Replace original file only if the temporary file is smaller.
	 *
	 * @param string $original Original path.
	 * @param string $tmp_path Temporary path.
	 * @return bool
	 */
	private function replace_if_smaller( string $original, string $tmp_path ): bool {
		if ( ! file_exists( $tmp_path ) ) {
			return false;
		}
		if ( filesize( $tmp_path ) < filesize( $original ) ) {
			return $this->move_file( $tmp_path, $original );
		}
		wp_delete_file( $tmp_path );
		return true;
	}

	/**
	 * Move/rename file using WP_Filesystem.
	 *
	 * @param string $source      Source path.
	 * @param string $destination Destination path.
	 * @return bool
	 */
	private function move_file( string $source, string $destination ): bool {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		global $wp_filesystem;
		if ( $wp_filesystem ) {
			return (bool) $wp_filesystem->move( $source, $destination, true );
		}
		return false;
	}
}
