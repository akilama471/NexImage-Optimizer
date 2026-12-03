<?php
/**
 * Apache (.htaccess) and Nginx rewrite rules generator for WebP/AVIF delivery.
 *
 * @package NexImage\Delivery
 */

declare(strict_types=1);

namespace NexImage\Delivery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RewriteRulesService {

	private const MARKER = 'NexImage Optimizer';

	/**
	 * Get Apache .htaccess rules for serving AVIF and WebP.
	 *
	 * @return array<int, string>
	 */
	public function get_htaccess_rules(): array {
		return array(
			'<IfModule mod_rewrite.c>',
			'RewriteEngine On',
			'RewriteCond %{HTTP_ACCEPT} image/avif',
			'RewriteCond %{REQUEST_FILENAME}.avif -f',
			'RewriteRule ^(.+)\.(jpe?g|png|gif)$ $1.$2.avif [T=image/avif,E=accept:1,L]',
			'',
			'RewriteCond %{HTTP_ACCEPT} image/webp',
			'RewriteCond %{REQUEST_FILENAME}.webp -f',
			'RewriteRule ^(.+)\.(jpe?g|png|gif)$ $1.$2.webp [T=image/webp,E=accept:1,L]',
			'</IfModule>',
			'<IfModule mod_headers.c>',
			'Header append Vary Accept env=REDIRECT_accept',
			'</IfModule>',
		);
	}

	/**
	 * Apply rewrite rules to wp-content/uploads/.htaccess.
	 *
	 * @return bool
	 */
	public function apply_htaccess_rules(): bool {
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		$upload_dir    = wp_upload_dir();
		$htaccess_path = trailingslashit( $upload_dir['basedir'] ) . '.htaccess';

		return (bool) insert_with_markers( $htaccess_path, self::MARKER, $this->get_htaccess_rules() );
	}

	/**
	 * Remove NexImage Optimizer rules from wp-content/uploads/.htaccess.
	 *
	 * @return bool
	 */
	public function remove_htaccess_rules(): bool {
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		$upload_dir    = wp_upload_dir();
		$htaccess_path = trailingslashit( $upload_dir['basedir'] ) . '.htaccess';

		if ( ! file_exists( $htaccess_path ) ) {
			return true;
		}

		return (bool) insert_with_markers( $htaccess_path, self::MARKER, array() );
	}

	/**
	 * Get Nginx configuration snippet for WebP/AVIF delivery.
	 *
	 * @return string
	 */
	public function get_nginx_snippet(): string {
		return <<<'NGINX'
# NexImage Optimizer - Add inside your server {} block
location ~* ^/wp-content/uploads/.+\.(jpe?g|png|gif)$ {
    add_header Vary Accept;
    if ($http_accept ~* "image/avif") {
        set $avif_suffix ".avif";
    }
    if ($http_accept ~* "image/webp") {
        set $webp_suffix ".webp";
    }
    try_files $uri$avif_suffix $uri$webp_suffix $uri =404;
}
NGINX;
	}
}
