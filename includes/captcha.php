<?php
namespace LWFL;
defined( 'ABSPATH' ) || exit;

/** Optional Turnstile protection for native Email login and registration forms. */
final class Captcha {
	private const FIELD = 'lwfl_turnstile_response';
	public static function hooks(): void {
		add_action( 'woocommerce_login_form', array( __CLASS__, 'login_field' ) );
		add_action( 'woocommerce_register_form', array( __CLASS__, 'register_field' ) );
		add_filter( 'woocommerce_process_login_errors', array( __CLASS__, 'woo_login' ), 10, 3 );
		add_filter( 'woocommerce_process_registration_errors', array( __CLASS__, 'woo_register' ), 10, 4 );
		add_action( 'login_form', array( __CLASS__, 'login_field' ) );
		add_action( 'register_form', array( __CLASS__, 'register_field' ) );
		add_filter( 'login_form_middle', array( __CLASS__, 'login_middle' ) );
		add_filter( 'authenticate', array( __CLASS__, 'wp_login' ), PHP_INT_MAX );
		add_filter( 'registration_errors', array( __CLASS__, 'wp_register' ), PHP_INT_MAX );
	}
	public static function login_field(): void { echo self::field( 'login' ); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- field() escapes attributes.
	public static function register_field(): void { echo self::field( 'register' ); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- field() escapes attributes.
	public static function login_middle( string $html ): string { return $html . self::field( 'login' ); }
	public static function test_field(): string { return self::field( 'test', true ); }
	private static function field( string $action, bool $test = false ): string {
		$config = Settings::turnstile();
		if ( ( ! $test && ! $config['enabled'] ) || '' === $config['site_key'] ) { return ''; }
		$context = str_starts_with( current_filter(), 'woocommerce_' ) ? 'woo' : 'wp';
		if ( ! $test && self::simple_owns( $action, $context ) ) { return ''; }
		wp_enqueue_script( 'lwfl-turnstile-init', LWFL_URL . 'assets/turnstile.js', array(), LWFL_VERSION, true );
		// Cloudflare hosts its opt-in challenge client; it is part of the Turnstile service disclosed in readme.txt.
		// phpcs:ignore PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent
		wp_enqueue_script( 'lwfl-turnstile-api', 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=lwflTurnstileReady', array( 'lwfl-turnstile-init' ), null, array( 'strategy' => 'defer', 'in_footer' => true ) );
		return '<div class="lwfl-turnstile" data-lwfl-turnstile data-sitekey="' . esc_attr( $config['site_key'] ) . '" data-action="lwfl_' . esc_attr( $action ) . '"></div>';
	}
	public static function woo_login( $errors ) { return self::with_error( $errors, 'login', 'woo' ); }
	public static function woo_register( $errors ) { return self::with_error( $errors, 'register', 'woo' ); }
	public static function wp_login( $user ) {
		if ( 'wp-login.php' !== ( $GLOBALS['pagenow'] ?? '' ) || ! isset( $_POST['log'], $_POST['pwd'] ) ) { return $user; }
		if ( self::simple_owns( 'login', 'wp' ) ) { return $user; }
		return self::verify( 'login' ) ? $user : self::error();
	}
	public static function wp_register( $errors ) {
		if ( 'wp-login.php' !== ( $GLOBALS['pagenow'] ?? '' ) || ! isset( $_POST['user_login'], $_POST['user_email'] ) ) { return $errors; }
		return self::with_error( $errors, 'register' );
	}
	private static function with_error( $errors, string $action, string $context = 'wp' ) {
		if ( ! Settings::turnstile()['enabled'] || self::simple_owns( $action, $context ) || self::verify( $action ) ) { return $errors; }
		if ( ! $errors instanceof \WP_Error ) { $errors = new \WP_Error(); }
		$errors->add( 'lwfl_turnstile', __( 'Complete human verification and try again.', 'lw-fast-login' ) );
		return $errors;
	}
	/** Delegate only a known renderer/validator pair; activation alone is not protection. */
	private static function simple_owns( string $action, string $context ): bool {
		if ( ! function_exists( 'cfturnstile_check' ) || ! get_option( 'cfturnstile_key' ) || ! get_option( 'cfturnstile_secret' ) ) { return false; }
		// Simple exempts some other form submissions. Those fields must never turn
		// a native WordPress request into an unprotected cross-form submission.
		if ( isset( $_POST['edd_login_nonce'] ) || isset( $_POST['edd_register_nonce'] ) ) { return false; }
		if ( 'wp' === $context && ( isset( $_POST['woocommerce-login-nonce'] ) || isset( $_POST['woocommerce-register-nonce'] ) ) ) { return false; }
		$tested = get_option( 'cfturnstile_tested' );
		if ( ! empty( $tested ) && 'yes' !== $tested ) { return false; }
		$wp_login = false !== has_filter( 'authenticate', 'cfturnstile_wp_login_check' );
		if ( 'woo' === $context ) {
			if ( ! get_option( 'cfturnstile_woo_' . $action ) || false === has_action( 'woocommerce_' . $action . '_form', 'cfturnstile_field_woo_' . $action ) ) { return false; }
			if ( 'login' === $action ) {
				// The WP checker sometimes owns Woo login, but its login-page-only option skips Woo.
				return false !== has_filter( 'authenticate', 'cfturnstile_woo_login_check' ) || ( $wp_login && ! get_option( 'cfturnstile_login_only' ) );
			}
			return 'register' === $action && ! ( function_exists( 'is_checkout' ) && is_checkout() ) && false !== has_action( 'woocommerce_register_post', 'cfturnstile_woo_register_check' );
		}
		if ( ! get_option( 'cfturnstile_' . $action ) || false === has_action( $action . '_form', 'cfturnstile_field_' . $action ) ) { return false; }
		if ( 'login' === $action ) {
			return $wp_login && false !== has_filter( 'login_form_middle', 'cfturnstile_wp_login_form_field' );
		}
		return 'register' === $action && false !== has_filter( 'registration_errors', 'cfturnstile_wp_register_check' );
	}
	private static function error(): \WP_Error { return new \WP_Error( 'lwfl_turnstile', __( 'Complete human verification and try again.', 'lw-fast-login' ) ); }
	public static function verify( string $action ): bool { return self::validate( $action, false ); }
	public static function verify_test(): bool { return self::validate( 'test', true ); }
	private static function validate( string $action, bool $test ): bool {
		$config = Settings::turnstile();
		if ( ! $config['enabled'] && ! $test ) { return true; }
		$token = Support::input( self::FIELD, $_POST );
		if ( '' === $config['secret'] || '' === $token || strlen( $token ) > 2048 ) { return false; }
		// This HTTPS endpoint validates a challenge token and returns JSON, not executable assets.
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent
		$result = Support::http( 'https://challenges.cloudflare.com/turnstile/v0/siteverify', array( 'method' => 'POST', 'body' => array( 'secret' => $config['secret'], 'response' => $token ), 'timeout' => 8 ) );
		if ( is_wp_error( $result ) || true !== ( $result['success'] ?? false ) || ! is_string( $result['hostname'] ?? null ) || ! is_string( $result['action'] ?? null ) ) { return false; }
		$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		return is_string( $host ) && hash_equals( strtolower( $host ), strtolower( $result['hostname'] ) ) && hash_equals( 'lwfl_' . $action, $result['action'] );
	}
}
