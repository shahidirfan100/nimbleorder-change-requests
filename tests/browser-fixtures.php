<?php
// Run only with wp eval-file on the disposable CI site.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}
use ShahidIrfan\OrderChangeRequest\OCRW_Requests;
$expected_hpos = getenv( 'WC_STORAGE' ) === 'hpos';
if ( \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() !== $expected_hpos ) {
	throw new RuntimeException( 'Unexpected WooCommerce order storage' );
}
function fixture_paid_order() {
	$order = wc_create_order();
	if ( is_wp_error( $order ) ) {
		throw new RuntimeException( $order->get_error_message() );
	}
	$address = array( 'first_name' => 'Test', 'last_name' => 'Customer', 'address_1' => '15 Example Lane', 'city' => 'Portland', 'state' => 'OR', 'postcode' => '97201', 'country' => 'US' );
	$order->set_address( $address, 'shipping' );
	$order->set_address( $address + array( 'email' => 'fictional@example.test', 'phone' => '5035550109' ), 'billing' );
	$order->set_total( 25 );
	$order->set_date_paid( time() );
	$order->set_status( 'processing' );
	$order->save();
	if ( ! OCRW_Requests::is_eligible( $order ) ) {
		throw new RuntimeException( 'Paid order fixture not eligible' );
	}
	return $order;
}
$orders = array();
for ( $i = 0; $i < 3; $i++ ) {
	$order = fixture_paid_order();
	$orders[] = array( 'id' => $order->get_id(), 'url' => OCRW_Requests::request_url( $order ), 'total' => $order->get_total() );
}
$locked = fixture_paid_order();
$locked->update_meta_data( OCRW_Requests::ORDER_LOCK_META, true );
$locked->save();
$expired = fixture_paid_order();
$expired->set_date_created( time() - 32 * DAY_IN_SECONDS );
$expired->save();
if ( OCRW_Requests::is_eligible( $locked ) || OCRW_Requests::is_eligible( $expired ) ) {
	throw new RuntimeException( 'Locked or expired order eligible' );
}
file_put_contents( getenv( 'FIXTURE_PATH' ), wp_json_encode( array(
	'orders' => $orders,
	'lockedUrl' => OCRW_Requests::request_url( $locked ),
	'expiredUrl' => OCRW_Requests::request_url( $expired ),
	'storage' => $expected_hpos ? 'hpos' : 'legacy',
) ) );
