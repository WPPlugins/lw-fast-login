<?php
namespace LWFL;
defined( 'ABSPATH' ) || exit;
$lwfl_prefix = 'lwfl-' . $instance . '-';
$lwfl_registration = 'yes' === get_option( 'woocommerce_enable_myaccount_registration' );
$lwfl_register_request = isset( $_POST['register'], $_POST['woocommerce-register-nonce'] )
	&& wp_verify_nonce( sanitize_text_field( Support::input( 'woocommerce-register-nonce', $_POST ) ), 'woocommerce-register' );
$lwfl_login_request = isset( $_POST['login'], $_POST['woocommerce-login-nonce'] )
	&& wp_verify_nonce( sanitize_text_field( Support::input( 'woocommerce-login-nonce', $_POST ) ), 'woocommerce-login' );
$lwfl_initial = $lwfl_register_request && $lwfl_registration ? 'register' : ( $lwfl_login_request || ! $choices ? 'email' : 'choices' );
$lwfl_button_class = 'woocommerce-button button ' . self::native_class();
do_action( 'woocommerce_before_customer_login_form' );
?>
<div class="lwfl lwfl-card" data-lwfl data-initial="<?php echo esc_attr( $lwfl_initial ); ?>">
	<?php if ( $choices ) : ?>
	<div data-panel="choices">
		<h2><?php esc_html_e( 'Sign in or create an account', 'lw-fast-login' ); ?></h2>
		<p class="lwfl-sub"><?php esc_html_e( 'Continue with an account you already use.', 'lw-fast-login' ); ?></p>
		<?php self::buttons( 'login', $return ); ?>
		<?php if ( $lwfl_registration ) : ?><p class="lwfl-note"><?php esc_html_e( 'Create an account on your first sign-in', 'lw-fast-login' ); ?></p><?php endif; ?>
		<div class="lwfl-separator"><?php esc_html_e( 'or', 'lw-fast-login' ); ?></div>
		<button type="button" class="lwfl-choice lwfl-email" data-target="email" aria-controls="<?php echo esc_attr( $lwfl_prefix . 'email' ); ?>" hidden><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg><span><?php echo esc_html( Settings::button_label( 'email', $lwfl_registration ? __( 'Use email to sign in or register', 'lw-fast-login' ) : __( 'Sign in with email', 'lw-fast-login' ) ) ); ?></span></button>
	</div>
	<?php endif; ?>
	<div data-email-header hidden>
		<?php if ( $choices ) : ?><button type="button" class="lwfl-text lwfl-back" data-target="choices" hidden><?php esc_html_e( '← Other ways to sign in', 'lw-fast-login' ); ?></button><?php endif; ?>
		<h2><?php echo esc_html( $lwfl_registration ? __( 'Sign in or register with email', 'lw-fast-login' ) : __( 'Email sign-in', 'lw-fast-login' ) ); ?></h2>
		<?php if ( $lwfl_registration ) : ?>
		<div class="lwfl-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Email login and registration', 'lw-fast-login' ); ?>">
			<button type="button" role="tab" id="<?php echo esc_attr( $lwfl_prefix . 'tab-email' ); ?>" data-target="email" aria-controls="<?php echo esc_attr( $lwfl_prefix . 'email' ); ?>" aria-selected="true"><?php esc_html_e( 'Sign in', 'lw-fast-login' ); ?></button>
			<button type="button" role="tab" id="<?php echo esc_attr( $lwfl_prefix . 'tab-register' ); ?>" data-target="register" aria-controls="<?php echo esc_attr( $lwfl_prefix . 'register' ); ?>" aria-selected="false" tabindex="-1"><?php esc_html_e( 'Register', 'lw-fast-login' ); ?></button>
		</div>
		<?php endif; ?>
	</div>
	<div data-panel="email" id="<?php echo esc_attr( $lwfl_prefix . 'email' ); ?>">
		<h2 data-form-heading><?php esc_html_e( 'Email sign-in', 'lw-fast-login' ); ?></h2>
		<form class="woocommerce-form woocommerce-form-login login" method="post">
			<?php do_action( 'woocommerce_login_form_start' ); ?>
			<p class="form-row form-row-wide"><label for="<?php echo esc_attr( $lwfl_prefix . 'username' ); ?>"><?php esc_html_e( 'Email or username', 'lw-fast-login' ); ?></label><input class="woocommerce-Input input-text" id="<?php echo esc_attr( $lwfl_prefix . 'username' ); ?>" name="username" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" value="<?php echo esc_attr( $lwfl_login_request ? Support::input( 'username', $_POST ) : '' ); ?>" required></p>
			<div class="form-row form-row-wide"><label for="<?php echo esc_attr( $lwfl_prefix . 'password' ); ?>"><?php esc_html_e( 'Password', 'lw-fast-login' ); ?></label><div class="lwfl-password"><input class="input-text" id="<?php echo esc_attr( $lwfl_prefix . 'password' ); ?>" name="password" type="password" autocomplete="current-password" required><button class="lwfl-show" type="button" data-password="<?php echo esc_attr( $lwfl_prefix . 'password' ); ?>" aria-label="<?php esc_attr_e( 'Show password', 'lw-fast-login' ); ?>" aria-pressed="false" hidden><?php esc_html_e( 'Show', 'lw-fast-login' ); ?></button></div></div>
			<?php do_action( 'woocommerce_login_form' ); echo wp_kses( str_replace( ' id="', ' id="' . $lwfl_prefix, wp_nonce_field( 'woocommerce-login', 'woocommerce-login-nonce', true, false ) ), array( 'input' => array( 'type' => true, 'id' => true, 'name' => true, 'value' => true ) ) ); ?>
			<?php if ( $return ) : ?><input type="hidden" name="redirect" value="<?php echo esc_url( $return ); ?>"><?php endif; ?>
			<button type="submit" class="<?php echo esc_attr( $lwfl_button_class . ' woocommerce-form-login__submit lwfl-submit' ); ?>" name="login" value="1"><?php esc_html_e( 'Sign in', 'lw-fast-login' ); ?></button>
			<div class="lwfl-small"><a href="<?php echo esc_url( wp_lostpassword_url() ); ?>">
				<?php esc_html_e( 'Forgot password?', 'lw-fast-login' ); ?></a></div>
			<?php do_action( 'woocommerce_login_form_end' ); ?>
		</form>
	</div>
	<?php if ( $lwfl_registration ) : ?>
	<div data-panel="register" id="<?php echo esc_attr( $lwfl_prefix . 'register' ); ?>">
		<h2 data-form-heading><?php esc_html_e( 'Create an account', 'lw-fast-login' ); ?></h2>
		<form method="post" class="woocommerce-form woocommerce-form-register register" <?php do_action( 'woocommerce_register_form_tag' ); ?>>
			<?php do_action( 'woocommerce_register_form_start' ); ?>
			<?php if ( 'no' === get_option( 'woocommerce_registration_generate_username' ) ) : ?><p class="form-row form-row-wide"><label for="<?php echo esc_attr( $lwfl_prefix . 'reg-user' ); ?>"><?php esc_html_e( 'Username', 'lw-fast-login' ); ?></label><input id="<?php echo esc_attr( $lwfl_prefix . 'reg-user' ); ?>" name="username" type="text" autocomplete="username" value="<?php echo esc_attr( $lwfl_register_request ? Support::input( 'username', $_POST ) : '' ); ?>" required></p><?php endif; ?>
			<p class="form-row form-row-wide"><label for="<?php echo esc_attr( $lwfl_prefix . 'reg-email' ); ?>"><?php esc_html_e( 'Email', 'lw-fast-login' ); ?></label><input id="<?php echo esc_attr( $lwfl_prefix . 'reg-email' ); ?>" name="email" type="email" autocomplete="email" value="<?php echo esc_attr( $lwfl_register_request ? Support::input( 'email', $_POST ) : '' ); ?>" required></p>
			<?php if ( 'no' === get_option( 'woocommerce_registration_generate_password' ) ) : ?><p class="form-row form-row-wide"><label for="<?php echo esc_attr( $lwfl_prefix . 'reg-pass' ); ?>"><?php esc_html_e( 'Password', 'lw-fast-login' ); ?></label><input id="<?php echo esc_attr( $lwfl_prefix . 'reg-pass' ); ?>" name="password" type="password" autocomplete="new-password" required></p><?php else : ?><p class="lwfl-note lwfl-password-note"><?php esc_html_e( 'We will email you a link to set your password.', 'lw-fast-login' ); ?></p><?php endif; ?>
			<?php do_action( 'woocommerce_register_form' ); echo wp_kses( str_replace( ' id="', ' id="' . $lwfl_prefix, wp_nonce_field( 'woocommerce-register', 'woocommerce-register-nonce', true, false ) ), array( 'input' => array( 'type' => true, 'id' => true, 'name' => true, 'value' => true ) ) ); ?>
			<?php if ( $return ) : ?><input type="hidden" name="redirect" value="<?php echo esc_url( $return ); ?>"><?php endif; ?>
			<button class="<?php echo esc_attr( $lwfl_button_class . ' woocommerce-form-register__submit lwfl-submit' ); ?>" name="register" value="1" type="submit"><?php esc_html_e( 'Register', 'lw-fast-login' ); ?></button>
			<?php do_action( 'woocommerce_register_form_end' ); ?>
		</form>
	</div>
	<?php endif; ?>
</div>
<?php do_action( 'woocommerce_after_customer_login_form' ); ?>
