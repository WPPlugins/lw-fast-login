<?php
/**
 * Plugin Name: LW fast login
 * Description: Let customers sign in faster with Facebook or Google! Includes human verification. Works on WordPress sites and WooCommerce stores.
 * Version: 1.0.5
 * Author: LoveWoo
 * License: GPL-2.0-or-later
 * Text Domain: lw-fast-login
 * Requires at least: 6.6
 * Requires PHP: 8.0
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'LWFL_VERSION', '1.0.5' );
define( 'LWFL_FILE', __FILE__ );
define( 'LWFL_DIR', __DIR__ . '/' );
define( 'LWFL_URL', plugin_dir_url( __FILE__ ) );
foreach ( array( 'support', 'store', 'login-stats', 'providers', 'flow', 'captcha', 'view', 'checkout-blocks', 'admin' ) as $lwfl_module ) {
	require_once LWFL_DIR . 'includes/' . $lwfl_module . '.php';
}
register_activation_hook( __FILE__, array( 'LWFL\\Store', 'activate' ) );
add_action( 'wp_initialize_site', array( 'LWFL\\Store', 'initialize_site' ), 20 );
add_action( 'plugins_loaded', static function () {
	LWFL\Store::install();
	LWFL\LoginStats::install();
	add_action( 'delete_expired_transients', array( 'LWFL\LoginStats', 'cleanup' ) );
	add_action( 'delete_expired_transients', array( 'LWFL\\Store', 'cleanup' ) );
	LWFL\Flow::hooks();
	LWFL\Captcha::hooks();
	LWFL\View::hooks();
	LWFL\CheckoutBlocks::hooks();
	LWFL\Admin::hooks();
} );
add_action( 'before_woocommerce_init', static function () {
	if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );
