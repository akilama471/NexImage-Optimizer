<?php
/**
 * Persistent queue repository for bulk and background image optimization.
 *
 * @package NexImage\Queue
 */

declare(strict_types=1);

namespace NexImage\Queue;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QueueRepository {

	/**
	 * Get queue table name.
	 *
	 * @return string
	 */
	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'neximage_queue';
	}

	/**
	 * Create custom queue table on plugin activation.
	 *
	 * @return void
	 */
	public static function create_table(): void {
		global $wpdb;
		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			attachment_id bigint(20) unsigned NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			last_error text NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY attachment_id (attachment_id),
			KEY status (status)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Enqueue an attachment idempotently.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return void
	 */
	public function enqueue( int $attachment_id ): void {
		global $wpdb;
		$table = self::table_name();
		$now   = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"INSERT IGNORE INTO {$table} (attachment_id, status, attempts, created_at, updated_at) VALUES (%d, 'pending', 0, %s, %s)",
				$attachment_id,
				$now,
				$now
			)
		);
	}

	/**
	 * Fetch next batch of pending jobs.
	 *
	 * @param int $limit Batch size.
	 * @return array<int, object>
	 */
	public function fetch_pending( int $limit = 5 ): array {
		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM {$table} WHERE status = 'pending' ORDER BY id ASC LIMIT %d",
				$limit
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Mark a job status.
	 *
	 * @param int    $id     Queue row ID.
	 * @param string $status New status.
	 * @param string $error  Optional error message.
	 * @return void
	 */
	public function update_status( int $id, string $status, string $error = '' ): void {
		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'status'     => $status,
				'last_error' => $error,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Increment attempt count and either requeue or mark failed.
	 *
	 * @param int    $id          Queue row ID.
	 * @param int    $attempts    Current attempts.
	 * @param int    $max_retries Max retries.
	 * @param string $error       Error message.
	 * @return void
	 */
	public function record_failure( int $id, int $attempts, int $max_retries, string $error ): void {
		global $wpdb;
		$table      = self::table_name();
		$next_tries = $attempts + 1;
		$status     = $next_tries >= $max_retries ? 'failed' : 'pending';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'status'     => $status,
				'attempts'   => $next_tries,
				'last_error' => $error,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%d', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Retry all failed jobs.
	 *
	 * @return int Number of reset jobs.
	 */
	public function retry_failed(): int {
		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->query(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"UPDATE {$table} SET status = 'pending', attempts = 0, last_error = '' WHERE status = 'failed'"
		);

		return (int) $updated;
	}

	/**
	 * Get queue counts grouped by status.
	 *
	 * @return array<string, int>
	 */
	public function get_counts(): array {
		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS cnt FROM {$table} GROUP BY status" );

		$counts = array(
			'pending'    => 0,
			'processing' => 0,
			'completed'  => 0,
			'failed'     => 0,
		);

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$counts[ (string) $row->status ] = (int) $row->cnt;
			}
		}

		return $counts;
	}

	/**
	 * Get recent queue jobs with attachment title and optimization stats.
	 *
	 * @param int $limit Max rows to return.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_recent_jobs( int $limit = 30 ): array {
		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT q.*, p.post_title FROM {$table} q LEFT JOIN {$wpdb->posts} p ON p.ID = q.attachment_id ORDER BY q.updated_at DESC, q.id DESC LIMIT %d",
				$limit
			)
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$jobs = array();
		foreach ( $rows as $row ) {
			$attachment_id = (int) $row->attachment_id;
			$stats         = get_post_meta( $attachment_id, '_neximage_stats', true );
			$details       = '';

			if ( 'completed' === $row->status && is_array( $stats ) ) {
				$details = sprintf(
					'Saved %s%% (%s) | WebP: %d, AVIF: %d',
					(string) ( $stats['saved_percent'] ?? 0 ),
					strtoupper( (string) ( $stats['engine'] ?? '' ) ),
					(int) ( $stats['webp_variants'] ?? 0 ),
					(int) ( $stats['avif_variants'] ?? 0 )
				);
			} elseif ( 'failed' === $row->status && ! empty( $row->last_error ) ) {
				$details = (string) $row->last_error;
			} elseif ( 'processing' === $row->status ) {
				$details = __( 'Optimizing...', 'neximage-optimizer' );
			} else {
				$details = __( 'Waiting in queue', 'neximage-optimizer' );
			}

			$jobs[] = array(
				'attachment_id' => $attachment_id,
				'title'         => ! empty( $row->post_title ) ? (string) $row->post_title : '#' . $attachment_id,
				'status'        => (string) $row->status,
				'details'       => $details,
				'updated_at'    => (string) $row->updated_at,
			);
		}

		return $jobs;
	}
}
