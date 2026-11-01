<?php
/**
 * Plugin bootstrap and lifecycle.
 *
 * @package ShahidIrfan\OrderChangeRequest
 */

namespace ShahidIrfan\OrderChangeRequest;

defined( 'ABSPATH' ) || exit;

/**
 * Starts the plugin only when WooCommerce is available.
 */
class OCRW_Main {
	/**
	 * Create defaults during activation.
	 *
	 * @return void
	 */
	public static function activate() {
		if ( false === get_option( 'ocrw_settings', false ) ) {
			add_option( 'ocrw_settings', OCRW_Requests::default_settings(), '', false );
		}
	}

	/**
	 * No scheduled work or rewrite rules need cleanup on deactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// Request records and order notes are retained for the merchant.
	}

	/**
	 * Declare HPOS compatibility using WooCommerce's feature API.
	 *
	 * @return void
	 */
	public static function declare_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', OCRW_FILE, true );
		}
	}

	/**
	 * Register plugin services after plugins have loaded.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'woocommerce_missing_notice' ) );
			return;
		}

		add_action( 'init', array( 'ShahidIrfan\\OrderChangeRequest\\OCRW_Requests', 'register_post_type' ) );
		new OCRW_Public();
		new OCRW_Admin();
		new OCRW_Privacy();
	}

	/**
	 * Explain the required dependency to store managers.
	 *
	 * @return void
	 */
	public static function woocommerce_missing_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%1$s</p></div>',
			esc_html__( 'Shahid Irfan Order Change Requests for WooCommerce requires WooCommerce to be installed and active.', 'shahid-irfan-order-change-requests' )
		);
	}
}
