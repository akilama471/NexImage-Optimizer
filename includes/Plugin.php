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
				'icon'  => 'dashicons-facebook',
				'label' => __( 'NextGenware on Facebook', 'neximage-optimizer' ),
			),
			array(
				'url'   => 'https://lk.linkedin.com/company/nextgenware',
				'icon'  => 'dashicons-linkedin',
				'label' => __( 'NextGenware on LinkedIn', 'neximage-optimizer' ),
			),
			array(
				'url'   => 'https://www.nextgenware.lk/products/wp-plugins',
				'icon'  => 'dashicons-admin-site-alt3',
				'label' => __( 'NextGenware WP Plugins', 'neximage-optimizer' ),
			),
		);

		foreach ( $social_links as $item ) {
			$links[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener noreferrer" title="%s" aria-label="%s"><span class="dashicons %s" style="font-size:16px;width:16px;height:16px;vertical-align:text-bottom;"></span></a>',
				esc_url( $item['url'] ),
				esc_attr( $item['label'] ),
				esc_attr( $item['label'] ),
				esc_attr( $item['icon'] )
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
