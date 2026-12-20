<?php
namespace LWFL;
defined( 'ABSPATH' ) || exit;

final class Admin {
	public static function url(): string { return Support::woo() ? admin_url( 'admin.php?page=wc-settings&tab=lw_fast_login' ) : admin_url( 'options-general.php?page=lw-fast-login' ); }
	public static function hooks(): void {
		if ( Support::woo() ) {
			add_filter( 'woocommerce_settings_tabs_array', static function ( $tabs ) { if ( current_user_can( 'manage_options' ) ) { $tabs['lw_fast_login'] = 'LW fast login'; } return $tabs; }, 50 );
			add_action( 'woocommerce_after_settings_lw_fast_login', array( __CLASS__, 'reports' ), 9 );
			add_action( 'woocommerce_after_settings_lw_fast_login', array( __CLASS__, 'catalog' ) );
			add_action( 'woocommerce_settings_lw_fast_login', array( __CLASS__, 'render' ) );
			add_action( 'woocommerce_update_options_lw_fast_login', array( __CLASS__, 'save' ) );
		} else {
			add_action( 'admin_menu', static function () {
				add_options_page( 'LW fast login', 'LW fast login', 'manage_options', 'lw-fast-login', array( __CLASS__, 'standalone' ) );
				add_menu_page( __( 'Connected social accounts', 'lw-fast-login' ), __( 'Connected social accounts', 'lw-fast-login' ), 'read', 'lwfl-connections', array( __CLASS__, 'connections_page' ), 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="black" stroke-width="2" stroke-linecap="round"><circle cx="8" cy="7" r="4"/><path d="M2 20v-2a6 6 0 0 1 12 0v2M15 8h7m-3-3 3 3-3 3"/></svg>' ), 72 );
			} );
			add_action( 'admin_post_lwfl_save', array( __CLASS__, 'standalone_save' ) );
		}
		add_filter( 'plugin_action_links_' . plugin_basename( LWFL_FILE ), static function ( $links ) { array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'lw-fast-login' ) . '</a>' ); return $links; } );
		add_action( 'wp_ajax_lwfl_test_turnstile', array( __CLASS__, 'test_turnstile' ) );
		add_action( 'admin_enqueue_scripts', static function () {
			$page = Support::input( 'page' );
			if ( ( 'wc-settings' === $page && 'lw_fast_login' === Support::input( 'tab' ) ) || 'lw-fast-login' === $page ) {
				wp_enqueue_style( 'lwfl-admin', LWFL_URL . 'assets/admin.css', array(), LWFL_VERSION );
				wp_enqueue_script( 'lwfl-admin', LWFL_URL . 'assets/admin.js', array(), LWFL_VERSION, true );
				wp_localize_script( 'lwfl-admin', 'lwflAdminI18n', array(
					'places'        =>
				/* translators: %d: number of enabled login locations. */
				__( '%d locations selected', 'lw-fast-login' ),
					'buttonClassic' => __( 'Rounded outline with customizable text', 'lw-fast-login' ),
					'buttonSolid'   => __( 'Solid brand color with customizable text', 'lw-fast-login' ),
					'captchaOn'     => __( 'Built-in Turnstile is selected for email login and registration.', 'lw-fast-login' ),
					'captchaOff'    => __( 'Built-in Turnstile is off. Enable it to protect email login and registration.', 'lw-fast-login' ),
					'show'          => __( 'Show', 'lw-fast-login' ),
					'hide'          => __( 'Hide', 'lw-fast-login' ),
					'testMissing'   => __( 'Complete human verification first. If the widget is missing, reload the settings page.', 'lw-fast-login' ),
					'testRunning'   => __( 'Verifying with Cloudflare…', 'lw-fast-login' ),
					'testUnknown'   => __( 'The test result is unavailable. Try again.', 'lw-fast-login' ),
					'testNetwork'   => __( 'The test connection failed. Try again in a moment.', 'lw-fast-login' ),
				) );
			}
			if ( 'lwfl-connections' === $page ) { wp_enqueue_style( 'lwfl', LWFL_URL . 'assets/login.css', array(), LWFL_VERSION ); }
		} );
		add_action( 'delete_user', array( __CLASS__, 'delete_user' ) );
		add_filter( 'wp_privacy_personal_data_exporters', static function ( $exporters ) { $exporters['lwfl'] = array( 'exporter_friendly_name' => 'LW fast login', 'callback' => array( __CLASS__, 'export_data' ) ); return $exporters; } );
		add_filter( 'wp_privacy_personal_data_erasers', static function ( $erasers ) { $erasers['lwfl'] = array( 'eraser_friendly_name' => 'LW fast login', 'callback' => array( __CLASS__, 'erase_data' ) ); return $erasers; } );
		add_action( 'admin_init', static function () {
			if ( function_exists( 'wp_add_privacy_policy_content' ) ) { wp_add_privacy_policy_content( 'LW fast login', __( 'When you use social login, this site exchanges authentication data with the selected Facebook or Google service. It stores the provider name, an app-specific identifier, and your social account identifier to link your membership. New members provide an email address for notifications and account recovery. The site does not retain social access tokens or refresh tokens after login. If built-in Turnstile is enabled, Cloudflare loads the verification widget and validates the submitted token. You can unlink a social account on your connected accounts page or request erasure of your personal data.', 'lw-fast-login' ) . ' ' . __( 'This site stores the last recorded login method for each account.', 'lw-fast-login' ) ); }
		} );
	}
	public static function standalone(): void {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		echo '<div class="wrap lwfl-admin-page"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="lwfl_save">';
		self::render();
		echo '</form>';
		self::reports();
		self::catalog();
		echo '</div>';
	}
	public static function standalone_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to save these settings.', 'lw-fast-login' ) ); }
		check_admin_referer( 'lwfl_save', 'lwfl_nonce' );
		self::save();
		wp_safe_redirect( apply_filters( 'lwfl_settings_redirect', self::url() ) ); exit;
	}
	public static function connections_page(): void {
		if ( ! current_user_can( 'read' ) ) { return; }
		echo '<div class="wrap"><h1>' . esc_html__( 'Connected social accounts', 'lw-fast-login' ) . '</h1>';
		View::connections();
		echo '</div>';
	}
	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( Support::input( 'lwfl_nonce', $_POST ) ), 'lwfl_save' ) ) { return; }
		if ( ! isset( $_POST['lwfl_settings'] ) || ! is_array( $_POST['lwfl_settings'] ) ) { return; }
		// Settings::sanitize validates supported fields by type and preserves opaque credential bytes.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The field-specific sanitizer handles this form array.
		$settings = Settings::sanitize( wp_unslash( $_POST['lwfl_settings'] ) );
		update_option( 'lwfl_settings', $settings, false );
	}
	public static function test_turnstile(): void {
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( Support::input( 'nonce', $_POST ) ), 'lwfl_test_turnstile' ) ) {
			wp_send_json_error( array( 'message' => __( 'Verification permission has expired. Reload the settings page.', 'lw-fast-login' ) ), 403 );
		}
		$config = Settings::turnstile();
		if ( '' === $config['site_key'] || '' === $config['secret'] ) {
			wp_send_json_error( array( 'message' => __( 'Save the Site Key and Secret Key first.', 'lw-fast-login' ) ), 400 );
		}
		$passed = Captcha::verify_test();
		update_option( 'lwfl_turnstile_test', array( 'fingerprint' => self::turnstile_fingerprint( $config ), 'result' => $passed ? 'pass' : 'fail', 'tested_at' => time() ), false );
		$data = array( 'summary' => self::turnstile_summary( Settings::turnstile() ) );
		if ( $passed ) {
			$data['message'] = __( 'Test passed. The saved Turnstile keys complete verification.', 'lw-fast-login' );
			wp_send_json_success( $data );
		}
		$data['message'] = __( 'The test failed. Check your keys, allowed domains, and network connection, then try again.', 'lw-fast-login' );
		wp_send_json_error( $data, 400 );
	}
	private static function turnstile_fingerprint( array $config ): string { return hash( 'sha256', $config['site_key'] . "\0" . $config['secret'] ); }
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		wp_nonce_field( 'lwfl_save', 'lwfl_nonce' );
		$ready_count = 0;
		foreach ( array_keys( Settings::available() ) as $name ) { if ( Settings::ready( $name ) ) { ++$ready_count; } }
		echo '<div class="lwfl-settings"><header class="lwfl-settings-banner"><img src="' . esc_url( LWFL_URL . 'assets/settings-banner-2200x226.png' ) . '" alt="' . esc_attr__( 'LoveWoo Fast Login settings', 'lw-fast-login' ) . '" width="2200" height="226"><div class="lwfl-banner-mobile"><strong>LW fast login</strong></div></header>';
		echo '<div class="lwfl-status-row"><span class="lwfl-status-pill is-active">' . esc_html__( 'Plugin active', 'lw-fast-login' ) . '</span><span class="lwfl-status-pill is-platform">' . esc_html( Support::woo() ? __( 'WordPress / WooCommerce', 'lw-fast-login' ) : __( 'WordPress', 'lw-fast-login' ) ) . '</span><span class="lwfl-status-pill">' . esc_html( sprintf(
				/* translators: %1$d: number of ready providers. %2$d: number of supported providers. */
				__( 'Social login ready %1$d/%2$d', 'lw-fast-login' ), $ready_count, count( Settings::available() ) ) ) . '</span><span class="lwfl-status-version">' . ( defined( 'LWFL_PRIVATE_BETA' ) && LWFL_PRIVATE_BETA ? 'Beta · ' : '' ) . 'v' . esc_html( LWFL_VERSION ) . '</span></div>';
		if ( ! is_ssl() || ! function_exists( 'openssl_encrypt' ) ) { echo '<p class="lwfl-warning">' . esc_html__( 'Social login requires HTTPS and PHP OpenSSL. The native email and password form is still available.', 'lw-fast-login' ) . '</p>'; }
		if ( ! Support::woo() && ! Support::registration_open() ) {
			if ( is_multisite() ) { echo '<p class="lwfl-warning">' . esc_html__( 'Social signup for new members is unavailable on WordPress multisite. Existing subscribers can still sign in.', 'lw-fast-login' ) . '</p>'; }
			else { echo '<p class="lwfl-warning">' . esc_html__( 'Registration is closed. Go to', 'lw-fast-login' ) . ' <a href="' . esc_url( admin_url( 'options-general.php' ) ) . '">' . esc_html__( 'Settings → General', 'lw-fast-login' ) . '</a> ' . esc_html__( 'Enable “Anyone can register”. New users will be subscribers.', 'lw-fast-login' ) . '</p>'; }
		}
		echo '<div class="lwfl-settings-layout"><div class="lwfl-settings-main"><div class="lwfl-setting-list">';
		$providers = Settings::available();
		$summary = Providers::extension_definitions() ? implode( ', ', array_column( $providers, 'name' ) ) : __( 'Set up Facebook and Google login', 'lw-fast-login' );
		self::section_start( 'lwfl-services', __( 'Social login', 'lw-fast-login' ), $summary, sprintf(
				/* translators: %1$d: number of ready providers. %2$d: number of supported providers. */
				__( 'Ready %1$d/%2$d', 'lw-fast-login' ), $ready_count, count( $providers ) ), $ready_count > 0, true );
		foreach ( $providers as $provider => $def ) {
			$config = Settings::provider( $provider ); $saved = Settings::all()[ $provider ] ?? array();
			$tested = get_option( 'lwfl_test_' . $provider, array() );
			$result = is_array( $tested ) && ( $tested['fingerprint'] ?? '' ) === Settings::fingerprint( $config ) ? ( $tested['result'] ?? '' ) : '';
			$status = 'pass' === $result ? ( $config['enabled'] ? __( 'Verified and enabled', 'lw-fast-login' ) : __( 'Verified and disabled', 'lw-fast-login' ) ) : ( 'fail' === $result ? __( 'Verification incomplete', 'lw-fast-login' ) : __( 'Untested', 'lw-fast-login' ) );
			$prefix = 'lwfl-' . $provider;
			$status_class = 'pass' === $result ? ( $config['enabled'] ? ' is-ready' : ' is-tested' ) : ( 'fail' === $result ? ' is-warning' : ' is-idle' );
			echo '<details class="lwfl-provider lwfl-' . esc_attr( $provider ) . '"' . ( 'fail' === $result ? ' open' : '' ) . '><summary><img src="' . esc_url( Settings::icon_url( $def ) ) . '" alt="" width="28" height="28"><strong>' . esc_html( $def['name'] ) . '</strong><span class="lwfl-provider-status' . esc_attr( $status_class ) . '">' . esc_html( $status ) . '</span>';
			echo '<span class="lwfl-row-chevron" aria-hidden="true"></span></summary><div class="lwfl-provider-fields">';
			echo '<label class="lwfl-switch"><span>' . esc_html( sprintf(
				/* translators: %s: social login provider name. */
				__( 'Enable %s login', 'lw-fast-login' ), $def['name'] ) ) . '</span><input type="checkbox" role="switch" name="lwfl_settings[' . esc_attr( $provider ) . '][enabled]" value="1" ' . checked( $config['enabled'], true, false ) . '></label>';
			echo '<p><label for="' . esc_attr( $prefix . '-id' ) . '">' . esc_html( $def['id'] ) . '</label><input id="' . esc_attr( $prefix . '-id' ) . '" type="text" name="lwfl_settings[' . esc_attr( $provider ) . '][id]" value="' . esc_attr( $config['id'] ) . '" autocomplete="off" spellcheck="false" maxlength="255"></p>';
			echo '<p><label for="' . esc_attr( $prefix . '-secret' ) . '">' . esc_html( $def['secret'] ) . '</label><span class="lwfl-secret"><input id="' . esc_attr( $prefix . '-secret' ) . '" type="password" name="lwfl_settings[' . esc_attr( $provider ) . '][secret]" value="" autocomplete="new-password" placeholder="' . esc_attr( ! empty( $saved['secret'] ) ? __( 'Saved. Leave blank to keep the current value.', 'lw-fast-login' ) : '' ) . '"><button class="button lwfl-secret-toggle" type="button" aria-controls="' . esc_attr( $prefix . '-secret' ) . '" aria-label="' . esc_attr( sprintf(
				/* translators: %s: social login provider name. */
				__( 'Show %s Secret', 'lw-fast-login' ), $def['name'] ) ) . '" data-lwfl-hide-label="' . esc_attr( sprintf(
				/* translators: %s: social login provider name. */
				__( 'Hide %s Secret', 'lw-fast-login' ), $def['name'] ) ) . '" hidden>' . esc_html__( 'Show', 'lw-fast-login' ) . '</button></span></p>';
			if ( ! empty( $saved['secret'] ) ) { echo '<label class="lwfl-check lwfl-small"><input type="checkbox" name="lwfl_settings[' . esc_attr( $provider ) . '][clear_secret]" value="1">' . esc_html__( 'Clear the saved Secret', 'lw-fast-login' ) . '</label>'; }
			if ( ! empty( $def['email_scope'] ) ) {
				$label = $def['email_scope_label'] ?? null;
				$label = is_callable( $label ) ? $label() : __( 'Request email access', 'lw-fast-login' );
				echo '<label class="lwfl-check"><input type="checkbox" name="lwfl_settings[' . esc_attr( $provider ) . '][email_scope]" value="1" ' . checked( $config['email_scope'], true, false ) . '> ' . esc_html( $label ) . '</label>';
			}
			echo '<p><label for="' . esc_attr( $prefix . '-callback' ) . '">' . esc_html__( 'OAuth callback URL', 'lw-fast-login' ) . '</label><input id="' . esc_attr( $prefix . '-callback' ) . '" type="url" readonly value="' . esc_url( Providers::callback( $provider ) ) . '"></p>';
			echo '<div class="lwfl-actions"><a class="button" href="' . esc_url( Flow::start_url( $provider, 'test' ) ) . '">' . esc_html__( 'Test login', 'lw-fast-login' ) . '</a><a href="' . esc_url( $def['console'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open developer console ↗', 'lw-fast-login' ) . '</a></div></div></details>';
		}
		if ( ! isset( $providers['line'] ) ) {
			echo '<aside class="lwfl-provider-pro lwfl-provider-locked"><img src="' . esc_url( LWFL_URL . 'assets/LINE_Brand_icon.png' ) . '" alt="" width="30" height="30"><strong>LINE</strong><span class="lwfl-pro-badge">Pro</span><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg></aside>';
		}
		echo '<p class="description">' . esc_html__( 'Existing members can verify their email once to connect a social account automatically.', 'lw-fast-login' ) . '</p>';
		self::section_end();
		$placements = Settings::placements();
		if ( ! Support::woo() ) { $placements = array_intersect_key( $placements, array( 'wp_login' => true ) ); }
		$menus = wp_get_nav_menus();
		if ( ! is_array( $menus ) ) { $menus = array(); }
		$woostify = Support::woo() && ( function_exists( 'woostify_sidebar_menu_action' ) || 'woostify' === get_template() );
		$target = Settings::menu_id();
		if ( ! $target ) { $target = $woostify && Settings::placement( 'mobile_menu' ) ? 'woostify' : ''; }
		$placements['mobile_menu'] = 'woostify' === $target || in_array( $target, wp_list_pluck( $menus, 'term_id' ), true );
		$selected_count = count( array_filter( $placements ) );
		self::section_start( 'lwfl-placements', __( 'Display locations', 'lw-fast-login' ), sprintf(
				/* translators: %d: number of enabled login locations. */
				__( '%d locations selected', 'lw-fast-login' ), $selected_count ), $selected_count > 0 ? __( 'Choose locations', 'lw-fast-login' ) : __( 'Setup needed', 'lw-fast-login' ), false, false, 'placements' );
		if ( Support::woo() ) {
			echo '<div class="lwfl-place-group"><h4>' . esc_html__( 'WooCommerce · My Account', 'lw-fast-login' ) . '</h4>';
			self::placement_control( 'my_account', __( 'WooCommerce My Account login page', 'lw-fast-login' ) );
			echo '<div class="lwfl-place-child"><label class="lwfl-switch"><span>' . esc_html__( 'Use the compact LW login on My Account', 'lw-fast-login' ) . '</span><input type="checkbox" role="switch" name="lwfl_settings[automatic]" value="1" ' . checked( Settings::automatic(), true, false ) . '></label></div></div>';
			echo '<div class="lwfl-place-group"><h4>' . esc_html__( 'WooCommerce · Checkout', 'lw-fast-login' ) . '</h4>';
			self::placement_control( 'checkout_form', __( 'Inside the expanded checkout login form', 'lw-fast-login' ) );
			self::placement_control( 'checkout_notice', __( 'Separate checkout notice', 'lw-fast-login' ) );
			self::placement_control( 'checkout_blocks', __( 'Social login prompt above block checkout', 'lw-fast-login' ) );
			echo '<p class="description">' . esc_html__( 'Choose one placement for classic checkout: the expanded login form or the separate notice. Block checkout uses its own login prompt setting.', 'lw-fast-login' ) . '</p>';
			if ( Settings::placement( 'checkout_form' ) && 'yes' !== get_option( 'woocommerce_enable_checkout_login_reminder' ) ) { echo '<p class="lwfl-warning">' . esc_html__( 'The WooCommerce checkout login reminder is off, so customers may be unable to expand the login form.', 'lw-fast-login' ) . '</p>'; }
			echo '</div>';
		} else {
			echo '<input type="hidden" name="lwfl_settings[automatic]" value="' . esc_attr( Settings::automatic() ? '1' : '0' ) . '">';
		}
		echo '<div class="lwfl-place-group"><h4><label for="lwfl-menu-target">' . esc_html__( 'Mobile menu', 'lw-fast-login' ) . '</label></h4>';
		echo '<select id="lwfl-menu-target" name="lwfl_settings[menu_target]"><option value="">' . esc_html__( 'No automatic placement', 'lw-fast-login' ) . '</option>';
		if ( $woostify ) {
			echo '<option value="woostify"' . selected( $target, 'woostify', false ) . '>' . esc_html__( 'Below “Log in or register” in the Woostify sidebar', 'lw-fast-login' ) . '</option>';
		}
		foreach ( $menus as $menu ) {
			echo '<option value="' . esc_attr( $menu->term_id ) . '"' . selected( $target, $menu->term_id, false ) . '>' . esc_html( $menu->name ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Choose a classic WordPress menu to show icons at the end on screens up to 1024px wide.', 'lw-fast-login' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'For a custom location, use this shortcode at any screen width:', 'lw-fast-login' ) . ' <code>[lw_fast_login view="icons"]</code></p>';
		self::mobile_design_settings();
		echo '</div>';
		echo '<div class="lwfl-place-group"><h4>' . esc_html__( 'WordPress', 'lw-fast-login' ) . '</h4>';
		self::placement_control( 'wp_login', __( 'WordPress login and registration pages', 'lw-fast-login' ) );
		echo '</div><div class="lwfl-place-group"><h4>' . esc_html__( 'Custom pages and page builders', 'lw-fast-login' ) . '</h4><p>' . esc_html__( 'Full login area:', 'lw-fast-login' ) . ' <code>[lw_fast_login]</code></p><p>' . esc_html__( 'Social buttons only:', 'lw-fast-login' ) . ' <code>[lw_fast_login view="social"]</code></p><p class="description">' . esc_html__( 'Paste the shortcode into a Shortcode block or widget in your page builder. Place the full login area outside any existing form. Custom widgets that use neither shortcodes nor WooCommerce hooks need a separate integration.', 'lw-fast-login' ) . '</p></div>';
		self::section_end();
		self::button_settings();
		self::captcha_status();
		if ( has_action( 'lwfl_pixel_settings' ) ) {
			do_action( 'lwfl_pixel_settings' );
		} else {
			echo '<aside id="lwfl-pixels" class="lwfl-setting lwfl-pro-notice"><span class="lwfl-row-icon" aria-hidden="true"></span><strong>' . esc_html__( 'Meta pixel integration', 'lw-fast-login' ) . '</strong><span class="lwfl-pro-badge">Pro</span><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg></aside>';
		}
		echo '</div>';
		if ( ! Support::woo() ) { echo '<div class="lwfl-standalone-save">'; submit_button( __( 'Save settings', 'lw-fast-login' ) ); echo '</div>'; }
		echo '</div>';
		self::preview();
		echo '</div></div>';
	}
	public static function reports(): void {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		echo '<div class="lwfl-reports">';
		$totals = LoginStats::totals();
		$report = apply_filters( 'lwfl_login_report', array(), $totals );
		self::statistics( $totals, $report );
		self::diagnostics( $report['checks'] ?? array() );
		echo '</div>';
	}
	public static function catalog(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		include LWFL_DIR . 'templates/admin-catalog.php';
		echo '<footer class="lwfl-settings-footer"><div>' . esc_html__( 'Need help? Email support:', 'lw-fast-login' ) . ' <a href="mailto:info@lovewoo.tw">info@lovewoo.tw</a></div><div>' . esc_html__( 'For WordPress and WooCommerce member login. Checkout displays a sign-in prompt only.', 'lw-fast-login' ) . '</div><div>Copyright © LoveWoo. All rights reserved.</div></footer>';
	}
	public static function section_start( string $id, string $title, string $summary, string $badge, bool $ready, bool $open = false, string $summary_key = '' ): void {
		echo '<details id="' . esc_attr( $id ) . '" class="lwfl-setting"' . ( $open ? ' open' : '' ) . '><summary><span class="lwfl-row-icon' . ( $ready ? ' is-ready' : '' ) . '" aria-hidden="true"></span><span class="lwfl-row-main"><strong>' . esc_html( $title ) . '</strong><small' . ( $summary_key ? ' data-lwfl-summary="' . esc_attr( $summary_key ) . '"' : '' ) . '>' . esc_html( $summary ) . '</small></span><span class="lwfl-row-badge">' . esc_html( $badge ) . '</span><span class="lwfl-row-chevron" aria-hidden="true"></span></summary><div class="lwfl-setting-body">';
	}
	public static function section_end(): void { echo '</div></details>'; }
	private static function placement_control( string $name, string $label ): void {
		echo '<label class="lwfl-check"><input type="hidden" name="lwfl_settings[placements][' . esc_attr( $name ) . ']" value="0"><input type="checkbox" name="lwfl_settings[placements][' . esc_attr( $name ) . ']" value="1" ' . checked( Settings::placement( $name ), true, false ) . '> ' . esc_html( $label ) . '</label>';
	}
	private static function mobile_design_settings(): void {
		$choices = array(
			'square-outline' => __( 'Square · Outline', 'lw-fast-login' ),
			'square-solid' => __( 'Square · Solid', 'lw-fast-login' ),
		);
		echo '<fieldset class="lwfl-mobile-design"><legend>' . esc_html__( 'Mobile menu button style', 'lw-fast-login' ) . '</legend><p class="description">' . esc_html__( 'The menu and icon shortcode share this style. Screen readers announce each button label.', 'lw-fast-login' ) . '</p><div class="lwfl-mobile-design-options">';
		foreach ( $choices as $design => $label ) {
			$solid = str_ends_with( $design, '-solid' );
			echo '<label class="lwfl-mobile-design-option"><input type="radio" name="lwfl_settings[mobile_design]" value="' . esc_attr( $design ) . '" ' . checked( Settings::mobile_design(), $design, false ) . '><span class="lwfl-mobile-design-card"><strong>' . esc_html( $label ) . '</strong><span class="lwfl-mobile-design-sample">';
			foreach ( Settings::available() as $provider => $def ) {
				echo '<span class="lwfl-mobile-design-chip is-' . esc_attr( $provider ) . ( $solid ? ' is-solid' : '' ) . '"><img src="' . esc_url( Settings::icon_url( $def, $solid ) ) . '" alt="" width="20" height="20"></span>';
			}
			echo '</span></span></label>';
		}
		echo '</div></fieldset>';
	}
	private static function button_settings(): void {
		$style = Settings::button_style();
		$saved = Settings::all()['button_labels'] ?? array();
		$saved = is_array( $saved ) ? $saved : array();
		self::section_start( 'lwfl-buttons', __( 'Login buttons', 'lw-fast-login' ), 'solid' === $style ? __( 'Solid brand color with customizable text', 'lw-fast-login' ) : __( 'Rounded outline with customizable text', 'lw-fast-login' ), __( 'Live preview', 'lw-fast-login' ), false, false, 'buttons' );
		echo '<p class="description">' . esc_html__( 'The email button stays outlined to distinguish it from social buttons.', 'lw-fast-login' ) . '</p>';
		echo '<fieldset class="lwfl-button-styles"><legend>' . esc_html__( 'Button design', 'lw-fast-login' ) . '</legend><div class="lwfl-button-options">';
		foreach ( array( 'classic' => 'classic' === $style ? __( 'Rounded outline (current style)', 'lw-fast-login' ) : __( 'Rounded outline', 'lw-fast-login' ), 'solid' => __( 'Solid brand color', 'lw-fast-login' ) ) as $name => $title ) {
			echo '<label class="lwfl-button-option"><input type="radio" name="lwfl_settings[button_style]" value="' . esc_attr( $name ) . '" ' . checked( $style, $name, false ) . '><span class="lwfl-button-option-body"><strong>' . esc_html( $title ) . '</strong><span class="lwfl-button-preview' . ( 'solid' === $name ? ' is-solid' : '' ) . '"><img src="' . esc_url( LWFL_URL . 'assets/google.svg' ) . '" alt="" width="20" height="20"><span>' . esc_html__( 'Sign in with Google', 'lw-fast-login' ) . '</span></span></span></label>';
		}
		echo '</div></fieldset><div class="lwfl-button-labels"><h4>' . esc_html__( 'Button labels', 'lw-fast-login' ) . '</h4><p class="description">' . esc_html__( 'Leave blank to use the default label. This changes the button text only.', 'lw-fast-login' ) . '</p><div class="lwfl-button-label-grid">';
		$defaults = array();
		foreach ( Settings::available() as $name => $def ) { $defaults[ $name ] = sprintf(
				/* translators: %s: social login provider name. */
				__( 'Sign in with %s', 'lw-fast-login' ), $def['name'] ); }
		$defaults['email'] = Support::registration_open() ? __( 'Use email to sign in or register', 'lw-fast-login' ) : __( 'Sign in with email', 'lw-fast-login' );
		foreach ( $defaults as $name => $default ) {
			$title = 'email' === $name ? __( 'Email', 'lw-fast-login' ) : Settings::available()[ $name ]['name'];
			$value = is_string( $saved[ $name ] ?? null ) ? $saved[ $name ] : '';
			echo '<p><label for="lwfl-button-label-' . esc_attr( $name ) . '">' . esc_html( $title ) . '</label><input id="lwfl-button-label-' . esc_attr( $name ) . '" type="text" name="lwfl_settings[button_labels][' . esc_attr( $name ) . ']" data-lwfl-copy="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $default ) . '" maxlength="48"></p>';
		}
		echo '</div></div>';
		self::section_end();
	}
	private static function statistics( ?array $totals, array $report ): void {
		$summary = null === $totals
			? __( 'Statistics are unavailable. Check database permissions.', 'lw-fast-login' )
			: sprintf(
				/* translators: %s: formatted number of successful sign-ins. */
				__( 'Successful sign-ins in the last 30 days: %s', 'lw-fast-login' ), number_format_i18n( array_sum( $totals ) ) );
		echo '<details id="lwfl-statistics"><summary>' . esc_html__( 'Login statistics', 'lw-fast-login' ) . '</summary><p>' . esc_html( $summary ) . '</p>';
		if ( ! empty( $report['warning'] ) ) {
			echo '<p role="status"><strong>' . esc_html( $report['warning'] ) . '</strong></p>';
		}
		if ( null !== $totals || isset( $report['members'] ) ) {
			$columns = array();
			if ( isset( $report['member_label'] ) ) {
				$columns[ $report['member_label'] ] = $report['members'] ?? null;
			}
			$columns[ $report['login_label'] ?? __( 'Successful sign-ins', 'lw-fast-login' ) ] = $totals;
			echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Login method', 'lw-fast-login' ) . '</th>';
			foreach ( array_keys( $columns ) as $heading ) {
				echo '<th scope="col">' . esc_html( $heading ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( Settings::available() as $id => $service ) {
				echo '<tr><th scope="row">' . esc_html( $service['name'] ) . '</th>';
				foreach ( $columns as $values ) {
					echo '<td>' . ( null === $values ? '&mdash;' : esc_html( number_format_i18n( $values[ $id ] ?? 0 ) ) ) . '</td>';
				}
				echo '</tr>';
			}
			$note = $report['note'] ?? __( 'Counts include today and the preceding 29 days in the site time zone, starting from installation of this version. Only completed social sign-ins are counted.', 'lw-fast-login' );
			echo '</tbody></table><p class="description">' . esc_html( $note ) . '</p>';
		}
		echo '</details>';
	}

	private static function diagnostics( array $report_checks ): void {
		$https = is_ssl() && 'https' === wp_parse_url( home_url( '/' ), PHP_URL_SCHEME );
		$crypto = function_exists( 'openssl_encrypt' ) && function_exists( 'openssl_decrypt' ) && function_exists( 'openssl_verify' );
		$checks = array(
			array( 'HTTPS', $https ? __( 'Enabled', 'lw-fast-login' ) : __( 'Make sure the site uses HTTPS and WordPress recognizes the secure connection.', 'lw-fast-login' ), ! $https ),
			array( 'PHP OpenSSL', $crypto ? __( 'Available', 'lw-fast-login' ) : __( 'Enable PHP OpenSSL on your server.', 'lw-fast-login' ), ! $crypto ),
		);
		foreach ( Settings::available() as $id => $service ) {
			$config = Settings::provider( $id );
			$problem = false;
			if ( ! $config['enabled'] ) {
				$status = __( 'Disabled', 'lw-fast-login' );
			} elseif ( '' === $config['id'] || '' === $config['secret'] ) {
				$status = __( 'Credentials could not be read. Save the ID and Secret again.', 'lw-fast-login' );
				$problem = true;
			} elseif ( ! Settings::ready( $id ) ) {
				$status = __( 'Check HTTPS, compare the callback URL, and run the login test.', 'lw-fast-login' );
				$problem = true;
			} else {
				$status = __( 'Current credentials verified and enabled', 'lw-fast-login' );
			}
			$checks[] = array( $service['name'], $status, $problem, Providers::callback( $id ) );
		}
		$config = Settings::turnstile();
		$captcha_ok = self::turnstile_result( $config ) === 'pass';
		$status = __( 'Built-in verification is disabled', 'lw-fast-login' );
		if ( $config['enabled'] ) {
			$status = $captcha_ok ? __( 'Current keys passed the test', 'lw-fast-login' ) : __( 'Save both keys under Human verification and run a successful test.', 'lw-fast-login' );
		}
		$checks[] = array( 'Cloudflare Turnstile', $status, $config['enabled'] && ! $captcha_ok );
		$checks = apply_filters( 'lwfl_diagnostic_checks', array_merge( $checks, $report_checks ) );
		$issues = count( array_filter( array_column( $checks, 2 ) ) );
		$summary = $issues ? sprintf(
				/* translators: %d: number of settings that need attention. */
				__( '%d issues to review', 'lw-fast-login' ), $issues ) : __( 'Checks complete', 'lw-fast-login' );
		echo '<details id="lwfl-diagnostics"><summary>' . esc_html__( 'Setup diagnostics', 'lw-fast-login' ) . '</summary><p>' . esc_html( $summary ) . '</p><table class="widefat striped"><tbody>';
		foreach ( $checks as $check ) {
			echo '<tr><th scope="row">' . esc_html( $check[0] ) . '</th><td>' . esc_html( $check[1] );
			if ( isset( $check[3] ) ) {
				echo '<small>' . esc_html__( 'Callback URL', 'lw-fast-login' ) . ' <code>' . esc_html( $check[3] ) . '</code></small>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></details>';
	}

	private static function turnstile_result( array $config ): string {
		$test = get_option( 'lwfl_turnstile_test', array() );
		if ( '' === $config['site_key'] || '' === $config['secret'] || ! is_array( $test ) || ( $test['fingerprint'] ?? '' ) !== self::turnstile_fingerprint( $config ) ) {
			return '';
		}
		return (string) ( $test['result'] ?? '' );
	}

	private static function turnstile_summary( array $config ): array {
		$ready = $config['enabled'] && 'pass' === self::turnstile_result( $config );
		$label = __( 'Disabled', 'lw-fast-login' );
		if ( $config['enabled'] ) { $label = $ready ? __( 'Test passed', 'lw-fast-login' ) : __( 'Setup needed', 'lw-fast-login' ); }
		return array( 'ready' => $ready, 'label' => $label );
	}

	private static function captcha_status(): void {
		$config = Settings::turnstile(); $saved = Settings::all()['turnstile'] ?? array();
		$summary = self::turnstile_summary( $config );
		self::section_start( 'lwfl-captcha', __( 'Human verification', 'lw-fast-login' ), $config['enabled'] ? __( 'Built-in Turnstile is selected for email login and registration.', 'lw-fast-login' ) : __( 'Built-in Turnstile is off. Enable it to protect email login and registration.', 'lw-fast-login' ), $summary['label'], $summary['ready'], ( $config['enabled'] && '' === $config['secret'] ) || function_exists( 'cfturnstile_settings_redirect' ), 'captcha' );
		echo '<label class="lwfl-switch"><span>' . esc_html__( 'Enable built-in Cloudflare Turnstile', 'lw-fast-login' ) . '</span><input type="checkbox" role="switch" name="lwfl_settings[turnstile][enabled]" value="1" ' . checked( $config['enabled'], true, false ) . '></label>';
		echo '<p><label for="lwfl-turnstile-site">' . esc_html__( 'Site Key', 'lw-fast-login' ) . '</label><input id="lwfl-turnstile-site" type="text" name="lwfl_settings[turnstile][site_key]" value="' . esc_attr( $config['site_key'] ) . '" autocomplete="off" spellcheck="false" maxlength="255"></p>';
		echo '<p><label for="lwfl-turnstile-secret">' . esc_html__( 'Secret Key', 'lw-fast-login' ) . '</label><input id="lwfl-turnstile-secret" type="password" name="lwfl_settings[turnstile][secret]" value="" autocomplete="new-password" placeholder="' . esc_attr( ! empty( $saved['secret'] ) ? __( 'Saved. Leave blank to keep the current value.', 'lw-fast-login' ) : '' ) . '"></p>';
		if ( ! empty( $saved['secret'] ) ) { echo '<label class="lwfl-check lwfl-small"><input type="checkbox" name="lwfl_settings[turnstile][clear_secret]" value="1">' . esc_html__( 'Clear the saved Secret Key', 'lw-fast-login' ) . '</label>'; }
		self::turnstile_test_controls( $config );
		if ( $config['enabled'] && '' === $config['secret'] ) { echo '<p class="lwfl-warning">' . esc_html__( 'The Secret Key could not be read. Enter it again. Email login and registration reject requests until verification succeeds.', 'lw-fast-login' ) . '</p>'; }
		if ( function_exists( 'cfturnstile_settings_redirect' ) ) { echo '<p class="lwfl-warning">' . esc_html__( 'Simple CAPTCHA was detected. Forms it already protects use its verification. Password resets and other forms continue to follow its settings.', 'lw-fast-login' ) . '</p>'; }
		// This is a link to the provider's dashboard, not an external asset load.
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent
		echo '<p class="description">' . esc_html__( 'Create Turnstile keys in Cloudflare. Your DNS can stay where it is. You can leave this feature off and use another CAPTCHA plugin.', 'lw-fast-login' ) . ' <a href="' . esc_url( 'https://dash.cloudflare.com/?to=/:account/turnstile' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get keys ↗', 'lw-fast-login' ) . '</a></p>';
		self::section_end();
	}
	private static function preview(): void {
		$ready = array_filter( array_keys( Settings::available() ), array( 'LWFL\\Settings', 'ready' ) );
		$labels = array();
		foreach ( Settings::available() as $provider => $def ) {
			$labels[ $provider ] = Settings::button_label( $provider, sprintf(
				/* translators: %s: social login provider name. */
				__( 'Sign in with %s', 'lw-fast-login' ), $def['name'] ) );
		}
		$labels['email'] = Settings::button_label( 'email', Support::registration_open() ? __( 'Use email to sign in or register', 'lw-fast-login' ) : __( 'Sign in with email', 'lw-fast-login' ) );
		echo '<aside class="lwfl-live-preview" aria-label="' . esc_attr__( 'Live settings preview', 'lw-fast-login' ) . '"><div class="lwfl-preview-heading"><h3>' . esc_html__( 'Live preview', 'lw-fast-login' ) . '</h3><span>' . esc_html__( 'Synced with settings', 'lw-fast-login' ) . '</span></div><p>' . esc_html__( 'Change the button design, labels, or mobile menu style to see the result.', 'lw-fast-login' ) . '</p>';
		echo '<div class="lwfl-preview-tabs" role="tablist" aria-label="' . esc_attr__( 'Preview location', 'lw-fast-login' ) . '"><button id="lwfl-preview-tab-account" type="button" role="tab" aria-selected="true" aria-controls="lwfl-preview-account" tabindex="0" data-lwfl-preview-tab="account">' . ( Support::woo() ? esc_html__( 'My Account', 'lw-fast-login' ) : esc_html__( 'Sign in / Register', 'lw-fast-login' ) ) . '</button><button id="lwfl-preview-tab-mobile" type="button" role="tab" aria-selected="false" aria-controls="lwfl-preview-mobile" tabindex="-1" data-lwfl-preview-tab="mobile">' . esc_html__( 'Mobile menu', 'lw-fast-login' ) . '</button></div>';

		echo '<div id="lwfl-preview-account" class="lwfl-preview-account" data-lwfl-preview-style="' . esc_attr( Settings::button_style() ) . '" role="tabpanel" aria-labelledby="lwfl-preview-tab-account"><h4>' . esc_html__( 'Sign in / Register', 'lw-fast-login' ) . '</h4><p>' . esc_html__( 'Choose how to continue.', 'lw-fast-login' ) . '</p>';
		foreach ( $ready as $provider ) {
			$def = Settings::available()[ $provider ];
			echo '<div class="lwfl-preview-social is-' . esc_attr( $provider ) . '"><img class="lwfl-preview-outline-icon" src="' . esc_url( Settings::icon_url( $def ) ) . '" alt="" width="20" height="20"><span class="lwfl-preview-solid-icon" aria-hidden="true">';
			if ( 'facebook' === $provider ) { echo 'f'; }
			else { echo '<img src="' . esc_url( Settings::icon_url( $def, true ) ) . '" alt="" width="20" height="20">'; }
			echo '</span><span data-lwfl-preview-label="' . esc_attr( $provider ) . '">' . esc_html( $labels[ $provider ] ) . '</span></div>';
		}
		if ( ! $ready ) { echo '<p class="lwfl-preview-empty">' . esc_html__( 'Social providers have not been verified and enabled.', 'lw-fast-login' ) . '</p>'; }
		echo '<div class="lwfl-preview-email" data-lwfl-preview-label="email">' . esc_html( $labels['email'] ) . '</div></div>';
		echo '<div id="lwfl-preview-mobile" class="lwfl-preview-mobile" data-lwfl-preview-mobile="' . esc_attr( Settings::mobile_design() ) . '" role="tabpanel" aria-labelledby="lwfl-preview-tab-mobile" hidden><div class="lwfl-preview-mobile-head">' . esc_html__( 'Mobile menu', 'lw-fast-login' ) . '<span aria-hidden="true">×</span></div><div class="lwfl-preview-mobile-row">' . esc_html__( 'Member sign-in / registration', 'lw-fast-login' ) . '<span aria-hidden="true">›</span></div><div class="lwfl-preview-mobile-icons">';
		foreach ( $ready as $provider ) {
			$def = Settings::available()[ $provider ];
			echo '<span class="lwfl-preview-square is-' . esc_attr( $provider ) . '" aria-label="' . esc_attr( $def['name'] ) . '">';
			if ( ! empty( $def['solid_icon_url'] ) ) {
				echo '<img class="lwfl-preview-mobile-outline-icon" src="' . esc_url( Settings::icon_url( $def ) ) . '" alt="" width="24" height="24"><img class="lwfl-preview-mobile-solid-icon" src="' . esc_url( Settings::icon_url( $def, true ) ) . '" alt="" width="24" height="24">';
			} else {
				echo '<img src="' . esc_url( Settings::icon_url( $def ) ) . '" alt="" width="24" height="24">';
			}
			echo '</span>';
		}
		echo '</div></div>';

		echo '<p class="lwfl-preview-note">' . esc_html__( 'Social buttons appear for verified and enabled providers. Save settings to apply changes. This preview does not send login requests.', 'lw-fast-login' ) . '</p></aside>';
	}
	private static function turnstile_test_controls( array $config ): void {
		$ready = '' !== $config['site_key'] && '' !== $config['secret'];
		$last = get_option( 'lwfl_turnstile_test', array() );
		$last = is_array( $last ) ? $last : array();
		$result = self::turnstile_result( $config );
		$status = ! $ready ? __( 'Save both keys to continue.', 'lw-fast-login' ) : ( 'pass' === $result ? __( 'Last test passed. The currently saved keys were verified.', 'lw-fast-login' ) : ( 'fail' === $result ? __( 'The last test failed. Run the test again.', 'lw-fast-login' ) : __( 'Keys were saved and have not been tested.', 'lw-fast-login' ) ) );
		if ( in_array( $result, array( 'pass', 'fail' ), true ) && ! empty( $last['tested_at'] ) ) { $status .= ' ' . wp_date( 'Y-m-d H:i', (int) $last['tested_at'] ); }
		echo '<div class="lwfl-turnstile-test" data-lwfl-turnstile-test data-endpoint="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'lwfl_test_turnstile' ) ) . '">';
		echo '<p class="lwfl-test-status' . ( 'pass' === $result ? ' is-success' : ( 'fail' === $result ? ' is-error' : '' ) ) . '" data-lwfl-test-status role="status">' . esc_html( $status ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Save your keys, complete the human verification challenge, then run the test. The test checks the currently saved keys.', 'lw-fast-login' ) . '</p>';
		if ( $ready ) {
			echo Captcha::test_field(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- field escapes attributes.
			echo '<button class="button" type="button" data-lwfl-test-button>' . esc_html__( 'Test Turnstile settings', 'lw-fast-login' ) . '</button>';
		}
		echo '</div>';
	}
	public static function delete_user( int $id ): void { global $wpdb; $wpdb->delete( Store::table(), array( 'user_id' => $id ), array( '%d' ) ); do_action( 'lwfl_user_erased', $id ); }
	public static function export_data( string $email ): array {
		$user = get_user_by( 'email', $email ); $items = array();
		if ( $user ) { foreach ( Store::for_user( $user->ID ) as $row ) { $items[] = array( 'group_id' => 'lwfl', 'group_label' => 'LW fast login', 'item_id' => 'lwfl-' . $row['identity_key'], 'data' => array( array( 'name' => __( 'Login provider', 'lw-fast-login' ), 'value' => $row['provider'] ), array( 'name' => __( 'Provider user ID', 'lw-fast-login' ), 'value' => $row['subject'] ), array( 'name' => __( 'Connection time (UTC)', 'lw-fast-login' ), 'value' => $row['created_at'] ) ) ); } }
		return array( 'data' => $items, 'done' => true );
	}
	public static function erase_data( string $email ): array {
		$user = get_user_by( 'email', $email ); $rows = $user ? Store::for_user( $user->ID ) : array();
		if ( $user ) { self::delete_user( $user->ID ); }
		return array( 'items_removed' => ! empty( $rows ), 'items_retained' => false, 'messages' => array(), 'done' => true );
	}
}
