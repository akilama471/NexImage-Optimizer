<?php
/**
 * Media Library column and per-image Optimize/Restore/Exclude actions.
 *
 * @package NexImage\Admin
 */

declare(strict_types=1);

namespace NexImage\Admin;

use NexImage\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MediaLibraryIntegration {

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Register Media Library hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'manage_media_columns', array( $this, 'add_column' ) );
		add_action( 'manage_media_custom_column', array( $this, 'render_column' ), 10, 2 );
		add_action( 'admin_post_neximage_single_action', array( $this, 'handle_single_action' ) );
		add_filter( 'attachment_fields_to_edit', array( $this, 'add_attachment_fields' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( $this, 'save_attachment_fields' ), 10, 2 );
	}

	/**
	 * Add NexImage column to Media Library list view.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public function add_column( array $columns ): array {
		$columns['neximage'] = __( 'NexImage', 'neximage-optimizer' );
		return $columns;
	}

	/**
	 * Render NexImage column content.
	 *
	 * @param string $column_name   Column name.
	 * @param int    $attachment_id Attachment ID.
	 * @return void
	 */
	public function render_column( string $column_name, int $attachment_id ): void {
		if ( 'neximage' !== $column_name || ! wp_attachment_is_image( $attachment_id ) ) {
			return;
		}

		$status = (string) get_post_meta( $attachment_id, '_neximage_status', true );
		$stats  = get_post_meta( $attachment_id, '_neximage_stats', true );

		if ( 'optimized' === $status && is_array( $stats ) ) {
			echo esc_html(
				sprintf(
					/* translators: %s: saved percentage */
					__( 'Saved %s%%', 'neximage-optimizer' ),
					(string) ( $stats['saved_percent'] ?? 0 )
				)
			);
			echo '<br>';
			$this->render_action_link( $attachment_id, 'restore', __( 'Restore Original', 'neximage-optimizer' ) );
		} elseif ( 'excluded' === $status ) {
			esc_html_e( 'Excluded', 'neximage-optimizer' );
		} else {
			$this->render_action_link( $attachment_id, 'optimize', __( 'Optimize Now', 'neximage-optimizer' ) );
		}
	}

	/**
	 * Handle single attachment optimize/restore action.
	 *
	 * @return void
	 */
	public function handle_single_action(): void {
		$attachment_id = isset( $_GET['attachment_id'] ) ? absint( $_GET['attachment_id'] ) : 0;
		$action        = isset( $_GET['nex_action'] ) ? sanitize_text_field( wp_unslash( $_GET['nex_action'] ) ) : '';

		if ( ! $attachment_id || ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'neximage-optimizer' ) );
		}
		check_admin_referer( 'neximage_single_' . $attachment_id );

		if ( 'optimize' === $action ) {
			$this->plugin->optimizer->optimize_attachment( $attachment_id );
		} elseif ( 'restore' === $action ) {
			$this->plugin->backups->restore_attachment( $attachment_id );
		}

		wp_safe_redirect( wp_get_referer() ?: admin_url( 'upload.php' ) );
		exit;
	}

	/**
	 * Render nonce-protected action link.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $action        Action name.
	 * @param string $label         Link label.
	 * @return void
	 */
	private function render_action_link( int $attachment_id, string $action, string $label ): void {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action'        => 'neximage_single_action',
					'attachment_id' => $attachment_id,
					'nex_action'    => $action,
				),
				admin_url( 'admin-post.php' )
			),
			'neximage_single_' . $attachment_id
		);
		printf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $label ) );
	}

	/**
	 * Add per-image compression mode and exclusion fields to attachment edit modal.
	 *
	 * @param array<string, mixed> $form_fields Existing fields.
	 * @param \WP_Post             $post        Attachment post.
	 * @return array<string, mixed>
	 */
	public function add_attachment_fields( array $form_fields, \WP_Post $post ): array {
		if ( ! wp_attachment_is_image( $post->ID ) ) {
			return $form_fields;
		}

		$mode     = (string) get_post_meta( $post->ID, '_neximage_compression_mode', true );
		$excluded = (bool) get_post_meta( $post->ID, '_neximage_excluded', true );

		$options_html = sprintf(
			'<select name="attachments[%1$d][neximage_compression_mode]" id="attachments-%1$d-neximage_compression_mode">' .
			'<option value="" %2$s>%3$s</option>' .
			'<option value="smart" %4$s>%5$s</option>' .
			'<option value="lossy" %6$s>%7$s</option>' .
			'<option value="lossless" %8$s>%9$s</option>' .
			'</select>',
			$post->ID,
			selected( $mode, '', false ),
			esc_html__( 'Global Default', 'neximage-optimizer' ),
			selected( $mode, 'smart', false ),
			esc_html__( 'Smart', 'neximage-optimizer' ),
			selected( $mode, 'lossy', false ),
			esc_html__( 'Lossy', 'neximage-optimizer' ),
			selected( $mode, 'lossless', false ),
			esc_html__( 'Lossless', 'neximage-optimizer' )
		);

		$form_fields['neximage_compression_mode'] = array(
			'label' => __( 'NexImage Mode', 'neximage-optimizer' ),
			'input' => 'html',
			'html'  => $options_html,
		);

		$form_fields['neximage_excluded'] = array(
			'label' => __( 'NexImage Exclude', 'neximage-optimizer' ),
			'input' => 'html',
			'html'  => sprintf(
				'<label><input type="checkbox" name="attachments[%1$d][neximage_excluded]" value="1" %2$s> %3$s</label>',
				$post->ID,
				checked( $excluded, true, false ),
				esc_html__( 'Exclude from optimization', 'neximage-optimizer' )
			),
		);

		return $form_fields;
	}

	/**
	 * Save per-image compression mode and exclusion fields.
	 *
	 * @param array<string, mixed> $post       Attachment data.
	 * @param array<string, mixed> $attachment Submitted attachment fields.
	 * @return array<string, mixed>
	 */
	public function save_attachment_fields( array $post, array $attachment ): array {
		$id = (int) ( $post['ID'] ?? 0 );
		if ( ! $id || ! current_user_can( 'upload_files' ) ) {
			return $post;
		}

		$mode = sanitize_text_field( (string) ( $attachment['neximage_compression_mode'] ?? '' ) );
		if ( in_array( $mode, array( 'smart', 'lossy', 'lossless' ), true ) ) {
			update_post_meta( $id, '_neximage_compression_mode', $mode );
		} else {
			delete_post_meta( $id, '_neximage_compression_mode' );
		}

		if ( ! empty( $attachment['neximage_excluded'] ) ) {
			update_post_meta( $id, '_neximage_excluded', 1 );
		} else {
			delete_post_meta( $id, '_neximage_excluded' );
		}

		return $post;
	}
}
