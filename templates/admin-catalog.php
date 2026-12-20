<?php
defined( 'ABSPATH' ) || exit;

$lwfl_catalog_filters = array(
	'all'    => __( 'All', 'lw-fast-login' ),
	'free'   => __( 'Free', 'lw-fast-login' ),
	'hybrid' => __( 'Free with Pro upgrade', 'lw-fast-login' ),
	'pro'    => 'Pro',
);
$lwfl_catalog_directory = 'zh_TW' === determine_locale() ? 'https://tw.wordpress.org/plugins/' : 'https://wordpress.org/plugins/';
$lwfl_catalog_website = 'https://lovewoo.tw/';
$lwfl_catalog_catalog = array(
		array( 'free', 'postcode-autofill', __( 'Postcode Autofill', 'lw-fast-login' ), $lwfl_catalog_directory . 'lw-postcode-autofill/' ),
		array( 'free', 'runningcart', __( 'RunningCart Progress Bar', 'lw-fast-login' ), $lwfl_catalog_directory . 'lw-runningcart-progress-bar/' ),
		array( 'free', 'foldora-checkout-order-toggle', __( 'Foldora Checkout Order Toggle', 'lw-fast-login' ), $lwfl_catalog_directory . 'lw-foldora-checkout-order-toggle/' ),
		array( 'hybrid', 'mobile-sticky-product-selector', __( 'Mobile Sticky Product Selector', 'lw-fast-login' ), $lwfl_catalog_directory . 'lw-mobile-sticky-product-selector/' ),
		array( 'hybrid', 'upsell-combo', __( 'Upsell Combo', 'lw-fast-login' ), '' ),
		array( 'hybrid', 'ab-testing', __( 'A/B Testing', 'lw-fast-login' ), '' ),
		array( 'hybrid', 'cvs-pickup', __( 'CVS Pickup', 'lw-fast-login' ), '' ),
		array( 'hybrid', 'fast-login', __( 'Fast Login', 'lw-fast-login' ), $lwfl_catalog_directory . 'lw-fast-login/' ),
		array( 'hybrid', 'sales-popup', __( 'Sales Popup', 'lw-fast-login' ), '' ),
		array( 'pro', 'line-pay-pro', 'LINE Pay Pro', $lwfl_catalog_website ),
		array( 'pro', 'payuni-payment-pro', 'PAYUNi Payment Pro', $lwfl_catalog_website ),
		array( 'pro', 'tappay-apple-pay-pro', 'TapPay Apple Pay Pro', $lwfl_catalog_website ),
);
?>
<section class="lwfl-catalog-panel" aria-labelledby="lwfl-catalog-title">
	<div class="lwfl-catalog-head">
		<h2 id="lwfl-catalog-title"><?php esc_html_e( 'LoveWoo Plugins', 'lw-fast-login' ); ?></h2>
		<span><?php esc_html_e( 'Select to enlarge', 'lw-fast-login' ); ?></span>
	</div>
	<div class="lwfl-catalog-filters" role="group" aria-label="<?php esc_attr_e( 'Filter by edition', 'lw-fast-login' ); ?>" hidden>
		<?php foreach ( $lwfl_catalog_filters as $lwfl_catalog_edition => $lwfl_catalog_label ) : ?>
			<button type="button" data-edition="<?php echo esc_attr( $lwfl_catalog_edition ); ?>" aria-pressed="<?php echo 'all' === $lwfl_catalog_edition ? 'true' : 'false'; ?>"><?php echo esc_html( $lwfl_catalog_label ); ?></button>
		<?php endforeach; ?>
	</div>
	<div class="lwfl-catalog-grid">
		<?php foreach ( $lwfl_catalog_catalog as list( $lwfl_catalog_edition, $lwfl_catalog_slug, $lwfl_catalog_name, $lwfl_catalog_url ) ) : ?>
			<?php $lwfl_catalog_image = LWFL_URL . 'assets/catalog/' . $lwfl_catalog_slug . ( preg_match( '/^zh(?:[-_]|$)/i', determine_locale() ) ? '-mini-banner.webp' : '-mini-banner-en.webp' ); ?>
			<article class="lwfl-catalog-card" data-edition="<?php echo esc_attr( $lwfl_catalog_edition ); ?>">
				<a class="lwfl-catalog-open" href="<?php echo esc_url( $lwfl_catalog_image ); ?>"><img src="<?php echo esc_url( $lwfl_catalog_image ); ?>" alt="<?php echo esc_attr( $lwfl_catalog_name ); ?>" loading="lazy" decoding="async" width="600" height="300"></a>
				<?php if ( $lwfl_catalog_url ) : ?>
					<?php $lwfl_catalog_destination = 'pro' === $lwfl_catalog_edition ? __( 'LoveWoo Website', 'lw-fast-login' ) : 'WordPress.org'; ?>
					<a class="lwfl-catalog-channel" href="<?php echo esc_url( $lwfl_catalog_url ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $lwfl_catalog_name . ' · ' . $lwfl_catalog_destination ); ?>"><?php echo esc_html( $lwfl_catalog_destination ); ?> <span aria-hidden="true">↗</span></a>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
	</div>
	<dialog class="lwfl-catalog-dialog" aria-labelledby="lwfl-artwork-title">
		<div class="lwfl-catalog-dialog-head"><h3 id="lwfl-artwork-title"></h3><button type="button" autofocus><?php esc_html_e( 'Close', 'lw-fast-login' ); ?></button></div>
		<img alt="" width="600" height="300">
	</dialog>
</section>
