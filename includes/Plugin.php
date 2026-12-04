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

		$social_links = array(
			array(
				'url'   => 'https://www.facebook.com/nextgenware/',
				'label' => __( 'NextGenware on Facebook', 'neximage-optimizer' ),
				'svg'   => '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" style="vertical-align:middle;"><path d="M22 12c0-5.52-4.48-10-10-10S2 6.48 2 12c0 4.84 3.44 8.87 8 9.8V15H8v-3h2V9.5C10 7.57 11.57 6 13.5 6H16v3h-2c-.55 0-1 .45-1 1v2h3v3h-3v6.95c5.05-.5 9-4.76 9-9.95z"/></svg>',
			),
			array(
				'url'   => 'https://lk.linkedin.com/company/nextgenware',
				'label' => __( 'NextGenware on LinkedIn', 'neximage-optimizer' ),
				'svg'   => '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" style="vertical-align:middle;"><path d="M19 3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h14m-.5 15.5v-5.3a3.26 3.26 0 0 0-3.26-3.26c-.85 0-1.84.52-2.28 1.3v-1.11h-2.79v8.37h2.79v-4.93c0-.77.62-1.4 1.39-1.4a1.4 1.4 0 0 1 1.4 1.4v4.93h2.75M6.88 8.56a1.68 1.68 0 0 0 1.68-1.68c0-.93-.75-1.69-1.68-1.69a1.69 1.69 0 0 0-1.69 1.69c0 .93.76 1.68 1.69 1.68m1.39 9.94v-8.37H5.5v8.37h2.77z"/></svg>',
			),
			array(
				'url'   => 'https://www.nextgenware.lk/products/wp-plugins',
				'label' => __( 'NextGenware WP Plugins', 'neximage-optimizer' ),
				'svg'   => '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" style="vertical-align:middle;"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-1 17.93c-3.95-.49-7-3.85-7-7.93 0-.62.08-1.21.21-1.79L9 15v1c0 1.1.9 2 2 2v1.93zm6.9-2.54c-.26-.81-1-1.39-1.9-1.39h-1v-3c0-.55-.45-1-1-1H8v-2h2c.55 0 1-.45 1-1V7h2c1.1 0 2-.9 2-2v-.41c2.93 1.19 5 4.06 5 7.41 0 2.08-.8 3.97-2.1 5.39z"/></svg>',
			),
		);

		foreach ( $social_links as $item ) {
			$links[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener noreferrer" title="%s" aria-label="%s" style="display:inline-flex;align-items:center;">%s</a>',
				esc_url( $item['url'] ),
				esc_attr( $item['label'] ),
				esc_attr( $item['label'] ),
				$item['svg']
			);
		}

		return $links;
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
