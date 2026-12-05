<?php
/**
 * GD fallback image processing engine.
 *
 * @package NexImage\Engines
 */

declare(strict_types=1);

namespace NexImage\Engines;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GdEngine implements EngineInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'gd';
	}

	/**
	 * {@inheritDoc}
	 */
	public function optimize( string $file_path, array $options ): bool {
		if ( ! extension_loaded( 'gd' ) || ! is_readable( $file_path ) ) {
			return false;
		}

		$info = @getimagesize( $file_path );
		if ( false === $info ) {
			return false;
		}

		$mime = $info['mime'] ?? '';

		// GD flattens animated GIFs; skip optimization to preserve animation.
		if ( 'image/gif' === $mime && ! empty( $options['preserve_animated_gif'] ) && $this->is_animated_gif( $file_path ) ) {
			return true;
		}

		$image = $this->create_gd_image( $file_path, $mime );
		if ( ! $image ) {
			return false;
		}

		if ( 'image/jpeg' === $mime ) {
			$image = $this->apply_exif_orientation( $image, $file_path );
		}

		// Resize if oversized.
		if ( ! empty( $options['resize_enabled'] ) ) {
			$max_w = (int) ( $options['max_width'] ?? 2560 );
			$max_h = (int) ( $options['max_height'] ?? 2560 );
			$w     = imagesx( $image );
			$h     = imagesy( $image );

			if ( $max_w > 0 && $max_h > 0 && ( $w > $max_w || $h > $max_h ) ) {
				$ratio  = min( $max_w / $w, $max_h / $h );
				$new_w  = max( 1, (int) round( $w * $ratio ) );
				$new_h  = max( 1, (int) round( $h * $ratio ) );
				$scaled = imagescale( $image, $new_w, $new_h, IMG_BICUBIC );
				if ( $scaled instanceof \GdImage ) {
					imagedestroy( $image );
					$image = $scaled;
				}
			}
		}

		$tmp_path = $file_path . '.nex.tmp';
		$mode     = (string) ( $options['compression_mode'] ?? 'smart' );
		$quality  = (int) ( $options['jpeg_quality'] ?? 82 );

		if ( 'lossless' === $mode ) {
			$quality = 100;
		} elseif ( 'smart' === $mode ) {
			$quality = min( $quality, 82 );
		}

		$saved = match ( $mime ) {
			'image/jpeg' => @imagejpeg( $image, $tmp_path, max( 1, min( 100, $quality ) ) ),
			'image/png'  => $this->save_png( $image, $tmp_path ),
			'image/gif'  => @imagegif( $image, $tmp_path ),
			'image/webp' => function_exists( 'imagewebp' ) ? @imagewebp( $image, $tmp_path, max( 1, min( 100, $quality ) ) ) : false,
			default      => false,
		};

		imagedestroy( $image );

		if ( ! $saved || ! file_exists( $tmp_path ) ) {
			if ( file_exists( $tmp_path ) ) {
				wp_delete_file( $tmp_path );
			}
			return false;
		}

		if ( filesize( $tmp_path ) < filesize( $file_path ) ) {
			return $this->move_file( $tmp_path, $file_path );
		}

		wp_delete_file( $tmp_path );
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function convert_to_webp( string $source_path, string $target_path, int $quality ): bool {
		if ( ! function_exists( 'imagewebp' ) ) {
			return false;
		}
		return $this->convert_gd( $source_path, $target_path, 'webp', $quality );
	}

	/**
	 * {@inheritDoc}
	 */
	public function convert_to_avif( string $source_path, string $target_path, int $quality ): bool {
		if ( ! function_exists( 'imageavif' ) ) {
			return false;
		}
		return $this->convert_gd( $source_path, $target_path, 'avif', $quality );
	}

	/**
	 * Convert image to WebP or AVIF using GD.
	 *
	 * @param string $source_path Source path.
	 * @param string $target_path Target path.
	 * @param string $format      'webp' or 'avif'.
	 * @param int    $quality     Quality (1-100).
	 * @return bool
	 */
	private function convert_gd( string $source_path, string $target_path, string $format, int $quality ): bool {
		$info = @getimagesize( $source_path );
		if ( false === $info ) {
			return false;
		}

		$mime  = $info['mime'] ?? '';
		$image = $this->create_gd_image( $source_path, $mime );
		if ( ! $image ) {
			return false;
		}

		if ( 'image/jpeg' === $mime ) {
			$image = $this->apply_exif_orientation( $image, $source_path );
		}

		// Ensure truecolor for palette PNGs/GIFs before WebP/AVIF encoding.
		if ( function_exists( 'imagepalettetotruecolor' ) && ! imageistruecolor( $image ) ) {
			imagepalettetotruecolor( $image );
		}
		imagealphablending( $image, true );
		imagesavealpha( $image, true );

		$tmp_path = $target_path . '.tmp';
		$q        = max( 1, min( 100, $quality ) );

		$ok = 'webp' === $format
			? @imagewebp( $image, $tmp_path, $q )
			: @imageavif( $image, $tmp_path, $q );

		imagedestroy( $image );

		if ( ! $ok || ! file_exists( $tmp_path ) || filesize( $tmp_path ) >= filesize( $source_path ) ) {
			if ( file_exists( $tmp_path ) ) {
				wp_delete_file( $tmp_path );
			}
			return false;
		}

		return $this->move_file( $tmp_path, $target_path );
	}

	/**
	 * Create a GdImage resource from file path.
	 *
	 * @param string $file_path File path.
	 * @param string $mime      MIME type.
	 * @return \GdImage|false
	 */
	private function create_gd_image( string $file_path, string $mime ): \GdImage|false {
		return match ( $mime ) {
			'image/jpeg' => @imagecreatefromjpeg( $file_path ),
			'image/png'  => @imagecreatefrompng( $file_path ),
			'image/gif'  => @imagecreatefromgif( $file_path ),
			'image/webp' => function_exists( 'imagecreatefromwebp' ) ? @imagecreatefromwebp( $file_path ) : false,
			default      => false,
		};
	}

	/**
	 * Save PNG preserving alpha channel.
	 *
	 * @param \GdImage $image    GD image.
	 * @param string   $tmp_path Target temp path.
	 * @return bool
	 */
	private function save_png( \GdImage $image, string $tmp_path ): bool {
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		return @imagepng( $image, $tmp_path, 9 );
	}

	/**
	 * Apply EXIF orientation to JPEG before stripping metadata.
	 *
	 * @param \GdImage $image     GD image.
	 * @param string   $file_path File path.
	 * @return \GdImage
	 */
	private function apply_exif_orientation( \GdImage $image, string $file_path ): \GdImage {
		if ( ! function_exists( 'exif_read_data' ) ) {
			return $image;
		}
		$exif = @exif_read_data( $file_path );
		if ( empty( $exif['Orientation'] ) ) {
			return $image;
		}

		$rotated = match ( (int) $exif['Orientation'] ) {
			3 => imagerotate( $image, 180, 0 ),
			6 => imagerotate( $image, -90, 0 ),
			8 => imagerotate( $image, 90, 0 ),
			default => false,
		};

		if ( $rotated instanceof \GdImage ) {
			imagedestroy( $image );
			return $rotated;
		}

		return $image;
	}

	/**
	 * Detect whether a GIF file contains multiple frames.
	 *
	 * @param string $file_path Path to GIF.
	 * @return bool
	 */
	private function is_animated_gif( string $file_path ): bool {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			return false;
		}
		$contents = $wp_filesystem->get_contents( $file_path );
		if ( false === $contents ) {
			return false;
		}
		return preg_match_all( '#\x00\x21\xF9\x04.{4}\x00(\x2C|\x21)#s', $contents ) > 1;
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
