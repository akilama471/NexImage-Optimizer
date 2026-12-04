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
			$product_ids = get_posts(
				array(
					'post_type'      => array( 'product', 'product_variation' ),
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			);
			if ( empty( $product_ids ) ) {
				return 0;
			}
			$args['post_parent__in'] = $product_ids;
		}

		$query = new \WP_Query( $args );

		$count = 0;
		foreach ( $query->posts as $attachment_id ) {
			$this->repository->enqueue( (int) $attachment_id );
			++$count;
		}

		return $count;
	}
}
