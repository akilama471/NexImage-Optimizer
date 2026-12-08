<?php
/**
 * Main plugin coordinator.
 *
 * @package NexImage
 */

declare(strict_types=1);

namespace NexImage;

use NexImage\Admin\MediaLibraryIntegration;
use NexImage\Admin\SettingsPage;
use NexImage\Delivery\DeliveryManager;
use NexImage\Delivery\RewriteRulesService;
use NexImage\Queue\QueueRepository;
use NexImage\Queue\QueueWorker;
use NexImage\Services\BackupService;
use NexImage\Services\CapabilityService;
use NexImage\Services\CleanupService;
use NexImage\Services\CustomFolderService;
use NexImage\Services\FilenameShortenerService;
use NexImage\Services\OptimizerService;
use NexImage\Services\Settings;
use NexImage\Services\StatsService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Plugin {

	private static ?self $instance = null;

	public CapabilityService $capabilities;
	public BackupService $backups;
	public StatsService $stats;
	public OptimizerService $optimizer;
	public QueueRepository $queue;
	public QueueWorker $worker;
	public CleanupService $cleanup;
	public CustomFolderService $custom_folders;
	public RewriteRulesService $rewrite_rules;

	private function __construct() {
		$this->capabilities   = new CapabilityService();
		$this->backups        = new BackupService();
		$this->stats          = new StatsService();
		$this->optimizer      = new OptimizerService( $this->capabilities, $this->backups, $this->stats );
		$this->queue          = new QueueRepository();
		$this->worker         = new QueueWorker( $this->queue, $this->optimizer );
		$this->cleanup        = new CleanupService( $this->backups );
		$this->custom_folders = new CustomFolderService( $this->optimizer, $this->capabilities, $this->backups );
		$this->rewrite_rules  = new RewriteRulesService();
	}

	/**
	 * Get singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Activation hook.
	 *
	 * @return void
	 */
	public static function activate(): void {
		QueueRepository::create_table();
		self::reschedule_cron( (string) Settings::get( 'cron_interval', 'hourly' ) );
	}

	/**
	 * Reschedule the background queue cron event.
	 *
	 * @param string $interval Cron recurrence key.
	 * @return void
	 */
	public static function reschedule_cron( string $interval ): void {
		wp_clear_scheduled_hook( 'neximage_process_queue' );
		if ( Settings::get( 'scheduled_bulk_enabled', true ) ) {
			wp_schedule_event( time() + 60, $interval, 'neximage_process_queue' );
		}
	}

	/**
	 * Deactivation hook.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'neximage_process_queue' );
	}

	/**
	 * Initialize hooks and components.
	 *
	 * @return void
	 */
	public function init(): void {
		add_filter( 'cron_schedules', array( $this, 'register_cron_schedules' ) );
		add_action( 'neximage_process_queue', array( $this->worker, 'process_batch' ) );
		add_action( 'delete_attachment', array( $this->cleanup, 'handle_delete_attachment' ) );

		if ( Settings::get( 'auto_optimize', true ) ) {
			add_filter( 'wp_generate_attachment_metadata', array( $this, 'handle_upload_metadata' ), 20, 2 );
		}

		( new DeliveryManager() )->register();
		( new FilenameShortenerService() )->register();

		if ( is_admin() ) {
			( new SettingsPage( $this ) )->register();
			( new MediaLibraryIntegration( $this ) )->register();
			add_filter( 'plugin_action_links_' . NEXIMAGE_BASENAME, array( $this, 'add_plugin_action_links' ) );
		}
	}

	/**
	 * Add Dashboard link before Deactivate on the Plugins page.
	 *
	 * @param array<int, string> $links Existing action links.
	 * @return array<int, string>
	 */
	public function add_plugin_action_links( array $links ): array {
		$dashboard_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=neximage-optimizer' ) ),
			esc_html__( 'Dashboard', 'neximage-optimizer' )
		);
		array_unshift( $links, $dashboard_link );

		$icon_style   = 'display:inline-flex;align-items:center;vertical-align:middle;';
		$social_links = array(
			'ngw_facebook' => '<a href="' . esc_url( 'https://www.facebook.com/nextgenware/' ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr__( 'Facebook', 'neximage-optimizer' ) . '" aria-label="' . esc_attr__( 'Facebook', 'neximage-optimizer' ) . '" style="' . esc_attr( $icon_style ) . '"><svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M22.675 0h-21.35C.597 0 0 .597 0 1.326v21.348C0 23.403.597 24 1.326 24H12.82v-9.294H9.692v-3.622h3.128V8.413c0-3.1 1.893-4.788 4.659-4.788 1.325 0 2.463.099 2.795.143v3.24l-1.918.001c-1.504 0-1.795.715-1.795 1.763v2.313h3.587l-.467 3.622h-3.12V24h6.116c.73 0 1.323-.597 1.323-1.326V1.326C24 .597 23.403 0 22.675 0z"/></svg></a>',
			'ngw_linkedin' => '<a href="' . esc_url( 'https://lk.linkedin.com/company/nextgenware' ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr__( 'LinkedIn', 'neximage-optimizer' ) . '" aria-label="' . esc_attr__( 'LinkedIn', 'neximage-optimizer' ) . '" style="' . esc_attr( $icon_style ) . '"><svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M19 0h-14c-2.761 0-5 2.239-5 5v14c0 2.761 2.239 5 5 5h14c2.762 0 5-2.239 5-5v-14c0-2.761-2.238-5-5-5zm-11 19h-3v-11h3v11zm-1.5-12.268c-.966 0-1.75-.79-1.75-1.764s.784-1.764 1.75-1.764 1.75.79 1.75 1.764-.783 1.764-1.75 1.764zm13.5 12.268h-3v-5.604c0-3.368-4-3.113-4 0v5.604h-3v-11h3v1.765c1.396-2.586 7-2.777 7 2.476v6.759z"/></svg></a>',
			'ngw_website'  => '<a href="' . esc_url( 'https://www.nextgenware.lk/products/wp-plugins' ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr__( 'Website', 'neximage-optimizer' ) . '" aria-label="' . esc_attr__( 'Website', 'neximage-optimizer' ) . '" style="' . esc_attr( $icon_style ) . '"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg></a>',
		);

		return array_merge( $links, $social_links );
	}

	/**
	 * Register custom cron intervals for background queue processing.
	 *
	 * @param array<string, array<string, mixed>> $schedules Existing schedules.
	 * @return array<string, array<string, mixed>>
	 */
	public function register_cron_schedules( array $schedules ): array {
		$schedules['neximage_5min']  = array(
			'interval' => 300,
			'display'  => __( 'Every 5 Minutes', 'neximage-optimizer' ),
		);
		$schedules['neximage_15min'] = array(
			'interval' => 900,
			'display'  => __( 'Every 15 Minutes', 'neximage-optimizer' ),
		);
		$schedules['neximage_30min'] = array(
			'interval' => 1800,
			'display'  => __( 'Every 30 Minutes', 'neximage-optimizer' ),
		);
		return $schedules;
	}

	/**
	 * Auto-optimize newly uploaded images after thumbnails are generated.
	 *
	 * @param array<string, mixed> $metadata      Attachment metadata.
	 * @param int                  $attachment_id Attachment ID.
	 * @return array<string, mixed>
	 */
	public function handle_upload_metadata( array $metadata, int $attachment_id ): array {
		if ( wp_attachment_is_image( $attachment_id ) ) {
			if ( Settings::get( 'woocommerce_only', false ) ) {
				$parent_id   = (int) wp_get_post_parent_id( $attachment_id );
				$parent_type = $parent_id ? get_post_type( $parent_id ) : '';
				if ( ! in_array( $parent_type, array( 'product', 'product_variation' ), true ) ) {
					return $metadata;
				}
			}
			$this->optimizer->optimize_attachment( $attachment_id );
		}
		return $metadata;
	}
}
