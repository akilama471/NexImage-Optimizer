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
			'ngw_website' => '<a href="' . esc_url( 'https://akilama471.github.io' ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr__( 'Website', 'neximage-optimizer' ) . '" aria-label="' . esc_attr__( 'Website', 'neximage-optimizer' ) . '" style="' . esc_attr( $icon_style ) . '"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg></a>',
			'ngw_github'  => '<a href="' . esc_url( 'https://github.com/akilama471' ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr__( 'GitHub', 'neximage-optimizer' ) . '" aria-label="' . esc_attr__( 'GitHub', 'neximage-optimizer' ) . '" style="' . esc_attr( $icon_style ) . '"><svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 .297c-6.63 0-12 5.373-12 12 0 5.303 3.438 9.8 8.205 11.385.6.113.82-.258.82-.577 0-.285-.01-1.04-.015-2.04-3.338.724-4.042-1.61-4.042-1.61C4.422 18.07 3.633 17.7 3.633 17.7c-1.087-.744.084-.729.084-.729 1.205.084 1.838 1.236 1.838 1.236 1.07 1.835 2.809 1.305 3.495.998.108-.776.417-1.305.76-1.605-2.665-.3-5.466-1.332-5.466-5.93 0-1.31.465-2.38 1.235-3.22-.135-.303-.54-1.523.105-3.176 0 0 1.005-.322 3.3 1.23.96-.267 1.98-.399 3-.405 1.02.006 2.04.138 3 .405 2.28-1.552 3.285-1.23 3.285-1.23.645 1.653.24 2.873.12 3.176.765.84 1.23 1.91 1.23 3.22 0 4.61-2.805 5.625-5.475 5.92.42.36.81 1.096.81 2.22 0 1.606-.015 2.896-.015 3.286 0 .315.21.69.825.57C20.565 22.092 24 17.592 24 12.297c0-6.627-5.373-12-12-12"/></svg></a>',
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
