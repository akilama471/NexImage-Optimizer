<?php
/**
 * Image processing engine contract.
 *
 * @package NexImage\Engines
 */

declare(strict_types=1);

namespace NexImage\Engines;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface EngineInterface {

	/**
	 * Engine identifier ('imagick' or 'gd').
	 *
	 * @return string
	 */
	public function get_name(): string;

	/**
	 * Optimize an image file in-place (using atomic temp write).
	 *
	 * @param string               $file_path Absolute path to image.
	 * @param array<string, mixed> $options   Optimization options.
	 * @return bool
	 */
	public function optimize( string $file_path, array $options ): bool;

	/**
	 * Convert an image to WebP at target_path.
	 *
	 * @param string $source_path Source image path.
	 * @param string $target_path Target .webp path.
	 * @param int    $quality     Quality (1-100).
	 * @return bool
	 */
	public function convert_to_webp( string $source_path, string $target_path, int $quality ): bool;

	/**
	 * Convert an image to AVIF at target_path.
	 *
	 * @param string $source_path Source image path.
	 * @param string $target_path Target .avif path.
	 * @param int    $quality     Quality (1-100).
	 * @return bool
	 */
	public function convert_to_avif( string $source_path, string $target_path, int $quality ): bool;
}
