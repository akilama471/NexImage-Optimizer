<?php
/**
 * Background and interactive queue worker.
 *
 * @package NexImage\Queue
 */

declare(strict_types=1);

namespace NexImage\Queue;

use NexImage\Services\OptimizerService;
use NexImage\Services\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QueueWorker {

	private QueueRepository $repository;
	private OptimizerService $optimizer;

	public function __construct( QueueRepository $repository, OptimizerService $optimizer ) {
		$this->repository = $repository;
		$this->optimizer  = $optimizer;
	}

	/**
	 * Process a small batch of pending jobs.
	 *
	 * @param int|null $batch_size Optional override.
	 * @return array{processed: int, succeeded: int, failed: int}
	 */
	public function process_batch( ?int $batch_size = null ): array {
		$limit       = $batch_size ?? max( 1, (int) Settings::get( 'batch_size', 5 ) );
		$max_retries = max( 1, (int) Settings::get( 'max_retries', 3 ) );
		$jobs        = $this->repository->fetch_pending( $limit );

		$processed = 0;
		$succeeded = 0;
		$failed    = 0;

		foreach ( $jobs as $job ) {
			++$processed;
			$this->repository->update_status( (int) $job->id, 'processing' );
			$result = $this->optimizer->optimize_attachment( (int) $job->attachment_id );

			if ( $result['success'] ) {
				$this->repository->update_status( (int) $job->id, 'completed' );
				++$succeeded;
			} else {
				$this->repository->record_failure(
					(int) $job->id,
					(int) $job->attempts,
					$max_retries,
					$result['message']
				);
				++$failed;
			}
		}

		return array(
			'processed' => $processed,
			'succeeded' => $succeeded,
			'failed'    => $failed,
		);
	}

	/**
	 * Scan Media Library and enqueue unoptimized image attachments.
	 *
	 * @param bool $force_woo_only Force WooCommerce product images only.
	 * @return int Number of attachments enqueued.
	 */
	public function enqueue_unoptimized( bool $force_woo_only = false ): int {
		$woo_only = $force_woo_only || (bool) Settings::get( 'woocommerce_only', false );
		$args     = array(
			'post_type'      => 'attachment',
			'post_mime_type' => 'image',
			'post_status'    => 'inherit',
			'posts_per_page' => 500,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'     => '_neximage_status',
					'compare' => 'NOT EXISTS',
				),
			),
		);

		if ( $woo_only ) {
			$woo_ids = $this->get_woo_attachment_ids();
			if ( empty( $woo_ids ) ) {
				return 0;
			}
			// Remove any non-WooCommerce pending items so "Process WooCommerce All" only processes WooCommerce images.
			if ( $force_woo_only ) {
				global $wpdb;
				$table        = QueueRepository::table_name();
				$placeholders = implode( ',', array_fill( 0, count( $woo_ids ), '%d' ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE status = 'pending' AND attachment_id NOT IN ({$placeholders})", ...$woo_ids ) );
			}
			$args['post__in'] = $woo_ids;
		}

		$query = new \WP_Query( $args );

		$count = 0;
		foreach ( $query->posts as $attachment_id ) {
			$this->repository->enqueue( (int) $attachment_id );
			++$count;
		}

		return $count;
	}

	/**
	 * Count unoptimized WooCommerce product, brand, and category images.
	 *
	 * @return int
	 */
	public function count_unoptimized_woo(): int {
		$woo_ids = $this->get_woo_attachment_ids();
		if ( empty( $woo_ids ) ) {
			return 0;
		}

		$query = new \WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'post_status'    => 'inherit',
				'post__in'       => $woo_ids,
				'posts_per_page' => 500,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'     => '_neximage_status',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		return count( $query->posts );
	}

	/**
	 * Collect attachment IDs belonging to WooCommerce Products, Variations, Categories, and Brands.
	 *
	 * @return array<int, int>
	 */
	private function get_woo_attachment_ids(): array {
		global $wpdb;
		$ids = array();

		$product_ids = get_posts(
			array(
				'post_type'      => array( 'product', 'product_variation' ),
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		if ( ! empty( $product_ids ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );

			// 1. Attachments with post_parent in products/variations.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$parent_imgs = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_parent IN ({$placeholders})", ...$product_ids ) );
			foreach ( (array) $parent_imgs as $img_id ) {
				$ids[] = (int) $img_id;
			}

			// 2. Featured (_thumbnail_id) and gallery (_product_image_gallery) images.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$meta_vals = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_thumbnail_id', '_product_image_gallery') AND post_id IN ({$placeholders})", ...$product_ids ) );
			foreach ( (array) $meta_vals as $val ) {
				foreach ( explode( ',', (string) $val ) as $part ) {
					$part = absint( trim( $part ) );
					if ( $part > 0 ) {
						$ids[] = $part;
					}
				}
			}
		}

		// 3. WooCommerce Product Category (product_cat) and Brand (product_brand) thumbnails.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$term_imgs = $wpdb->get_col(
			"SELECT tm.meta_value FROM {$wpdb->termmeta} tm
			 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
			 WHERE tm.meta_key = 'thumbnail_id' AND tt.taxonomy IN ('product_cat', 'product_brand')"
		);
		foreach ( (array) $term_imgs as $img_id ) {
			$img_id = absint( $img_id );
			if ( $img_id > 0 ) {
				$ids[] = $img_id;
			}
		}

		return array_values( array_unique( array_filter( $ids ) ) );
	}
}
