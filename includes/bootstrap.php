<?php
defined( 'ABSPATH' ) || exit;

foreach ( array( 'support', 'store', 'login-stats', 'login-report', 'member-logins', 'providers', 'flow', 'captcha', 'view', 'checkout-blocks', 'admin' ) as $lwfl_module ) {
	require_once LWFL_DIR . 'includes/' . $lwfl_module . '.php';
}
register_activation_hook( LWFL_FILE, array( 'LWFL\\Store', 'activate' ) );
add_action( 'wp_initialize_site', array( 'LWFL\\Store', 'initialize_site' ), 20 );
add_action( 'plugins_loaded', static function () {
	LWFL\Store::install();
	LWFL\LoginStats::install();
	add_action( 'delete_expired_transients', array( 'LWFL\LoginStats', 'cleanup' ) );
	add_action( 'delete_expired_transients', array( 'LWFL\\Store', 'cleanup' ) );
	add_action( 'lwfl_login_count_result', array( LWFL\LoginReport::class, 'observe' ), 10, 2 );
	add_filter( 'lwfl_login_report', array( LWFL\LoginReport::class, 'report' ), 10, 2 );
	LWFL\MemberLogins::hooks();
	LWFL\Flow::hooks();
	LWFL\Captcha::hooks();
	LWFL\View::hooks();
	LWFL\CheckoutBlocks::hooks();
	LWFL\Admin::hooks();
} );
add_action( 'before_woocommerce_init', static function () {
	if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', LWFL_FILE, true );
	}
} );
