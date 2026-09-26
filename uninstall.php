<?php
/**
 * Optional cleanup when the site owner has enabled it in plugin settings.
 *
 * @package ShahidIrfan\OrderChangeRequest
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$ocrw_settings = get_option( 'ocrw_settings', array() );
if ( empty( $ocrw_settings['delete_data_on_uninstall'] ) ) {
	return;
}

do {
	$ocrw_request_ids = get_posts(
		array(
			'post_type'      => 'ocrw_change_request',
			'post_status'    => 'private',
			'posts_per_page' => 100,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	);

	foreach ( $ocrw_request_ids as $ocrw_request_id ) {
		$ocrw_note_ids = get_post_meta( $ocrw_request_id, '_ocrw_order_note_ids', true );
		foreach ( (array) $ocrw_note_ids as $ocrw_note_id ) {
			wp_delete_comment( absint( $ocrw_note_id ), true );
		}
		wp_delete_post( $ocrw_request_id, true );
	}
	$ocrw_request_count = count( $ocrw_request_ids );
} while ( 100 === $ocrw_request_count );

if ( function_exists( 'wc_get_orders' ) ) {
	$ocrw_page = 1;
	do {
		$ocrw_orders = wc_get_orders(
			array(
				'limit'   => 100,
				'page'    => $ocrw_page,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'return'  => 'objects',
			)
		);
		foreach ( $ocrw_orders as $ocrw_order ) {
			$ocrw_order->delete_meta_data( '_ocrw_change_requests_locked' );
			$ocrw_order->save_meta_data();
		}
		$ocrw_order_count = count( $ocrw_orders );
		++$ocrw_page;
	} while ( 100 === $ocrw_order_count );
}

delete_option( 'ocrw_settings' );
