<?php
/**
 * Plugin Name:       Shahid Irfan Order Change Requests for WooCommerce
 * Description:       Lets customers request delivery detail corrections on paid orders for merchant review.
 * Version:           1.0.1
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Shahid Irfan
 * Author URI:        https://profiles.wordpress.org/shahidirfan100/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       shahid-irfan-order-change-requests
 * Domain Path:       /languages
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.2
 * WC tested up to:   11.1.2
 *
 * @package ShahidIrfan\OrderChangeRequest
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OCRW_VERSION', '1.0.1' );
define( 'OCRW_FILE', __FILE__ );
define( 'OCRW_DIR', plugin_dir_path( __FILE__ ) );
define( 'OCRW_URL', plugin_dir_url( __FILE__ ) );

require_once OCRW_DIR . 'includes/class-ocrw-requests.php';
require_once OCRW_DIR . 'includes/class-ocrw-public.php';
require_once OCRW_DIR . 'includes/class-ocrw-admin.php';
require_once OCRW_DIR . 'includes/class-ocrw-privacy.php';
require_once OCRW_DIR . 'includes/class-ocrw-main.php';

register_activation_hook( __FILE__, array( '\ShahidIrfan\OrderChangeRequest\OCRW_Main', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\ShahidIrfan\OrderChangeRequest\OCRW_Main', 'deactivate' ) );

add_action( 'before_woocommerce_init', array( '\ShahidIrfan\OrderChangeRequest\OCRW_Main', 'declare_compatibility' ) );
add_action( 'plugins_loaded', array( '\ShahidIrfan\OrderChangeRequest\OCRW_Main', 'init' ) );
