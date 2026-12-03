<?php
/**
 * Customer order panel: fulfilment progress, GST invoice and shipment tracking.
 *
 * @package BtaliDealerDistribution
 *
 * @var WC_Order    $order
 * @var object      $alloc
 * @var object|null $dealer
 * @var object|null $invoice
 * @var string      $invoice_url
 * @var object|null $dispatch
 * @var array       $steps
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="btali-order-panel">
	<h2 class="btali-order-panel__title"><?php esc_html_e( 'Delivery & invoice', 'btali-dealer-distribution' ); ?></h2>

	<?php if ( 'cancelled' === $alloc->fulfilment_status ) : ?>
		<p class="btali-order-panel__cancelled"><?php esc_html_e( 'This order has been cancelled.', 'btali-dealer-distribution' ); ?></p>
	<?php else : ?>
		<ol class="btali-steps">
			<?php foreach ( $steps as $step ) : ?>
				<li class="btali-steps__item<?php echo $step['done'] ? ' is-done' : ''; ?>"><span class="btali-steps__dot" aria-hidden="true"></span><?php echo esc_html( $step['label'] ); ?></li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>

	<dl class="btali-order-panel__grid">
		<?php if ( $dealer ) : ?>
			<dt><?php esc_html_e( 'Fulfilled by', 'btali-dealer-distribution' ); ?></dt>
			<dd><?php echo esc_html( $dealer->business_name ); ?><?php echo $dealer->gstin ? ' · GSTIN ' . esc_html( $dealer->gstin ) : ''; ?></dd>
		<?php endif; ?>
		<dt><?php esc_html_e( 'Status', 'btali-dealer-distribution' ); ?></dt>
		<dd><?php echo esc_html( Btali_DD_Order_Manager::label( $alloc->fulfilment_status ) ); ?></dd>
		<?php if ( $alloc->is_test ) : ?>
			<dt><?php esc_html_e( 'Payment', 'btali-dealer-distribution' ); ?></dt>
			<dd><?php esc_html_e( 'Test order – no payment collected', 'btali-dealer-distribution' ); ?></dd>
		<?php endif; ?>
		<dt><?php esc_html_e( 'GST invoice', 'btali-dealer-distribution' ); ?></dt>
		<dd>
			<?php if ( $invoice && $invoice_url ) : ?>
				<a class="btali-btn btali-btn--small" href="<?php echo esc_url( $invoice_url ); ?>"><?php echo esc_html( sprintf( /* translators: %s invoice number */ __( 'Download invoice %s (PDF)', 'btali-dealer-distribution' ), $invoice->invoice_number ) ); ?></a>
			<?php elseif ( $invoice ) : ?>
				<?php esc_html_e( 'Available — log in to your account to download it.', 'btali-dealer-distribution' ); ?>
			<?php else : ?>
				<?php esc_html_e( 'Will be available once the dealer issues it.', 'btali-dealer-distribution' ); ?>
			<?php endif; ?>
		</dd>
		<?php if ( $dispatch ) : ?>
			<dt><?php esc_html_e( 'Courier', 'btali-dealer-distribution' ); ?></dt>
			<dd><?php echo esc_html( $dispatch->courier_name ); ?></dd>
			<dt><?php esc_html_e( 'Tracking number', 'btali-dealer-distribution' ); ?></dt>
			<dd>
				<?php echo esc_html( $dispatch->tracking_number ); ?>
				<?php if ( $dispatch->tracking_url ) : ?>
					· <a href="<?php echo esc_url( $dispatch->tracking_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Track shipment', 'btali-dealer-distribution' ); ?></a>
				<?php endif; ?>
			</dd>
			<?php if ( $dispatch->dispatch_date ) : ?>
				<dt><?php esc_html_e( 'Dispatched on', 'btali-dealer-distribution' ); ?></dt>
				<dd><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $dispatch->dispatch_date ) ) ); ?></dd>
			<?php endif; ?>
			<?php if ( $dispatch->estimated_delivery && ! $dispatch->delivered_date ) : ?>
				<dt><?php esc_html_e( 'Estimated delivery', 'btali-dealer-distribution' ); ?></dt>
				<dd><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $dispatch->estimated_delivery ) ) ); ?></dd>
			<?php endif; ?>
			<?php if ( $dispatch->delivered_date ) : ?>
				<dt><?php esc_html_e( 'Delivered on', 'btali-dealer-distribution' ); ?></dt>
				<dd><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $dispatch->delivered_date ) ) ); ?></dd>
			<?php endif; ?>
		<?php endif; ?>
	</dl>
</section>
