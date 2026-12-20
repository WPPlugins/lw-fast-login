<?php
/**
 * Plugin Name: LW fast login
 * Description: Let customers sign in faster with Facebook or Google! Includes human verification. Works on WordPress sites and WooCommerce stores.
 * Version: 1.0.7
 * Author: LoveWoo
 * License: GPL-2.0-or-later
 * Text Domain: lw-fast-login
 * Requires at least: 6.6
 * Requires PHP: 8.0
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( defined( 'LWFL_VERSION' ) ) { return; }

define( 'LWFL_VERSION', '1.0.7' );
define( 'LWFL_FILE', __FILE__ );
define( 'LWFL_DIR', __DIR__ . '/' );
define( 'LWFL_URL', plugin_dir_url( __FILE__ ) );
require_once LWFL_DIR . 'includes/bootstrap.php';
