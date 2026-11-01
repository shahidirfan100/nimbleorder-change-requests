<?php
/**
 * WordPress privacy exporter, eraser, and suggested policy text.
 *
 * @package ShahidIrfan\OrderChangeRequest
 */

namespace ShahidIrfan\OrderChangeRequest;

defined( 'ABSPATH' ) || exit;

/**
 * Integrate request data with WordPress privacy tools.
 */
class OCRW_Privacy {
	const PAGE_SIZE = 100;

	/**
	 * Register privacy callbacks.
	 */
	public function __construct() {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
		add_action( 'admin_init', array( $this, 'add_policy_content' ) );
	}

	/**
	 * Register this plugin's personal data exporter.
	 *
	 * @param array $exporters Existing exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters['shahid-irfan-order-change-requests'] = array(
			'exporter_friendly_name' => __( 'Shahid Irfan Order Change Requests for WooCommerce', 'shahid-irfan-order-change-requests' ),
			'callback'               => array( $this, 'export_personal_data' ),
		);
		return $exporters;
	}

	/**
	 * Register this plugin's personal data eraser.
	 *
	 * @param array $erasers Existing erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers['shahid-irfan-order-change-requests'] = array(
			'eraser_friendly_name' => __( 'Shahid Irfan Order Change Requests for WooCommerce', 'shahid-irfan-order-change-requests' ),
			'callback'             => array( $this, 'erase_personal_data' ),
		);
		return $erasers;
	}

	/**
	 * Export customer-linked requests in bounded pages.
	 *
	 * @param string $email_address Customer email.
	 * @param int    $page Page number.
	 * @return array<string, mixed>
	 */
	public function export_personal_data( $email_address, $page = 1 ) {
		$posts = $this->requests_for_email( $email_address, $page );
		$data  = array();
		foreach ( $posts as $request ) {
			$order_id   = absint( get_post_meta( $request->ID, OCRW_Requests::META_ORDER_ID, true ) );
			$order      = wc_get_order( $order_id );
			$old_values = get_post_meta( $request->ID, OCRW_Requests::META_OLD_VALUES, true );
			$new_values = get_post_meta( $request->ID, OCRW_Requests::META_NEW_VALUES, true );
			$labels     = OCRW_Requests::field_labels();
			$fields     = array(
				array(
					'name'  => __( 'Order number', 'shahid-irfan-order-change-requests' ),
					'value' => $order ? $order->get_order_number() : $order_id,
				),
				array(
					'name'  => __( 'Submitted', 'shahid-irfan-order-change-requests' ),
					'value' => $request->post_date_gmt,
				),
				array(
					'name'  => __( 'Request status', 'shahid-irfan-order-change-requests' ),
					'value' => get_post_meta( $request->ID, OCRW_Requests::META_STATE, true ),
				),
				array(
					'name'  => __( 'Customer message', 'shahid-irfan-order-change-requests' ),
					'value' => get_post_meta( $request->ID, OCRW_Requests::META_CUSTOMER_NOTE, true ),
				),
			);
			foreach ( (array) $new_values as $key => $value ) {
				$label    = isset( $labels[ $key ] ) ? $labels[ $key ] : $key;
				$previous = isset( $old_values[ $key ] ) ? $old_values[ $key ] : '';
				$fields[] = array(
					'name'  => sprintf(
						/* translators: %s: Customer detail field label. */
						__( '%s before request', 'shahid-irfan-order-change-requests' ),
						$label
					),
					'value' => $previous,
				);
				$fields[] = array(
					'name'  => sprintf(
						/* translators: %s: Customer detail field label. */
						__( '%s proposed', 'shahid-irfan-order-change-requests' ),
						$label
					),
					'value' => $value,
				);
			}

			$history = get_post_meta( $request->ID, OCRW_Requests::META_HISTORY, true );
			foreach ( (array) $history as $entry ) {
				if ( ! empty( $entry['message'] ) ) {
					$fields[] = array(
						'name'  => sprintf(
							/* translators: %s: The source action for the saved message, such as a customer request or store decision. */
							__( 'Store or customer message (%s)', 'shahid-irfan-order-change-requests' ),
							isset( $entry['action'] ) ? $entry['action'] : __( 'update', 'shahid-irfan-order-change-requests' )
						),
						'value' => $entry['message'],
					);
				}
			}

			$data[] = array(
				'group_id'    => 'order-change-request',
				'group_label' => __( 'Order change requests', 'shahid-irfan-order-change-requests' ),
				'item_id'     => 'ocrw-request-' . absint( $request->ID ),
				'data'        => $fields,
			);
		}

		return array(
			'data' => $data,
			'done' => count( $posts ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Erase requests and the private order notes created by those requests.
	 *
	 * @param string $email_address Customer email.
	 * @param int    $page Page number.
	 * @return array<string, mixed>
	 */
	public function erase_personal_data( $email_address, $page = 1 ) {
		$posts   = $this->requests_for_email( $email_address, $page );
		$removed = false;
		foreach ( $posts as $request ) {
			$note_ids = get_post_meta( $request->ID, OCRW_Requests::META_ORDER_NOTE_IDS, true );
			foreach ( (array) $note_ids as $note_id ) {
				if ( get_comment( absint( $note_id ) ) ) {
					wp_delete_comment( absint( $note_id ), true );
					$removed = true;
				}
			}
			wp_delete_post( $request->ID, true );
			$removed = true;
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $posts ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Fetch one bounded page of requests for a normalized email address.
	 *
	 * @param string $email_address Customer email.
	 * @param int    $page Page number.
	 * @return array<int, \WP_Post>
	 */
	private function requests_for_email( $email_address, $page ) {
		$email = strtolower( sanitize_email( $email_address ) );
		if ( ! $email ) {
			return array();
		}

		$query = new \WP_Query(
			array(
				'post_type'      => OCRW_Requests::POST_TYPE,
				'post_status'    => 'private',
				'posts_per_page' => self::PAGE_SIZE,
				'paged'          => max( 1, absint( $page ) ),
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_query'     => array(
					array(
						'key'   => OCRW_Requests::META_CUSTOMER_EMAIL,
						'value' => strtolower( $email ),
					),
				),
			)
		);

		return $query->posts;
	}

	/**
	 * Add suggested privacy policy content in the WordPress privacy editor.
	 *
	 * @return void
	 */
	public function add_policy_content() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			$content = '<p>' . esc_html__( 'Shahid Irfan Order Change Requests for WooCommerce stores customer-provided delivery address and phone changes, the customer message, the prior values, the merchant decision, and private audit notes against the WooCommerce order. It sends request and decision emails to the customer and new request notifications to the site administrator. The plugin does not send order data to an external service. Rate limiting uses a short-lived, one-way hash of the connection address; the raw address is not saved by the plugin. Site owners can export or erase request records using WordPress privacy tools.', 'shahid-irfan-order-change-requests' ) . '</p>';
			wp_add_privacy_policy_content( __( 'Shahid Irfan Order Change Requests for WooCommerce', 'shahid-irfan-order-change-requests' ), $content );
		}
	}
}
