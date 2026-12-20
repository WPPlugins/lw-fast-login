<?php
/**
 * Delete only Fast Login data when WordPress explicitly uninstalls the plugin.
 *
 * @package LWFastLogin
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Another edition shares this site's settings, member links and reports.
$lwfl_other = 'lw-fast-login-pro' === basename( __DIR__ ) ? 'lw-fast-login' : 'lw-fast-login-pro';
if ( is_file( WP_PLUGIN_DIR . '/' . $lwfl_other . '/' . $lwfl_other . '.php' ) ) { return; }
unset( $lwfl_other );

/** Remove this site's plugin settings, bindings, counts and temporary records. */
function lwfl_uninstall_site(): void {
	global $wpdb;

	foreach ( array( 'lwfl_settings', 'lwfl_identities_schema', 'lwfl_counts_schema', 'lwfl_test_facebook', 'lwfl_test_google', 'lwfl_test_line', 'lwfl_turnstile_test' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'lwfl_google_keys' );
	delete_metadata( 'user', 0, '_lwfl_meta_' . get_current_blog_id(), '', true );
	delete_metadata( 'user', 0, '_lwfl_last_login_method_' . get_current_blog_id(), '', true );
	foreach ( array( 'facebook', 'google', 'line' ) as $provider ) {
		delete_option( 'lwfl_count_issue_' . $provider );
	}

	// Clear only persisted keys owned by this plugin. External cache entries expire by TTL.
	$temporary_prefixes = array( 'lwfl_paid_', 'lwfl_lock_', '_transient_lwfl_flow_', '_transient_timeout_lwfl_flow_', '_transient_lwfl_rate_', '_transient_timeout_lwfl_rate_' );
	foreach ( $temporary_prefixes as $prefix ) {
		$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( $prefix ) . '%' ) );
		foreach ( $names as $name ) {
			delete_option( $name );
		}
	}

	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'lwfl_identities' ) );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'lwfl_login_counts' ) );
}

if ( is_multisite() ) {
	// A network installation stores configuration and data per site.
	$lwfl_offset = 0;
	do {
		$lwfl_site_ids = get_sites( array( 'fields' => 'ids', 'number' => 100, 'offset' => $lwfl_offset, 'orderby' => 'id' ) );
		foreach ( $lwfl_site_ids as $lwfl_site_id ) {
			switch_to_blog( (int) $lwfl_site_id );
			lwfl_uninstall_site();
			restore_current_blog();
		}
		$lwfl_offset += count( $lwfl_site_ids );
	} while ( count( $lwfl_site_ids ) === 100 );
} else {
	lwfl_uninstall_site();
}
