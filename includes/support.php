<?php
namespace LWFL;
defined( 'ABSPATH' ) || exit;

final class Support {
	public static function input( string $key, ?array $source = null ): string {
		$source = $source ?? $_GET;
		return isset( $source[ $key ] ) && is_string( $source[ $key ] ) ? wp_unslash( $source[ $key ] ) : '';
	}
	public static function request_method(): string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact HTTP method allowlist below.
		$method = self::input( 'REQUEST_METHOD', $_SERVER );
		return in_array( $method, array( 'GET', 'POST' ), true ) ? $method : '';
	}
	public static function random(): string { return bin2hex( random_bytes( 32 ) ); }
	public static function error( string $message ): \WP_Error { return new \WP_Error( 'lwfl', $message ); }
	public static function woo(): bool { return class_exists( 'WooCommerce' ); }
	public static function account(): string { return self::woo() && function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/' ); }
	public static function connections_url(): string { return self::woo() && function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'edit-account' ) : admin_url( 'admin.php?page=lwfl-connections' ); }
	public static function registration_open(): bool { return self::woo() ? 'yes' === get_option( 'woocommerce_enable_myaccount_registration' ) : ( ! is_multisite() && (bool) get_option( 'users_can_register' ) ); }
	public static function route( string $action, array $args = array() ): string { return self::query( array_merge( array( 'lwfl' => $action ), $args ), home_url( '/' ) ); }
	/** WordPress add_query_arg expects new values to be URL-encoded already. */
	public static function query( array $args, string $url ): string { return add_query_arg( array_map( static function ( $value ) { return rawurlencode( (string) $value ); }, $args ), $url ); }
	public static function redirect( string $url ): string {
		$url = wp_validate_redirect( $url, self::account() );
		$target = wp_parse_url( $url );
		$home = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $target ) || ( isset( $target['host'] ) && strtolower( $target['host'] ) !== strtolower( $home['host'] ) ) || isset( $target['user'] ) || isset( $target['pass'] ) || ( isset( $target['port'] ) && ( $target['port'] !== ( $home['port'] ?? 443 ) ) ) ) { return self::account(); }
		if ( isset( $target['query'] ) ) {
			parse_str( $target['query'], $query );
			if ( isset( $query['lwfl'] ) ) { return self::account(); }
		}
		return $url;
	}
	public static function no_cache(): void {
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
	}
	public static function crypto( string $value, bool $decrypt = false ): string {
		if ( ! function_exists( 'openssl_encrypt' ) ) { return ''; }
		$key = hash( 'sha256', wp_salt( 'auth' ) . 'lw-fast-login-v1', true );
		if ( $decrypt ) {
			$raw = base64_decode( $value, true );
			if ( ! is_string( $raw ) || strlen( $raw ) < 29 ) { return ''; }
			$result = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ), 'lwfl-v1' );
			return is_string( $result ) ? $result : '';
		}
		$iv = random_bytes( 12 );
		$tag = '';
		$result = openssl_encrypt( $value, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'lwfl-v1' );
		return false === $result ? '' : base64_encode( $iv . $tag . $result );
	}
	public static function http( string $url, array $args = array() ) {
		$response = wp_remote_request( $url, array_merge( array( 'timeout' => 15, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 131072, 'headers' => array( 'Accept' => 'application/json' ) ), $args ) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) { return self::error( __( 'The login provider is temporarily unavailable. Begin again in a moment.', 'lw-fast-login' ) ); }
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $data ) ? $data : self::error( __( 'The login provider returned an invalid response.', 'lw-fast-login' ) );
	}
	public static function cookie_name( string $id ): string { return 'lwfl_' . substr( hash( 'sha256', $id ), 0, 20 ); }
	public static function cookie( string $id, string $value, int $expires ): void {
		setcookie( self::cookie_name( $id ), $value, array( 'expires' => $expires, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
	}
	public static function browser( string $id ): string { return hash( 'sha256', self::input( self::cookie_name( $id ), $_COOKIE ) ); }
	public static function valid_id( string $id ): bool { return 1 === preg_match( '/^[a-f0-9]{64}$/D', $id ); }
}

final class Settings {
	public static function definitions(): array {
		return array(
			'facebook' => array( 'name' => 'Facebook', 'id' => 'App ID', 'secret' => 'App Secret', 'color' => '#1877F2', 'icon' => 'facebook.svg', 'console' => 'https://developers.facebook.com/apps/' ),
			'google' => array( 'name' => 'Google', 'id' => 'Client ID', 'secret' => 'Client' . ' Secret', 'color' => '#1F1F1F', 'icon' => 'google.svg', 'console' => 'https://console.cloud.google.com/apis/credentials' ),
		) + Providers::extension_definitions();
	}
	public static function available(): array {
		return self::definitions();
	}
	public static function icon_url( array $definition, bool $solid = false ): string {
		if ( $solid && ! empty( $definition['solid_icon_url'] ) ) { return $definition['solid_icon_url']; }
		return $definition['icon_url'] ?? LWFL_URL . 'assets/' . $definition['icon'];
	}
	public static function all(): array { $all = get_option( 'lwfl_settings', array() ); return is_array( $all ) ? $all : array(); }
	public static function provider( string $name ): array {
		$raw = self::all()[ $name ] ?? array();
		return array( 'id' => (string) ( $raw['id'] ?? '' ), 'secret' => Support::crypto( (string) ( $raw['secret'] ?? '' ), true ), 'enabled' => ! empty( $raw['enabled'] ), 'email_scope' => ! empty( $raw['email_scope'] ) );
	}
	public static function turnstile(): array {
		$raw = self::all()['turnstile'] ?? array();
		$raw = is_array( $raw ) ? $raw : array();
		return array( 'site_key' => (string) ( $raw['site_key'] ?? '' ), 'secret' => Support::crypto( (string) ( $raw['secret'] ?? '' ), true ), 'enabled' => ! empty( $raw['enabled'] ) );
	}
	public static function fingerprint( array $config ): string { return hash( 'sha256', $config['id'] . "\0" . $config['secret'] . "\0" . (int) ( $config['email_scope'] ?? false ) ); }
	public static function ready( string $name ): bool {
		if ( ! isset( self::available()[ $name ] ) || ! is_ssl() ) { return false; }
		$c = self::provider( $name );
		$tested = get_option( 'lwfl_test_' . $name, array() );
		return $c['enabled'] && '' !== $c['id'] && '' !== $c['secret'] && is_array( $tested ) && ( $tested['fingerprint'] ?? '' ) === self::fingerprint( $c ) && ( $tested['result'] ?? '' ) === 'pass';
	}
	public static function automatic(): bool { return (bool) ( self::all()['automatic'] ?? true ); }
	public static function button_style(): string { return 'solid' === ( self::all()['button_style'] ?? '' ) ? 'solid' : 'classic'; }
	/** A positive term ID selects a classic menu. Otherwise retain the original sidebar switch. */
	public static function menu_id(): int {
		$id = self::all()['menu_id'] ?? 0;
		return is_int( $id ) && $id > 0 ? $id : 0;
	}
	public static function mobile_design(): string {
		$design = self::all()['mobile_design'] ?? 'square-solid';
		return in_array( $design, array( 'square-outline', 'square-solid' ), true ) ? $design : 'square-solid';
	}
	public static function button_label( string $name, string $default ): string {
		$labels = self::all()['button_labels'] ?? array();
		$value = is_array( $labels ) ? ( $labels[ $name ] ?? '' ) : '';
		return is_string( $value ) && '' !== trim( $value ) ? $value : $default;
	}
	public static function placements(): array {
		$defaults = array( 'my_account' => true, 'checkout_form' => true, 'checkout_notice' => false, 'checkout_blocks' => false, 'mobile_menu' => true, 'wp_login' => true );
		$saved = self::all()['placements'] ?? array();
		if ( ! is_array( $saved ) ) { return $defaults; }
		foreach ( $defaults as $name => $default ) { $defaults[ $name ] = array_key_exists( $name, $saved ) ? ! empty( $saved[ $name ] ) : $default; }
		return $defaults;
	}
	public static function placement( string $name ): bool { return self::placements()[ $name ] ?? false; }
	public static function setting_checked( $value ): bool {
		return in_array( $value, array( true, 1, '1' ), true );
	}

	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$old = self::all();
		$placements = self::placements();
		$requested = isset( $input['placements'] ) && is_array( $input['placements'] ) ? $input['placements'] : array();
		foreach ( $placements as $name => $enabled ) { if ( array_key_exists( $name, $requested ) ) { $placements[ $name ] = self::setting_checked( $requested[ $name ] ); } }
		$out = array( 'automatic' => self::setting_checked( $input['automatic'] ?? null ), 'placements' => $placements );
		$out['menu_id'] = self::menu_id();
		if ( array_key_exists( 'menu_target', $input ) ) {
			$target = $input['menu_target'];
			$out['placements']['mobile_menu'] = 'woostify' === $target && Support::woo();
			$id = is_string( $target ) && preg_match( '/^[1-9][0-9]*$/D', $target ) ? (int) $target : 0;
			$menu = $id && (string) $id === $target ? get_term( $id, 'nav_menu' ) : null;
			$out['menu_id'] = $menu instanceof \WP_Term ? $id : 0;
		}
		$style = $input['button_style'] ?? ( $old['button_style'] ?? 'classic' );
		$out['button_style'] = 'solid' === $style ? 'solid' : 'classic';
		$mobile_design = $input['mobile_design'] ?? ( $old['mobile_design'] ?? 'square-solid' );
		$out['mobile_design'] = in_array( $mobile_design, array( 'square-outline', 'square-solid' ), true ) ? $mobile_design : 'square-solid';
		$labels = isset( $input['button_labels'] ) && is_array( $input['button_labels'] ) ? $input['button_labels'] : array();
		$previous_labels = isset( $old['button_labels'] ) && is_array( $old['button_labels'] ) ? $old['button_labels'] : array();
		$available = self::available();
		foreach ( array_merge( array_keys( $available ), array( 'email' ) ) as $name ) {
			$value = $labels[ $name ] ?? ( $previous_labels[ $name ] ?? '' );
			$value = is_string( $value ) ? trim( sanitize_text_field( $value ) ) : '';
			$out['button_labels'][ $name ] = strlen( $value ) <= 240 ? $value : '';
		}
		// Retain settings from earlier editions when saving the supported providers.
		if ( ! isset( $available['line'] ) ) {
			if ( isset( $old['line'] ) ) { $out['line'] = $old['line']; }
			if ( isset( $previous_labels['line'] ) ) { $out['button_labels']['line'] = $previous_labels['line']; }
		}
		foreach ( $available as $name => $def ) {
			// A settings page opened before the upgrade may omit a provider.
			if ( ! array_key_exists( $name, $input ) && isset( $old[ $name ] ) ) {
				$out[ $name ] = $old[ $name ];
				continue;
			}
			$value = isset( $input[ $name ] ) && is_array( $input[ $name ] ) ? $input[ $name ] : array();
			$id = isset( $value['id'] ) && is_string( $value['id'] ) ? trim( $value['id'] ) : '';
			if ( strlen( $id ) > 255 || ( '' !== $id && ! preg_match( '/^[a-zA-Z0-9._-]+$/D', $id ) ) ) { $id = ''; }
			$secret = isset( $value['secret'] ) && is_string( $value['secret'] ) ? trim( $value['secret'] ) : '';
			$stored = $old[ $name ]['secret'] ?? '';
			if ( self::setting_checked( $value['clear_secret'] ?? null ) || $id !== ( $old[ $name ]['id'] ?? '' ) ) { $stored = ''; }
			if ( '' !== $secret && strlen( $secret ) <= 4096 ) { $stored = Support::crypto( $secret ); }
			$out[ $name ] = array( 'id' => $id, 'secret' => $stored, 'enabled' => self::setting_checked( $value['enabled'] ?? null ), 'email_scope' => self::setting_checked( $value['email_scope'] ?? null ) );
		}
		$captcha = isset( $input['turnstile'] ) && is_array( $input['turnstile'] ) ? $input['turnstile'] : array();
		$site_key = isset( $captcha['site_key'] ) && is_string( $captcha['site_key'] ) ? trim( $captcha['site_key'] ) : '';
		if ( strlen( $site_key ) > 255 || ( '' !== $site_key && ! preg_match( '/^[a-zA-Z0-9._-]+$/D', $site_key ) ) ) { $site_key = ''; }
		$stored = $old['turnstile']['secret'] ?? '';
		if ( $site_key !== ( $old['turnstile']['site_key'] ?? '' ) || self::setting_checked( $captcha['clear_secret'] ?? null ) ) { $stored = ''; }
		$secret = isset( $captcha['secret'] ) && is_string( $captcha['secret'] ) ? trim( $captcha['secret'] ) : '';
		if ( '' !== $secret && strlen( $secret ) <= 255 ) { $stored = Support::crypto( $secret ); }
		$out['turnstile'] = array( 'site_key' => $site_key, 'secret' => $stored, 'enabled' => self::setting_checked( $captcha['enabled'] ?? null ) && '' !== $site_key && '' !== $stored );
		$extra = apply_filters( 'lwfl_extra_settings', array(), $input['pixel'] ?? null, $out['facebook']['id'] ?? '' );
		return $out + $extra;
	}
}
