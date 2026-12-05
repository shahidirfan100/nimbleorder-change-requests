<?php
/**
 * Merchant settings, approval queue, decisions, and per-order lock control.
 *
 * @package ShahidIrfan\OrderChangeRequest
 */

namespace ShahidIrfan\OrderChangeRequest;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce admin interface.
 */
class OCRW_Admin {
	/**
	 * Admin page hook suffixes for conditional styles.
	 *
	 * @var array<int, string>
	 */
	private $page_hooks = array();

	/**
	 * Register admin screens and actions.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu_pages' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'option_page_capability_ocrw_settings_group', array( $this, 'settings_capability' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_ocrw_decide_request', array( $this, 'handle_decision' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( OCRW_FILE ), array( $this, 'plugin_action_links' ) );
		add_action( 'woocommerce_admin_order_data_after_order_details', array( $this, 'render_order_lock_control' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( $this, 'save_order_lock_control' ), 10, 2 );
	}

	/**
	 * Let WooCommerce managers save settings from the plugin's protected page.
	 *
	 * @param string $capability Required capability.
	 * @return string
	 */
	public function settings_capability( $capability ) {
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce defines this capability for store managers.
		return 'manage_options' === $capability ? 'manage_woocommerce' : $capability;
	}

	/**
	 * Add settings and review queue under WooCommerce.
	 *
	 * @return void
	 */
	public function add_menu_pages() {
		$this->page_hooks[] = add_submenu_page(
			'woocommerce',
			__( 'NimbleOrder Change Requests', 'nimbleorder-change-requests' ),
			__( 'Order Change Requests', 'nimbleorder-change-requests' ),
			'manage_woocommerce', // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce defines this capability for store managers.
			'ocrw-requests',
			array( $this, 'render_queue_page' )
		);
		$this->page_hooks[] = add_submenu_page(
			'woocommerce',
			__( 'NimbleOrder Request Settings', 'nimbleorder-change-requests' ),
			__( 'Order Change Request Settings', 'nimbleorder-change-requests' ),
			'manage_woocommerce', // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce defines this capability for store managers.
			'ocrw-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Add a direct settings link to the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function plugin_action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=ocrw-settings' ) ), esc_html__( 'Settings', 'nimbleorder-change-requests' ) )
		);
		return $links;
	}

	/**
	 * Register one grouped option with a strict sanitizer.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'ocrw_settings_group',
			'ocrw_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => OCRW_Requests::default_settings(),
			)
		);
	}

	/**
	 * Validate settings submitted through the Settings API.
	 *
	 * @param mixed $input Proposed settings.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( $input ) {
		$defaults = OCRW_Requests::default_settings();
		$input    = is_array( $input ) ? $input : array();
		$statuses = array();
		foreach ( wc_get_order_statuses() as $key => $label ) {
			$status = preg_replace( '/^wc-/', '', sanitize_key( $key ) );
			if ( in_array( $status, array( 'completed', 'cancelled', 'refunded', 'failed' ), true ) ) {
				continue;
			}
			$statuses[ $status ] = $status;
		}

		$selected = isset( $input['eligible_statuses'] ) && is_array( $input['eligible_statuses'] ) ? array_map( 'sanitize_key', $input['eligible_statuses'] ) : $defaults['eligible_statuses'];
		$selected = array_values( array_intersect( array_unique( $selected ), array_keys( $statuses ) ) );

		return array(
			'request_window_days'      => max( 1, min( 30, absint( isset( $input['request_window_days'] ) ? $input['request_window_days'] : $defaults['request_window_days'] ) ) ),
			'eligible_statuses'        => $selected,
			'show_email_link'          => empty( $input['show_email_link'] ) ? 0 : 1,
			'show_account_link'        => empty( $input['show_account_link'] ) ? 0 : 1,
			'delete_data_on_uninstall' => empty( $input['delete_data_on_uninstall'] ) ? 0 : 1,
		);
	}

	/**
	 * Enqueue styles only on the plugin's own admin screens.
	 *
	 * @param string $hook Current admin hook suffix.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( in_array( $hook, $this->page_hooks, true ) ) {
			wp_enqueue_style( 'ocrw-admin', OCRW_URL . 'assets/css/admin.css', array(), OCRW_VERSION );
		}
	}

	/**
	 * Render the merchant settings page.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce defines this capability for store managers.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$settings = OCRW_Requests::settings();
		?>
		<div class="wrap ocrw-admin">
			<div class="ocrw-page-heading">
				<img class="ocrw-brand-mark" src="<?php echo esc_url( OCRW_URL . 'assets/images/nimbleorder-mark.svg' ); ?>" alt="" width="40" height="40" aria-hidden="true">
				<div>
					<p class="ocrw-brand-name">NimbleOrder</p>
					<h1><?php esc_html_e( 'Request settings', 'nimbleorder-change-requests' ); ?></h1>
				</div>
			</div>
			<p class="ocrw-intro"><?php esc_html_e( 'Choose when customers can request shipping address or phone corrections and where request links appear.', 'nimbleorder-change-requests' ); ?></p>
			<div class="ocrw-settings-panel">
			<form action="options.php" method="post" class="ocrw-settings-form">
				<?php settings_fields( 'ocrw_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="ocrw-request-window"><?php esc_html_e( 'Request window', 'nimbleorder-change-requests' ); ?></label></th>
							<td>
								<input id="ocrw-request-window" type="number" min="1" max="30" name="ocrw_settings[request_window_days]" value="<?php echo esc_attr( absint( $settings['request_window_days'] ) ); ?>" class="small-text">
								<span><?php esc_html_e( 'days after order placement (1 to 30)', 'nimbleorder-change-requests' ); ?></span>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Eligible order statuses', 'nimbleorder-change-requests' ); ?></th>
							<td>
								<fieldset>
									<legend class="screen-reader-text"><?php esc_html_e( 'Eligible order statuses', 'nimbleorder-change-requests' ); ?></legend>
									<?php foreach ( wc_get_order_statuses() as $key => $label ) : ?>
										<?php $status = preg_replace( '/^wc-/', '', sanitize_key( $key ) ); ?>
										<?php if ( in_array( $status, array( 'completed', 'cancelled', 'refunded', 'failed' ), true ) ) : ?>
										<p><label><input type="checkbox" disabled> <?php echo esc_html( $label ); ?>: <?php esc_html_e( 'always closed', 'nimbleorder-change-requests' ); ?></label></p>
										<?php else : ?>
											<p><label><input type="checkbox" name="ocrw_settings[eligible_statuses][]" value="<?php echo esc_attr( $status ); ?>" <?php checked( in_array( $status, (array) $settings['eligible_statuses'], true ) ); ?>> <?php echo esc_html( $label ); ?></label></p>
										<?php endif; ?>
									<?php endforeach; ?>
									<p class="description"><?php esc_html_e( 'An order must also be paid, within the request window, and not locked. Completed, cancelled, refunded, and failed orders can never be enabled.', 'nimbleorder-change-requests' ); ?></p>
								</fieldset>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Customer links', 'nimbleorder-change-requests' ); ?></th>
							<td>
								<label><input type="checkbox" name="ocrw_settings[show_email_link]" value="1" <?php checked( ! empty( $settings['show_email_link'] ) ); ?>> <?php esc_html_e( 'Show request link in customer order emails', 'nimbleorder-change-requests' ); ?></label><br>
								<label><input type="checkbox" name="ocrw_settings[show_account_link]" value="1" <?php checked( ! empty( $settings['show_account_link'] ) ); ?>> <?php esc_html_e( 'Show request link in My Account order views', 'nimbleorder-change-requests' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'When deleting this plugin', 'nimbleorder-change-requests' ); ?></th>
							<td>
								<label><input type="checkbox" name="ocrw_settings[delete_data_on_uninstall]" value="1" <?php checked( ! empty( $settings['delete_data_on_uninstall'] ) ); ?>> <?php esc_html_e( 'Delete saved requests, request notes, and request locks when the plugin is deleted', 'nimbleorder-change-requests' ); ?></label>
								<p class="description"><?php esc_html_e( 'When unchecked, request records and order notes remain available if you reinstall the plugin.', 'nimbleorder-change-requests' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>
				<?php submit_button(); ?>
			</form>
			</div>
			<p class="ocrw-settings-note"><?php esc_html_e( 'Approving a request changes only the allowlisted shipping address and phone fields. It does not edit products, totals, payment data, or shipping labels.', 'nimbleorder-change-requests' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Render request tabs and the paginated review queue.
	 *
	 * @return void
	 */
	public function render_queue_page() {
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce defines this capability for store managers.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- These values only select a read-only queue view.
		$request_id = isset( $_GET['request_id'] ) ? absint( wp_unslash( $_GET['request_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This is a read-only queue filter.
		$state = isset( $_GET['state'] ) ? sanitize_key( wp_unslash( $_GET['state'] ) ) : 'pending';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This is a read-only notice code.
		$notice = isset( $_GET['ocrw_result'] ) ? sanitize_key( wp_unslash( $_GET['ocrw_result'] ) ) : '';
		?>
		<div class="wrap ocrw-admin">
			<div class="ocrw-page-heading">
				<img class="ocrw-brand-mark" src="<?php echo esc_url( OCRW_URL . 'assets/images/nimbleorder-mark.svg' ); ?>" alt="" width="40" height="40" aria-hidden="true">
				<div>
					<p class="ocrw-brand-name">NimbleOrder</p>
					<h1><?php esc_html_e( 'Change requests', 'nimbleorder-change-requests' ); ?></h1>
				</div>
			</div>
			<p class="ocrw-intro"><?php esc_html_e( 'Review customer requests for shipping address and phone corrections.', 'nimbleorder-change-requests' ); ?></p>
			<?php if ( '' !== $notice ) : ?>
				<div class="notice <?php echo 'saved' === $notice ? 'notice-success' : 'notice-warning'; ?> is-dismissible"><p><?php echo esc_html( $this->admin_notice_message( $notice ) ); ?></p></div>
			<?php endif; ?>
			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Request status', 'nimbleorder-change-requests' ); ?>">
				<?php
				foreach ( array(
					'pending'             => __( 'Pending review', 'nimbleorder-change-requests' ),
					'needs_clarification' => __( 'Waiting for customer', 'nimbleorder-change-requests' ),
					'approved'            => __( 'Approved', 'nimbleorder-change-requests' ),
					'rejected'            => __( 'Rejected', 'nimbleorder-change-requests' ),
					'stale'               => __( 'Needs review', 'nimbleorder-change-requests' ),
				) as $tab => $label ) :
					$tab_url = add_query_arg(
						array(
							'page'  => 'ocrw-requests',
							'state' => $tab,
						),
						admin_url( 'admin.php' )
					);
					?>
					<a class="nav-tab <?php echo $state === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( $tab_url ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ( $request_id ) {
				$this->render_request_detail( $request_id );
			} else {
				$this->render_request_list( $state );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Render a page of request records.
	 *
	 * @param string $state Request state filter.
	 * @return void
	 */
	private function render_request_list( $state ) {
		$valid_states = array( 'pending', 'needs_clarification', 'approved', 'rejected', 'stale' );
		if ( ! in_array( $state, $valid_states, true ) ) {
			$state = 'pending';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Pagination changes only which read-only queue page is displayed.
		$page  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$query = new \WP_Query(
			array(
				'post_type'      => OCRW_Requests::POST_TYPE,
				'post_status'    => 'private',
				'posts_per_page' => 25,
				'paged'          => $page,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'meta_query'     => array(
					array(
						'key'   => OCRW_Requests::META_STATE,
						'value' => $state,
					),
				),
			)
		);
		?>
		<div class="ocrw-table-scroll" role="region" aria-label="<?php esc_attr_e( 'Change request list', 'nimbleorder-change-requests' ); ?>" tabindex="0">
		<table class="widefat striped ocrw-queue">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Submitted', 'nimbleorder-change-requests' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Order', 'nimbleorder-change-requests' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Order status', 'nimbleorder-change-requests' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Shipping method', 'nimbleorder-change-requests' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Request status', 'nimbleorder-change-requests' ); ?></th>
				<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'nimbleorder-change-requests' ); ?></span></th>
			</tr></thead>
			<tbody>
				<?php if ( $query->have_posts() ) : ?>
					<?php foreach ( $query->posts as $request ) : ?>
						<?php $order = wc_get_order( absint( get_post_meta( $request->ID, OCRW_Requests::META_ORDER_ID, true ) ) ); ?>
						<tr>
							<td><?php echo esc_html( get_date_from_gmt( $request->post_date_gmt, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
							<td><?php echo $order ? esc_html( '#' . $order->get_order_number() ) : esc_html__( 'Order unavailable', 'nimbleorder-change-requests' ); ?></td>
							<td><?php echo $order ? esc_html( wc_get_order_status_name( $order->get_status() ) ) : '&mdash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td><?php echo $order ? esc_html( $order->get_shipping_method() ) : '&mdash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td><?php echo esc_html( $this->state_label( get_post_meta( $request->ID, OCRW_Requests::META_STATE, true ) ) ); ?></td>
							<td><a class="button button-secondary" href="
							<?php
							echo esc_url(
								add_query_arg(
									array(
										'page'       => 'ocrw-requests',
										'request_id' => $request->ID,
										'state'      => $state,
									),
									admin_url( 'admin.php' )
								)
							);
							?>
																			"><?php esc_html_e( 'Review', 'nimbleorder-change-requests' ); ?></a></td>
						</tr>
					<?php endforeach; ?>
				<?php else : ?>
					<tr><td colspan="6"><?php esc_html_e( 'No requests in this view.', 'nimbleorder-change-requests' ); ?></td></tr>
				<?php endif; ?>
			</tbody>
		</table>
		</div>
		<?php
		if ( $query->max_num_pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'      => add_query_arg(
							array(
								'page'  => 'ocrw-requests',
								'state' => $state,
								'paged' => '%#%',
							),
							admin_url( 'admin.php' )
						),
						'format'    => '',
						'current'   => $page,
						'total'     => $query->max_num_pages,
						'prev_text' => __( 'Previous', 'nimbleorder-change-requests' ),
						'next_text' => __( 'Next', 'nimbleorder-change-requests' ),
					)
				)
			);
			echo '</div></div>';
		}
		wp_reset_postdata();
	}

	/**
	 * Render the before/after comparison and merchant decision controls.
	 *
	 * @param int $request_id Request post ID.
	 * @return void
	 */
	private function render_request_detail( $request_id ) {
		$request = get_post( $request_id );
		if ( ! $request || OCRW_Requests::POST_TYPE !== $request->post_type ) {
			echo '<p>' . esc_html__( 'Request not found.', 'nimbleorder-change-requests' ) . '</p>';
			return;
		}

		$order_id   = absint( get_post_meta( $request_id, OCRW_Requests::META_ORDER_ID, true ) );
		$order      = wc_get_order( $order_id );
		$state      = get_post_meta( $request_id, OCRW_Requests::META_STATE, true );
		$old_values = get_post_meta( $request_id, OCRW_Requests::META_OLD_VALUES, true );
		$new_values = get_post_meta( $request_id, OCRW_Requests::META_NEW_VALUES, true );
		$labels     = OCRW_Requests::field_labels();
		$history    = get_post_meta( $request_id, OCRW_Requests::META_HISTORY, true );
		$history    = is_array( $history ) ? $history : array();
		$can_decide = in_array( $state, array( 'pending', 'needs_clarification', 'stale' ), true );
		?>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=ocrw-requests&state=' . rawurlencode( $state ) ) ); ?>">&larr; <?php esc_html_e( 'Back to requests', 'nimbleorder-change-requests' ); ?></a></p>
		<?php if ( ! $order ) : ?>
			<div class="notice notice-warning"><p><?php esc_html_e( 'The order could not be loaded, so no change can be applied.', 'nimbleorder-change-requests' ); ?></p></div>
		<?php else : ?>
			<div class="ocrw-detail-layout">
				<section class="ocrw-detail-main">
					<h2>
					<?php
					/* translators: %s: WooCommerce order number. */
					echo esc_html( sprintf( __( 'Order #%s', 'nimbleorder-change-requests' ), $order->get_order_number() ) );
					?>
					</h2>
					<p class="ocrw-order-summary">
						<strong><?php esc_html_e( 'Order status:', 'nimbleorder-change-requests' ); ?></strong> <?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?>
						<span aria-hidden="true"> · </span>
						<strong><?php esc_html_e( 'Shipping method:', 'nimbleorder-change-requests' ); ?></strong> <?php echo esc_html( $order->get_shipping_method() ? $order->get_shipping_method() : __( 'Not specified', 'nimbleorder-change-requests' ) ); ?>
						<span aria-hidden="true"> · </span>
						<a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><?php esc_html_e( 'Open order', 'nimbleorder-change-requests' ); ?></a>
					</p>

					<?php $evidence_keys = OCRW_Requests::tracking_evidence_keys( $order ); ?>
					<?php if ( $evidence_keys ) : ?>
						<div class="notice notice-warning inline">
							<p><strong><?php esc_html_e( 'Check shipping evidence before approval.', 'nimbleorder-change-requests' ); ?></strong> <?php esc_html_e( 'The order has metadata that may refer to a label, shipment, or tracking record. This plugin does not update carrier records or labels.', 'nimbleorder-change-requests' ); ?></p>
							<p><?php esc_html_e( 'Matching metadata keys:', 'nimbleorder-change-requests' ); ?> <?php echo esc_html( implode( ', ', $evidence_keys ) ); ?></p>
						</div>
					<?php endif; ?>

					<h3><?php esc_html_e( 'Requested changes', 'nimbleorder-change-requests' ); ?></h3>
					<div class="ocrw-table-scroll" role="region" aria-label="<?php esc_attr_e( 'Requested change details', 'nimbleorder-change-requests' ); ?>" tabindex="0">
					<table class="widefat striped ocrw-diff-table">
						<thead><tr><th scope="col"><?php esc_html_e( 'Field', 'nimbleorder-change-requests' ); ?></th><th scope="col"><?php esc_html_e( 'Current value', 'nimbleorder-change-requests' ); ?></th><th scope="col"><?php esc_html_e( 'Proposed value', 'nimbleorder-change-requests' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( (array) $new_values as $key => $new_value ) : ?>
								<tr>
									<th scope="row"><?php echo esc_html( isset( $labels[ $key ] ) ? $labels[ $key ] : $key ); ?></th>
									<td><?php echo '' !== (string) $old_values[ $key ] ? esc_html( $old_values[ $key ] ) : '<em>' . esc_html__( 'Empty', 'nimbleorder-change-requests' ) . '</em>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
									<td><?php echo '' !== (string) $new_value ? esc_html( $new_value ) : '<em>' . esc_html__( 'Empty', 'nimbleorder-change-requests' ) . '</em>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					</div>

					<?php $customer_note = get_post_meta( $request_id, OCRW_Requests::META_CUSTOMER_NOTE, true ); ?>
					<?php if ( '' !== trim( (string) $customer_note ) ) : ?>
						<h3><?php esc_html_e( 'Customer message', 'nimbleorder-change-requests' ); ?></h3>
						<p class="ocrw-customer-note"><?php echo nl2br( esc_html( $customer_note ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
					<?php endif; ?>

					<?php if ( $can_decide ) : ?>
						<h3><?php esc_html_e( 'Merchant decision', 'nimbleorder-change-requests' ); ?></h3>
						<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="ocrw-decision-form">
							<input type="hidden" name="action" value="ocrw_decide_request">
							<input type="hidden" name="request_id" value="<?php echo esc_attr( $request_id ); ?>">
							<?php wp_nonce_field( 'ocrw_admin_request_' . $request_id, 'ocrw_nonce' ); ?>
							<label for="ocrw-merchant-message"><strong><?php esc_html_e( 'Message to customer', 'nimbleorder-change-requests' ); ?></strong> <span class="description"><?php esc_html_e( '(optional for approval or rejection; required to ask for clarification)', 'nimbleorder-change-requests' ); ?></span></label>
							<textarea id="ocrw-merchant-message" name="merchant_message" rows="3" maxlength="1000" class="large-text"></textarea>
							<p class="ocrw-decision-actions">
								<button class="button button-primary" type="submit" name="decision" value="approve" <?php disabled( 'stale' === $state ); ?>><?php esc_html_e( 'Approve and update order', 'nimbleorder-change-requests' ); ?></button>
								<button class="button" type="submit" name="decision" value="reject"><?php esc_html_e( 'Reject', 'nimbleorder-change-requests' ); ?></button>
								<button class="button" type="submit" name="decision" value="clarification"><?php esc_html_e( 'Ask for clarification', 'nimbleorder-change-requests' ); ?></button>
							</p>
							<p class="description"><?php esc_html_e( 'Approval changes only the listed shipping address and phone fields. Update or reprint any shipping label separately.', 'nimbleorder-change-requests' ); ?></p>
						</form>
					<?php endif; ?>
				</section>
				<aside class="ocrw-detail-side">
					<h3><?php esc_html_e( 'Request record', 'nimbleorder-change-requests' ); ?></h3>
					<dl>
						<dt><?php esc_html_e( 'Submitted', 'nimbleorder-change-requests' ); ?></dt><dd><?php echo esc_html( get_date_from_gmt( $request->post_date_gmt, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></dd>
						<dt><?php esc_html_e( 'Status', 'nimbleorder-change-requests' ); ?></dt><dd><?php echo esc_html( $this->state_label( $state ) ); ?></dd>
						<dt><?php esc_html_e( 'Customer email', 'nimbleorder-change-requests' ); ?></dt><dd><?php echo esc_html( get_post_meta( $request_id, OCRW_Requests::META_CUSTOMER_EMAIL, true ) ); ?></dd>
					</dl>
					<h3><?php esc_html_e( 'Audit history', 'nimbleorder-change-requests' ); ?></h3>
					<ol class="ocrw-history">
						<?php foreach ( $history as $entry ) : ?>
							<li>
								<strong><?php echo esc_html( $this->history_label( isset( $entry['action'] ) ? $entry['action'] : '' ) ); ?></strong>
								<time><?php echo esc_html( isset( $entry['time'] ) ? get_date_from_gmt( $entry['time'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '' ); ?></time>
								<?php
								if ( ! empty( $entry['message'] ) ) :
									?>
									<p><?php echo nl2br( esc_html( $entry['message'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p><?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ol>
				</aside>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Handle an authenticated merchant decision.
	 *
	 * @return void
	 */
	public function handle_decision() {
		$request_id = isset( $_POST['request_id'] ) ? absint( wp_unslash( $_POST['request_id'] ) ) : 0;
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce defines this capability for store managers.
		if ( ! current_user_can( 'manage_woocommerce' ) || ! $request_id ) {
			wp_die( esc_html__( 'You are not allowed to review this request.', 'nimbleorder-change-requests' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ocrw_admin_request_' . $request_id, 'ocrw_nonce' );

		$request  = get_post( $request_id );
		$order    = $request && OCRW_Requests::POST_TYPE === $request->post_type ? wc_get_order( absint( get_post_meta( $request_id, OCRW_Requests::META_ORDER_ID, true ) ) ) : false;
		$state    = $request ? get_post_meta( $request_id, OCRW_Requests::META_STATE, true ) : '';
		$decision = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		$message  = isset( $_POST['merchant_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['merchant_message'] ) ) : '';

		if ( ! $request || ! $order || ! in_array( $state, array( 'pending', 'needs_clarification', 'stale' ), true ) ) {
			$this->redirect_after_action( $request_id, 'not_available' );
		}
		if ( strlen( $message ) > 1000 ) {
			$this->redirect_after_action( $request_id, 'message_too_long' );
		}

		if ( 'approve' === $decision ) {
			if ( ! OCRW_Requests::is_eligible( $order ) ) {
				$this->mark_stale( $request_id, $order, __( 'The order is no longer eligible for automatic approval. Review its status, request window, and lock setting.', 'nimbleorder-change-requests' ) );
				$this->redirect_after_action( $request_id, 'stale' );
			}

			$old_values = get_post_meta( $request_id, OCRW_Requests::META_OLD_VALUES, true );
			$new_values = get_post_meta( $request_id, OCRW_Requests::META_NEW_VALUES, true );
			if ( ! OCRW_Requests::apply_changes( $order, (array) $old_values, (array) $new_values ) ) {
				$this->mark_stale( $request_id, $order, __( 'The order address changed after the customer submitted this request. Review the current order and ask the customer to submit a new request if needed.', 'nimbleorder-change-requests' ) );
				$this->redirect_after_action( $request_id, 'stale' );
			}

			update_post_meta( $request_id, OCRW_Requests::META_STATE, 'approved' );
			OCRW_Requests::add_history( $request_id, 'approved', $message );
			/* translators: 1: Request ID. 2: Staff member who approved the request. */
			$note = sprintf( __( 'Delivery correction request #%1$d approved by %2$s. The customer must separately update or reprint the shipping label.', 'nimbleorder-change-requests' ), $request_id, wp_get_current_user()->display_name );
			OCRW_Requests::add_private_order_note( $request_id, $order, $note );
			OCRW_Public::send_decision_email( $order, 'approved', $message );
			$this->redirect_after_action( $request_id, 'saved' );
		}

		if ( 'reject' === $decision ) {
			update_post_meta( $request_id, OCRW_Requests::META_STATE, 'rejected' );
			OCRW_Requests::add_history( $request_id, 'rejected', $message );
			/* translators: 1: Request ID. 2: Staff member who rejected the request. */
			$note = sprintf( __( 'Delivery correction request #%1$d rejected by %2$s.', 'nimbleorder-change-requests' ), $request_id, wp_get_current_user()->display_name );
			if ( '' !== $message ) {
				$note .= ' ' . $message;
			}
			OCRW_Requests::add_private_order_note( $request_id, $order, $note );
			OCRW_Public::send_decision_email( $order, 'rejected', $message );
			$this->redirect_after_action( $request_id, 'saved' );
		}

		if ( 'clarification' === $decision && '' !== trim( $message ) ) {
			update_post_meta( $request_id, OCRW_Requests::META_STATE, 'needs_clarification' );
			OCRW_Requests::add_history( $request_id, 'needs_clarification', $message );
			/* translators: 1: Request ID. 2: Staff member who asked for clarification. */
			$note = sprintf( __( 'Clarification requested for delivery correction request #%1$d by %2$s.', 'nimbleorder-change-requests' ), $request_id, wp_get_current_user()->display_name );
			OCRW_Requests::add_private_order_note( $request_id, $order, $note . ' ' . $message );
			OCRW_Public::send_decision_email( $order, 'needs_clarification', $message );
			$this->redirect_after_action( $request_id, 'saved' );
		}

		$this->redirect_after_action( $request_id, 'invalid_action' );
	}

	/**
	 * Mark a request as stale after an order conflict and notify both sides.
	 *
	 * @param int       $request_id Request post ID.
	 * @param \WC_Order $order Order object.
	 * @param string    $reason Plain text reason.
	 * @return void
	 */
	private function mark_stale( $request_id, $order, $reason ) {
		update_post_meta( $request_id, OCRW_Requests::META_STATE, 'stale' );
		OCRW_Requests::add_history( $request_id, 'stale', $reason );
		/* translators: 1: Request ID. 2: Reason the order needs manual review. */
		OCRW_Requests::add_private_order_note( $request_id, $order, sprintf( __( 'Delivery correction request #%1$d needs review: %2$s', 'nimbleorder-change-requests' ), $request_id, $reason ) );
		OCRW_Public::send_decision_email( $order, 'stale', $reason );
	}

	/**
	 * Redirect to the request detail after a decision.
	 *
	 * @param int    $request_id Request post ID.
	 * @param string $result Notice code.
	 * @return void
	 */
	private function redirect_after_action( $request_id, $result ) {
		$url = add_query_arg(
			array(
				'page'        => 'ocrw-requests',
				'request_id'  => absint( $request_id ),
				'ocrw_result' => sanitize_key( $result ),
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Show an order lock toggle inside WooCommerce's order editor.
	 *
	 * @param \WC_Order $order Order object.
	 * @return void
	 */
	public function render_order_lock_control( $order ) {
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce defines this capability for store managers.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		?>
		<p class="form-field form-field-wide ocrw-order-lock">
			<label for="ocrw-lock-order"><input id="ocrw-lock-order" type="checkbox" name="ocrw_lock_order" value="1" <?php checked( (bool) $order->get_meta( OCRW_Requests::ORDER_LOCK_META, true ) ); ?>> <?php esc_html_e( 'Lock order change requests', 'nimbleorder-change-requests' ); ?></label>
			<span class="description"><?php esc_html_e( 'Customers cannot submit new requests for this order while it is locked.', 'nimbleorder-change-requests' ); ?></span>
			<?php wp_nonce_field( 'ocrw_save_order_lock_' . $order->get_id(), 'ocrw_order_lock_nonce' ); ?>
		</p>
		<?php
	}

	/**
	 * Save the explicit order lock using WooCommerce CRUD.
	 *
	 * @param int       $order_id Order ID.
	 * @param \WC_Order $order Order object.
	 * @return void
	 */
	public function save_order_lock_control( $order_id, $order = null ) {
		$order_id = absint( $order_id );
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce defines this capability for editing orders.
		if ( ! $order_id || ! current_user_can( 'edit_shop_order', $order_id ) || ! isset( $_POST['ocrw_order_lock_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['ocrw_order_lock_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'ocrw_save_order_lock_' . $order_id ) ) {
			return;
		}

		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		if ( isset( $_POST['ocrw_lock_order'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['ocrw_lock_order'] ) ) ) {
			$order->update_meta_data( OCRW_Requests::ORDER_LOCK_META, 'yes' );
		} else {
			$order->delete_meta_data( OCRW_Requests::ORDER_LOCK_META );
		}
		$order->save_meta_data();
	}

	/**
	 * Translate request state codes for display.
	 *
	 * @param string $state State code.
	 * @return string
	 */
	private function state_label( $state ) {
		$labels = array(
			'pending'             => __( 'Pending review', 'nimbleorder-change-requests' ),
			'needs_clarification' => __( 'Waiting for customer', 'nimbleorder-change-requests' ),
			'approved'            => __( 'Approved', 'nimbleorder-change-requests' ),
			'rejected'            => __( 'Rejected', 'nimbleorder-change-requests' ),
			'stale'               => __( 'Needs review', 'nimbleorder-change-requests' ),
		);
		return isset( $labels[ $state ] ) ? $labels[ $state ] : __( 'Unknown', 'nimbleorder-change-requests' );
	}

	/**
	 * Translate audit action codes.
	 *
	 * @param string $action Action code.
	 * @return string
	 */
	private function history_label( $action ) {
		$labels = array(
			'submitted'           => __( 'Customer submitted request', 'nimbleorder-change-requests' ),
			'approved'            => __( 'Request approved', 'nimbleorder-change-requests' ),
			'rejected'            => __( 'Request rejected', 'nimbleorder-change-requests' ),
			'needs_clarification' => __( 'Clarification requested', 'nimbleorder-change-requests' ),
			'stale'               => __( 'Order changed before approval', 'nimbleorder-change-requests' ),
		);
		return isset( $labels[ $action ] ) ? $labels[ $action ] : __( 'Request updated', 'nimbleorder-change-requests' );
	}

	/**
	 * Translate admin action results.
	 *
	 * @param string $result Result code.
	 * @return string
	 */
	private function admin_notice_message( $result ) {
		$messages = array(
			'saved'            => __( 'The request decision was saved and the customer was notified.', 'nimbleorder-change-requests' ),
			'stale'            => __( 'The order changed or is no longer eligible. No address update was applied; the request needs review.', 'nimbleorder-change-requests' ),
			'not_available'    => __( 'This request can no longer be reviewed.', 'nimbleorder-change-requests' ),
			'message_too_long' => __( 'The customer message must be 1,000 characters or fewer.', 'nimbleorder-change-requests' ),
			'invalid_action'   => __( 'Ask for clarification requires a message. Choose an available action and try again.', 'nimbleorder-change-requests' ),
		);
		return isset( $messages[ $result ] ) ? $messages[ $result ] : __( 'The request could not be updated.', 'nimbleorder-change-requests' );
	}
}

