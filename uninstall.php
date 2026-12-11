<?php
/**
 * Delete only Fast Login data when WordPress explicitly uninstalls the plugin.
 *
 * @package LWFastLogin
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Remove this site's plugin settings, bindings, counts and temporary records. */
function lwfl_uninstall_site(): void {
	global $wpdb;

	foreach ( array( 'lwfl_settings', 'lwfl_identities_schema', 'lwfl_counts_schema', 'lwfl_test_facebook', 'lwfl_test_google', 'lwfl_test_line', 'lwfl_turnstile_test' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'lwfl_google_keys' );

	// Clear only persisted keys owned by this plugin. External cache entries expire by TTL.
	$temporary_prefixes = array( 'lwfl_lock_', '_transient_lwfl_flow_', '_transient_timeout_lwfl_flow_', '_transient_lwfl_rate_', '_transient_timeout_lwfl_rate_' );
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
	$offset = 0;
	do {
		$site_ids = get_sites( array( 'fields' => 'ids', 'number' => 100, 'offset' => $offset, 'orderby' => 'id' ) );
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			lwfl_uninstall_site();
			restore_current_blog();
		}
		$offset += count( $site_ids );
	} while ( count( $site_ids ) === 100 );
} else {
	lwfl_uninstall_site();
}
