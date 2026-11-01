<?php
/**
 * Signed public request form.
 *
 * @package ShahidIrfan\OrderChangeRequest
 */

use ShahidIrfan\OrderChangeRequest\OCRW_Public;
use ShahidIrfan\OrderChangeRequest\OCRW_Requests;

defined( 'ABSPATH' ) || exit;

$ocrw_order  = OCRW_Public::$page_order;
$ocrw_notice      = OCRW_Public::$page_notice;
$ocrw_order_label = '';
if ( $ocrw_order ) {
	$ocrw_order_label = sprintf(
		/* translators: %s: WooCommerce order number. */
		__( 'Order #%s', 'shahid-irfan-order-change-requests' ),
		$ocrw_order->get_order_number()
	);
}
$ocrw_labels          = OCRW_Requests::field_labels();
$ocrw_values          = $ocrw_order ? OCRW_Requests::order_values( $ocrw_order ) : array();
$ocrw_states          = $ocrw_order && $ocrw_values['shipping_country'] ? WC()->countries->get_states( $ocrw_values['shipping_country'] ) : array();
$ocrw_required_fields = $ocrw_order && $ocrw_values['shipping_country'] ? WC()->countries->get_address_fields( $ocrw_values['shipping_country'], 'shipping_' ) : array();
$ocrw_url             = $ocrw_order ? OCRW_Requests::request_url( $ocrw_order ) : home_url( '/' );
$ocrw_countries       = WC()->countries->get_shipping_countries();
if ( $ocrw_order && $ocrw_values['shipping_country'] && ! isset( $ocrw_countries[ $ocrw_values['shipping_country'] ] ) ) {
	$ocrw_countries[ $ocrw_values['shipping_country'] ] = WC()->countries->countries[ $ocrw_values['shipping_country'] ] ?? $ocrw_values['shipping_country'];
}
$ocrw_url_query = wp_parse_url( $ocrw_url, PHP_URL_QUERY );
parse_str( (string) $ocrw_url_query, $ocrw_url_parts );
$ocrw_signature    = isset( $ocrw_url_parts['signature'] ) ? (string) $ocrw_url_parts['signature'] : '';
$ocrw_autocomplete = array(
	'shipping_first_name' => 'given-name',
	'shipping_last_name'  => 'family-name',
	'shipping_company'    => 'organization',
	'shipping_address_1'  => 'address-line1',
	'shipping_address_2'  => 'address-line2',
	'shipping_city'       => 'address-level2',
	'shipping_state'      => 'address-level1',
	'shipping_postcode'   => 'postal-code',
	'shipping_country'    => 'country',
	'billing_phone'       => 'tel',
);

get_header();
?>
<main class="ocrw-request-page" id="primary">
	<div class="ocrw-request-page__inner">
		<?php if ( ! $ocrw_order ) : ?>
			<section class="ocrw-request-panel">
				<h1><?php esc_html_e( 'Delivery detail request unavailable', 'shahid-irfan-order-change-requests' ); ?></h1>
				<p><?php esc_html_e( 'This link is invalid, expired, or the order is no longer eligible for a correction request. Open the latest link from your order email or contact the store.', 'shahid-irfan-order-change-requests' ); ?></p>
			</section>
		<?php elseif ( 'submitted' === $ocrw_notice ) : ?>
			<section class="ocrw-request-panel" role="status">
				<p class="ocrw-request-eyebrow"><?php echo esc_html( $ocrw_order_label ); ?></p>
				<h1><?php esc_html_e( 'Your request is with the store', 'shahid-irfan-order-change-requests' ); ?></h1>
				<p><?php esc_html_e( 'The store will review the proposed delivery detail changes. Your order has not changed yet. If the store approves the request, it must update or reprint the shipping label separately.', 'shahid-irfan-order-change-requests' ); ?></p>
			</section>
		<?php elseif ( OCRW_Requests::has_open_request( $ocrw_order->get_id() ) ) : ?>
			<section class="ocrw-request-panel" role="status">
				<p class="ocrw-request-eyebrow"><?php echo esc_html( $ocrw_order_label ); ?></p>
				<h1><?php esc_html_e( 'A request is already open', 'shahid-irfan-order-change-requests' ); ?></h1>
				<p><?php esc_html_e( 'The store has your delivery correction request. Reply to its email if you need to add information. Do not submit another request for this order.', 'shahid-irfan-order-change-requests' ); ?></p>
			</section>
		<?php else : ?>
			<section class="ocrw-request-panel">
				<p class="ocrw-request-eyebrow"><?php echo esc_html( $ocrw_order_label ); ?></p>
				<h1><?php esc_html_e( 'Request a delivery correction', 'shahid-irfan-order-change-requests' ); ?></h1>
				<p><?php esc_html_e( 'Propose the details you want corrected. The store will review your request before making any change. Products, prices, totals, and payment details cannot be changed here.', 'shahid-irfan-order-change-requests' ); ?></p>

				<?php if ( '' !== $ocrw_notice ) : ?>
					<div class="ocrw-request-notice" role="alert">
						<?php echo esc_html( OCRW_Public::notice_message( $ocrw_notice ) ); ?>
					</div>
				<?php endif; ?>

				<form class="ocrw-request-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<input type="hidden" name="action" value="ocrw_submit_request">
					<input type="hidden" name="order_id" value="<?php echo esc_attr( $ocrw_order->get_id() ); ?>">
					<input type="hidden" name="order_key" value="<?php echo esc_attr( $ocrw_order->get_order_key() ); ?>">
					<input type="hidden" name="expires" value="<?php echo esc_attr( (string) ( $ocrw_order->get_date_created()->getTimestamp() + ( absint( OCRW_Requests::settings()['request_window_days'] ) * DAY_IN_SECONDS ) ) ); ?>">
					<input type="hidden" name="signature" value="<?php echo esc_attr( $ocrw_signature ); ?>">
					<?php wp_nonce_field( 'ocrw_submit_request_' . $ocrw_order->get_id(), 'ocrw_nonce' ); ?>

					<fieldset>
						<legend><?php esc_html_e( 'Proposed delivery details', 'shahid-irfan-order-change-requests' ); ?></legend>
						<div class="ocrw-request-grid">
							<?php foreach ( $ocrw_labels as $ocrw_key => $ocrw_label ) : ?>
								<?php if ( 'shipping_country' === $ocrw_key ) : ?>
									<label class="ocrw-request-field" for="ocrw-shipping-country">
										<span><?php echo esc_html( $ocrw_label ); ?></span>
										<select id="ocrw-shipping-country" name="ocrw_address[<?php echo esc_attr( $ocrw_key ); ?>]" data-ocrw-country required>
										<?php foreach ( $ocrw_countries as $ocrw_country_code => $ocrw_country_name ) : ?>
												<option value="<?php echo esc_attr( $ocrw_country_code ); ?>" <?php selected( $ocrw_values[ $ocrw_key ], $ocrw_country_code ); ?>><?php echo esc_html( $ocrw_country_name ); ?></option>
											<?php endforeach; ?>
										</select>
									</label>
								<?php elseif ( 'shipping_state' === $ocrw_key && is_array( $ocrw_states ) && $ocrw_states ) : ?>
									<label class="ocrw-request-field" for="ocrw-shipping-state">
										<span><?php echo esc_html( $ocrw_label ); ?></span>
										<select id="ocrw-shipping-state" name="ocrw_address[<?php echo esc_attr( $ocrw_key ); ?>]" data-ocrw-state <?php echo ! empty( $ocrw_required_fields[ $ocrw_key ]['required'] ) ? 'required' : ''; ?>>
											<option value=""><?php esc_html_e( 'Select a state or province', 'shahid-irfan-order-change-requests' ); ?></option>
											<?php foreach ( $ocrw_states as $ocrw_state_code => $ocrw_state_name ) : ?>
												<option value="<?php echo esc_attr( $ocrw_state_code ); ?>" <?php selected( $ocrw_values[ $ocrw_key ], $ocrw_state_code ); ?>><?php echo esc_html( $ocrw_state_name ); ?></option>
											<?php endforeach; ?>
										</select>
									</label>
				<?php elseif ( 'shipping_state' === $ocrw_key ) : ?>
					<label class="ocrw-request-field" for="ocrw-shipping-state">
						<span><?php echo esc_html( $ocrw_label ); ?></span>
						<input id="ocrw-shipping-state" type="text" name="ocrw_address[<?php echo esc_attr( $ocrw_key ); ?>]" value="<?php echo esc_attr( $ocrw_values[ $ocrw_key ] ); ?>" autocomplete="address-level1" data-ocrw-state>
					</label>
				<?php else : ?>
									<label class="ocrw-request-field" for="ocrw-<?php echo esc_attr( $ocrw_key ); ?>">
										<span><?php echo esc_html( $ocrw_label ); ?></span>
										<input id="ocrw-<?php echo esc_attr( $ocrw_key ); ?>" type="text" name="ocrw_address[<?php echo esc_attr( $ocrw_key ); ?>]" value="<?php echo esc_attr( $ocrw_values[ $ocrw_key ] ); ?>" <?php echo ! empty( $ocrw_required_fields[ $ocrw_key ]['required'] ) ? 'required' : ''; ?> autocomplete="<?php echo esc_attr( isset( $ocrw_autocomplete[ $ocrw_key ] ) ? $ocrw_autocomplete[ $ocrw_key ] : 'off' ); ?>">
									</label>
								<?php endif; ?>
							<?php endforeach; ?>
						</div>
					</fieldset>

					<label class="ocrw-request-field ocrw-request-field--note" for="ocrw-customer-note">
						<span><?php esc_html_e( 'Message to the store', 'shahid-irfan-order-change-requests' ); ?></span>
						<textarea id="ocrw-customer-note" name="ocrw_customer_note" rows="4" maxlength="2000" aria-describedby="ocrw-note-help"></textarea>
						<small id="ocrw-note-help"><?php esc_html_e( 'Optional. Do not include payment information.', 'shahid-irfan-order-change-requests' ); ?></small>
					</label>

					<p class="ocrw-request-disclosure"><?php esc_html_e( 'Submitting this form does not update your order. The store must review and approve the request. A carrier label or tracking record is not changed by this plugin.', 'shahid-irfan-order-change-requests' ); ?></p>
					<button type="submit" class="ocrw-request-submit"><?php esc_html_e( 'Send correction request', 'shahid-irfan-order-change-requests' ); ?></button>
				</form>
			</section>
		<?php endif; ?>
	</div>
</main>
<?php
get_footer();


