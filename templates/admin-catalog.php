<?php
defined( 'ABSPATH' ) || exit;
$catalog = array(
	'free' => array( 'postcode-autofill' => 'Postcode Autofill', 'runningcart' => 'RunningCart Progress Bar', 'foldora-checkout-order-toggle' => 'Foldora Checkout Order Toggle' ),
	'hybrid' => array( 'mobile-sticky-product-selector' => 'Mobile Sticky Product Selector', 'upsell-combo' => 'Upsell Combo', 'ab-testing' => 'A/B Testing', 'cvs-pickup' => 'CVS Pickup', 'sales-popup' => 'Sales Popup' ),
);
?>
<details class="lwfl-catalog-panel" aria-labelledby="lwfl-catalog-title">
	<summary id="lwfl-catalog-title"><?php esc_html_e( 'Explore LoveWoo plugins', 'lw-fast-login' ); ?></summary>
	<div class="lwfl-catalog-filters" hidden>
		<?php foreach ( array( 'all' => __( 'All', 'lw-fast-login' ), 'free' => __( 'Free', 'lw-fast-login' ), 'hybrid' => __( 'Has a free edition', 'lw-fast-login' ) ) as $key => $label ) : ?>
			<button type="button" data-edition="<?php echo esc_attr( $key ); ?>" aria-pressed="<?php echo 'all' === $key ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?></button>
		<?php endforeach; ?>
	</div>
	<div class="lwfl-catalog-grid">
		<?php foreach ( $catalog as $edition => $entries ) : ?>
			<?php foreach ( $entries as $slug => $name ) : ?>
				<?php $image = LWFL_URL . 'assets/catalog/' . $slug . '-mini-banner.webp'; ?>
				<article class="lwfl-catalog-card" data-edition="<?php echo esc_attr( $edition ); ?>">
					<a class="lwfl-catalog-open" href="<?php echo esc_url( $image ); ?>"><img src="<?php echo esc_url( $image ); ?>" alt="<?php echo esc_attr( $name ); ?>" loading="lazy" width="600" height="300"></a>
				</article>
			<?php endforeach; ?>
		<?php endforeach; ?>
	</div>
	<dialog class="lwfl-catalog-dialog" aria-labelledby="lwfl-artwork-title">
		<div class="lwfl-catalog-dialog-head"><h3 id="lwfl-artwork-title"></h3><button type="button"><?php esc_html_e( 'Close', 'lw-fast-login' ); ?></button></div>
		<img alt="" width="600" height="300">
	</dialog>
</details>
