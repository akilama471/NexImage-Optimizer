<?php
/**
 * Plugin Name:       NexImage Optimizer
 * Plugin URI:        https://github.com/Nextgenware-Software-Solution/NexImage-Optimizer
 * Description:       100% free, self-hosted WordPress image optimization plugin. Optimizes Media Library images to WebP & AVIF locally with backup/restore, bulk queue processing, and native responsive delivery.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      8.2
 * Author:            NextGenware
 * Author URI:        https://www.nextgenware.lk
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       neximage-optimizer
 * Domain Path:       /languages
 *
 * @package NexImage
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NEXIMAGE_VERSION', '1.0.0' );
define( 'NEXIMAGE_MIN_PHP', '8.2.0' );
define( 'NEXIMAGE_FILE', __FILE__ );
define( 'NEXIMAGE_DIR', plugin_dir_path( __FILE__ ) );
define( 'NEXIMAGE_URL', plugin_dir_url( __FILE__ ) );
define( 'NEXIMAGE_BASENAME', plugin_basename( __FILE__ ) );

if ( version_compare( PHP_VERSION, NEXIMAGE_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: 1: Required PHP version, 2: Current PHP version */
						__( 'NexImage Optimizer requires PHP %1$s or higher. You are running PHP %2$s.', 'neximage-optimizer' ),
						NEXIMAGE_MIN_PHP,
						PHP_VERSION
					)
				)
			);
		}
	);
	return;
}

spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'NexImage\\';
		if ( ! str_starts_with( $class, $prefix ) ) {
			return;
		}
		$relative = substr( $class, strlen( $prefix ) );
		$file     = NEXIMAGE_DIR . 'includes/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook(
	__FILE__,
	static function (): void {
		\NexImage\Plugin::activate();
	}
);

register_deactivation_hook(
	__FILE__,
	static function (): void {
		\NexImage\Plugin::deactivate();
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		\NexImage\Plugin::instance()->init();
	}
);
