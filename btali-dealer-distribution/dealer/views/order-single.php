<?php
/**
 * Dealer single order view.
 *
 * @package BtaliDealerDistribution
 * @var object $dealer
 */

defined( 'ABSPATH' ) || exit;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$order_id = absint( $_GET['order'] ?? 0 );
$data     = Btali_DD_Dealer_Orders::get_for_dealer( (int) $dealer->id, $order_id );
$back     = Btali_DD_Dealer_Dashboard::url( 'orders' );
if ( ! $data ) {
	echo '<div class="bd-alert bd-alert--error">' . esc_html__( 'Order not found.', 'btali-dealer-distribution' ) . '</div>';
	echo '<p><a class="bd-btn" href="' . esc_url( $back ) . '">&larr; ' . esc_html__( 'Back to orders', 'btali-dealer-distribution' ) . '</a></p>';
	return;
}
$a        = $data['alloc'];
$order    = $data['order'];
$invoice  = $data['invoice'];
$dispatch = $data['dispatch'];
$status   = $a->fulfilment_status;
$actions  = Btali_DD_Order_Manager::dealer_actions();
$can      = static function ( $action ) use ( $actions, $status ) {
	return isset( $actions[ $action ] ) && in_array( $status, $actions[ $action ][0], true );
};
$needs_invoice    = Btali_DD_Settings::bool( 'require_invoice_before_dispatch' ) && 'uploaded' !== $a->invoice_status;
$can_upload       = ! in_array( $status, array( 'new', 'awaiting_acceptance', 'cancelled' ), true ) && ( ! $invoice || Btali_DD_Settings::bool( 'dealer_can_replace_invoice' ) || $a->invoice_replace_allowed );
$address          = $order ? $order->get_formatted_shipping_address() : '';
if ( ! $address && $order ) {
	$address = $order->get_formatted_billing_address();
}
$today = wp_date( 'Y-m-d' );
?>
<p><a class="bd-link" href="<?php echo esc_url( $back ); ?>">&larr; <?php esc_html_e( 'Back to orders', 'btali-dealer-distribution' ); ?></a></p>

<div class="bd-order-head">
	<div>
		<h2 class="bd-order-head__title"><?php /* translators: %s order number */ echo esc_html( sprintf( __( 'Order #%s', 'btali-dealer-distribution' ), $a->order_number ) ); ?></h2>
		<p class="bd-muted"><?php echo esc_html( Btali_DD_Utils::format_datetime( $a->created_at ) ); ?> · <?php echo esc_html( sprintf( /* translators: %s PIN */ __( 'PIN %s', 'btali-dealer-distribution' ), $a->pincode ) ); ?></p>
	</div>
	<div class="bd-order-head__pills">
		<?php if ( $a->is_test ) : ?><span class="bd-pill bd-pill--test"><?php esc_html_e( 'TEST ORDER', 'btali-dealer-distribution' ); ?></span><?php endif; ?>
		<?php echo Btali_DD_Dealer_Dashboard::pill( $status, Btali_DD_Order_Manager::label( $status ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php echo Btali_DD_Dealer_Dashboard::pill( 'pay-' . $a->payment_status, Btali_DD_Order_Manager::payment_statuses()[ $a->payment_status ] ?? $a->payment_status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
</div>

<?php if ( $a->is_test ) : ?>
	<div class="bd-alert bd-alert--warn"><?php esc_html_e( 'This is a test order created while test mode is on. Do not ship goods unless the administrator asks you to.', 'btali-dealer-distribution' ); ?></div>
<?php endif; ?>
<?php if ( 'cod' === $a->payment_method && 'paid' !== $a->payment_status ) : ?>
	<div class="bd-alert"><?php esc_html_e( 'Cash on delivery: collect payment from the customer at delivery.', 'btali-dealer-distribution' ); ?></div>
<?php endif; ?>

<div class="bd-grid-2 bd-grid-2--wide">
	<div>
		<section class="bd-panel">
			<div class="bd-panel__head"><h2><?php esc_html_e( 'Items', 'btali-dealer-distribution' ); ?></h2></div>
			<div class="bd-table-wrap"><table class="bd-table">
				<thead><tr><th><?php esc_html_e( 'Product', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'SKU', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Qty', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Total', 'btali-dealer-distribution' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $data['items'] as $it ) : ?>
					<tr>
						<td data-label="<?php esc_attr_e( 'Product', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $it->product_name ); ?></td>
						<td data-label="<?php esc_attr_e( 'SKU', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $it->sku ? $it->sku : '—' ); ?></td>
						<td data-label="<?php esc_attr_e( 'Qty', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( (string) $it->quantity ); ?></td>
						<td data-label="<?php esc_attr_e( 'Total', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( Btali_DD_Utils::money( $it->line_total + $it->line_tax, $a->currency ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
				<tfoot>
					<tr><th colspan="3"><?php esc_html_e( 'Subtotal', 'btali-dealer-distribution' ); ?></th><td><?php echo esc_html( Btali_DD_Utils::money( $a->order_subtotal, $a->currency ) ); ?></td></tr>
					<tr><th colspan="3"><?php esc_html_e( 'Tax', 'btali-dealer-distribution' ); ?></th><td><?php echo esc_html( Btali_DD_Utils::money( $a->order_tax, $a->currency ) ); ?></td></tr>
					<tr><th colspan="3"><?php esc_html_e( 'Shipping', 'btali-dealer-distribution' ); ?></th><td><?php echo esc_html( Btali_DD_Utils::money( $a->order_shipping, $a->currency ) ); ?></td></tr>
					<tr class="bd-table__total"><th colspan="3"><?php esc_html_e( 'Order total', 'btali-dealer-distribution' ); ?></th><td><?php echo esc_html( Btali_DD_Utils::money( $a->order_total, $a->currency ) ); ?></td></tr>
				</tfoot>
			</table></div>
		</section>

		<section class="bd-panel">
			<div class="bd-panel__head"><h2><?php esc_html_e( 'Actions', 'btali-dealer-distribution' ); ?></h2></div>
			<div class="bd-actions">
				<?php if ( $can( 'accept' ) ) : ?>
					<form method="post"><?php Btali_DD_Dealer_Dashboard::form_fields( 'order' ); ?><input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $order_id ); ?>"><input type="hidden" name="order_action" value="accept"><button class="bd-btn bd-btn--primary" type="submit"><?php esc_html_e( 'Accept order', 'btali-dealer-distribution' ); ?></button></form>
				<?php endif; ?>
				<?php if ( $can( 'start_processing' ) ) : ?>
					<form method="post"><?php Btali_DD_Dealer_Dashboard::form_fields( 'order' ); ?><input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $order_id ); ?>"><input type="hidden" name="order_action" value="start_processing"><button class="bd-btn bd-btn--primary" type="submit"><?php esc_html_e( 'Start processing', 'btali-dealer-distribution' ); ?></button></form>
				<?php endif; ?>
				<?php if ( $can( 'ready_for_dispatch' ) && 'ready_for_dispatch' !== $status ) : ?>
					<form method="post"><?php Btali_DD_Dealer_Dashboard::form_fields( 'order' ); ?><input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $order_id ); ?>"><input type="hidden" name="order_action" value="ready_for_dispatch"><button class="bd-btn" type="submit" <?php disabled( $needs_invoice ); ?>><?php esc_html_e( 'Mark ready for dispatch', 'btali-dealer-distribution' ); ?></button></form>
				<?php endif; ?>
				<?php if ( $can( 'deliver' ) && Btali_DD_Settings::bool( 'dealer_can_mark_delivered' ) ) : ?>
					<form method="post" class="bd-inline-form"><?php Btali_DD_Dealer_Dashboard::form_fields( 'order' ); ?><input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $order_id ); ?>"><input type="hidden" name="order_action" value="deliver">
						<div class="bd-field"><label for="bd-deliv"><?php esc_html_e( 'Delivered on', 'btali-dealer-distribution' ); ?></label><input id="bd-deliv" type="date" name="delivered_date" value="<?php echo esc_attr( $today ); ?>" max="<?php echo esc_attr( $today ); ?>"></div>
						<button class="bd-btn bd-btn--primary" type="submit" data-bd-confirm="<?php esc_attr_e( 'Confirm that this order has been delivered to the customer?', 'btali-dealer-distribution' ); ?>"><?php esc_html_e( 'Mark delivered', 'btali-dealer-distribution' ); ?></button>
					</form>
				<?php endif; ?>
				<?php if ( $needs_invoice && ! in_array( $status, array( 'new', 'awaiting_acceptance', 'cancelled', 'delivered' ), true ) ) : ?>
					<p class="bd-muted"><?php esc_html_e( 'Upload the GST invoice before dispatch.', 'btali-dealer-distribution' ); ?></p>
				<?php endif; ?>
				<?php if ( in_array( $status, array( 'delivered', 'cancelled' ), true ) ) : ?>
					<p class="bd-muted"><?php esc_html_e( 'No further actions are needed for this order.', 'btali-dealer-distribution' ); ?></p>
				<?php endif; ?>
			</div>
			<?php if ( $can( 'report_stock_issue' ) || $can( 'request_admin' ) ) : ?>
				<details class="bd-details">
					<summary><?php esc_html_e( 'Report a problem', 'btali-dealer-distribution' ); ?></summary>
					<form method="post" class="bd-form"><?php Btali_DD_Dealer_Dashboard::form_fields( 'order' ); ?><input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $order_id ); ?>">
						<div class="bd-field"><label for="bd-issue-type"><?php esc_html_e( 'Problem type', 'btali-dealer-distribution' ); ?></label>
							<select id="bd-issue-type" name="order_action">
								<?php if ( $can( 'report_stock_issue' ) ) : ?><option value="report_stock_issue"><?php esc_html_e( 'Stock issue (cannot fulfil)', 'btali-dealer-distribution' ); ?></option><?php endif; ?>
								<?php if ( $can( 'request_admin' ) ) : ?><option value="request_admin"><?php esc_html_e( 'Request admin intervention', 'btali-dealer-distribution' ); ?></option><?php endif; ?>
							</select></div>
						<div class="bd-field"><label for="bd-issue-note"><?php esc_html_e( 'Details', 'btali-dealer-distribution' ); ?></label><textarea id="bd-issue-note" name="note" rows="3" required maxlength="1000"></textarea></div>
						<button class="bd-btn" type="submit"><?php esc_html_e( 'Send to administrator', 'btali-dealer-distribution' ); ?></button>
					</form>
				</details>
			<?php endif; ?>
		</section>

		<section class="bd-panel" id="invoice">
			<div class="bd-panel__head"><h2><?php esc_html_e( 'GST invoice', 'btali-dealer-distribution' ); ?></h2></div>
			<p class="bd-muted"><?php esc_html_e( 'Upload the GST invoice issued by your business (your GSTIN). Btali International does not issue invoices for dealer sales.', 'btali-dealer-distribution' ); ?></p>
			<?php if ( $invoice ) : ?>
				<dl class="bd-dl">
					<dt><?php esc_html_e( 'Invoice no.', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( $invoice->invoice_number ); ?></dd>
					<dt><?php esc_html_e( 'Date', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( $invoice->invoice_date ? date_i18n( get_option( 'date_format' ), strtotime( $invoice->invoice_date ) ) : '—' ); ?></dd>
					<dt><?php esc_html_e( 'Amount', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( Btali_DD_Utils::money( $invoice->invoice_amount, $a->currency ) ); ?></dd>
					<dt><?php esc_html_e( 'Version', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( (string) $invoice->version ); ?></dd>
				</dl>
				<p><a class="bd-btn" href="<?php echo esc_url( Btali_DD_Dealer_Invoice::download_url( $invoice ) ); ?>"><?php esc_html_e( 'Download PDF', 'btali-dealer-distribution' ); ?></a></p>
			<?php endif; ?>
			<?php if ( $can_upload ) : ?>
				<form method="post" enctype="multipart/form-data" class="bd-form">
					<?php Btali_DD_Dealer_Dashboard::form_fields( 'invoice' ); ?>
					<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $order_id ); ?>">
					<?php if ( $invoice ) : ?><p class="bd-alert bd-alert--warn"><?php esc_html_e( 'Uploading a new file replaces the current invoice. The previous version is kept for audit.', 'btali-dealer-distribution' ); ?></p><?php endif; ?>
					<div class="bd-form-row">
						<div class="bd-field"><label for="bd-inv-no"><?php esc_html_e( 'Invoice number', 'btali-dealer-distribution' ); ?></label><input id="bd-inv-no" name="invoice_number" required maxlength="16" pattern="[A-Za-z0-9\/\-]{1,16}"></div>
						<div class="bd-field"><label for="bd-inv-date"><?php esc_html_e( 'Invoice date', 'btali-dealer-distribution' ); ?></label><input id="bd-inv-date" type="date" name="invoice_date" required value="<?php echo esc_attr( $today ); ?>" max="<?php echo esc_attr( $today ); ?>"></div>
						<div class="bd-field"><label for="bd-inv-amt"><?php esc_html_e( 'Invoice amount', 'btali-dealer-distribution' ); ?></label><input id="bd-inv-amt" type="number" step="0.01" min="0" name="invoice_amount" value="<?php echo esc_attr( $a->order_total ); ?>"></div>
					</div>
					<div class="bd-field"><label for="bd-inv-file"><?php echo esc_html( sprintf( /* translators: %d MB */ __( 'PDF file (max %d MB)', 'btali-dealer-distribution' ), Btali_DD_Settings::int( 'invoice_max_mb' ) ) ); ?></label><input id="bd-inv-file" type="file" name="invoice_file" accept="application/pdf,.pdf" required></div>
					<button class="bd-btn bd-btn--primary" type="submit"><?php echo $invoice ? esc_html__( 'Replace invoice', 'btali-dealer-distribution' ) : esc_html__( 'Upload invoice', 'btali-dealer-distribution' ); ?></button>
				</form>
			<?php elseif ( ! $invoice ) : ?>
				<p class="bd-muted"><?php esc_html_e( 'You can upload the invoice after accepting the order.', 'btali-dealer-distribution' ); ?></p>
			<?php else : ?>
				<p class="bd-muted"><?php esc_html_e( 'To replace this invoice, ask the administrator to allow a replacement.', 'btali-dealer-distribution' ); ?></p>
			<?php endif; ?>
		</section>

		<section class="bd-panel" id="dispatch">
			<div class="bd-panel__head"><h2><?php esc_html_e( 'Dispatch & tracking', 'btali-dealer-distribution' ); ?></h2></div>
			<?php
			$dispatch_mode = $can( 'dispatch' ) ? 'dispatch' : ( 'dispatched' === $status ? 'tracking' : '' );
			if ( $dispatch && ! $dispatch_mode ) :
				?>
				<dl class="bd-dl">
					<dt><?php esc_html_e( 'Courier', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( $dispatch->courier_name ); ?></dd>
					<dt><?php esc_html_e( 'Tracking no.', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( $dispatch->tracking_number ); ?></dd>
					<dt><?php esc_html_e( 'Dispatched', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( (string) $dispatch->dispatch_date ); ?></dd>
					<dt><?php esc_html_e( 'Delivered', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( $dispatch->delivered_date ? $dispatch->delivered_date : '—' ); ?></dd>
				</dl>
			<?php elseif ( $dispatch_mode ) : ?>
				<?php if ( 'dispatch' === $dispatch_mode && $needs_invoice ) : ?>
					<p class="bd-alert bd-alert--warn"><?php esc_html_e( 'Upload the GST invoice before dispatching.', 'btali-dealer-distribution' ); ?></p>
				<?php endif; ?>
				<form method="post" class="bd-form">
					<?php Btali_DD_Dealer_Dashboard::form_fields( 'dispatch' === $dispatch_mode ? 'order' : 'tracking' ); ?>
					<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $order_id ); ?>">
					<?php if ( 'dispatch' === $dispatch_mode ) : ?><input type="hidden" name="order_action" value="dispatch"><?php endif; ?>
					<div class="bd-form-row">
						<div class="bd-field"><label for="bd-courier"><?php esc_html_e( 'Courier company', 'btali-dealer-distribution' ); ?></label><input id="bd-courier" name="courier_name" required maxlength="100" value="<?php echo esc_attr( $dispatch->courier_name ?? '' ); ?>"></div>
						<div class="bd-field"><label for="bd-awb"><?php esc_html_e( 'Tracking / AWB number', 'btali-dealer-distribution' ); ?></label><input id="bd-awb" name="tracking_number" required maxlength="100" value="<?php echo esc_attr( $dispatch->tracking_number ?? '' ); ?>"></div>
					</div>
					<div class="bd-field"><label for="bd-turl"><?php esc_html_e( 'Tracking URL (optional)', 'btali-dealer-distribution' ); ?></label><input id="bd-turl" type="url" name="tracking_url" maxlength="500" placeholder="https://" value="<?php echo esc_attr( $dispatch->tracking_url ?? '' ); ?>"></div>
					<div class="bd-form-row">
						<div class="bd-field"><label for="bd-ddate"><?php esc_html_e( 'Dispatch date', 'btali-dealer-distribution' ); ?></label><input id="bd-ddate" type="date" name="dispatch_date" max="<?php echo esc_attr( $today ); ?>" value="<?php echo esc_attr( $dispatch->dispatch_date ?? $today ); ?>"></div>
						<div class="bd-field"><label for="bd-eta"><?php esc_html_e( 'Estimated delivery', 'btali-dealer-distribution' ); ?></label><input id="bd-eta" type="date" name="estimated_delivery" min="<?php echo esc_attr( $today ); ?>" value="<?php echo esc_attr( $dispatch->estimated_delivery ?? '' ); ?>"></div>
					</div>
					<div class="bd-field"><label for="bd-remarks"><?php esc_html_e( 'Remarks', 'btali-dealer-distribution' ); ?></label><textarea id="bd-remarks" name="remarks" rows="2" maxlength="500"><?php echo esc_textarea( $dispatch->remarks ?? '' ); ?></textarea></div>
					<?php if ( 'dispatch' === $dispatch_mode ) : ?>
						<button class="bd-btn bd-btn--primary" type="submit" <?php disabled( $needs_invoice ); ?> data-bd-confirm="<?php esc_attr_e( 'Mark this order as dispatched? The customer will be notified and stock will be deducted.', 'btali-dealer-distribution' ); ?>"><?php esc_html_e( 'Mark as dispatched', 'btali-dealer-distribution' ); ?></button>
					<?php else : ?>
						<button class="bd-btn" type="submit"><?php esc_html_e( 'Update tracking', 'btali-dealer-distribution' ); ?></button>
					<?php endif; ?>
				</form>
			<?php else : ?>
				<p class="bd-muted"><?php esc_html_e( 'Dispatch details can be added once the order is processed.', 'btali-dealer-distribution' ); ?></p>
			<?php endif; ?>
		</section>
	</div>

	<aside>
		<section class="bd-panel">
			<div class="bd-panel__head"><h2><?php esc_html_e( 'Customer', 'btali-dealer-distribution' ); ?></h2></div>
			<dl class="bd-dl">
				<dt><?php esc_html_e( 'Name', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( $a->customer_name ); ?></dd>
				<dt><?php esc_html_e( 'Phone', 'btali-dealer-distribution' ); ?></dt><dd><?php echo $a->customer_phone ? '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $a->customer_phone ) ) . '">' . esc_html( $a->customer_phone ) . '</a>' : '—'; ?></dd>
				<dt><?php esc_html_e( 'Email', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( $a->customer_email ? $a->customer_email : '—' ); ?></dd>
				<dt><?php esc_html_e( 'Payment', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( $order ? $order->get_payment_method_title() : $a->payment_method ); ?></dd>
			</dl>
			<h3 class="bd-h3"><?php esc_html_e( 'Delivery address', 'btali-dealer-distribution' ); ?></h3>
			<address class="bd-address"><?php echo wp_kses( $address ? $address : '—', array( 'br' => array() ) ); ?></address>
			<?php if ( $order && $order->get_customer_note() ) : ?>
				<h3 class="bd-h3"><?php esc_html_e( 'Customer note', 'btali-dealer-distribution' ); ?></h3>
				<p><?php echo esc_html( $order->get_customer_note() ); ?></p>
			<?php endif; ?>
		</section>
		<section class="bd-panel">
			<div class="bd-panel__head"><h2><?php esc_html_e( 'Progress', 'btali-dealer-distribution' ); ?></h2></div>
			<ol class="bd-steps">
				<?php foreach ( Btali_DD_Customer_Order_View::steps( $status ) as $step ) : ?>
					<li class="bd-steps__item<?php echo ! empty( $step['done'] ) ? ' is-done' : ''; ?><?php echo ! empty( $step['current'] ) ? ' is-current' : ''; ?>"><?php echo esc_html( $step['label'] ); ?></li>
				<?php endforeach; ?>
			</ol>
			<dl class="bd-dl">
				<?php if ( $a->accepted_at ) : ?><dt><?php esc_html_e( 'Accepted', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( Btali_DD_Utils::format_datetime( $a->accepted_at ) ); ?></dd><?php endif; ?>
				<?php if ( $a->dispatched_at ) : ?><dt><?php esc_html_e( 'Dispatched', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( Btali_DD_Utils::format_datetime( $a->dispatched_at ) ); ?></dd><?php endif; ?>
				<?php if ( $a->delivered_at ) : ?><dt><?php esc_html_e( 'Delivered', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( Btali_DD_Utils::format_datetime( $a->delivered_at ) ); ?></dd><?php endif; ?>
			</dl>
		</section>
	</aside>
</div>
