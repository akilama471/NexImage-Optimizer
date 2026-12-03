<?php
/**
 * Storage and compression statistics service.
 *
 * @package NexImage\Services
 */

declare(strict_types=1);

namespace NexImage\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class StatsService {

	public const TOTALS_OPTION = 'neximage_stats_totals';

	/**
	 * Save optimization stats for an attachment.
	 *
	 * @param int                  $attachment_id Attachment ID.
	 * @param array<string, mixed> $stats         Stats payload.
	 * @return void
	 */
	public function save_attachment_stats( int $attachment_id, array $stats ): void {
		update_post_meta( $attachment_id, '_neximage_stats', $stats );
		update_post_meta( $attachment_id, '_neximage_status', 'optimized' );

		$totals = $this->get_totals();
		$totals['images_optimized'] = (int) ( $totals['images_optimized'] ?? 0 ) + 1;
		$totals['original_bytes']   = (int) ( $totals['original_bytes'] ?? 0 ) + (int) ( $stats['original_bytes'] ?? 0 );
		$totals['optimized_bytes']  = (int) ( $totals['optimized_bytes'] ?? 0 ) + (int) ( $stats['optimized_bytes'] ?? 0 );
		$totals['saved_bytes']      = max( 0, $totals['original_bytes'] - $totals['optimized_bytes'] );

		update_option( self::TOTALS_OPTION, $totals, false );
	}

	/**
	 * Get global/site optimization totals.
	 *
	 * @return array<string, int>
	 */
	public function get_totals(): array {
		$totals = get_option( self::TOTALS_OPTION, array() );
		if ( ! is_array( $totals ) ) {
			$totals = array();
		}
		return wp_parse_args(
			$totals,
			array(
				'images_optimized' => 0,
				'original_bytes'   => 0,
				'optimized_bytes'  => 0,
				'saved_bytes'      => 0,
			)
		);
	}
}
