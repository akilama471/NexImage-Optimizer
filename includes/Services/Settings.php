<?php
/**
 * Settings helper with Multisite support.
 *
 * @package NexImage\Services
 */

declare(strict_types=1);

namespace NexImage\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Settings {

	public const OPTION_KEY = 'neximage_settings';

	/**
	 * Get default plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'compression_mode'           => 'smart', // lossy | lossless | smart
			'jpeg_quality'               => 82,
			'webp_enabled'               => true,
			'webp_quality'               => 80,
			'avif_enabled'               => true,
			'avif_quality'               => 68,
			'auto_optimize'              => true,
			'woocommerce_only'           => false,
			'optimize_thumbnails'        => true,
			'resize_enabled'             => true,
			'max_width'                  => 2560,
			'max_height'                 => 2560,
			'strip_metadata'             => true,
			'preserve_animated_gif'      => true,
			'shorten_filenames'          => false,
			'max_filename_length'        => 50,
			'backup_enabled'             => true,
			'delivery_method'            => 'picture', // none | picture | accept_header
			'excluded_directories'       => '',
			'excluded_extensions'        => '',
			'custom_folders'             => '',
			'scheduled_bulk_enabled'     => true,
			'cron_interval'              => 'hourly',
			'object_cache_driver'        => 'auto', // auto | redis | memcached | disabled
			'batch_size'                 => 5,
			'max_retries'                => 3,
			'delete_backups_on_uninstall'=> false,
		);
	}

	/**
	 * Get merged settings for the current site.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Get a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public static function get( string $key, mixed $default = null ): mixed {
		$all = self::all();
		return $all[ $key ] ?? $default;
	}
}
