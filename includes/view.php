<?php
namespace LWFL;
defined( 'ABSPATH' ) || exit;

final class View {
	private static int $instance = 0;
	public static function hooks(): void {
		add_shortcode( 'lw_fast_login', array( __CLASS__, 'shortcode' ) );
		add_filter( 'wp_nav_menu_items', array( __CLASS__, 'menu_items' ), 20, 2 );
		add_action( 'wp_enqueue_scripts', static function () {
			if ( Support::woo() && ( is_account_page() || is_checkout() ) ) { self::assets(); return; }
			if ( is_user_logged_in() ) { return; }
			$sidebar = Support::woo() && function_exists( 'woostify_sidebar_menu_action' ) && Settings::placement( 'mobile_menu' );
			if ( ( Settings::menu_id() || $sidebar ) && self::has_ready_provider() ) { self::styles(); }
		} );
		if ( Support::woo() ) {
			add_filter( 'wc_get_template', array( __CLASS__, 'template' ), 20, 2 );
			add_action( 'woocommerce_login_form_end', array( __CLASS__, 'extra_buttons' ) );
			add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'checkout_notice' ), 9 );
			add_action( 'woostify_sidebar_account_after', array( __CLASS__, 'mobile_menu_buttons' ) );
			add_action( 'woocommerce_after_edit_account_form', array( __CLASS__, 'connections' ) );
		}
		add_action( 'login_form', array( __CLASS__, 'wp_buttons' ) );
		add_action( 'register_form', array( __CLASS__, 'wp_buttons' ) );
	}
	public static function assets(): void {
		self::styles();
		wp_enqueue_script( 'lwfl', LWFL_URL . 'assets/login.js', array(), LWFL_VERSION, true );
		wp_localize_script( 'lwfl', 'lwflLoginI18n', array(
			'show' => __( 'Show', 'lw-fast-login' ),
			'hide' => __( 'Hide', 'lw-fast-login' ),
			'revealLabel' => __( 'Show password', 'lw-fast-login' ),
			'concealLabel' => __( 'Hide password', 'lw-fast-login' ),
		) );
	}
	private static function styles(): void {
		wp_enqueue_style( 'lwfl', LWFL_URL . 'assets/login.css', array(), LWFL_VERSION );
		do_action( 'lwfl_enqueue_login_styles' );
		if ( ( did_action( 'wp_head' ) || did_action( 'login_head' ) ) && ! wp_style_is( 'lwfl', 'done' ) ) { wp_print_styles( 'lwfl' ); }
	}
	public static function template( string $path, string $name ): string {
		return Support::woo() && Settings::placement( 'my_account' ) && Settings::automatic() && ! is_user_logged_in() && 'myaccount/form-login.php' === $name ? LWFL_DIR . 'templates/login.php' : $path;
	}
	public static function shortcode( $atts = array() ): string {
		$atts = shortcode_atts( array( 'view' => 'full' ), $atts, 'lw_fast_login' );
		if ( 'icons' === $atts['view'] ) { return self::icons(); }
		if ( is_user_logged_in() ) { return '<a href="' . esc_url( Support::woo() ? Support::account() : Support::connections_url() ) . '">' . esc_html__( 'Go to My Account', 'lw-fast-login' ) . '</a>'; }
		self::assets(); ob_start();
		if ( 'social' === $atts['view'] ) { echo '<div class="lwfl">'; self::buttons(); echo '</div>'; }
		elseif ( Support::woo() ) { echo '<div class="woocommerce">'; wc_print_notices(); self::login(); echo '</div>'; }
		else { self::login(); }
		return ob_get_clean();
	}
	public static function buttons( string $mode = 'login', string $return = '', bool $mobile = false ): void {
		$defs = Settings::available();
		$solid = $mobile ? str_ends_with( Settings::mobile_design(), '-solid' ) : 'solid' === Settings::button_style();
		$style = $solid ? ' lwfl-choice--solid' : '';
		echo '<div class="lwfl-choices">';
		foreach ( $defs as $provider => $def ) {
			if ( ! Settings::ready( $provider ) ) { continue; }
			$default = sprintf( 'link' === $mode ?
				/* translators: %s: social login provider name. */
				__( 'Connect %s', 'lw-fast-login' ) :
				/* translators: %s: social login provider name. */
				__( 'Sign in with %s', 'lw-fast-login' ), $def['name'] );
			$label = 'link' === $mode ? $default : Settings::button_label( $provider, $default );
			echo '<a class="lwfl-choice lwfl-' . esc_attr( $provider ) . esc_attr( $style ) . '" href="' . esc_url( Flow::start_url( $provider, $mode, $return ) ) . '"><img src="' . esc_url( Settings::icon_url( $def, $solid ) ) . '" alt="" width="24" height="24"><span>' . esc_html( $label ) . '</span></a>';
		}
		echo '</div>';
	}
	public static function extra_buttons(): void {
		if ( doing_action( 'lwfl_rendering' ) || ! empty( $GLOBALS['lwfl_rendering'] ) || is_user_logged_in() ) { return; }
		// Standard checkout login forms and manually preserved Woo forms retain their native lifecycle.
		$checkout = is_checkout() || doing_action( 'woocommerce_before_checkout_form' );
		if ( ! Settings::placement( $checkout ? 'checkout_form' : 'my_account' ) || ! self::has_ready_provider() ) { return; }
		self::assets(); echo '<div class="lwfl lwfl-inline">'; self::buttons( 'login', $checkout ? wc_get_checkout_url() : Support::account() ); echo '</div>';
	}
	public static function checkout_notice(): void {
		if ( is_user_logged_in() || ! Settings::placement( 'checkout_notice' ) || ! self::has_ready_provider() ) { return; }
		self::assets();
		echo '<section class="lwfl lwfl-checkout-notice" aria-label="' . esc_attr__( 'Quick social sign-in', 'lw-fast-login' ) . '"><p>' . esc_html__( 'Sign in with a social account to return to checkout.', 'lw-fast-login' ) . '</p>';
		self::buttons( 'login', wc_get_checkout_url() );
		echo '</section>';
	}
	public static function menu_items( $items, $args ) {
		$id = Settings::menu_id();
		if ( ! $id || is_admin() || is_user_logged_in() || empty( $args->menu ) || str_contains( $items, 'lwfl-mobile-menu' ) ) { return $items; }
		// WordPress may pass a term, ID, slug or name, including a resolved theme location.
		$menu = wp_get_nav_menu_object( $args->menu );
		if ( ! $menu || (int) ( $menu->term_id ?? 0 ) !== $id ) { return $items; }
		$buttons = self::icons();
		return '' === $buttons ? $items : $items . '<li class="menu-item lwfl-menu-item">' . $buttons . '</li>';
	}
	public static function mobile_menu_buttons(): void {
		if ( ! Settings::menu_id() && Settings::placement( 'mobile_menu' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in icons() and buttons().
			echo self::icons();
		}
	}
	private static function icons(): string {
		if ( is_user_logged_in() || ! self::has_ready_provider() ) { return ''; }
		ob_start();
		self::styles();
		echo '<div class="lwfl lwfl-mobile-menu" role="group" aria-label="' . esc_attr__( 'Quick social sign-in', 'lw-fast-login' ) . '">';
		self::buttons( 'login', Support::account(), true );
		echo '</div>';
		return ob_get_clean();
	}
	private static function has_ready_provider(): bool { foreach ( array_keys( Settings::available() ) as $provider ) { if ( Settings::ready( $provider ) ) { return true; } } return false; }
	public static function wp_buttons(): void { if ( ! Settings::placement( 'wp_login' ) || ! self::has_ready_provider() ) { return; } self::assets(); echo '<div class="lwfl lwfl-inline">'; self::buttons( 'login', Support::redirect( Support::input( 'redirect_to' ) ) ); echo '</div>'; }
	public static function login( string $return = '', bool $choices = true ): void {
		if ( ! Support::woo() ) { self::wordpress_form( $return, $choices ); return; }
		self::assets(); $instance = ++self::$instance;
		$choices = $choices && (bool) array_filter( array_keys( Settings::available() ), array( 'LWFL\\Settings', 'ready' ) );
		$prior_rendering = $GLOBALS['lwfl_rendering'] ?? false; $GLOBALS['lwfl_rendering'] = true;
		try { include LWFL_DIR . 'templates/form.php'; } finally { $GLOBALS['lwfl_rendering'] = $prior_rendering; }
	}
	private static function wordpress_form( string $return, bool $choices ): void {
		self::assets(); $prefix = 'lwfl-wp-' . ++self::$instance . '-';
		echo '<div class="lwfl lwfl-card lwfl-wp">';
		if ( $choices ) {
			echo '<h2>' . esc_html__( 'Sign in or create an account', 'lw-fast-login' ) . '</h2>';
			self::buttons( 'login', $return );
			echo '<div class="lwfl-separator">' . esc_html__( 'or', 'lw-fast-login' ) . '</div>';
		}
		echo '<h2>' . esc_html__( 'Email sign-in', 'lw-fast-login' ) . '</h2>';
		echo wp_login_form( array( 'echo' => false, 'form_id' => $prefix . 'form', 'id_username' => $prefix . 'username', 'id_password' => $prefix . 'password', 'id_remember' => $prefix . 'remember', 'redirect' => Support::redirect( $return ?: Support::account() ), 'remember' => false, 'label_username' => __( 'Email or username', 'lw-fast-login' ), 'label_log_in' => __( 'Sign in', 'lw-fast-login' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core renders escaped form markup.
		echo '<p class="lwfl-wp-links"><a href="' . esc_url( wp_lostpassword_url() ) . '">' . esc_html__( 'Forgot password?', 'lw-fast-login' ) . '</a>';
		if ( Support::registration_open() ) { echo '<a href="' . esc_url( wp_registration_url() ) . '">' . esc_html__( 'Register with email', 'lw-fast-login' ) . '</a>'; }
		echo '</p></div>';
	}
	public static function native_class(): string { return function_exists( 'wc_wp_theme_get_element_class_name' ) ? wc_wp_theme_get_element_class_name( 'button' ) : ''; }
	public static function message( string $message ): void { self::shell( static function () use ( $message ) { echo '<div class="lwfl lwfl-card"><p>' . esc_html( $message ) . '</p><a class="button" href="' . esc_url( Support::woo() ? Support::account() : wp_login_url() ) . '">' . esc_html__( 'Back to member sign-in', 'lw-fast-login' ) . '</a></div>'; } ); }
	public static function shell( callable $content ): void {
		self::assets(); status_header( 200 ); get_header(); echo '<main class="lwfl-page' . ( Support::woo() ? ' woocommerce' : '' ) . '">'; $content(); echo '</main>'; get_footer(); exit;
	}
	public static function completion( string $id, array $pending, string $error ): void {
		self::shell( static function () use ( $id, $pending, $error ) {
			$identity = $pending['identity'];
			if ( $error ) { echo '<div class="woocommerce-error" role="alert">' . esc_html( $error ) . '</div>'; }
			if ( function_exists( 'wc_print_notices' ) ) { wc_print_notices(); }
			if ( is_user_logged_in() ) {
				echo '<div class="lwfl lwfl-card"><h2>' . esc_html__( 'Confirm social account connection', 'lw-fast-login' ) . '</h2><p>' . esc_html( sprintf(
				/* translators: %1$s: social login provider. %2$s: signed-in member display name. */
				__( 'Connect %1$s to the currently signed-in account, “%2$s”.', 'lw-fast-login' ), Settings::available()[ $identity['provider'] ]['name'], wp_get_current_user()->display_name ) ) . '</p><form method="post">';
				self::pending_fields( $pending, 'link' ); wp_nonce_field( 'lwfl_confirm_link' );
				echo '<button class="button" type="submit">' . esc_html__( 'Confirm connection', 'lw-fast-login' ) . '</button></form></div>'; return;
			}
			$existing = is_email( $identity['email'] ) && email_exists( $identity['email'] );
			if ( $existing && 'password' === Support::input( 'method' ) ) {
				echo '<p class="lwfl-explanation">' . esc_html__( 'Sign in to your existing member account, then confirm the social account connection.', 'lw-fast-login' ) . '</p>';
				self::login( Support::route( 'complete', array( 'ticket' => $id ) ), false );
				echo '<p class="lwfl-explanation"><a href="' . esc_url( Support::route( 'complete', array( 'ticket' => $id ) ) ) . '">' . esc_html__( 'Verify by email instead', 'lw-fast-login' ) . '</a></p>'; return;
			}
			if ( ! $existing && ! Support::registration_open() ) { echo '<p>' . esc_html__( 'This site is not accepting new members. Sign in to your existing account to connect a social account.', 'lw-fast-login' ) . '</p>'; self::login( Support::route( 'complete', array( 'ticket' => $id ) ), false ); return; }
			echo '<div class="lwfl lwfl-card"><h2>' . esc_html( $existing ? __( 'Verify the existing account email', 'lw-fast-login' ) : __( 'Confirm your email', 'lw-fast-login' ) ) . '</h2><p>' . esc_html( $existing ? __( 'Verify once to connect your social account and sign in.', 'lw-fast-login' ) : __( 'Used for account recovery and member notifications.', 'lw-fast-login' ) ) . '</p><form method="post">';
			self::pending_fields( $pending, empty( $pending['code'] ) ? 'send' : 'verify' );
			if ( empty( $pending['code'] ) ) { echo '<label for="lwfl-email">Email</label><input id="lwfl-email" type="email" name="email" autocomplete="email" value="' . esc_attr( $identity['email'] ) . '" required>'; }
			else { echo '<p>' . esc_html__( 'We sent you an eight-digit verification code. Enter it to continue.', 'lw-fast-login' ) . '</p><label for="lwfl-code">' . esc_html__( 'Verification code', 'lw-fast-login' ) . '</label><input id="lwfl-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{8}" maxlength="8" required>'; }
			echo '<button class="button lwfl-submit" type="submit">' . esc_html( empty( $pending['code'] ) ? __( 'Send verification code', 'lw-fast-login' ) : __( 'Verify and continue', 'lw-fast-login' ) ) . '</button></form>';
			if ( ! empty( $pending['code'] ) ) { echo '<form method="post" class="lwfl-small">'; self::pending_fields( $pending, 'send' ); echo '<input type="hidden" name="email" value="' . esc_attr( $identity['email'] ) . '"><button class="lwfl-text" type="submit">' . esc_html__( 'Resend', 'lw-fast-login' ) . '</button></form>'; }
			if ( $existing ) { echo '<p class="lwfl-small"><a href="' . esc_url( Support::route( 'complete', array( 'ticket' => $id, 'method' => 'password' ) ) ) . '">' . esc_html__( 'Connect with your site password instead', 'lw-fast-login' ) . '</a></p>'; }
			echo '</div>';
		} );
	}
	private static function pending_fields( array $pending, string $step ): void { echo '<input type="hidden" name="csrf" value="' . esc_attr( $pending['csrf'] ) . '"><input type="hidden" name="lwfl_step" value="' . esc_attr( $step ) . '">'; }
	public static function connections(): void {
		self::assets();
		echo '<section class="lwfl lwfl-links"><h3>' . esc_html__( 'Connected social accounts', 'lw-fast-login' ) . '</h3>';
		$rows = Store::for_user( get_current_user_id() ); $linked = array();
		foreach ( $rows as $row ) {
			$def = Settings::definitions()[ $row['provider'] ] ?? null;
			$display_name = $def['name'] ?? strtoupper( $row['provider'] );
			if ( $def && $row['app_key'] === hash( 'sha256', Settings::provider( $row['provider'] )['id'] ) ) { $linked[] = $row['provider']; }
			echo '<details><summary>' . esc_html( $display_name ) . ' · ' . esc_html__( 'Connected', 'lw-fast-login' ) . '</summary><form method="post" action="' . esc_url( Support::route( 'unlink' ) ) . '">'; wp_nonce_field( 'lwfl_unlink' );
			echo '<input type="hidden" name="identity" value="' . esc_attr( $row['identity_key'] ) . '"><label for="lwfl-unlink-' . esc_attr( $row['identity_key'] ) . '">' . esc_html__( 'Confirm your site password to disconnect', 'lw-fast-login' ) . '</label><input type="password" id="lwfl-unlink-' . esc_attr( $row['identity_key'] ) . '" name="password" autocomplete="current-password" required><button class="button" type="submit">' . esc_html__( 'Disconnect', 'lw-fast-login' ) . '</button></form></details>';
		}
		foreach ( Settings::available() as $provider => $def ) {
			if ( ! in_array( $provider, $linked, true ) && Settings::ready( $provider ) ) { echo '<p><a href="' . esc_url( Flow::start_url( $provider, 'link' ) ) . '">' . esc_html( sprintf(
				/* translators: %s: social login provider name. */
				__( 'Connect %s', 'lw-fast-login' ), $def['name'] ) ) . '</a></p>'; }
		}
		do_action( 'lwfl_connection_controls' );
		echo '</section>';
	}
}
