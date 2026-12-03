<?php
/**
 * Uninstall handler for NexImage Optimizer.
 *
 * @package NexImage
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$options = get_option( 'neximage_settings', array() );
$table   = $wpdb->prefix . 'neximage_queue';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );

delete_option( 'neximage_settings' );
delete_option( 'neximage_stats_totals' );
delete_site_option( 'neximage_network_settings' );

wp_clear_scheduled_hook( 'neximage_process_queue' );

if ( ! empty( $options['delete_backups_on_uninstall'] ) ) {
	$upload_dir = wp_upload_dir();
	$backup_dir = trailingslashit( $upload_dir['basedir'] ) . 'neximage-backups';
	if ( is_dir( $backup_dir ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		global $wp_filesystem;
		if ( $wp_filesystem ) {
			$wp_filesystem->delete( $backup_dir, true );
		}
	}
}
