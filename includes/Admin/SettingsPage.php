<?php
/**
 * Admin settings, bulk queue, and analytics page.
 *
 * @package NexImage\Admin
 */

declare(strict_types=1);

namespace NexImage\Admin;

use NexImage\Plugin;
use NexImage\Services\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SettingsPage {

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Register admin menu, settings, and action handlers.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_neximage_bulk_action', array( $this, 'handle_bulk_action' ) );
		add_action( 'wp_ajax_neximage_bulk_action', array( $this, 'handle_ajax_bulk_action' ) );
		add_action( 'wp_ajax_neximage_save_settings', array( $this, 'handle_ajax_save_settings' ) );
		add_action( 'wp_ajax_neximage_get_status', array( $this, 'handle_ajax_get_status' ) );
		add_action( 'wp_ajax_neximage_clear_backups', array( $this, 'handle_ajax_clear_backups' ) );
	}

	/**
	 * Add Nextgenware top-level menu (if not already registered) and NexImage Optimizer submenu.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		$parent_slug = 'nextgenware';

		if ( empty( menu_page_url( $parent_slug, false ) ) ) {
			$svg_icon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path d="M4.5 16V4h2.6l5.8 8.1V4h2.6v12h-2.6L7.1 7.9V16H4.5z" fill="#2271b1"/></svg>';
			$icon_url = 'data:image/svg+xml;base64,' . base64_encode( $svg_icon ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

			add_menu_page(
				__( 'Nextgenware', 'neximage-optimizer' ),
				__( 'Nextgenware', 'neximage-optimizer' ),
				'manage_options',
				$parent_slug,
				array( $this, 'render_page' ),
				$icon_url,
				58
			);
		}

		add_submenu_page(
			$parent_slug,
			__( 'NexImage Optimizer', 'neximage-optimizer' ),
			__( 'NexImage Optimizer', 'neximage-optimizer' ),
			'manage_options',
			'neximage-optimizer',
			array( $this, 'render_page' )
		);

		// Remove auto-generated duplicate first submenu if parent slug differs from plugin slug.
		remove_submenu_page( $parent_slug, $parent_slug );
	}

	/**
	 * Register plugin settings.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			'neximage_settings_group',
			Settings::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	/**
	 * Sanitize settings input.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( mixed $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$defaults = Settings::defaults();

		$mode = sanitize_text_field( (string) ( $input['compression_mode'] ?? $defaults['compression_mode'] ) );
		if ( ! in_array( $mode, array( 'lossy', 'lossless', 'smart' ), true ) ) {
			$mode = 'smart';
		}

		$delivery = sanitize_text_field( (string) ( $input['delivery_method'] ?? $defaults['delivery_method'] ) );
		if ( ! in_array( $delivery, array( 'none', 'picture', 'accept_header' ), true ) ) {
			$delivery = 'picture';
		}

		$cron_interval = sanitize_text_field( (string) ( $input['cron_interval'] ?? $defaults['cron_interval'] ) );
		if ( ! in_array( $cron_interval, array( 'neximage_5min', 'neximage_15min', 'neximage_30min', 'hourly', 'twicedaily', 'daily' ), true ) ) {
			$cron_interval = 'hourly';
		}

		$cache_driver = sanitize_text_field( (string) ( $input['object_cache_driver'] ?? $defaults['object_cache_driver'] ) );
		if ( ! in_array( $cache_driver, array( 'auto', 'redis', 'memcached', 'disabled' ), true ) ) {
			$cache_driver = 'auto';
		}

		return array(
			'compression_mode'            => $mode,
			'jpeg_quality'                => max( 1, min( 100, absint( $input['jpeg_quality'] ?? $defaults['jpeg_quality'] ) ) ),
			'webp_enabled'                => ! empty( $input['webp_enabled'] ),
			'webp_quality'                => max( 1, min( 100, absint( $input['webp_quality'] ?? $defaults['webp_quality'] ) ) ),
			'avif_enabled'                => ! empty( $input['avif_enabled'] ),
			'avif_quality'                => max( 1, min( 100, absint( $input['avif_quality'] ?? $defaults['avif_quality'] ) ) ),
			'auto_optimize'               => ! empty( $input['auto_optimize'] ),
			'woocommerce_only'            => ! empty( $input['woocommerce_only'] ),
			'optimize_thumbnails'         => ! empty( $input['optimize_thumbnails'] ),
			'resize_enabled'              => ! empty( $input['resize_enabled'] ),
			'max_width'                   => max( 100, absint( $input['max_width'] ?? $defaults['max_width'] ) ),
			'max_height'                  => max( 100, absint( $input['max_height'] ?? $defaults['max_height'] ) ),
			'strip_metadata'              => ! empty( $input['strip_metadata'] ),
			'preserve_animated_gif'       => ! empty( $input['preserve_animated_gif'] ),
			'shorten_filenames'           => ! empty( $input['shorten_filenames'] ),
			'max_filename_length'         => max( 20, min( 150, absint( $input['max_filename_length'] ?? $defaults['max_filename_length'] ) ) ),
			'backup_enabled'              => ! empty( $input['backup_enabled'] ),
			'delivery_method'             => $delivery,
			'excluded_directories'        => sanitize_textarea_field( (string) ( $input['excluded_directories'] ?? '' ) ),
			'excluded_extensions'         => sanitize_text_field( (string) ( $input['excluded_extensions'] ?? '' ) ),
			'custom_folders'              => sanitize_textarea_field( (string) ( $input['custom_folders'] ?? '' ) ),
			'scheduled_bulk_enabled'      => ! empty( $input['scheduled_bulk_enabled'] ),
			'cron_interval'               => $cron_interval,
			'object_cache_driver'         => $cache_driver,
			'batch_size'                  => max( 1, min( 50, absint( $input['batch_size'] ?? $defaults['batch_size'] ) ) ),
			'max_retries'                 => max( 1, min( 10, absint( $input['max_retries'] ?? $defaults['max_retries'] ) ) ),
			'delete_backups_on_uninstall' => ! empty( $input['delete_backups_on_uninstall'] ),
		);
	}

	/**
	 * Handle bulk queue actions (scan, process batch, retry failed).
	 *
	 * @return void
	 */
	public function handle_bulk_action(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'neximage-optimizer' ) );
		}
		check_admin_referer( 'neximage_bulk_action_nonce' );

		$action = isset( $_POST['neximage_action'] ) ? sanitize_text_field( wp_unslash( $_POST['neximage_action'] ) ) : '';

		if ( 'scan' === $action ) {
			$this->plugin->worker->enqueue_unoptimized();
		} elseif ( 'process_batch' === $action ) {
			$this->plugin->worker->process_batch();
		} elseif ( 'retry_failed' === $action ) {
			$this->plugin->queue->retry_failed();
		}

		wp_safe_redirect( admin_url( 'admin.php?page=neximage-optimizer&updated=1' ) );
		exit;
	}

	/**
	 * Handle AJAX bulk queue actions and return live stats/counts.
	 *
	 * @return void
	 */
	public function handle_ajax_bulk_action(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'neximage-optimizer' ) ), 403 );
		}
		check_ajax_referer( 'neximage_ajax_nonce', 'nonce' );

		$action  = isset( $_POST['neximage_action'] ) ? sanitize_text_field( wp_unslash( $_POST['neximage_action'] ) ) : '';
		$message = '';
		$batch   = array( 'processed' => 0, 'succeeded' => 0, 'failed' => 0 );

		if ( 'scan' === $action ) {
			$enqueued = $this->plugin->worker->enqueue_unoptimized();
			if ( $this->plugin->capabilities->is_woocommerce_active() ) {
				$woo_pending = $this->plugin->worker->count_unoptimized_woo();
				$message     = sprintf(
					/* translators: 1: total enqueued, 2: WooCommerce pending */
					__( 'Scanned Media Library: %1$d image(s) queued (%2$d WooCommerce product image(s) pending).', 'neximage-optimizer' ),
					$enqueued,
					$woo_pending
				);
			} else {
				$message = sprintf(
					/* translators: %d: number of enqueued images */
					__( 'Scanned Media Library: %d image(s) queued.', 'neximage-optimizer' ),
					$enqueued
				);
			}
		} elseif ( 'scan_woo' === $action ) {
			$enqueued = $this->plugin->worker->enqueue_unoptimized( true );
			$message  = sprintf(
				/* translators: %d: number of enqueued images */
				__( 'Scanned WooCommerce Products: %d image(s) queued.', 'neximage-optimizer' ),
				$enqueued
			);
		} elseif ( 'process_batch' === $action ) {
			$batch   = $this->plugin->worker->process_batch();
			$message = sprintf(
				/* translators: 1: processed, 2: succeeded, 3: failed */
				__( 'Batch complete: %1$d processed (%2$d succeeded, %3$d failed).', 'neximage-optimizer' ),
				$batch['processed'],
				$batch['succeeded'],
				$batch['failed']
			);
		} elseif ( 'retry_failed' === $action ) {
			$reset   = $this->plugin->queue->retry_failed();
			$message = sprintf(
				/* translators: %d: number of reset jobs */
				__( 'Reset %d failed job(s) to pending.', 'neximage-optimizer' ),
				$reset
			);
		} elseif ( 'optimize_custom_folders' === $action ) {
			$res     = $this->plugin->custom_folders->optimize_custom_folders();
			$message = sprintf(
				/* translators: 1: processed count, 2: saved KB */
				__( 'Custom folders: %1$d image(s) optimized (%2$s KB saved).', 'neximage-optimizer' ),
				$res['processed'],
				round( $res['saved_bytes'] / 1024, 2 )
			);
		} elseif ( 'clean_orphans' === $action ) {
			$removed = $this->plugin->cleanup->clean_orphaned_variants();
			$message = sprintf(
				/* translators: %d: removed count */
				__( 'Removed %d orphaned WebP/AVIF file(s).', 'neximage-optimizer' ),
				$removed
			);
		} elseif ( 'apply_htaccess' === $action ) {
			$ok      = $this->plugin->rewrite_rules->apply_htaccess_rules();
			$message = $ok ? __( 'Apache .htaccess rules applied.', 'neximage-optimizer' ) : __( 'Failed to write .htaccess rules.', 'neximage-optimizer' );
		} elseif ( 'remove_htaccess' === $action ) {
			$ok      = $this->plugin->rewrite_rules->remove_htaccess_rules();
			$message = $ok ? __( 'Apache .htaccess rules removed.', 'neximage-optimizer' ) : __( 'Failed to remove .htaccess rules.', 'neximage-optimizer' );
		} else {
			wp_send_json_error( array( 'message' => __( 'Invalid action.', 'neximage-optimizer' ) ), 400 );
		}

		$totals = $this->plugin->stats->get_totals();
		$counts = $this->plugin->queue->get_counts();

		wp_send_json_success(
			array(
				'message'          => $message,
				'batch'            => $batch,
				'counts'           => $counts,
				'jobs'             => $this->plugin->queue->get_recent_jobs( 30 ),
				'images_optimized' => (int) ( $totals['images_optimized'] ?? 0 ),
				'saved_mb'         => round( ( $totals['saved_bytes'] ?? 0 ) / 1048576, 2 ),
			)
		);
	}

	/**
	 * Handle AJAX status refresh for live queue monitoring.
	 *
	 * @return void
	 */
	public function handle_ajax_get_status(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'neximage-optimizer' ) ), 403 );
		}
		check_ajax_referer( 'neximage_ajax_nonce', 'nonce' );

		$totals = $this->plugin->stats->get_totals();
		$counts = $this->plugin->queue->get_counts();

		wp_send_json_success(
			array(
				'counts'           => $counts,
				'jobs'             => $this->plugin->queue->get_recent_jobs( 30 ),
				'images_optimized' => (int) ( $totals['images_optimized'] ?? 0 ),
				'saved_mb'         => round( ( $totals['saved_bytes'] ?? 0 ) / 1048576, 2 ),
			)
		);
	}

	/**
	 * Handle AJAX request to delete all original backup images.
	 *
	 * @return void
	 */
	public function handle_ajax_clear_backups(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'neximage-optimizer' ) ), 403 );
		}
		check_ajax_referer( 'neximage_ajax_nonce', 'nonce' );

		if ( $this->plugin->backups->clear_all_backups() ) {
			wp_send_json_success( array( 'message' => __( 'All original backup images have been permanently deleted.', 'neximage-optimizer' ) ) );
		}

		wp_send_json_error( array( 'message' => __( 'Failed to clear backup directory.', 'neximage-optimizer' ) ), 500 );
	}

	/**
	 * Handle AJAX settings save without page reload.
	 *
	 * @return void
	 */
	public function handle_ajax_save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'neximage-optimizer' ) ), 403 );
		}
		check_ajax_referer( 'neximage_ajax_nonce', 'nonce' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw       = isset( $_POST['neximage_settings'] ) ? wp_unslash( $_POST['neximage_settings'] ) : array();
		$sanitized = $this->sanitize_settings( $raw );
		update_option( Settings::OPTION_KEY, $sanitized );
		Plugin::reschedule_cron( (string) $sanitized['cron_interval'] );

		wp_send_json_success(
			array(
				'message' => __( 'Settings saved successfully.', 'neximage-optimizer' ),
			)
		);
	}

	/**
	 * Render the admin settings and bulk dashboard.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = Settings::all();
		$caps       = $this->plugin->capabilities->get_capabilities();
		$cache_caps = $this->plugin->capabilities->get_cache_capabilities();
		$woo_active = $this->plugin->capabilities->is_woocommerce_active();
		$conflicts  = $this->plugin->capabilities->get_conflicting_plugins();
		$totals     = $this->plugin->stats->get_totals();
		$counts     = $this->plugin->queue->get_counts();
		$saved_mb   = round( ( $totals['saved_bytes'] ?? 0 ) / 1048576, 2 );
		$backup_mb  = round( $this->plugin->backups->get_backup_size_bytes() / 1048576, 2 );
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'bulk';
		if ( ! in_array( $active_tab, array( 'bulk', 'settings', 'about' ), true ) ) {
			$active_tab = 'bulk';
		}
		?>
		<div class="wrap neximage-wrap">
			<style>
				.neximage-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px;margin:16px 0}
				.neximage-card{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:16px 20px;box-shadow:0 1px 2px rgba(0,0,0,.04)}
				.neximage-card h3{margin:0 0 12px;font-size:14px;text-transform:uppercase;letter-spacing:.4px;color:#50575e;border-bottom:1px solid #f0f0f1;padding-bottom:8px}
				.neximage-stat-row{display:flex;justify-content:space-between;margin:6px 0;font-size:13px}
				.neximage-progress-wrap{background:#f0f0f1;border-radius:4px;height:10px;overflow:hidden;margin:10px 0}
				.neximage-progress-bar{background:#2271b1;height:100%;transition:width .3s ease}
				.neximage-action-group{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:10px}
				.neximage-badge{display:inline-block;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:600;text-transform:uppercase}
				.neximage-badge-completed{background:#edfaef;color:#007017}
				.neximage-badge-failed{background:#fcf0f1;color:#d63638}
				.neximage-badge-processing{background:#f0f6fc;color:#2271b1}
				.neximage-badge-pending{background:#f6f7f7;color:#50575e}
			</style>
			<h1><?php esc_html_e( 'NexImage Optimizer', 'neximage-optimizer' ); ?></h1>
			<p class="description"><?php esc_html_e( '100% Free, Self-Hosted Image Optimization (WebP & AVIF) by Nextgenware.', 'neximage-optimizer' ); ?></p>

			<?php if ( ! empty( $conflicts ) ) : ?>
				<div class="notice notice-warning inline" style="margin:12px 0;">
					<p>
						<strong><?php esc_html_e( 'Conflicting Image Optimization Plugins Detected:', 'neximage-optimizer' ); ?></strong>
						<?php echo esc_html( implode( ', ', $conflicts ) ); ?>.
						<?php esc_html_e( 'Please deactivate them to avoid duplicate optimization or delivery conflicts.', 'neximage-optimizer' ); ?>
					</p>
				</div>
			<?php endif; ?>

			<nav class="nav-tab-wrapper" style="margin-bottom:16px;">
				<a href="#bulk" data-nex-tab="bulk" class="nav-tab <?php echo 'bulk' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Bulk Optimization & Queue', 'neximage-optimizer' ); ?>
				</a>
				<a href="#settings" data-nex-tab="settings" class="nav-tab <?php echo 'settings' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Configuration', 'neximage-optimizer' ); ?>
				</a>
				<a href="#about" data-nex-tab="about" class="nav-tab <?php echo 'about' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'About', 'neximage-optimizer' ); ?>
				</a>
			</nav>

			<div id="neximage-tab-bulk" class="neximage-tab-panel" style="<?php echo 'bulk' === $active_tab ? '' : 'display:none;'; ?>">
			<?php
			$total_q = (int) $counts['pending'] + (int) ( $counts['processing'] ?? 0 ) + (int) $counts['completed'] + (int) $counts['failed'];
			$pct_q   = $total_q > 0 ? min( 100, round( ( (int) $counts['completed'] / $total_q ) * 100 ) ) : 0;
			?>
			<div class="neximage-grid">
				<div class="neximage-card">
					<h3><?php esc_html_e( 'Server Capabilities', 'neximage-optimizer' ); ?></h3>
					<div class="neximage-stat-row"><span><?php esc_html_e( 'Active Engine', 'neximage-optimizer' ); ?></span><strong><?php echo esc_html( strtoupper( (string) $caps['active_engine'] ) ); ?></strong></div>
					<div class="neximage-stat-row"><span><?php esc_html_e( 'WebP Support', 'neximage-optimizer' ); ?></span><strong><?php echo $caps['webp_supported'] ? esc_html__( 'Yes', 'neximage-optimizer' ) : esc_html__( 'No', 'neximage-optimizer' ); ?></strong></div>
					<div class="neximage-stat-row"><span><?php esc_html_e( 'AVIF Support', 'neximage-optimizer' ); ?></span><strong><?php echo $caps['avif_supported'] ? esc_html__( 'Yes', 'neximage-optimizer' ) : esc_html__( 'No', 'neximage-optimizer' ); ?></strong></div>
				</div>

				<div class="neximage-card">
					<h3><?php esc_html_e( 'Storage Analytics', 'neximage-optimizer' ); ?></h3>
					<div class="neximage-stat-row"><span><?php esc_html_e( 'Images Optimized', 'neximage-optimizer' ); ?></span><strong id="neximage-stat-optimized"><?php echo esc_html( (string) $totals['images_optimized'] ); ?></strong></div>
					<div class="neximage-stat-row"><span><?php esc_html_e( 'Total Saved', 'neximage-optimizer' ); ?></span><strong id="neximage-stat-saved"><?php echo esc_html( $saved_mb . ' MB' ); ?></strong></div>
					<div class="neximage-stat-row"><span><?php esc_html_e( 'Backup Storage', 'neximage-optimizer' ); ?></span><strong id="neximage-stat-backup"><?php echo esc_html( $backup_mb . ' MB' ); ?></strong></div>
				</div>

				<div class="neximage-card">
					<h3><?php esc_html_e( 'Queue Overview', 'neximage-optimizer' ); ?></h3>
					<div class="neximage-stat-row">
						<span><?php esc_html_e( 'Job Status', 'neximage-optimizer' ); ?></span>
						<strong id="neximage-job-running" style="color:<?php echo ! empty( $counts['processing'] ) ? '#d63638' : '#00a32a'; ?>;">
							<?php echo ! empty( $counts['processing'] ) ? esc_html__( 'Running', 'neximage-optimizer' ) : esc_html__( 'Idle', 'neximage-optimizer' ); ?>
						</strong>
					</div>
					<div class="neximage-progress-wrap"><div id="neximage-progress-bar" class="neximage-progress-bar" style="width:<?php echo esc_attr( (string) $pct_q ); ?>%;"></div></div>
					<p style="font-size:12px;margin:4px 0 0;color:#50575e;">
						<?php esc_html_e( 'Pending:', 'neximage-optimizer' ); ?> <strong id="neximage-q-pending"><?php echo esc_html( (string) $counts['pending'] ); ?></strong> &bull;
						<?php esc_html_e( 'In Progress:', 'neximage-optimizer' ); ?> <strong id="neximage-q-processing"><?php echo esc_html( (string) ( $counts['processing'] ?? 0 ) ); ?></strong> &bull;
						<?php esc_html_e( 'Completed:', 'neximage-optimizer' ); ?> <strong id="neximage-q-completed"><?php echo esc_html( (string) $counts['completed'] ); ?></strong> &bull;
						<?php esc_html_e( 'Failed:', 'neximage-optimizer' ); ?> <strong id="neximage-q-failed"><?php echo esc_html( (string) $counts['failed'] ); ?></strong>
					</p>
				</div>
			</div>

			<div class="neximage-card" style="margin-bottom:16px;">
				<h3><?php esc_html_e( 'Bulk Actions', 'neximage-optimizer' ); ?></h3>
				<div id="neximage-ajax-controls" class="neximage-action-group">
					<button type="button" data-nex-action="scan" class="button neximage-ajax-btn"><span class="dashicons dashicons-search" style="vertical-align:text-bottom;"></span> <?php esc_html_e( 'Scan Media', 'neximage-optimizer' ); ?></button>
					<button type="button" data-nex-action="process_batch" class="button button-secondary neximage-ajax-btn"><span class="dashicons dashicons-controls-play" style="vertical-align:text-bottom;"></span> <?php esc_html_e( 'Process Batch', 'neximage-optimizer' ); ?></button>
					<button type="button" id="neximage-process-all" class="button button-secondary"><span class="dashicons dashicons-yes-alt" style="vertical-align:text-bottom;"></span> <?php esc_html_e( 'Process All', 'neximage-optimizer' ); ?></button>
					<?php if ( $woo_active ) : ?>
						<button type="button" id="neximage-process-woo" class="button button-secondary"><span class="dashicons dashicons-cart" style="vertical-align:text-bottom;"></span> <?php esc_html_e( 'Optimize WooCommerce', 'neximage-optimizer' ); ?></button>
					<?php endif; ?>
					<button type="button" data-nex-action="optimize_custom_folders" class="button neximage-ajax-btn"><span class="dashicons dashicons-portfolio" style="vertical-align:text-bottom;"></span> <?php esc_html_e( 'Optimize Custom Folders', 'neximage-optimizer' ); ?></button>
					<span style="border-left:1px solid #dcdcde;height:20px;margin:0 4px;"></span>
					<button type="button" data-nex-action="retry_failed" class="button neximage-ajax-btn" title="<?php esc_attr_e( 'Retry Failed', 'neximage-optimizer' ); ?>" aria-label="<?php esc_attr_e( 'Retry Failed', 'neximage-optimizer' ); ?>"><span class="dashicons dashicons-image-rotate" style="vertical-align:text-bottom;"></span></button>
					<button type="button" data-nex-action="clean_orphans" class="button neximage-ajax-btn" title="<?php esc_attr_e( 'Clean Orphaned Files', 'neximage-optimizer' ); ?>" aria-label="<?php esc_attr_e( 'Clean Orphaned Files', 'neximage-optimizer' ); ?>"><span class="dashicons dashicons-trash" style="vertical-align:text-bottom;"></span></button>
					<button type="button" id="neximage-refresh-status" class="button" title="<?php esc_attr_e( 'Refresh Status', 'neximage-optimizer' ); ?>" aria-label="<?php esc_attr_e( 'Refresh Status', 'neximage-optimizer' ); ?>"><span class="dashicons dashicons-update" style="vertical-align:text-bottom;"></span></button>
				</div>
				<p id="neximage-ajax-status" style="margin:10px 0 0;font-weight:500;color:#2271b1;"></p>
			</div>

			<h2><?php esc_html_e( 'Live Optimization Status', 'neximage-optimizer' ); ?></h2>
			<table class="widefat striped" style="max-width:1000px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Image', 'neximage-optimizer' ); ?></th>
						<th><?php esc_html_e( 'Status', 'neximage-optimizer' ); ?></th>
						<th><?php esc_html_e( 'Details / Stats', 'neximage-optimizer' ); ?></th>
						<th><?php esc_html_e( 'Updated', 'neximage-optimizer' ); ?></th>
					</tr>
				</thead>
				<tbody id="neximage-jobs-tbody">
					<?php
					$recent_jobs = $this->plugin->queue->get_recent_jobs( 30 );
					if ( empty( $recent_jobs ) ) :
						?>
						<tr><td colspan="4"><?php esc_html_e( 'No optimization jobs recorded yet. Click "Scan Media" to begin.', 'neximage-optimizer' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $recent_jobs as $job ) : ?>
							<tr>
								<td><?php echo esc_html( '#' . $job['attachment_id'] . ' — ' . $job['title'] ); ?></td>
								<td><strong><?php echo esc_html( ucfirst( $job['status'] ) ); ?></strong></td>
								<td><?php echo esc_html( $job['details'] ); ?></td>
								<td><?php echo esc_html( $job['updated_at'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
			</div>

			<div id="neximage-tab-settings" class="neximage-tab-panel" style="<?php echo 'settings' === $active_tab ? '' : 'display:none;'; ?>">
			<form id="neximage-settings-form" method="post" action="options.php">
				<?php settings_fields( 'neximage_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Compression Mode', 'neximage-optimizer' ); ?></th>
						<td>
							<select name="neximage_settings[compression_mode]">
								<option value="smart" <?php selected( $settings['compression_mode'], 'smart' ); ?>><?php esc_html_e( 'Smart (Recommended)', 'neximage-optimizer' ); ?></option>
								<option value="lossy" <?php selected( $settings['compression_mode'], 'lossy' ); ?>><?php esc_html_e( 'Lossy', 'neximage-optimizer' ); ?></option>
								<option value="lossless" <?php selected( $settings['compression_mode'], 'lossless' ); ?>><?php esc_html_e( 'Lossless', 'neximage-optimizer' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'JPEG / WebP / AVIF Quality', 'neximage-optimizer' ); ?></th>
						<td>
							<label>JPEG: <input type="number" min="1" max="100" name="neximage_settings[jpeg_quality]" value="<?php echo esc_attr( (string) $settings['jpeg_quality'] ); ?>" class="small-text"></label>
							<label style="margin-left:12px;">WebP: <input type="number" min="1" max="100" name="neximage_settings[webp_quality]" value="<?php echo esc_attr( (string) $settings['webp_quality'] ); ?>" class="small-text"></label>
							<label style="margin-left:12px;">AVIF: <input type="number" min="1" max="100" name="neximage_settings[avif_quality]" value="<?php echo esc_attr( (string) $settings['avif_quality'] ); ?>" class="small-text"></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Modern Formats', 'neximage-optimizer' ); ?></th>
						<td>
							<label><input type="checkbox" name="neximage_settings[webp_enabled]" value="1" <?php checked( ! empty( $settings['webp_enabled'] ) ); ?>> <?php esc_html_e( 'Generate WebP', 'neximage-optimizer' ); ?></label><br>
							<label><input type="checkbox" name="neximage_settings[avif_enabled]" value="1" <?php checked( ! empty( $settings['avif_enabled'] ) ); ?>> <?php esc_html_e( 'Generate AVIF', 'neximage-optimizer' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Delivery Method', 'neximage-optimizer' ); ?></th>
						<td>
							<select name="neximage_settings[delivery_method]">
								<option value="picture" <?php selected( $settings['delivery_method'], 'picture' ); ?>><?php esc_html_e( '<picture> Tag Wrapper (Recommended)', 'neximage-optimizer' ); ?></option>
								<option value="accept_header" <?php selected( $settings['delivery_method'], 'accept_header' ); ?>><?php esc_html_e( 'Accept Header URL Rewrite', 'neximage-optimizer' ); ?></option>
								<option value="none" <?php selected( $settings['delivery_method'], 'none' ); ?>><?php esc_html_e( 'Disabled (Generate Only)', 'neximage-optimizer' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Optimization Options', 'neximage-optimizer' ); ?></th>
						<td>
							<label><input type="checkbox" name="neximage_settings[auto_optimize]" value="1" <?php checked( ! empty( $settings['auto_optimize'] ) ); ?>> <?php esc_html_e( 'Auto-optimize new uploads', 'neximage-optimizer' ); ?></label><br>
							<?php if ( $woo_active ) : ?>
								<label><input type="checkbox" name="neximage_settings[woocommerce_only]" value="1" <?php checked( ! empty( $settings['woocommerce_only'] ) ); ?>> <?php esc_html_e( 'Optimize WooCommerce Product Images Only', 'neximage-optimizer' ); ?></label><br>
							<?php endif; ?>
							<label><input type="checkbox" name="neximage_settings[optimize_thumbnails]" value="1" <?php checked( ! empty( $settings['optimize_thumbnails'] ) ); ?>> <?php esc_html_e( 'Optimize all WordPress thumbnail sizes', 'neximage-optimizer' ); ?></label><br>
							<label><input type="checkbox" name="neximage_settings[backup_enabled]" value="1" <?php checked( ! empty( $settings['backup_enabled'] ) ); ?>> <?php esc_html_e( 'Backup original images before optimization', 'neximage-optimizer' ); ?></label><br>
							<label><input type="checkbox" name="neximage_settings[strip_metadata]" value="1" <?php checked( ! empty( $settings['strip_metadata'] ) ); ?>> <?php esc_html_e( 'Strip EXIF metadata (preserve orientation)', 'neximage-optimizer' ); ?></label><br>
							<label><input type="checkbox" name="neximage_settings[preserve_animated_gif]" value="1" <?php checked( ! empty( $settings['preserve_animated_gif'] ) ); ?>> <?php esc_html_e( 'Preserve animated GIFs', 'neximage-optimizer' ); ?></label><br>
							<label><input type="checkbox" name="neximage_settings[shorten_filenames]" value="1" <?php checked( ! empty( $settings['shorten_filenames'] ) ); ?>> <?php esc_html_e( 'Shorten long image filenames on upload', 'neximage-optimizer' ); ?></label>
							(<?php esc_html_e( 'Max length:', 'neximage-optimizer' ); ?> <input type="number" min="20" max="150" name="neximage_settings[max_filename_length]" value="<?php echo esc_attr( (string) $settings['max_filename_length'] ); ?>" class="small-text"> <?php esc_html_e( 'chars', 'neximage-optimizer' ); ?>)
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Resize Oversized Images', 'neximage-optimizer' ); ?></th>
						<td>
							<label><input type="checkbox" name="neximage_settings[resize_enabled]" value="1" <?php checked( ! empty( $settings['resize_enabled'] ) ); ?>> <?php esc_html_e( 'Enable max dimensions:', 'neximage-optimizer' ); ?></label>
							<input type="number" name="neximage_settings[max_width]" value="<?php echo esc_attr( (string) $settings['max_width'] ); ?>" class="small-text"> x
							<input type="number" name="neximage_settings[max_height]" value="<?php echo esc_attr( (string) $settings['max_height'] ); ?>" class="small-text"> px
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Bulk Batch Size', 'neximage-optimizer' ); ?></th>
						<td>
							<input type="number" min="1" max="50" name="neximage_settings[batch_size]" value="<?php echo esc_attr( (string) $settings['batch_size'] ); ?>" class="small-text">
							<p class="description"><?php esc_html_e( 'Number of images processed per batch (1–50).', 'neximage-optimizer' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Background Queue Schedule', 'neximage-optimizer' ); ?></th>
						<td>
							<select name="neximage_settings[cron_interval]">
								<option value="neximage_5min" <?php selected( $settings['cron_interval'], 'neximage_5min' ); ?>><?php esc_html_e( 'Every 5 Minutes', 'neximage-optimizer' ); ?></option>
								<option value="neximage_15min" <?php selected( $settings['cron_interval'], 'neximage_15min' ); ?>><?php esc_html_e( 'Every 15 Minutes', 'neximage-optimizer' ); ?></option>
								<option value="neximage_30min" <?php selected( $settings['cron_interval'], 'neximage_30min' ); ?>><?php esc_html_e( 'Every 30 Minutes', 'neximage-optimizer' ); ?></option>
								<option value="hourly" <?php selected( $settings['cron_interval'], 'hourly' ); ?>><?php esc_html_e( 'Every Hour (Default)', 'neximage-optimizer' ); ?></option>
								<option value="twicedaily" <?php selected( $settings['cron_interval'], 'twicedaily' ); ?>><?php esc_html_e( 'Twice Daily', 'neximage-optimizer' ); ?></option>
								<option value="daily" <?php selected( $settings['cron_interval'], 'daily' ); ?>><?php esc_html_e( 'Daily', 'neximage-optimizer' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'How often WP-Cron processes pending queue images in the background.', 'neximage-optimizer' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Object Cache (Redis / Memcached)', 'neximage-optimizer' ); ?></th>
						<td>
							<select name="neximage_settings[object_cache_driver]">
								<option value="auto" <?php selected( $settings['object_cache_driver'], 'auto' ); ?>><?php esc_html_e( 'Auto-Detect (Recommended)', 'neximage-optimizer' ); ?></option>
								<option value="redis" <?php selected( $settings['object_cache_driver'], 'redis' ); ?> <?php disabled( ! $cache_caps['redis'] ); ?>><?php esc_html_e( 'Redis', 'neximage-optimizer' ); ?></option>
								<option value="memcached" <?php selected( $settings['object_cache_driver'], 'memcached' ); ?> <?php disabled( ! $cache_caps['memcached'] ); ?>><?php esc_html_e( 'Memcached', 'neximage-optimizer' ); ?></option>
								<option value="disabled" <?php selected( $settings['object_cache_driver'], 'disabled' ); ?>><?php esc_html_e( 'Disabled', 'neximage-optimizer' ); ?></option>
							</select>
							<p class="description">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: Redis status, 2: Memcached status, 3: WP ext cache status */
										__( 'Detected — Redis: %1$s | Memcached: %2$s | WP Persistent Cache: %3$s', 'neximage-optimizer' ),
										$cache_caps['redis'] ? __( 'Yes', 'neximage-optimizer' ) : __( 'No', 'neximage-optimizer' ),
										$cache_caps['memcached'] ? __( 'Yes', 'neximage-optimizer' ) : __( 'No', 'neximage-optimizer' ),
										$cache_caps['wp_ext_cache'] ? __( 'Active', 'neximage-optimizer' ) : __( 'Inactive', 'neximage-optimizer' )
									)
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Exclusions', 'neximage-optimizer' ); ?></th>
						<td>
							<p><label><?php esc_html_e( 'Excluded extensions (comma-separated, e.g. gif,svg):', 'neximage-optimizer' ); ?><br>
							<input type="text" name="neximage_settings[excluded_extensions]" value="<?php echo esc_attr( (string) $settings['excluded_extensions'] ); ?>" class="regular-text"></label></p>
							<p><label><?php esc_html_e( 'Excluded directories (one per line):', 'neximage-optimizer' ); ?><br>
							<textarea name="neximage_settings[excluded_directories]" rows="3" class="large-text"><?php echo esc_textarea( (string) $settings['excluded_directories'] ); ?></textarea></label></p>
							<p><label><?php esc_html_e( 'Custom folders to optimize (relative to wp-content, one per line):', 'neximage-optimizer' ); ?><br>
							<textarea name="neximage_settings[custom_folders]" rows="3" class="large-text" placeholder="themes/electro-child/assets"><?php echo esc_textarea( (string) $settings['custom_folders'] ); ?></textarea></label></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Server Rewrite Rules (Apache / Nginx)', 'neximage-optimizer' ); ?></th>
						<td>
							<p>
								<button type="button" data-nex-action="apply_htaccess" class="button neximage-rewrite-btn"><?php esc_html_e( 'Apply .htaccess Rules', 'neximage-optimizer' ); ?></button>
								<button type="button" data-nex-action="remove_htaccess" class="button neximage-rewrite-btn"><?php esc_html_e( 'Remove .htaccess Rules', 'neximage-optimizer' ); ?></button>
								<span id="neximage-rewrite-status" style="margin-left:10px;font-weight:600;"></span>
							</p>
							<p class="description"><?php esc_html_e( 'Nginx configuration snippet (add to your server block):', 'neximage-optimizer' ); ?></p>
							<textarea readonly rows="7" class="large-text code"><?php echo esc_textarea( $this->plugin->rewrite_rules->get_nginx_snippet() ); ?></textarea>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save Settings', 'neximage-optimizer' ), 'primary', 'submit', false ); ?>
				<span id="neximage-settings-status" style="margin-left:12px;font-weight:600;color:#00a32a;"></span>
			</form>

			<hr style="margin:24px 0;">
			<div class="card" style="padding:14px 18px;max-width:720px;border-left:4px solid #d63638;">
				<h3 style="color:#d63638;margin-top:0;"><?php esc_html_e( 'Danger Zone: Clear Original Backups', 'neximage-optimizer' ); ?></h3>
				<p><?php esc_html_e( 'Current Backup Size:', 'neximage-optimizer' ); ?> <strong id="neximage-backup-size"><?php echo esc_html( $backup_mb . ' MB' ); ?></strong></p>
				<p><?php esc_html_e( 'Warning: Deleting original backup images frees up disk space, but you will NO LONGER be able to restore original unoptimized images.', 'neximage-optimizer' ); ?></p>
				<p>
					<label>
						<input type="checkbox" id="neximage-confirm-clear-backups">
						<?php esc_html_e( 'I understand that this action is permanent and cannot be undone.', 'neximage-optimizer' ); ?>
					</label>
				</p>
				<button type="button" id="neximage-clear-backups-btn" class="button" style="color:#d63638;border-color:#d63638;" disabled>
					<?php esc_html_e( 'Clear All Original Backups', 'neximage-optimizer' ); ?>
				</button>
				<span id="neximage-clear-backups-status" style="margin-left:12px;font-weight:600;"></span>
			</div>
			</div>

			<div id="neximage-tab-about" class="neximage-tab-panel" style="<?php echo 'about' === $active_tab ? '' : 'display:none;'; ?>">
				<div class="card" style="padding:16px 20px;max-width:720px;">
					<h2 style="margin-top:0;"><?php esc_html_e( 'About NexImage Optimizer', 'neximage-optimizer' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Plugin Name', 'neximage-optimizer' ); ?></th>
							<td><strong><?php esc_html_e( 'NexImage Optimizer', 'neximage-optimizer' ); ?></strong></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Version', 'neximage-optimizer' ); ?></th>
							<td><?php echo esc_html( NEXIMAGE_VERSION ); ?></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Developer Name', 'neximage-optimizer' ); ?></th>
							<td>H.G Akila Madhushanka</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Developer Portfolio', 'neximage-optimizer' ); ?></th>
							<td><a href="<?php echo esc_url( 'https://akilama471.github.io' ); ?>" target="_blank" rel="noopener noreferrer">akilama471.github.io</a></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Developer Email', 'neximage-optimizer' ); ?></th>
							<td><a href="<?php echo esc_url( 'mailto:developer.akila5@gmail.com' ); ?>">developer.akila5@gmail.com</a></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Why This Plugin Was Created', 'neximage-optimizer' ); ?></th>
							<td><?php esc_html_e( 'I wanted to create a 100% free and open-source plugin that gives everyone the features of premium/pro image optimization plugins—without paid subscriptions, cloud lock-in, or external APIs.', 'neximage-optimizer' ); ?></td>
						</tr>
					</table>
				</div>
			</div>
		</div>
		<script>
		(function() {
			const nonce = <?php echo wp_json_encode( wp_create_nonce( 'neximage_ajax_nonce' ) ); ?>;
			const statusEl = document.getElementById('neximage-ajax-status');
			const buttons = document.querySelectorAll('.neximage-ajax-btn');
			const processAllBtn = document.getElementById('neximage-process-all');
			const processWooBtn = document.getElementById('neximage-process-woo');
			const tabLinks = document.querySelectorAll('[data-nex-tab]');
			const tabPanels = document.querySelectorAll('.neximage-tab-panel');
			const settingsForm = document.getElementById('neximage-settings-form');
			const settingsStatus = document.getElementById('neximage-settings-status');
			let runningAll = false;

			tabLinks.forEach(link => {
				link.addEventListener('click', (e) => {
					e.preventDefault();
					const target = link.dataset.nexTab;
					tabLinks.forEach(l => l.classList.toggle('nav-tab-active', l.dataset.nexTab === target));
					tabPanels.forEach(p => {
						p.style.display = p.id === 'neximage-tab-' + target ? '' : 'none';
					});
					const url = new URL(window.location.href);
					url.searchParams.set('tab', target);
					window.history.replaceState({}, '', url.toString());
				});
			});

			if (settingsForm) {
				settingsForm.addEventListener('submit', async (e) => {
					e.preventDefault();
					if (settingsStatus) {
						settingsStatus.style.color = '#2271b1';
						settingsStatus.textContent = 'Saving...';
					}
					const formData = new FormData(settingsForm);
					formData.set('action', 'neximage_save_settings');
					formData.set('nonce', nonce);
					try {
						const res = await fetch(ajaxurl, { method: 'POST', body: formData });
						const json = await res.json();
						if (!json.success) {
							throw new Error((json.data && json.data.message) || 'Save failed');
						}
						if (settingsStatus) {
							settingsStatus.style.color = '#00a32a';
							settingsStatus.textContent = json.data.message;
						}
					} catch (err) {
						if (settingsStatus) {
							settingsStatus.style.color = '#d63638';
							settingsStatus.textContent = err.message;
						}
					}
				});
			}

			function setBusy(busy) {
				buttons.forEach(btn => { btn.disabled = busy; });
				if (processAllBtn && !runningAll) {
					processAllBtn.disabled = busy;
				}
			}

			function updateUI(data) {
				if (data.counts) {
					const proc = data.counts.processing ?? 0;
					document.getElementById('neximage-q-pending').textContent = data.counts.pending ?? 0;
					document.getElementById('neximage-q-processing').textContent = proc;
					document.getElementById('neximage-q-completed').textContent = data.counts.completed ?? 0;
					document.getElementById('neximage-q-failed').textContent = data.counts.failed ?? 0;
					const jobEl = document.getElementById('neximage-job-running');
					if (jobEl) {
						jobEl.textContent = (proc > 0 || runningAll) ? 'Running' : 'Idle';
						jobEl.style.color = (proc > 0 || runningAll) ? '#d63638' : '#00a32a';
					}
				}
				if (Array.isArray(data.jobs)) {
					const tbody = document.getElementById('neximage-jobs-tbody');
					if (tbody) {
						tbody.innerHTML = '';
						if (data.jobs.length === 0) {
							const tr = document.createElement('tr');
							const td = document.createElement('td');
							td.colSpan = 4;
							td.textContent = 'No optimization jobs recorded yet.';
							tr.appendChild(td);
							tbody.appendChild(tr);
						} else {
							data.jobs.forEach(job => {
								const tr = document.createElement('tr');
								[ '#' + job.attachment_id + ' — ' + job.title, job.status.toUpperCase(), job.details, job.updated_at ].forEach(val => {
									const td = document.createElement('td');
									td.textContent = val;
									tr.appendChild(td);
								});
								tbody.appendChild(tr);
							});
						}
					}
				}
				if (typeof data.images_optimized !== 'undefined') {
					document.getElementById('neximage-stat-optimized').textContent = data.images_optimized;
				}
				if (typeof data.saved_mb !== 'undefined') {
					document.getElementById('neximage-stat-saved').textContent = data.saved_mb + ' MB';
				}
				if (data.message && statusEl) {
					statusEl.textContent = data.message;
				}
			}

			const refreshBtn = document.getElementById('neximage-refresh-status');
			if (refreshBtn) {
				refreshBtn.addEventListener('click', async () => {
					const body = new URLSearchParams({ action: 'neximage_get_status', nonce: nonce });
					const res = await fetch(ajaxurl, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() });
					const json = await res.json();
					if (json.success) updateUI(json.data);
				});
			}

			const clearCheck = document.getElementById('neximage-confirm-clear-backups');
			const clearBtn = document.getElementById('neximage-clear-backups-btn');
			const clearStatus = document.getElementById('neximage-clear-backups-status');
			if (clearCheck && clearBtn) {
				clearCheck.addEventListener('change', () => {
					clearBtn.disabled = !clearCheck.checked;
				});
				clearBtn.addEventListener('click', async () => {
					if (!clearCheck.checked) return;
					if (!window.confirm('Are you 100% sure you want to permanently delete all original backup images? This cannot be undone.')) {
						return;
					}
					clearBtn.disabled = true;
					if (clearStatus) {
						clearStatus.style.color = '#2271b1';
						clearStatus.textContent = 'Deleting backups...';
					}
					try {
						const body = new URLSearchParams({ action: 'neximage_clear_backups', nonce: nonce });
						const res = await fetch(ajaxurl, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() });
						const json = await res.json();
						if (!json.success) {
							throw new Error((json.data && json.data.message) || 'Failed to clear backups');
						}
						if (clearStatus) {
							clearStatus.style.color = '#00a32a';
							clearStatus.textContent = json.data.message;
						}
						const bSize = document.getElementById('neximage-backup-size');
						const bStat = document.getElementById('neximage-stat-backup');
						if (bSize) bSize.textContent = '0 MB';
						if (bStat) bStat.textContent = '0 MB';
						clearCheck.checked = false;
					} catch (err) {
						if (clearStatus) {
							clearStatus.style.color = '#d63638';
							clearStatus.textContent = err.message;
						}
						clearBtn.disabled = false;
					}
				});
			}

			async function sendAction(action) {
				const body = new URLSearchParams({
					action: 'neximage_bulk_action',
					nonce: nonce,
					neximage_action: action
				});
				const res = await fetch(ajaxurl, {
					method: 'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: body.toString()
				});
				const json = await res.json();
				if (!json.success) {
					throw new Error((json.data && json.data.message) || 'Request failed');
				}
				updateUI(json.data);
				return json.data;
			}

			buttons.forEach(btn => {
				btn.addEventListener('click', async () => {
					setBusy(true);
					if (statusEl) statusEl.textContent = 'Processing...';
					try {
						await sendAction(btn.dataset.nexAction);
					} catch (err) {
						if (statusEl) statusEl.textContent = err.message;
					} finally {
						setBusy(false);
					}
				});
			});

			const rewriteBtns = document.querySelectorAll('.neximage-rewrite-btn');
			const rewriteStatus = document.getElementById('neximage-rewrite-status');
			rewriteBtns.forEach(btn => {
				btn.addEventListener('click', async () => {
					if (rewriteStatus) {
						rewriteStatus.style.color = '#2271b1';
						rewriteStatus.textContent = 'Updating .htaccess...';
					}
					try {
						const data = await sendAction(btn.dataset.nexAction);
						if (rewriteStatus) {
							rewriteStatus.style.color = '#00a32a';
							rewriteStatus.textContent = data.message || 'Done.';
						}
					} catch (err) {
						if (rewriteStatus) {
							rewriteStatus.style.color = '#d63638';
							rewriteStatus.textContent = err.message;
						}
					}
				});
			});

			if (processAllBtn) {
				processAllBtn.addEventListener('click', async () => {
					if (runningAll) {
						runningAll = false;
						processAllBtn.textContent = 'Process All';
						return;
					}
					runningAll = true;
					processAllBtn.textContent = 'Stop';
					setBusy(true);
					try {
						while (runningAll) {
							const data = await sendAction('process_batch');
							if (!data.counts || (data.counts.pending ?? 0) === 0 || (data.batch && data.batch.processed === 0)) {
								break;
							}
						}
					} catch (err) {
						if (statusEl) statusEl.textContent = err.message;
					} finally {
						runningAll = false;
						processAllBtn.textContent = 'Process All';
						setBusy(false);
					}
				});
			}

			if (processWooBtn) {
				processWooBtn.addEventListener('click', async () => {
					if (runningAll) {
						runningAll = false;
						processWooBtn.textContent = 'Optimize WooCommerce';
						return;
					}
					runningAll = true;
					processWooBtn.textContent = 'Stop';
					setBusy(true);
					try {
						await sendAction('scan_woo');
						while (runningAll) {
							const data = await sendAction('process_batch');
							if (!data.counts || (data.counts.pending ?? 0) === 0 || (data.batch && data.batch.processed === 0)) {
								break;
							}
						}
					} catch (err) {
						if (statusEl) statusEl.textContent = err.message;
					} finally {
						runningAll = false;
						processWooBtn.textContent = 'Optimize WooCommerce';
						setBusy(false);
					}
				});
			}
		})();
		</script>
		<?php
	}
}
