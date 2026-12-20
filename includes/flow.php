<?php
namespace LWFL;
defined( 'ABSPATH' ) || exit;

final class Flow {
	public const LOGIN_CONTEXT_VERSION = 1;
	private static ?string $facebook_error = null;

	public static function hooks(): void {
		// WordPress can remove 'error' from the home-page callback during WP::parse_request().
		if ( 'callback' === Support::input( 'lwfl' ) && 'facebook' === Support::input( 'provider' ) ) {
			self::$facebook_error = isset( $_GET['error'] ) ? Support::input( 'error' ) : null;
		}
		add_action( 'template_redirect', array( __CLASS__, 'dispatch' ), 0 );
	}
	public static function start_url( string $provider, string $mode = 'login', string $return = '' ): string {
		$args = array( 'provider' => $provider, 'mode' => $mode, 'return' => Support::redirect( $return ?: Support::account() ) );
		if ( 'login' !== $mode ) { $args['_wpnonce'] = wp_create_nonce( 'lwfl_' . $mode . '_' . $provider ); }
		return Support::route( 'begin', $args );
	}
	public static function dispatch(): void {
		$action = Support::input( 'lwfl' );
		if ( ! in_array( $action, array( 'begin', 'callback', 'complete', 'unlink' ), true ) ) { return; }
		Support::no_cache();
		if ( ! is_ssl() || ! function_exists( 'openssl_encrypt' ) ) { View::message( __( 'Social login requires HTTPS and PHP OpenSSL. Use your existing username and password.', 'lw-fast-login' ) ); }
		if ( 'begin' === $action ) { self::begin(); }
		if ( 'callback' === $action ) { self::callback(); }
		if ( 'complete' === $action ) { self::complete(); }
		if ( 'unlink' === $action ) { self::unlink(); }
		exit;
	}
	private static function begin(): void {
		$provider = Support::input( 'provider' );
		$mode = Support::input( 'mode' ) ?: 'login';
		if ( ! isset( Settings::available()[ $provider ] ) || ! in_array( $mode, array( 'login', 'link', 'test' ), true ) || 'GET' !== Support::request_method() ) { View::message( __( 'Invalid login request.', 'lw-fast-login' ) ); }
		if ( 'login' !== $mode && ( ! is_user_logged_in() || ! wp_verify_nonce( sanitize_text_field( Support::input( '_wpnonce' ) ), 'lwfl_' . $mode . '_' . $provider ) ) ) { View::message( __( 'This action has expired. Reload the page and try again.', 'lw-fast-login' ) ); }
		if ( 'test' === $mode && ! current_user_can( 'manage_options' ) ) { View::message( __( 'You do not have permission to verify these settings.', 'lw-fast-login' ) ); }
		if ( 'login' === $mode && is_user_logged_in() ) { wp_safe_redirect( Support::account() ); exit; }
		if ( 'test' !== $mode && ! Settings::ready( $provider ) ) { View::message( __( 'This login method is disabled.', 'lw-fast-login' ) ); }
		$config = Settings::provider( $provider );
		if ( '' === $config['id'] || '' === $config['secret'] ) { View::message( __( 'Save the provider ID and Secret before running the login test.', 'lw-fast-login' ) ); }
		if ( ! Store::rate( 'begin' ) ) { View::message( __( 'Too many sign-in attempts. Try again in a moment.', 'lw-fast-login' ) ); }
		$id = Support::random(); $browser = Support::random();
		$state = array( 'provider' => $provider, 'mode' => $mode, 'uid' => get_current_user_id(), 'session' => hash( 'sha256', wp_get_session_token() ), 'browser' => hash( 'sha256', $browser ), 'fingerprint' => Settings::fingerprint( $config ), 'return' => Support::redirect( Support::input( 'return' ) ), 'nonce' => Support::random(), 'verifier' => Support::random(), 'expires' => time() + 600 );
		if ( 'login' === $mode ) {
			try {
				$state['context'] = apply_filters( 'lwfl_login_context', array(), $provider );
			} catch ( \Throwable $ignored ) {
				$state['context'] = array();
			}
		}
		self::save( $id, $state );
		Support::cookie( $id, $browser, $state['expires'] );
		if ( ! empty( $state['context'] ) ) {
			do_action( 'lwfl_before_authorization', $provider, $id, $state['context'] );
		}
		wp_redirect( Providers::authorization( $provider, $config, $state, $id ) ); // Fixed provider origins only.
		exit;
	}
	public static function save( string $id, array $value ): void { set_transient( 'lwfl_flow_' . hash( 'sha256', $id ), Support::crypto( wp_json_encode( $value ) ), max( 1, $value['expires'] - time() ) ); }
	public static function load( string $id ) {
		if ( ! Support::valid_id( $id ) ) { return Support::error( __( 'The login session has expired. Start again.', 'lw-fast-login' ) ); }
		$raw = get_transient( 'lwfl_flow_' . hash( 'sha256', $id ) );
		$value = is_string( $raw ) ? json_decode( Support::crypto( $raw, true ), true ) : null;
		if ( ! is_array( $value ) || ( $value['expires'] ?? 0 ) < time() || ! isset( $value['browser'] ) || ! hash_equals( $value['browser'], Support::browser( $id ) ) ) { return Support::error( __( 'Return to the original browser and begin signing in again.', 'lw-fast-login' ) ); }
		return $value;
	}
	public static function forget( string $id ): void { delete_transient( 'lwfl_flow_' . hash( 'sha256', $id ) ); Support::cookie( $id, '', time() - 3600 ); }
	public static function consume( string $id, string $provider ) {
		return Store::locked( 'flow:' . $id, static function () use ( $id, $provider ) {
			$state = self::load( $id );
			if ( is_wp_error( $state ) ) { return $state; }
			if ( ! isset( $state['mode'], $state['provider'] ) || $provider !== $state['provider'] || (int) $state['uid'] !== get_current_user_id() || ! hash_equals( $state['session'], hash( 'sha256', wp_get_session_token() ) ) || ! hash_equals( $state['fingerprint'], Settings::fingerprint( Settings::provider( $provider ) ) ) ) { return Support::error( __( 'The signed-in account or provider settings have changed. Start again.', 'lw-fast-login' ) ); }
			self::forget( $id );
			return $state;
		} );
	}
	private static function callback_error( string $provider, string $mode ): ?\WP_Error {
		if ( 'facebook' === $provider ) {
			$error = self::$facebook_error ?? ( isset( $_GET['error'] ) ? Support::input( 'error' ) : null );
			if ( null === $error && ! isset( $_GET['error_reason'] ) && ! isset( $_GET['error_code'] ) && ! isset( $_GET['error_description'] ) ) { return null; }
			// access_denied alone does not identify who denied the request.
			$cancelled = ! isset( $_GET['code'] ) && 'user_denied' === Support::input( 'error_reason' )
				&& ( null === $error || 'access_denied' === $error )
				&& ( ! isset( $_GET['error_code'] ) || '200' === Support::input( 'error_code' ) );
			if ( ! $cancelled ) { return Support::error( __( 'Facebook authorization was not completed. Try again or choose another method.', 'lw-fast-login' ) ); }
			if ( 'login' === $mode ) { return Support::error( __( 'Facebook sign-in cancelled. Try again or choose another method.', 'lw-fast-login' ) ); }
		} elseif ( ! Support::input( 'error' ) ) {
			return null;
		}
		return Support::error( __( 'Sign-in was cancelled. Choose another method or try again.', 'lw-fast-login' ) );
	}
	private static function callback(): void {
		if ( 'GET' !== Support::request_method() ) { View::message( __( 'Invalid callback method.', 'lw-fast-login' ) ); }
		$provider = Support::input( 'provider' );
		if ( ! isset( Settings::available()[ $provider ] ) ) { View::message( __( 'Unknown login provider.', 'lw-fast-login' ) ); }
		$state = self::consume( Support::input( 'state' ), $provider );
		if ( is_wp_error( $state ) ) { View::message( $state->get_error_message() ); }
		if ( 'test' !== $state['mode'] && ! Settings::ready( $provider ) ) { View::message( __( 'This login method has been disabled.', 'lw-fast-login' ) ); }
		$config = Settings::provider( $provider );
		$identity = self::callback_error( $provider, $state['mode'] ) ?? Providers::exchange( $provider, $config, $state, Support::input( 'code' ) );
		if ( 'test' === $state['mode'] ) {
			if ( ! current_user_can( 'manage_options' ) ) { View::message( __( 'You do not have permission to verify these settings.', 'lw-fast-login' ) ); }
			update_option( 'lwfl_test_' . $provider, array( 'fingerprint' => $state['fingerprint'], 'result' => is_wp_error( $identity ) ? 'fail' : 'pass', 'time' => time() ), false );
			wp_safe_redirect( Admin::url() ); exit;
		}
		if ( is_wp_error( $identity ) ) { View::message( $identity->get_error_message() ); }
		if ( 'link' === $state['mode'] ) {
			$result = Store::bind( $identity, get_current_user_id() );
			if ( is_wp_error( $result ) ) { View::message( $result->get_error_message() ); }
			if ( function_exists( 'wc_add_notice' ) ) { wc_add_notice( __( 'Social account connected.', 'lw-fast-login' ) ); }
			wp_safe_redirect( Support::connections_url() ); exit;
		}
		if ( ! empty( $state['context'] ) ) { $identity['context'] = $state['context']; }
		$user_id = Store::find( $identity );
		if ( $user_id ) { self::finish( $user_id, $state['return'], $identity ); }
		if ( ! empty( $identity['verified'] ) && is_email( $identity['email'] ) && ! email_exists( $identity['email'] ) ) {
			$result = self::register( $identity );
			if ( ! is_wp_error( $result ) ) { self::finish( $result, $state['return'], $identity ); }
		}
		// Keep only verified profile data; OAuth access/refresh/ID tokens are discarded.
		$ticket = Support::random(); $browser = Support::random();
		$pending = array( 'identity' => $identity, 'return' => $state['return'], 'fingerprint' => $state['fingerprint'], 'browser' => hash( 'sha256', $browser ), 'csrf' => Support::random(), 'expires' => time() + 900, 'attempts' => 0, 'sends' => 0, 'sent' => 0 );
		self::save( $ticket, $pending ); Support::cookie( $ticket, $browser, $pending['expires'] );
		wp_safe_redirect( Support::route( 'complete', array( 'ticket' => $ticket ) ) ); exit;
	}
	/** No email-only merge. New customer creation is serialized by identity and email. */
	public static function register( array $identity ) {
		if ( ! isset( Settings::available()[ $identity['provider'] ] ) || empty( $identity['verified'] ) || ! is_email( $identity['email'] ) || ! Support::registration_open() ) { return Support::error( __( 'Register and sign in with email, then connect your social account.', 'lw-fast-login' ) ); }
		return Store::locked( 'identity:' . Store::key( $identity ), static function () use ( $identity ) {
			$found = Store::find( $identity ); if ( $found ) { return $found; }
			return Store::locked( 'email:' . strtolower( $identity['email'] ), static function () use ( $identity ) {
				if ( email_exists( $identity['email'] ) ) { return Support::error( __( 'An account already uses this email. Sign in to that account before confirming the connection.', 'lw-fast-login' ) ); }
				if ( ! Support::registration_open() ) { return Support::error( __( 'Registration is closed on this site.', 'lw-fast-login' ) ); }
				$user_id = Support::woo() ? wc_create_new_customer( $identity['email'], '', '', array( 'display_name' => $identity['name'] ?: __( 'Member', 'lw-fast-login' ), 'role' => 'customer' ) ) : self::register_wordpress( $identity );
				if ( is_wp_error( $user_id ) ) { return $user_id; }
				$bound = Store::bind( $identity, $user_id );
				// A DB failure must not delete an account or auto-login without its binding.
				return is_wp_error( $bound ) ? $bound : $user_id;
			} );
		} );
	}
	private static function register_wordpress( array $identity ) {
		$email = $identity['email'];
		$login = 'lwfl_' . substr( Support::random(), 0, 20 );
		$errors = new \WP_Error();
		// Social registration has already proved the mailbox; only native Email forms need Turnstile.
		$skip_turnstile = static function () { return true; };
		if ( function_exists( 'cfturnstile_wp_register_check' ) ) { add_filter( 'cfturnstile_wp_register_checks', $skip_turnstile ); }
		try {
			do_action( 'register_post', $login, $email, $errors );
			$errors = apply_filters( 'registration_errors', $errors, $login, $email );
		} finally { remove_filter( 'cfturnstile_wp_register_checks', $skip_turnstile ); }
		if ( ! $errors instanceof \WP_Error ) { return Support::error( __( 'This site rejected the registration request.', 'lw-fast-login' ) ); }
		if ( $errors->has_errors() ) { return $errors; }
		$user_id = wp_insert_user( array( 'user_login' => $login, 'user_email' => $email, 'user_pass' => wp_generate_password( 32, true, true ), 'display_name' => $identity['name'] ?: __( 'Member', 'lw-fast-login' ), 'role' => 'subscriber' ) );
		if ( ! is_wp_error( $user_id ) ) { do_action( 'register_new_user', $user_id ); }
		return $user_id;
	}
	public static function authenticate( int $user_id, string $provider = '' ) {
		if ( '' !== $provider && ! isset( Settings::available()[ $provider ] ) ) { return Support::error( __( 'This login provider is unavailable.', 'lw-fast-login' ) ); }
		$user = get_user_by( 'id', $user_id );
		if ( ! $user || ( is_multisite() && ! is_user_member_of_blog( $user_id ) ) || ! array_intersect( array( 'customer', 'subscriber' ), $user->roles ) || user_can( $user, 'edit_posts' ) || user_can( $user, 'manage_options' ) || user_can( $user, 'manage_woocommerce' ) ) { return Support::error( __( 'Sign in to this account with your usual username and password.', 'lw-fast-login' ) ); }
		if ( ( class_exists( '\\Two_Factor_Core' ) && \Two_Factor_Core::get_enabled_providers_for_user( $user_id ) ) || class_exists( '\\WordfenceLS\\Controller_Users' ) ) { return Support::error( __( 'Use the site\'s usual login to complete security verification.', 'lw-fast-login' ) ); }
		$allowed = apply_filters( 'lwfl_authenticate_user', $user, $user_id );
		if ( is_wp_error( $allowed ) ) { return $allowed; }
		if ( ! $allowed instanceof \WP_User || $allowed->ID !== $user_id ) { return Support::error( __( 'This site does not currently allow this sign-in method.', 'lw-fast-login' ) ); }
		$checked = apply_filters( 'wp_authenticate_user', $user, '' );
		if ( is_wp_error( $checked ) ) { return $checked; }
		if ( ! $checked instanceof \WP_User || $checked->ID !== $user_id ) { return Support::error( __( 'This site rejected the sign-in request.', 'lw-fast-login' ) ); }
		// Keep the native authenticate chain, spam checks, wp_login and Woo session handlers.
		$accept = static function ( $result ) use ( $user ) { return null === $result ? $user : $result; };
		$guard = static function ( $result ) use ( $user_id ) { return is_wp_error( $result ) || ( $result instanceof \WP_User && $result->ID === $user_id ) ? $result : Support::error( __( 'This site rejected the sign-in request.', 'lw-fast-login' ) ); };
		// This OAuth/Email-verified path has no Turnstile widget; preserve the CAPTCHA check on normal password forms.
		$skip_turnstile = static function () { return true; };
		add_filter( 'authenticate', $accept, 9 );
		add_filter( 'authenticate', $guard, PHP_INT_MAX );
		if ( function_exists( 'cfturnstile_wp_login_check' ) ) { add_filter( 'cfturnstile_wp_login_checks', $skip_turnstile ); }
		try { $signed_in = wp_signon( array( 'user_login' => $user->user_login, 'user_password' => '', 'remember' => false ), is_ssl() ); }
		finally {
			remove_filter( 'authenticate', $accept, 9 );
			remove_filter( 'authenticate', $guard, PHP_INT_MAX );
			remove_filter( 'cfturnstile_wp_login_checks', $skip_turnstile );
		}
		if ( $signed_in instanceof \WP_User ) {
			LoginStats::record( $provider );
		}
		return $signed_in;
	}
	/** Only the verified callback and consumed email challenge enter this path. */
	private static function verified_login( int $user_id, array $identity ) {
		$provider = $identity['provider'];
		$mark = null;
		try {
			$mark = apply_filters( 'lwfl_login_session_marker', null, $user_id, $provider, Store::key( $identity ), $identity['context'] ?? array() );
			if ( ! $mark instanceof \Closure ) { $mark = null; }
		} catch ( \Throwable $ignored ) {
			// An optional integration cannot block sign-in.
		}
		if ( $mark ) { add_filter( 'attach_session_information', $mark, 10, 2 ); }
		try {
			$result = self::authenticate( $user_id, $provider );
		} finally {
			if ( $mark ) { remove_filter( 'attach_session_information', $mark ); }
		}
		if ( $result instanceof \WP_User && $user_id === $result->ID ) {
			try {
				// Public event carries only the provider slug. Never expose the profile or token.
				do_action( 'lwfl_social_login_succeeded', $provider );
			} catch ( \Throwable $ignored ) {
				// An optional listener must not interrupt a successful sign-in.
			}
		}
		return $result;
	}
	private static function finish( int $user_id, string $return, array $identity ): void {
		$result = self::verified_login( $user_id, $identity );
		if ( is_wp_error( $result ) ) { View::message( $result->get_error_message() ); }
		wp_safe_redirect( Support::redirect( $return ) ); exit;
	}
	private static function complete(): void {
		$id = Support::input( 'ticket' ); $pending = self::load( $id );
		if ( is_wp_error( $pending ) || ! isset( $pending['identity'] ) ) { View::message( __( 'The login session has expired. Start again.', 'lw-fast-login' ) ); }
		$provider = $pending['identity']['provider'];
		if ( ! Settings::ready( $provider ) || ! hash_equals( $pending['fingerprint'], Settings::fingerprint( Settings::provider( $provider ) ) ) ) { View::message( __( 'Login settings have changed. Start again.', 'lw-fast-login' ) ); }
		$error = '';
		if ( 'POST' === Support::request_method() && Support::input( 'lwfl_step', $_POST ) ) {
			$result = self::complete_step( $id );
			if ( is_wp_error( $result ) ) { $error = $result->get_error_message(); }
			elseif ( ! empty( $result['linked'] ) ) { if ( function_exists( 'wc_add_notice' ) ) { wc_add_notice( __( 'Social account connected.', 'lw-fast-login' ) ); } wp_safe_redirect( Support::redirect( $result['return'] ) ); exit; }
			elseif ( isset( $result['user_id'] ) ) { self::finish( $result['user_id'], $result['return'], $pending['identity'] ); }
			$pending = self::load( $id );
			if ( is_wp_error( $pending ) ) { View::message( $pending->get_error_message() ); }
		}
		View::completion( $id, $pending, $error );
	}
	/** One browser-bound, CSRF-checked transition, shared by every completion POST. */
	public static function complete_step( string $id ) {
		return Store::locked( 'complete:' . $id, static function () use ( $id ) {
			$p = self::load( $id );
			if ( is_wp_error( $p ) ) { return $p; }
			if ( ! isset( Settings::available()[ $p['identity']['provider'] ] ) ) { return Support::error( __( 'This login provider is unavailable.', 'lw-fast-login' ) ); }
			if ( ! hash_equals( $p['csrf'], Support::input( 'csrf', $_POST ) ) ) { return Support::error( __( 'This form has expired. Start again.', 'lw-fast-login' ) ); }
			$step = Support::input( 'lwfl_step', $_POST );
			if ( 'link' === $step ) {
				if ( ! is_user_logged_in() || ! wp_verify_nonce( sanitize_text_field( Support::input( '_wpnonce', $_POST ) ), 'lwfl_confirm_link' ) ) { return Support::error( __( 'Sign in to your existing account first, then confirm the connection.', 'lw-fast-login' ) ); }
				$bound = Store::bind( $p['identity'], get_current_user_id() );
				if ( is_wp_error( $bound ) ) { return $bound; }
				self::forget( $id ); return array( 'linked' => true, 'return' => $p['return'] );
			}
			if ( 'send' === $step ) {
				$email = sanitize_email( Support::input( 'email', $_POST ) );
				if ( ! is_email( $email ) || $p['sends'] >= 3 || $p['sent'] > time() - 60 || ! Store::rate( 'email', 5 ) ) { return Support::error( __( 'Check the email address or wait one minute before sending another code.', 'lw-fast-login' ) ); }
				$code = (string) random_int( 10000000, 99999999 );
				$p['identity']['email'] = $email; $p['identity']['verified'] = false;
				$p['code'] = hash_hmac( 'sha256', $code, $p['csrf'] ); $p['sent'] = time(); ++$p['sends']; $p['attempts'] = 0;
				// A newly issued code must outlive the original pending ticket and its browser cookie.
				$p['expires'] = max( $p['expires'], $p['sent'] + 600 );
				self::save( $id, $p );
				Support::cookie( $id, Support::input( Support::cookie_name( $id ), $_COOKIE ), $p['expires'] );
				$sent = wp_mail( $email, __( 'Verify your email for member login', 'lw-fast-login' ), sprintf(
				/* translators: %s: one-time verification code. */
				__( "Your verification code is %s.\nReturn to the site to enter it within 10 minutes. If you did not request this code, you can ignore this email.", 'lw-fast-login' ), $code ) );
				return $sent ? $p : Support::error( __( 'Verification email could not be sent. Try again in a moment.', 'lw-fast-login' ) );
			}
			if ( 'verify' === $step ) {
				if ( empty( $p['code'] ) || $p['attempts'] >= 5 || $p['sent'] < time() - 600 ) { return Support::error( __( 'The verification code has expired. Start again.', 'lw-fast-login' ) ); }
				++$p['attempts']; self::save( $id, $p );
				if ( ! hash_equals( $p['code'], hash_hmac( 'sha256', Support::input( 'code', $_POST ), $p['csrf'] ) ) ) { return Support::error( __( 'The verification code is incorrect.', 'lw-fast-login' ) ); }
				$p['identity']['verified'] = true;
				$existing = email_exists( $p['identity']['email'] );
				if ( $existing ) {
					return Store::locked( 'identity:' . Store::key( $p['identity'] ), static function () use ( $id, $p, $existing ) {
						$owner = Store::find( $p['identity'] );
						if ( $owner && $owner !== $existing ) { return Support::error( __( 'This social account is connected to another member.', 'lw-fast-login' ) ); }
						$bound = Store::bind( $p['identity'], $existing );
						if ( is_wp_error( $bound ) ) { return $bound; }
						$login = self::verified_login( $existing, $p['identity'] );
						if ( is_wp_error( $login ) ) {
							if ( ! $owner && ! Store::remove( Store::key( $p['identity'] ), $existing ) ) { return Support::error( __( 'The social account could not be connected. Contact the site administrator.', 'lw-fast-login' ) ); }
							return $login;
						}
						self::forget( $id );
						return array( 'linked' => true, 'return' => $p['return'] );
					} );
				}
				$registered = self::register( $p['identity'] );
				if ( is_wp_error( $registered ) ) { return $registered; }
				self::forget( $id ); return array( 'user_id' => $registered, 'return' => $p['return'] );
			}
			return Support::error( __( 'Invalid action.', 'lw-fast-login' ) );
			} );
	}

	private static function unlink(): void {
		if ( 'POST' !== Support::request_method() || ! is_user_logged_in() || ! wp_verify_nonce( sanitize_text_field( Support::input( '_wpnonce', $_POST ) ), 'lwfl_unlink' ) ) { View::message( __( 'Invalid account disconnect request.', 'lw-fast-login' ) ); }
		// Confirm control of the native password before removing a recovery route.
		$user = wp_get_current_user();
		if ( ! wp_check_password( Support::input( 'password', $_POST ), $user->user_pass, $user->ID ) ) { View::message( __( 'Enter the correct password for this site. If you have not set a password, use the password reset link first.', 'lw-fast-login' ) ); }
		Store::remove( Support::input( 'identity', $_POST ), $user->ID );
		wp_safe_redirect( Support::connections_url() ); exit;
	}
}
