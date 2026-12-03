<?php
/**
 * Dealer support.
 *
 * @package BtaliDealerDistribution
 * @var object $dealer
 */

defined( 'ABSPATH' ) || exit;
$tickets = Btali_DD_Dealer_Profile::tickets( (int) $dealer->id );
$recent  = Btali_DD_Order_Manager::query( array( 'dealer_id' => (int) $dealer->id, 'per_page' => 30 ) );
$st      = array(
	'open'     => __( 'Open', 'btali-dealer-distribution' ),
	'answered' => __( 'Answered', 'btali-dealer-distribution' ),
	'closed'   => __( 'Closed', 'btali-dealer-distribution' ),
);
?>
<div class="bd-grid-2">
	<section class="bd-panel">
		<div class="bd-panel__head"><h2><?php esc_html_e( 'Contact Btali International', 'btali-dealer-distribution' ); ?></h2></div>
		<form method="post" class="bd-form">
			<?php Btali_DD_Dealer_Dashboard::form_fields( 'support' ); ?>
			<div class="bd-field"><label for="sp-sub"><?php esc_html_e( 'Subject', 'btali-dealer-distribution' ); ?></label><input id="sp-sub" name="subject" maxlength="191" required></div>
			<div class="bd-field"><label for="sp-ord"><?php esc_html_e( 'Related order (optional)', 'btali-dealer-distribution' ); ?></label>
				<select id="sp-ord" name="order_id"><option value="0"><?php esc_html_e( 'None', 'btali-dealer-distribution' ); ?></option>
					<?php foreach ( $recent['rows'] as $o ) : ?><option value="<?php echo esc_attr( (string) $o->order_id ); ?>">#<?php echo esc_html( $o->order_number . ' – ' . $o->customer_name ); ?></option><?php endforeach; ?>
				</select></div>
			<div class="bd-field"><label for="sp-msg"><?php esc_html_e( 'Message', 'btali-dealer-distribution' ); ?></label><textarea id="sp-msg" name="message" rows="5" required maxlength="5000"></textarea></div>
			<button class="bd-btn bd-btn--primary" type="submit"><?php esc_html_e( 'Send request', 'btali-dealer-distribution' ); ?></button>
		</form>
	</section>
	<section class="bd-panel">
		<div class="bd-panel__head"><h2><?php esc_html_e( 'Your requests', 'btali-dealer-distribution' ); ?></h2></div>
		<?php if ( ! $tickets ) : ?>
			<div class="bd-empty"><p><?php esc_html_e( 'No support requests yet.', 'btali-dealer-distribution' ); ?></p></div>
		<?php else : ?>
			<ul class="bd-tickets">
				<?php foreach ( $tickets as $t ) : ?>
					<li class="bd-ticket">
						<div class="bd-ticket__head"><strong><?php echo esc_html( $t->subject ); ?></strong><?php echo Btali_DD_Dealer_Dashboard::pill( 'ticket-' . $t->status, $st[ $t->status ] ?? $t->status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
						<p class="bd-muted"><?php echo esc_html( Btali_DD_Utils::format_datetime( $t->created_at ) ); ?><?php echo $t->order_id ? ' · ' . esc_html( sprintf( /* translators: %d order */ __( 'Order #%d', 'btali-dealer-distribution' ), $t->order_id ) ) : ''; ?></p>
						<p><?php echo nl2br( esc_html( $t->message ) ); ?></p>
						<?php if ( $t->admin_reply ) : ?>
							<div class="bd-ticket__reply"><strong><?php esc_html_e( 'Reply from Btali:', 'btali-dealer-distribution' ); ?></strong><p><?php echo nl2br( esc_html( $t->admin_reply ) ); ?></p></div>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>
</div>
