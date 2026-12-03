<?php
/**
 * Dealer product catalogue.
 *
 * @package BtaliDealerDistribution
 * @var object $dealer
 */

defined( 'ABSPATH' ) || exit;
$did       = (int) $dealer->id;
$res       = Btali_DD_Inventory_Manager::query( array( 'dealer_id' => $did, 'per_page' => 500 ) );
$available = Btali_DD_Settings::bool( 'dealer_can_add_products' ) ? Btali_DD_Inventory_Manager::mappable_products( $did ) : array();
?>
<?php if ( Btali_DD_Settings::bool( 'dealer_can_add_products' ) ) : ?>
	<section class="bd-panel">
		<div class="bd-panel__head"><h2><?php esc_html_e( 'Add a product to your catalogue', 'btali-dealer-distribution' ); ?></h2></div>
		<?php if ( ! $available ) : ?>
			<p class="bd-muted"><?php esc_html_e( 'All Btali products are already in your catalogue.', 'btali-dealer-distribution' ); ?></p>
		<?php else : ?>
			<form method="post" class="bd-form bd-form-row bd-form-row--end">
				<?php Btali_DD_Dealer_Dashboard::form_fields( 'add_product' ); ?>
				<div class="bd-field bd-field--grow"><label for="bd-add-p"><?php esc_html_e( 'Product', 'btali-dealer-distribution' ); ?></label>
					<select id="bd-add-p" name="product_id" required><option value=""><?php esc_html_e( 'Select a product…', 'btali-dealer-distribution' ); ?></option>
						<?php foreach ( $available as $pid => $label ) : ?><option value="<?php echo esc_attr( (string) $pid ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
					</select></div>
				<div class="bd-field"><label for="bd-add-q"><?php esc_html_e( 'Opening stock', 'btali-dealer-distribution' ); ?></label><input id="bd-add-q" type="number" min="0" max="1000000" name="quantity" value="0"></div>
				<button class="bd-btn bd-btn--primary" type="submit"><?php esc_html_e( 'Add product', 'btali-dealer-distribution' ); ?></button>
			</form>
		<?php endif; ?>
	</section>
<?php else : ?>
	<div class="bd-alert"><?php esc_html_e( 'Your catalogue is managed by Btali International. Contact support to add products.', 'btali-dealer-distribution' ); ?></div>
<?php endif; ?>

<section class="bd-panel">
	<div class="bd-panel__head"><h2><?php echo esc_html( sprintf( /* translators: %d count */ _n( '%d product in your catalogue', '%d products in your catalogue', $res['total'], 'btali-dealer-distribution' ), $res['total'] ) ); ?></h2></div>
	<?php if ( ! $res['rows'] ) : ?>
		<div class="bd-empty"><p><?php esc_html_e( 'Your catalogue is empty. Customers in your PIN codes will see products as unavailable until you add them with stock.', 'btali-dealer-distribution' ); ?></p></div>
	<?php else : ?>
		<ul class="bd-product-grid">
			<?php
			foreach ( $res['rows'] as $r ) :
				$product = wc_get_product( (int) $r->product_id );
				$thumb   = $product ? $product->get_image( 'thumbnail', array( 'class' => 'bd-product__img', 'loading' => 'lazy' ) ) : '';
				?>
				<li class="bd-product">
					<?php echo $thumb ? wp_kses_post( $thumb ) : '<span class="bd-product__img bd-product__img--empty"></span>'; ?>
					<div class="bd-product__body">
						<strong><?php echo esc_html( $r->product_label ); ?></strong>
						<span class="bd-muted"><?php echo esc_html( $r->sku ? $r->sku : '—' ); ?><?php echo $product ? ' · ' . esc_html( Btali_DD_Utils::money( $product->get_price() ) ) : ''; ?></span>
						<span><?php echo esc_html( sprintf( /* translators: %d qty */ __( 'Available: %d', 'btali-dealer-distribution' ), max( 0, (int) $r->available ) ) ); ?><?php echo $r->is_enabled ? '' : ' · ' . esc_html__( 'Disabled', 'btali-dealer-distribution' ); ?></span>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
