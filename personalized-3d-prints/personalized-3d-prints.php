<?php
/**
 * Plugin Name:       Personalized 3D Prints
 * Plugin URI:        https://github.com/AnlBey/personalized-3d-prints
 * Description:       A 3D print configurator for WooCommerce: letters/names, logos, keychains, photo wall clocks and desk clocks. Live 3D preview, instant price, color choice, logo upload without an account and print-ready STL files in the order screen.
 * Version:           1.1.1
 * Author:            AnlBey
 * Author URI:        https://github.com/AnlBey
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Text Domain:       personalized-3d-prints
 * Domain Path:       /languages
 *
 * @package Personalized3DPrints
 */

defined( 'ABSPATH' ) || exit;

define( 'P3DP_VERSION', '1.1.1' );
define( 'P3DP_FILE', __FILE__ );
define( 'P3DP_DIR', plugin_dir_path( __FILE__ ) );
define( 'P3DP_URL', plugin_dir_url( __FILE__ ) );

// WooCommerce HPOS (yeni sipariş tabloları) uyumluluğu.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

// Bundled translations (Turkish). Language packs from translate.wordpress.org take precedence.
add_action(
	'init',
	function () {
		load_plugin_textdomain( 'personalized-3d-prints', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	},
	0
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Personalized 3D Prints requires WooCommerce to be active.', 'personalized-3d-prints' ) . '</p></div>';
				}
			);
			return;
		}
		require_once P3DP_DIR . 'includes/class-clock.php';
		require_once P3DP_DIR . 'includes/class-desk.php';
		require_once P3DP_DIR . 'includes/class-core.php';
		require_once P3DP_DIR . 'includes/class-frontend.php';
		require_once P3DP_DIR . 'includes/class-cart.php';
		require_once P3DP_DIR . 'includes/class-admin.php';
		require_once P3DP_DIR . 'includes/class-stl.php';
		require_once P3DP_DIR . 'includes/class-uploads.php';

		P3DP_Frontend::init();
		P3DP_Cart::init();
		P3DP_Admin::init();
		P3DP_STL::init();
		P3DP_Uploads::init();
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'p3dp_cleanup' );
	}
);
