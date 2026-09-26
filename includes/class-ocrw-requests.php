<?php
/**
 * Request storage, eligibility, validation, and order helpers.
 *
 * @package ShahidIrfan\OrderChangeRequest
 */

namespace ShahidIrfan\OrderChangeRequest;

defined( 'ABSPATH' ) || exit;

/**
 * Shared rules and data access for order change requests.
 */
class OCRW_Requests {
	const POST_TYPE             = 'ocrw_change_request';
	const META_ORDER_ID         = '_ocrw_order_id';
	const META_STATE            = '_ocrw_state';
	const META_OLD_VALUES       = '_ocrw_old_values';
	const META_NEW_VALUES       = '_ocrw_new_values';
	const META_CUSTOMER_NOTE    = '_ocrw_customer_note';
	const META_CUSTOMER_EMAIL   = '_ocrw_customer_email';
	const META_CUSTOMER_USER_ID = '_ocrw_customer_user_id';
	const META_HISTORY          = '_ocrw_history';
	const META_ORDER_NOTE_IDS   = '_ocrw_order_note_ids';
	const ORDER_LOCK_META       = '_ocrw_change_requests_locked';

	/**
	 * Default configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings() {
		return array(
			'request_window_days'      => 7,
			'eligible_statuses'        => array( 'processing' ),
			'show_email_link'          => 1,
			'show_account_link'        => 1,
			'delete_data_on_uninstall' => 0,
		);
	}

	/**
	 * Get current configuration with defaults for older installs.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings() {
		return wp_parse_args( get_option( 'ocrw_settings', array() ), self::default_settings() );
	}

	/**
	 * Register an internal, non-public request record type.
	 *
	 * @return void
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Order change requests', 'order-change-request-for-woocommerce' ),
					'singular_name' => __( 'Order change request', 'order-change-request-for-woocommerce' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Return labels for the address fields controlled by this plugin.
	 *
	 * @return array<string, string>
	 */
	public static function field_labels() {
		return array(
			'shipping_first_name' => __( 'First name', 'order-change-request-for-woocommerce' ),
			'shipping_last_name'  => __( 'Last name', 'order-change-request-for-woocommerce' ),
			'shipping_company'    => __( 'Company', 'order-change-request-for-woocommerce' ),
			'shipping_address_1'  => __( 'Address line 1', 'order-change-request-for-woocommerce' ),
			'shipping_address_2'  => __( 'Address line 2', 'order-change-request-for-woocommerce' ),
			'shipping_city'       => __( 'City', 'order-change-request-for-woocommerce' ),
			'shipping_state'      => __( 'State / province', 'order-change-request-for-woocommerce' ),
			'shipping_postcode'   => __( 'Postcode', 'order-change-request-for-woocommerce' ),
			'shipping_country'    => __( 'Country', 'order-change-request-for-woocommerce' ),
			'billing_phone'       => __( 'Phone', 'order-change-request-for-woocommerce' ),
		);
	}

	/**
	 * Read the address and contact values currently saved on an order.
	 *
	 * @param \WC_Order $order Order object.
	 * @return array<string, string>
	 */
	public static function order_values( $order ) {
		return array(
			'shipping_first_name' => (string) $order->get_shipping_first_name(),
			'shipping_last_name'  => (string) $order->get_shipping_last_name(),
			'shipping_company'    => (string) $order->get_shipping_company(),
			'shipping_address_1'  => (string) $order->get_shipping_address_1(),
			'shipping_address_2'  => (string) $order->get_shipping_address_2(),
			'shipping_city'       => (string) $order->get_shipping_city(),
			'shipping_state'      => (string) $order->get_shipping_state(),
			'shipping_postcode'   => (string) $order->get_shipping_postcode(),
			'shipping_country'    => (string) $order->get_shipping_country(),
			'billing_phone'       => (string) $order->get_billing_phone(),
		);
	}

	/**
	 * Check the order against configured and non-overridable safety rules.
	 *
	 * @param mixed $order WooCommerce order or an invalid value.
	 * @return bool
	 */
	public static function is_eligible( $order ) {
		if ( ! is_a( $order, 'WC_Order' ) || ! $order->is_paid() || $order->get_meta( self::ORDER_LOCK_META, true ) ) {
			return false;
		}

		if ( 'shop_order' !== $order->get_type() ) {
			return false;
		}

		if ( function_exists( 'wcs_order_contains_renewal' ) && wcs_order_contains_renewal( $order ) ) {
			return false;
		}

		$status = $order->get_status();
		if ( in_array( $status, array( 'completed', 'cancelled', 'refunded', 'failed' ), true ) ) {
			return false;
		}

		$settings = self::settings();
		$eligible = array_map( 'sanitize_key', (array) $settings['eligible_statuses'] );
		$eligible = (array) apply_filters( 'ocrw_eligible_order_statuses', $eligible, $order );
		if ( ! in_array( $status, $eligible, true ) ) {
			return false;
		}

		$created = $order->get_date_created();
		if ( ! $created ) {
			return false;
		}

		$days     = max( 1, min( 30, absint( $settings['request_window_days'] ) ) );
		$deadline = $created->getTimestamp() + ( $days * DAY_IN_SECONDS );
		$now      = time();

		return $now <= $deadline;
	}

	/**
	 * Create an expiring signed link for a valid order.
	 *
	 * @param \WC_Order $order Order object.
	 * @return string
	 */
	public static function request_url( $order ) {
		$settings  = self::settings();
		$created   = $order->get_date_created();
		$days      = max( 1, min( 30, absint( $settings['request_window_days'] ) ) );
		$expires   = $created ? $created->getTimestamp() + ( $days * DAY_IN_SECONDS ) : 0;
		$order_id  = $order->get_id();
		$order_key = $order->get_order_key();
		$signature = self::signature( $order_id, $order_key, $expires );

		return add_query_arg(
			array(
				'ocrw_request' => '1',
				'order_id'     => $order_id,
				'order_key'    => $order_key,
				'expires'      => $expires,
				'signature'    => $signature,
			),
			home_url( '/' )
		);
	}

	/**
	 * Validate the order key, signed expiry, and current eligibility.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $order_key WooCommerce order key.
	 * @param int    $expires Expiry timestamp.
	 * @param string $signature HMAC signature.
	 * @return \WC_Order|false
	 */
	public static function validate_link( $order_id, $order_key, $expires, $signature ) {
		$order_id = absint( $order_id );
		$expires  = absint( $expires );
		$order    = wc_get_order( $order_id );

		if ( ! $order || ! is_string( $order_key ) || ! is_string( $signature ) ) {
			return false;
		}

		$expected = self::signature( $order_id, $order_key, $expires );
		if ( ! hash_equals( $expected, $signature ) || ! hash_equals( (string) $order->get_order_key(), $order_key ) ) {
			return false;
		}

		if ( $expires < time() || ! self::is_eligible( $order ) ) {
			return false;
		}

		$created = $order->get_date_created();
		$days    = max( 1, min( 30, absint( self::settings()['request_window_days'] ) ) );
		if ( ! $created || $expires > $created->getTimestamp() + ( $days * DAY_IN_SECONDS ) ) {
			return false;
		}

		return $order;
	}

	/**
	 * Create the HMAC that protects a guest order link.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $order_key WooCommerce order key.
	 * @param int    $expires Expiry timestamp.
	 * @return string
	 */
	private static function signature( $order_id, $order_key, $expires ) {
		$payload = absint( $order_id ) . '|' . (string) $order_key . '|' . absint( $expires );
		return hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) );
	}

	/**
	 * Normalize and validate proposed fields using WooCommerce locale data.
	 *
	 * @param \WC_Order $order Order object.
	 * @param array     $input Unslashed request values.
	 * @return array|\WP_Error
	 */
	public static function validate_address( $order, $input ) {
		$old_values = self::order_values( $order );
		$labels     = self::field_labels();
		$values     = array();
		$country    = isset( $input['shipping_country'] ) ? strtoupper( sanitize_text_field( $input['shipping_country'] ) ) : $old_values['shipping_country'];
		$countries  = WC()->countries->get_shipping_countries();

		if ( ! isset( $countries[ $old_values['shipping_country'] ] ) && $old_values['shipping_country'] ) {
			$countries[ $old_values['shipping_country'] ] = WC()->countries->countries[ $old_values['shipping_country'] ] ?? $old_values['shipping_country'];
		}

		if ( ! isset( $countries[ $country ] ) ) {
			return new \WP_Error( 'ocrw_invalid_country', __( 'Choose a country that this store can ship to.', 'order-change-request-for-woocommerce' ) );
		}

		foreach ( $labels as $key => $label ) {
			$raw = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? (string) $input[ $key ] : '';
			$raw = sanitize_text_field( $raw );
			if ( 'billing_phone' === $key && function_exists( 'wc_sanitize_phone_number' ) ) {
				$raw = wc_sanitize_phone_number( $raw );
			}
			if ( strlen( $raw ) > 500 ) {
				return new \WP_Error(
					'ocrw_field_too_long',
					sprintf(
						/* translators: %s: Customer delivery field label, such as address or phone. */
						__( '%s is too long.', 'order-change-request-for-woocommerce' ),
						$label
					)
				);
			}
			$values[ $key ] = $raw;
		}
		$values['shipping_country'] = $country;

		$states = WC()->countries->get_states( $country );
		if ( is_array( $states ) && $states && '' !== $values['shipping_state'] && ! isset( $states[ $values['shipping_state'] ] ) ) {
			return new \WP_Error( 'ocrw_invalid_state', __( 'Choose a valid state or province for the selected country.', 'order-change-request-for-woocommerce' ) );
		}

		if ( ! empty( $values['shipping_postcode'] ) ) {
			$postcode = wc_format_postcode( $values['shipping_postcode'], $country );
			if ( ! \WC_Validation::is_postcode( $postcode, $country ) ) {
				return new \WP_Error( 'ocrw_invalid_postcode', __( 'Enter a valid postcode for the selected country.', 'order-change-request-for-woocommerce' ) );
			}
			$values['shipping_postcode'] = $postcode;
		}

		$locale_fields = WC()->countries->get_address_fields( $country, 'shipping_' );
		foreach ( $locale_fields as $field_key => $field ) {
			if ( ! empty( $field['required'] ) && isset( $values[ $field_key ] ) && '' === trim( $values[ $field_key ] ) ) {
				$field_label = isset( $labels[ $field_key ] ) ? $labels[ $field_key ] : __( 'Shipping address', 'order-change-request-for-woocommerce' );
				return new \WP_Error(
					'ocrw_required_field',
					sprintf(
						/* translators: %s: Required customer delivery field label. */
						__( '%s is required.', 'order-change-request-for-woocommerce' ),
						$field_label
					)
				);
			}
		}

		return $values;
	}

	/**
	 * Store a request and its immutable before/after snapshot.
	 *
	 * @param \WC_Order $order Order object.
	 * @param array     $new_values Validated submitted values.
	 * @param string    $customer_note Customer's message.
	 * @return int|\WP_Error
	 */
	public static function create_request( $order, $new_values, $customer_note ) {
		if ( self::has_open_request( $order->get_id() ) ) {
			return new \WP_Error( 'ocrw_request_already_open', __( 'There is already an open request for this order.', 'order-change-request-for-woocommerce' ) );
		}

		$old_values = self::order_values( $order );
		$changes    = array();
		foreach ( self::field_labels() as $key => $label ) {
			if ( (string) $old_values[ $key ] !== (string) $new_values[ $key ] ) {
				$changes[ $key ] = (string) $new_values[ $key ];
			}
		}

		if ( ! $changes ) {
			return new \WP_Error( 'ocrw_no_changes', __( 'Change at least one delivery detail before submitting.', 'order-change-request-for-woocommerce' ) );
		}

		$request_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'private',
				'post_title'  => sprintf(
					/* translators: %s: WooCommerce order number. */
					__( 'Order #%s change request', 'order-change-request-for-woocommerce' ),
					$order->get_order_number()
				),
				'post_author' => get_current_user_id(),
				'meta_input'  => array(
					self::META_ORDER_ID         => $order->get_id(),
					self::META_STATE            => 'pending',
					self::META_OLD_VALUES       => $old_values,
					self::META_NEW_VALUES       => $changes,
					self::META_CUSTOMER_NOTE    => sanitize_textarea_field( $customer_note ),
					self::META_CUSTOMER_EMAIL   => strtolower( sanitize_email( $order->get_billing_email() ) ),
					self::META_CUSTOMER_USER_ID => absint( $order->get_customer_id() ),
					self::META_HISTORY          => array(
						array(
							'action'  => 'submitted',
							'time'    => current_time( 'mysql', true ),
							'user_id' => get_current_user_id(),
							'message' => '',
						),
					),
					self::META_ORDER_NOTE_IDS   => array(),
				),
			),
			true
		);

		if ( is_wp_error( $request_id ) ) {
			return $request_id;
		}

		$note_lines = array();
		foreach ( $changes as $key => $value ) {
			$label        = isset( self::field_labels()[ $key ] ) ? self::field_labels()[ $key ] : $key;
			$old_display  = '' !== $old_values[ $key ] ? $old_values[ $key ] : __( 'Empty', 'order-change-request-for-woocommerce' );
			$new_display  = '' !== $value ? $value : __( 'Empty', 'order-change-request-for-woocommerce' );
			$note_lines[] = sprintf( '%1$s: %2$s → %3$s', $label, $old_display, $new_display );
		}
		self::add_private_order_note(
			$request_id,
			$order,
			sprintf(
				/* translators: 1: Request ID. 2: Summary of the customer's proposed changes. */
				__( 'Delivery correction request #%1$d submitted. Proposed changes: %2$s', 'order-change-request-for-woocommerce' ),
				$request_id,
				implode( '; ', $note_lines )
			)
		);

		return (int) $request_id;
	}

	/**
	 * Check whether an order already has a request awaiting a response.
	 *
	 * @param int $order_id Order ID.
	 * @return bool
	 */
	public static function has_open_request( $order_id ) {
		$query = new \WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'private',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'   => self::META_ORDER_ID,
						'value' => absint( $order_id ),
					),
					array(
						'key'     => self::META_STATE,
						'value'   => array( 'pending', 'needs_clarification' ),
						'compare' => 'IN',
					),
				),
			)
		);

		return ! empty( $query->posts );
	}

	/**
	 * Add a timestamped action to the request audit history.
	 *
	 * @param int    $request_id Request post ID.
	 * @param string $action Action label.
	 * @param string $message Optional merchant message.
	 * @return void
	 */
	public static function add_history( $request_id, $action, $message = '' ) {
		$history   = get_post_meta( $request_id, self::META_HISTORY, true );
		$history   = is_array( $history ) ? $history : array();
		$history[] = array(
			'action'  => sanitize_key( $action ),
			'time'    => current_time( 'mysql', true ),
			'user_id' => get_current_user_id(),
			'message' => sanitize_textarea_field( $message ),
		);
		update_post_meta( $request_id, self::META_HISTORY, $history );
	}

	/**
	 * Add a private WooCommerce order note and remember its ID for privacy erasure.
	 *
	 * @param int       $request_id Request post ID.
	 * @param \WC_Order $order Order object.
	 * @param string    $note Plain text note.
	 * @return void
	 */
	public static function add_private_order_note( $request_id, $order, $note ) {
		$note_id = $order->add_order_note( sanitize_textarea_field( $note ), false, false );
		if ( $note_id ) {
			$note_ids   = get_post_meta( $request_id, self::META_ORDER_NOTE_IDS, true );
			$note_ids   = is_array( $note_ids ) ? $note_ids : array();
			$note_ids[] = absint( $note_id );
			update_post_meta( $request_id, self::META_ORDER_NOTE_IDS, array_values( array_unique( $note_ids ) ) );
		}
	}

	/**
	 * Find non-empty order metadata that may indicate a label or shipment record.
	 *
	 * @param \WC_Order $order Order object.
	 * @return array<int, string>
	 */
	public static function tracking_evidence_keys( $order ) {
		$patterns = (array) apply_filters(
			'ocrw_tracking_meta_key_patterns',
			array( 'tracking', 'label', 'shipment', 'waybill', 'carrier', 'dispatch', 'fulfil' ),
			$order
		);
		$matches  = array();

		foreach ( $order->get_meta_data() as $meta ) {
			$data  = $meta->get_data();
			$key   = isset( $data['key'] ) ? (string) $data['key'] : '';
			$value = isset( $data['value'] ) ? $data['value'] : null;
			if ( '' === $key || empty( $value ) ) {
				continue;
			}
			foreach ( $patterns as $pattern ) {
				if ( is_string( $pattern ) && '' !== $pattern && false !== stripos( $key, $pattern ) ) {
					$matches[] = $key;
					break;
				}
			}
		}

		return array_values( array_unique( $matches ) );
	}

	/**
	 * Apply allowed changes using the WooCommerce order CRUD API.
	 *
	 * @param \WC_Order $order Order object.
	 * @param array     $old_values Original values from the request.
	 * @param array     $new_values Proposed values.
	 * @return bool False if the order changed since the customer submitted.
	 */
	public static function apply_changes( $order, $old_values, $new_values ) {
		$current = self::order_values( $order );
		foreach ( $new_values as $key => $value ) {
			if ( ! array_key_exists( $key, $old_values ) || ! array_key_exists( $key, $current ) || (string) $current[ $key ] !== (string) $old_values[ $key ] ) {
				return false;
			}
		}

		$setters = array(
			'shipping_first_name' => 'set_shipping_first_name',
			'shipping_last_name'  => 'set_shipping_last_name',
			'shipping_company'    => 'set_shipping_company',
			'shipping_address_1'  => 'set_shipping_address_1',
			'shipping_address_2'  => 'set_shipping_address_2',
			'shipping_city'       => 'set_shipping_city',
			'shipping_state'      => 'set_shipping_state',
			'shipping_postcode'   => 'set_shipping_postcode',
			'shipping_country'    => 'set_shipping_country',
			'billing_phone'       => 'set_billing_phone',
		);
		foreach ( $new_values as $key => $value ) {
			if ( isset( $setters[ $key ] ) ) {
				$order->{$setters[ $key ]}( sanitize_text_field( $value ) );
			}
		}
		$order->save();

		return true;
	}
}
