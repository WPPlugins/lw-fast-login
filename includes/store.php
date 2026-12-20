<?php
namespace LWFL;
defined( 'ABSPATH' ) || exit;

final class Store {
	public static function table(): string { global $wpdb; return $wpdb->prefix . 'lwfl_identities'; }

	public static function activate( bool $network_wide ): void {
		if ( ! is_multisite() || ! $network_wide ) {
			self::install();
			LoginStats::install();
			return;
		}

		$network_id = get_current_network_id();
		$offset = 0;
		do {
			$site_ids = get_sites( array( 'network_id' => $network_id, 'fields' => 'ids', 'number' => 100, 'offset' => $offset, 'orderby' => 'id', 'order' => 'ASC' ) );
			foreach ( $site_ids as $site_id ) {
				self::install_on_site( (int) $site_id );
			}
			$offset += count( $site_ids );
		} while ( 100 === count( $site_ids ) );
	}

	public static function initialize_site( \WP_Site $site ): void {
		$active = (array) get_network_option( (int) $site->site_id, 'active_sitewide_plugins', array() );
		if ( isset( $active[ plugin_basename( LWFL_FILE ) ] ) ) {
			self::install_on_site( (int) $site->blog_id );
		}
	}

	private static function install_on_site( int $site_id ): void {
		switch_to_blog( $site_id );
		try {
			self::install();
			LoginStats::install();
		} finally {
			restore_current_blog();
		}
	}

	public static function install(): void {
		if ( '1' === get_option( 'lwfl_identities_schema' ) ) {
			return;
		}

		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		$sql = "CREATE TABLE $table (
		 identity_key char(64) NOT NULL,
		 provider varchar(16) NOT NULL,
		 app_key char(64) NOT NULL,
		 subject varchar(255) NOT NULL,
		 user_id bigint(20) unsigned NOT NULL,
		 created_at datetime NOT NULL,
		 PRIMARY KEY  (identity_key),
		 UNIQUE KEY user_provider (user_id,provider,app_key)
		) " . $wpdb->get_charset_collate() . ';';
		dbDelta( $sql );
		if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			update_option( 'lwfl_identities_schema', '1', true );
		}
	}
	/** Remove abandoned mutexes without adding a dedicated scheduler. */
	public static function cleanup(): void {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 100", $wpdb->esc_like( 'lwfl_lock_' ) . '%' ), ARRAY_A );
		foreach ( $rows as $row ) {
			if ( (int) $row['option_value'] >= time() ) { continue; }
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $row['option_name'], $row['option_value'] ) );
			wp_cache_delete( $row['option_name'], 'options' );
		}
	}
	public static function key( array $identity ): string { return hash( 'sha256', $identity['provider'] . "\0" . $identity['app'] . "\0" . $identity['sub'] ); }
	public static function find( array $identity ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM %i WHERE identity_key = %s', self::table(), self::key( $identity ) ) );
	}
	public static function bind( array $identity, int $user_id ) {
		global $wpdb;
		$owner = self::find( $identity );
		if ( $owner ) { return $owner === $user_id ? true : Support::error( __( 'This social account is connected to another member.', 'lw-fast-login' ) ); }
		$prior = $wpdb->suppress_errors();
		$result = $wpdb->insert( self::table(), array( 'identity_key' => self::key( $identity ), 'provider' => $identity['provider'], 'app_key' => hash( 'sha256', $identity['app'] ), 'subject' => $identity['sub'], 'user_id' => $user_id, 'created_at' => current_time( 'mysql', true ) ), array( '%s', '%s', '%s', '%s', '%d', '%s' ) );
		$wpdb->suppress_errors( $prior );
		if ( $result || self::find( $identity ) === $user_id ) { return true; }
		return Support::error( __( 'Could not connect the account. Check whether this member already has an account connected to the same service, or try again.', 'lw-fast-login' ) );
	}
	public static function for_user( int $user_id ): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT identity_key, provider, app_key, subject, created_at FROM %i WHERE user_id = %d', self::table(), $user_id ), ARRAY_A );
	}
	public static function remove( string $key, int $user_id ): bool {
		global $wpdb;
		$removed = 1 === $wpdb->delete( self::table(), array( 'identity_key' => $key, 'user_id' => $user_id ), array( '%s', '%d' ) );
		if ( $removed ) { do_action( 'lwfl_identity_removed', $user_id, $key ); }
		return $removed;
	}
	/** Atomic option-name mutex. Conditional release cannot remove a newer owner's lock. */
	public static function locked( string $resource, callable $work ) {
		global $wpdb;
		$name = 'lwfl_lock_' . hash( 'sha256', $resource );
		$owner = ( time() + 600 ) . ':' . Support::random();
		$old = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		if ( is_string( $old ) && (int) $old < time() ) { $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $old ) ); wp_cache_delete( $name, 'options' ); }
		if ( ! add_option( $name, $owner, '', false ) ) { return Support::error( __( 'This action is already in progress. Try again in a moment.', 'lw-fast-login' ) ); }
		try { return $work(); } finally {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $owner ) );
			wp_cache_delete( $name, 'options' );
		}
	}
	public static function rate( string $scope, int $maximum = 20 ): bool {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate the unslashed IPv4/IPv6 address below.
		$ip = Support::input( 'REMOTE_ADDR', $_SERVER );
		if ( '' === $ip || strlen( $ip ) > 45 || str_contains( $ip, "\0" ) || false === inet_pton( $ip ) ) {
			$ip = 'unknown';
		}
		$key = 'lwfl_rate_' . hash_hmac( 'sha256', $scope . $ip . floor( time() / 600 ), wp_salt( 'nonce' ) );
		$result = self::locked( $key, static function () use ( $key, $maximum ) {
			$count = (int) get_transient( $key );
			if ( $count >= $maximum ) { return false; }
			set_transient( $key, $count + 1, 610 );
			return true;
		} );
		return true === $result;
	}
}
