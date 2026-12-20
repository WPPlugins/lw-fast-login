<?php
/**
 * Plugin Name: LW fast login
 * Description: Let customers sign in faster with Facebook or Google! Includes human verification. Works on WordPress sites and WooCommerce stores.
 * Version: 1.0.8
 * Author: LoveWoo
 * License: GPL-2.0-or-later
 * Text Domain: lw-fast-login
 * Domain Path: /languages
 * Requires at least: 6.6
 * Requires PHP: 8.0
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( defined( 'LWFL_VERSION' ) ) { return; }

define( 'LWFL_VERSION', '1.0.8' );
define( 'LWFL_FILE', __FILE__ );
define( 'LWFL_DIR', __DIR__ . '/' );
define( 'LWFL_URL', plugin_dir_url( __FILE__ ) );

// Before 6.8, core did not register the Domain Path header for active plugins.
if ( version_compare( $GLOBALS['wp_version'], '6.8', '<' ) ) {
	$GLOBALS['wp_textdomain_registry']->set_custom_path( 'lw-fast-login', LWFL_DIR . 'languages' );
}

require_once LWFL_DIR . 'includes/bootstrap.php';
