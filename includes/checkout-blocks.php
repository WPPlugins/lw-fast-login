<?php
namespace LWFL;
defined( 'ABSPATH' ) || exit;

/** Place the existing social-login flow before WooCommerce's Checkout block. */
final class CheckoutBlocks {
	private static bool $rendered = false;

	public static function hooks(): void {
		if ( Support::woo() ) {
			add_filter( 'render_block_woocommerce/checkout', array( __CLASS__, 'render' ) );
		}
	}

	public static function render( string $content ): string {
		if ( self::$rendered || '' === trim( $content ) || is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_user_logged_in() || ! is_checkout() || ! Settings::placement( 'checkout_blocks' ) ) {
			return $content;
		}
		$ready = false;
		foreach ( array_keys( Settings::available() ) as $provider ) {
			if ( Settings::ready( $provider ) ) { $ready = true; break; }
		}
		if ( ! $ready ) { return $content; }

		self::$rendered = true;
		View::assets();
		ob_start();
		echo '<section class="lwfl lwfl-checkout-notice" aria-label="' . esc_attr__( 'Quick social sign-in', 'lw-fast-login' ) . '"><p>' . esc_html__( 'Sign in with a social account to return to checkout.', 'lw-fast-login' ) . '</p>';
		View::buttons( 'login', wc_get_checkout_url() );
		echo '</section>';
		return ob_get_clean() . $content;
	}
}
