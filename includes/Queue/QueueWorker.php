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
	 * @return int Number of attachments enqueued.
	 */
	public function enqueue_unoptimized(): int {
		$query = new \WP_Query(
			array(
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
			)
		);

		$count = 0;
		foreach ( $query->posts as $attachment_id ) {
			$this->repository->enqueue( (int) $attachment_id );
			++$count;
		}

		return $count;
	}
}
