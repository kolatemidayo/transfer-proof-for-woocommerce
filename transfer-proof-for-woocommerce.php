<?php
/**
 * Plugin Name:       Transfer Proof for WooCommerce – Bank Transfer Receipt Upload
 * Plugin URI:        https://witiworld.ng/transfer-proof/
 * Description:       Customers who pay by bank transfer upload their receipt, and you confirm every transfer from one screen. Warns you when a receipt picture has been used before.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            WITIWORLD
 * Author URI:        https://witiworld.ng
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       transfer-proof-for-woocommerce
 * Domain Path:       /languages
 * WC requires at least: 8.2
 * WC tested up to:   11.3
 *
 * @package TransferProof
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TRPF_VERSION', '1.0.0' );
define( 'TRPF_FILE', __FILE__ );
define( 'TRPF_DIR', plugin_dir_path( __FILE__ ) );
define( 'TRPF_URL', plugin_dir_url( __FILE__ ) );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		require_once TRPF_DIR . 'includes/core.php';
		require_once TRPF_DIR . 'includes/customer.php';
		require_once TRPF_DIR . 'includes/emails.php';
		require_once TRPF_DIR . 'includes/privacy.php';
		if ( is_admin() ) {
			require_once TRPF_DIR . 'includes/admin.php';
		}
		do_action( 'trpf_loaded' );
	},
	20
);
