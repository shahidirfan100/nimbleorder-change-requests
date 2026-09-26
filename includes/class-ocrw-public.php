<?php
/**
 * Signed customer request pages, request submission, and email notifications.
 *
 * @package ShahidIrfan\OrderChangeRequest
 */

namespace ShahidIrfan\OrderChangeRequest;

defined( 'ABSPATH' ) || exit;

/**
 * Frontend request workflow.
 */
class OCRW_Public {
	/**
	 * Valid order for the current signed request page.
	 *
	 * @var \WC_Order|false
	 */
	public static $page_order = false;

	/**
	 * Whitelisted notice code from the query string.
	 *
	 * @var string
	 */
	public static $page_notice = '';

	/**
	 * Human-readable, allowlisted status text for the request page.
	 *
	 * @param string $notice Notice code.
	 * @return string
	 */
	public static function notice_message( $notice ) {
		$messages = array(
			'ocrw_rate_limited'         => __( 'Too many attempts were made from this connection. Wait an hour before trying again.', 'order-change-request-for-woocommerce' ),
			'ocrw_invalid_country'      => __( 'Choose a country that this store can ship to.', 'order-change-request-for-woocommerce' ),
			'ocrw_invalid_state'        => __( 'Choose a valid state or province for the selected country.', 'order-change-request-for-woocommerce' ),
			'ocrw_invalid_postcode'     => __( 'Enter a valid postcode for the selected country.', 'order-change-request-for-woocommerce' ),
			'ocrw_required_field'       => __( 'Complete the required delivery address fields.', 'order-change-request-for-woocommerce' ),
			'ocrw_no_changes'           => __( 'Change at least one delivery detail before submitting.', 'order-change-request-for-woocommerce' ),
			'ocrw_request_already_open' => __( 'There is already an open request for this order. Contact the store if you need to add information.', 'order-change-request-for-woocommerce' ),
			'ocrw_invalid_input'        => __( 'Check the delivery details and try again.', 'order-change-request-for-woocommerce' ),
		);
		return isset( $messages[ $notice ] ) ? $messages[ $notice ] : __( 'Your request could not be submitted. Contact the store for help.', 'order-change-request-for-woocommerce' );
	}

	/**
	 * Register frontend and email hooks.
	 */
	public function __construct() {
		add_filter( 'query_vars', array( $this, 'register_query_var' ) );
		add_filter( 'template_include', array( $this, 'use_request_template' ) );
		add_action( 'template_redirect', array( $this, 'send_private_page_headers' ), 0 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_ocrw_submit_request', array( $this, 'handle_submission' ) );
		add_action( 'admin_post_nopriv_ocrw_submit_request', array( $this, 'handle_submission' ) );
		add_action( 'woocommerce_email_after_order_table', array( $this, 'email_request_link' ), 20, 4 );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( $this, 'account_order_action' ), 20, 2 );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'order_details_link' ) );
	}

	/**
	 * Make the signed request route available to WordPress.
	 *
	 * @param array $vars Registered query variables.
	 * @return array
	 */
	public function register_query_var( $vars ) {
		$vars[] = 'ocrw_request';
		return $vars;
	}

	/**
	 * Load the focused request template for signed requests.
	 *
	 * @param string $template Theme template path.
	 * @return string
	 */
	public function use_request_template( $template ) {
		if ( '1' !== (string) get_query_var( 'ocrw_request' ) ) {
			return $template;
		}

		self::$page_order = self::order_from_request();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This allowlisted notice only changes display text.
		self::$page_notice = isset( $_GET['ocrw_notice'] ) ? sanitize_key( wp_unslash( $_GET['ocrw_notice'] ) ) : '';

		return OCRW_DIR . 'templates/request-form.php';
	}

	/**
	 * Prevent caching of pages containing order details.
	 *
	 * @return void
	 */
	public function send_private_page_headers() {
		if ( '1' !== (string) get_query_var( 'ocrw_request' ) ) {
			return;
		}

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
	}

	/**
	 * Load only the styles and script required by the signed request page.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( '1' !== (string) get_query_var( 'ocrw_request' ) ) {
			return;
		}

		wp_enqueue_style( 'ocrw-request-form', OCRW_URL . 'assets/css/request-form.css', array(), OCRW_VERSION );
		wp_enqueue_script( 'ocrw-request-form', OCRW_URL . 'assets/js/request-form.js', array(), OCRW_VERSION, true );
		wp_localize_script(
			'ocrw-request-form',
			'OCRWRequestForm',
			array(
				'states' => WC()->countries->get_states(),
			)
		);
	}

	/**
	 * Validate the signed form and save the request.
	 *
	 * @return void
	 */
	public function handle_submission() {
		$order_id  = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		$order_key = isset( $_POST['order_key'] ) ? sanitize_text_field( wp_unslash( $_POST['order_key'] ) ) : '';
		$expires   = isset( $_POST['expires'] ) ? absint( wp_unslash( $_POST['expires'] ) ) : 0;
		$signature = isset( $_POST['signature'] ) ? sanitize_text_field( wp_unslash( $_POST['signature'] ) ) : '';
		$order     = OCRW_Requests::validate_link( $order_id, $order_key, $expires, $signature );
		$nonce     = isset( $_POST['ocrw_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ocrw_nonce'] ) ) : '';

		if ( ! $order || ! wp_verify_nonce( $nonce, 'ocrw_submit_request_' . $order_id ) ) {
			wp_die( esc_html__( 'This request link is invalid or has expired. Open the latest link from your order email or account.', 'order-change-request-for-woocommerce' ), '', array( 'response' => 403 ) );
		}

		$rate_key = $this->rate_limit_key( $order_id );
		$attempts = absint( get_transient( $rate_key ) );
		if ( $attempts >= 5 ) {
			$this->redirect_to_form( OCRW_Requests::request_url( $order ), 'ocrw_rate_limited' );
		}
		set_transient( $rate_key, $attempts + 1, HOUR_IN_SECONDS );

		$address = isset( $_POST['ocrw_address'] ) && is_array( $_POST['ocrw_address'] ) ? wp_unslash( $_POST['ocrw_address'] ) : array();
		$values  = OCRW_Requests::validate_address( $order, $address );
		if ( is_wp_error( $values ) ) {
			$notice = in_array( $values->get_error_code(), array( 'ocrw_invalid_country', 'ocrw_invalid_state', 'ocrw_invalid_postcode', 'ocrw_required_field', 'ocrw_no_changes', 'ocrw_request_already_open' ), true )
				? $values->get_error_code()
				: 'ocrw_invalid_input';
			$this->redirect_to_form( OCRW_Requests::request_url( $order ), $notice );
		}

		$customer_note = isset( $_POST['ocrw_customer_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ocrw_customer_note'] ) ) : '';
		if ( strlen( $customer_note ) > 2000 ) {
			$this->redirect_to_form( OCRW_Requests::request_url( $order ), 'ocrw_invalid_input' );
		}

		$request_id = OCRW_Requests::create_request( $order, $values, $customer_note );
		if ( is_wp_error( $request_id ) ) {
			$this->redirect_to_form( OCRW_Requests::request_url( $order ), $request_id->get_error_code() );
		}

		$this->send_submission_notifications( $request_id, $order );
		$this->redirect_to_form( OCRW_Requests::request_url( $order ), 'submitted' );
	}

	/**
	 * Return a short-lived, non-reversible rate-limit key.
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	private function rate_limit_key( $order_id ) {
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$token = hash_hmac( 'sha256', absint( $order_id ) . '|' . $ip, wp_salt( 'auth' ) );
		return 'ocrw_rate_' . substr( $token, 0, 32 );
	}

	/**
	 * Resolve and verify request credentials from the current URL.
	 *
	 * @return \WC_Order|false
	 */
	private static function order_from_request() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The HMAC and WooCommerce order key authenticate this read-only guest link.
		$order_id  = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		$order_key = isset( $_GET['order_key'] ) ? sanitize_text_field( wp_unslash( $_GET['order_key'] ) ) : '';
		$expires   = isset( $_GET['expires'] ) ? absint( wp_unslash( $_GET['expires'] ) ) : 0;
		$signature = isset( $_GET['signature'] ) ? sanitize_text_field( wp_unslash( $_GET['signature'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return OCRW_Requests::validate_link( $order_id, $order_key, $expires, $signature );
	}

	/**
	 * Redirect after submission without repeating the POST.
	 *
	 * @param string $url Signed order URL.
	 * @param string $notice Public message code.
	 * @return void
	 */
	private function redirect_to_form( $url, $notice ) {
		wp_safe_redirect( add_query_arg( 'ocrw_notice', sanitize_key( $notice ), $url ), 303 );
		exit;
	}

	// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WooCommerce supplies the email object as the fourth hook argument.
	/**
	 * Show a correction link in customer-facing WooCommerce emails.
	 *
	 * @param \WC_Order $order Order object.
	 * @param bool      $sent_to_admin Whether the email is addressed to the store.
	 * @param bool      $plain_text Whether the email is plain text.
	 * @param mixed     $email Email object.
	 * @return void
	 */
	public function email_request_link( $order, $sent_to_admin, $plain_text, $email = null ) {
		$settings = OCRW_Requests::settings();
		if ( $sent_to_admin || empty( $settings['show_email_link'] ) || ! OCRW_Requests::is_eligible( $order ) || OCRW_Requests::has_open_request( $order->get_id() ) ) {
			return;
		}

		$url = OCRW_Requests::request_url( $order );
		if ( $plain_text ) {
			echo "\n" . esc_html__( 'Need to correct your delivery details?', 'order-change-request-for-woocommerce' ) . "\n" . esc_url( $url ) . "\n";
			return;
		}

		printf(
			'<p class="ocrw-email-link"><a href="%1$s">%2$s</a> %3$s</p>',
			esc_url( $url ),
			esc_html__( 'Need to correct your delivery details?', 'order-change-request-for-woocommerce' ),
			esc_html__( 'Send a request for the store to review.', 'order-change-request-for-woocommerce' )
		);
	}
	// phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed

	/**
	 * Add the request link beside eligible orders in My Account.
	 *
	 * @param array     $actions Existing order actions.
	 * @param \WC_Order $order Order object.
	 * @return array
	 */
	public function account_order_action( $actions, $order ) {
		$settings = OCRW_Requests::settings();
		if ( ! empty( $settings['show_account_link'] ) && OCRW_Requests::is_eligible( $order ) && ! OCRW_Requests::has_open_request( $order->get_id() ) ) {
			$actions['ocrw_request'] = array(
				'url'  => OCRW_Requests::request_url( $order ),
				'name' => __( 'Request delivery correction', 'order-change-request-for-woocommerce' ),
			);
		}
		return $actions;
	}

	/**
	 * Add the request link to an order detail page owned by the current customer.
	 *
	 * @param \WC_Order $order Order object.
	 * @return void
	 */
	public function order_details_link( $order ) {
		$settings = OCRW_Requests::settings();
		if ( empty( $settings['show_account_link'] ) || ! is_user_logged_in() || absint( $order->get_customer_id() ) !== get_current_user_id() || ! OCRW_Requests::is_eligible( $order ) || OCRW_Requests::has_open_request( $order->get_id() ) ) {
			return;
		}

		printf(
			'<p class="ocrw-order-link"><a class="button" href="%1$s">%2$s</a></p>',
			esc_url( OCRW_Requests::request_url( $order ) ),
			esc_html__( 'Request a delivery correction', 'order-change-request-for-woocommerce' )
		);
	}

	/**
	 * Notify the store and customer that a request was received.
	 *
	 * @param int       $request_id Request post ID.
	 * @param \WC_Order $order Order object.
	 * @return void
	 */
	private function send_submission_notifications( $request_id, $order ) {
		$queue_url = admin_url( 'admin.php?page=ocrw-requests&request_id=' . absint( $request_id ) );
		$subject   = sprintf(
			/* translators: %s: WooCommerce order number. */
			__( 'Address change request for order #%s', 'order-change-request-for-woocommerce' ),
			$order->get_order_number()
		);
		$store_body = sprintf(
			'<p>%1$s</p><p><a href="%2$s">%3$s</a></p>',
			esc_html__( 'A customer has submitted a delivery detail correction request.', 'order-change-request-for-woocommerce' ),
			esc_url( $queue_url ),
			esc_html__( 'Review the request in WooCommerce', 'order-change-request-for-woocommerce' )
		);
		$this->send_mail( get_option( 'admin_email' ), $subject, __( 'New order change request', 'order-change-request-for-woocommerce' ), $store_body );

		$customer_body = sprintf(
			'<p>%1$s</p><p>%2$s</p>',
			esc_html__( 'Your request has been sent to the store for review.', 'order-change-request-for-woocommerce' ),
			esc_html__( 'Your order details will not change unless the store approves it. If approved, update or reprint your shipping label separately.', 'order-change-request-for-woocommerce' )
		);
		$this->send_mail( $order->get_billing_email(), __( 'We received your delivery correction request', 'order-change-request-for-woocommerce' ), __( 'Request received', 'order-change-request-for-woocommerce' ), $customer_body );
	}

	/**
	 * Send an approval, rejection, or clarification email to the customer.
	 *
	 * @param \WC_Order $order Order object.
	 * @param string    $action Decision action.
	 * @param string    $message Optional store message.
	 * @return void
	 */
	public static function send_decision_email( $order, $action, $message = '' ) {
		$subjects = array(
			'approved'            => __( 'Your delivery correction was approved', 'order-change-request-for-woocommerce' ),
			'rejected'            => __( 'Update on your delivery correction request', 'order-change-request-for-woocommerce' ),
			'needs_clarification' => __( 'The store needs more information about your request', 'order-change-request-for-woocommerce' ),
			'stale'               => __( 'The store needs to review your delivery correction request', 'order-change-request-for-woocommerce' ),
		);
		$headings = array(
			'approved'            => __( 'Your request was approved', 'order-change-request-for-woocommerce' ),
			'rejected'            => __( 'Your request was not approved', 'order-change-request-for-woocommerce' ),
			'needs_clarification' => __( 'The store needs more information', 'order-change-request-for-woocommerce' ),
			'stale'               => __( 'Your order details changed before review', 'order-change-request-for-woocommerce' ),
		);
		$bodies   = array(
			'approved'            => __( 'The store updated the delivery details on your order. Any shipping label or carrier record still needs to be updated separately by the store.', 'order-change-request-for-woocommerce' ),
			'rejected'            => __( 'The store did not approve the requested change. Contact the store if you need help.', 'order-change-request-for-woocommerce' ),
			'needs_clarification' => __( 'Please reply to the store using the contact details on its website. Your order has not been changed.', 'order-change-request-for-woocommerce' ),
			'stale'               => __( 'The order address changed after you sent the request. The store will review the details before making any update.', 'order-change-request-for-woocommerce' ),
		);
		$body     = '<p>' . esc_html( isset( $bodies[ $action ] ) ? $bodies[ $action ] : $bodies['rejected'] ) . '</p>';
		if ( '' !== trim( $message ) ) {
			$body .= '<p><strong>' . esc_html__( 'Message from the store:', 'order-change-request-for-woocommerce' ) . '</strong><br>' . nl2br( esc_html( $message ) ) . '</p>';
		}

		$instance = new self();
		$instance->send_mail(
			$order->get_billing_email(),
			isset( $subjects[ $action ] ) ? $subjects[ $action ] : $subjects['rejected'],
			isset( $headings[ $action ] ) ? $headings[ $action ] : $headings['rejected'],
			$body
		);
	}

	/**
	 * Wrap a WooCommerce-styled HTML email and send it.
	 *
	 * @param string $to Recipient.
	 * @param string $subject Subject.
	 * @param string $heading Email heading.
	 * @param string $body Safe HTML body.
	 * @return void
	 */
	private function send_mail( $to, $subject, $heading, $body ) {
		$to = sanitize_email( $to );
		if ( ! $to || ! function_exists( 'wc_mail' ) ) {
			return;
		}

		$message = WC()->mailer()->wrap_message( esc_html( $heading ), $body );
		wc_mail( $to, $subject, $message );
	}
}
