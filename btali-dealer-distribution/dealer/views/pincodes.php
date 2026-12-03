<?php
/**
 * Dealer PIN codes (read-only; assigned by the admin).
 *
 * @package BtaliDealerDistribution
 * @var object $dealer
 */

defined( 'ABSPATH' ) || exit;
$rows = Btali_DD_Pincode_Manager::for_dealer( (int) $dealer->id );
?>
<section class="bd-panel">
	<div class="bd-panel__head"><h2><?php echo esc_html( sprintf( /* translators: %d count */ _n( '%d serviceable PIN code', '%d serviceable PIN codes', count( $rows ), 'btali-dealer-distribution' ), count( $rows ) ) ); ?></h2></div>
	<p class="bd-muted"><?php esc_html_e( 'Customers who enter one of these PIN codes are served from your inventory. PIN codes are assigned by Btali International; contact support to request changes.', 'btali-dealer-distribution' ); ?></p>
	<?php if ( ! $rows ) : ?>
		<div class="bd-empty"><p><?php esc_html_e( 'No PIN codes are assigned to you yet.', 'btali-dealer-distribution' ); ?></p></div>
	<?php else : ?>
		<ul class="bd-chips">
			<?php foreach ( $rows as $r ) : ?>
				<li class="bd-chip<?php echo $r->is_active ? '' : ' is-off'; ?>"><?php echo esc_html( $r->pincode ); ?><?php echo $r->is_active ? '' : ' <small>(' . esc_html__( 'inactive', 'btali-dealer-distribution' ) . ')</small>'; ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
