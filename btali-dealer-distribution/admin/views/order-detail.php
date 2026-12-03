<?php
/**
 * Admin order detail with overrides.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
global $wpdb;
$order_id = absint( Btali_DD_Admin_UI::get( 'order' ) );
$alloc    = Btali_DD_Order_Allocation::get( $order_id, true );
$order    = wc_get_order( $order_id );
echo '<p><a href="' . esc_url( Btali_DD_Admin_UI::url( 'btali-dd-orders' ) ) . '">&larr; ' . esc_html__( 'All dealer orders', 'btali-dealer-distribution' ) . '</a></p>';
if ( ! $order ) {
	echo '<div class="notice notice-error"><p>' . esc_html__( 'Order not found.', 'btali-dealer-distribution' ) . '</p></div>';
	return;
}
if ( ! $alloc ) {
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'This order has not been allocated to a dealer.', 'btali-dealer-distribution' ) . '</p></div>';
	Btali_DD_Admin_UI::form_open( 'order_assign', array( 'order_id' => $order_id ) );
	Btali_DD_Admin_UI::select( 'dealer_id', Btali_DD_Admin_UI::dealer_options( true ), '', __( '— Select active dealer —', 'btali-dealer-distribution' ), array( 'required' => 'required' ) );
	echo '<button class="button button-primary" type="submit">' . esc_html__( 'Allocate', 'btali-dealer-distribution' ) . '</button></form>';
	return;
}
$items    = Btali_DD_Order_Allocation::items( $order_id );
$invoice  = Btali_DD_Dealer_Invoice::current( $order_id );
$versions = Btali_DD_Dealer_Invoice::versions( $order_id );
$dispatch = Btali_DD_Dispatch_Manager::get( $order_id );
$rt       = Btali_DD_Database::table( 'stock_reservations' );
$res_rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$rt} WHERE order_id = %d ORDER BY id", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$tx       = Btali_DD_Database::table( 'payment_transactions' );
$tx_rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, provider, type, provider_payment_id, amount, currency, status, verified, created_at FROM {$tx} WHERE order_id = %d ORDER BY id", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$tr       = Btali_DD_Database::table( 'route_transfers' );
$tr_rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tr} WHERE order_id = %d ORDER BY id", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$log      = Btali_DD_Audit_Log::query( array( 'object_type' => 'order', 'object_id' => $order_id, 'per_page' => 30 ) );
?>
<h2>
	<?php /* translators: %s order number */ echo esc_html( sprintf( __( 'Order #%s', 'btali-dealer-distribution' ), $alloc->order_number ) ); ?>
	<?php echo $alloc->is_test ? Btali_DD_Admin_UI::badge( 'test', 'TEST ORDER' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<?php echo Btali_DD_Admin_UI::badge( $alloc->fulfilment_status, Btali_DD_Order_Manager::label( $alloc->fulfilment_status ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<?php echo Btali_DD_Admin_UI::badge( 'pay-' . $alloc->payment_status, Btali_DD_Order_Manager::payment_statuses()[ $alloc->payment_status ] ?? $alloc->payment_status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<a class="page-title-action" href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><?php esc_html_e( 'Open in WooCommerce', 'btali-dealer-distribution' ); ?></a>
</h2>

<div class="btali-cols">
	<div class="btali-col">
		<div class="btali-box">
			<h3><?php esc_html_e( 'Summary', 'btali-dealer-distribution' ); ?></h3>
			<table class="widefat striped btali-kv">
				<tr><th><?php esc_html_e( 'Dealer', 'btali-dealer-distribution' ); ?></th><td><?php $dl = Btali_DD_Dealer_Manager::get( (int) $alloc->dealer_id ); echo $dl ? '<a href="' . esc_url( Btali_DD_Admin_UI::url( 'btali-dd-dealers', array( 'edit' => $dl->id ) ) ) . '">' . esc_html( $dl->business_name . ' (' . $dl->dealer_code . ')' ) . '</a>' : '—'; ?></td></tr>
				<tr><th><?php esc_html_e( 'Delivery PIN', 'btali-dealer-distribution' ); ?></th><td><?php echo esc_html( $alloc->pincode ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Customer', 'btali-dealer-distribution' ); ?></th><td><?php echo esc_html( $alloc->customer_name . ' · ' . $alloc->customer_phone . ' · ' . $alloc->customer_email ); ?></td></tr>
				<tr><th><?php esc_html_e( 'WooCommerce status', 'btali-dealer-distribution' ); ?></th><td><?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?> · <?php echo esc_html( $order->get_payment_method_title() ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Totals', 'btali-dealer-distribution' ); ?></th><td><?php echo esc_html( sprintf( '%s + %s tax + %s shipping = %s', Btali_DD_Utils::money( $alloc->order_subtotal ), Btali_DD_Utils::money( $alloc->order_tax ), Btali_DD_Utils::money( $alloc->order_shipping ), Btali_DD_Utils::money( $alloc->order_total ) ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Stock committed', 'btali-dealer-distribution' ); ?></th><td><?php echo $alloc->stock_committed ? esc_html__( 'Yes (deducted from dealer stock)', 'btali-dealer-distribution' ) : esc_html__( 'No (held as reservation)', 'btali-dealer-distribution' ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Timeline', 'btali-dealer-distribution' ); ?></th><td><?php echo esc_html( sprintf( 'Created %s · Accepted %s · Dispatched %s · Delivered %s · Paid %s', Btali_DD_Utils::format_datetime( $alloc->created_at ), Btali_DD_Utils::format_datetime( $alloc->accepted_at ), Btali_DD_Utils::format_datetime( $alloc->dispatched_at ), Btali_DD_Utils::format_datetime( $alloc->delivered_at ), Btali_DD_Utils::format_datetime( $alloc->paid_at ) ) ); ?></td></tr>
			</table>
			<h3><?php esc_html_e( 'Items', 'btali-dealer-distribution' ); ?></h3>
			<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Product', 'btali-dealer-distribution' ); ?></th><th>SKU</th><th><?php esc_html_e( 'Qty', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Line total', 'btali-dealer-distribution' ); ?></th></tr></thead><tbody>
				<?php foreach ( $items as $it ) : ?><tr><td><?php echo esc_html( $it->product_name ); ?></td><td><?php echo esc_html( $it->sku ); ?></td><td><?php echo esc_html( (string) $it->quantity ); ?></td><td><?php echo esc_html( Btali_DD_Utils::money( $it->line_total + $it->line_tax ) ); ?></td></tr><?php endforeach; ?>
			</tbody></table>
			<h3><?php esc_html_e( 'Stock reservations', 'btali-dealer-distribution' ); ?></h3>
			<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Product', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Qty', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Status', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Expires', 'btali-dealer-distribution' ); ?></th></tr></thead><tbody>
				<?php foreach ( $res_rows as $r ) : ?><tr><td><?php echo esc_html( Btali_DD_Inventory_Manager::product_label( (int) $r->product_id ) ); ?></td><td><?php echo esc_html( (string) $r->quantity ); ?></td><td><?php echo esc_html( $r->status ); ?></td><td><?php echo esc_html( $r->expires_at ? Btali_DD_Utils::format_datetime( $r->expires_at ) : __( 'no expiry', 'btali-dealer-distribution' ) ); ?></td></tr><?php endforeach; ?>
				<?php if ( ! $res_rows ) : ?><tr><td colspan="4">—</td></tr><?php endif; ?>
			</tbody></table>
		</div>

		<div class="btali-box">
			<h3><?php esc_html_e( 'Activity', 'btali-dealer-distribution' ); ?></h3>
			<table class="widefat striped"><tbody>
				<?php foreach ( $log['rows'] as $l ) : ?><tr><td><?php echo esc_html( Btali_DD_Utils::format_datetime( $l->created_at ) ); ?></td><td><?php echo esc_html( $l->actor_type ); ?></td><td><code><?php echo esc_html( $l->action ); ?></code></td><td><small><?php echo esc_html( wp_html_excerpt( (string) $l->details, 200, '…' ) ); ?></small></td></tr><?php endforeach; ?>
			</tbody></table>
		</div>
	</div>

	<div class="btali-col">
		<div class="btali-box">
			<h3><?php esc_html_e( 'Override fulfilment status', 'btali-dealer-distribution' ); ?></h3>
			<?php Btali_DD_Admin_UI::form_open( 'order_status', array( 'order_id' => $order_id ) ); ?>
				<p><?php Btali_DD_Admin_UI::select( 'status', Btali_DD_Order_Manager::statuses(), $alloc->fulfilment_status ); ?></p>
				<p><textarea name="note" class="widefat" rows="2" placeholder="<?php esc_attr_e( 'Reason (added to the order notes and audit log)', 'btali-dealer-distribution' ); ?>" required></textarea></p>
				<p><button class="button" type="submit" data-btali-confirm><?php esc_html_e( 'Update status', 'btali-dealer-distribution' ); ?></button></p>
			</form>
			<?php if ( ! $alloc->stock_committed && ! in_array( $alloc->fulfilment_status, array( 'dispatched', 'delivered', 'cancelled' ), true ) ) : ?>
				<h3><?php esc_html_e( 'Reassign to another dealer', 'btali-dealer-distribution' ); ?></h3>
				<?php Btali_DD_Admin_UI::form_open( 'order_assign', array( 'order_id' => $order_id ) ); ?>
					<p><?php Btali_DD_Admin_UI::select( 'dealer_id', Btali_DD_Admin_UI::dealer_options( true ), (string) $alloc->dealer_id ); ?> <button class="button" type="submit" data-btali-confirm><?php esc_html_e( 'Reassign', 'btali-dealer-distribution' ); ?></button></p>
				</form>
			<?php endif; ?>
		</div>

		<div class="btali-box">
			<h3><?php esc_html_e( 'Payment', 'btali-dealer-distribution' ); ?></h3>
			<?php if ( $tx_rows ) : ?>
				<table class="widefat striped"><tbody>
					<?php foreach ( $tx_rows as $t ) : ?><tr><td><?php echo esc_html( $t->provider . ' / ' . $t->type ); ?></td><td><?php echo esc_html( $t->provider_payment_id ); ?></td><td><?php echo esc_html( Btali_DD_Utils::money( $t->amount / 100, $t->currency ) ); ?></td><td><?php echo esc_html( $t->status . ( $t->verified ? ' ✓' : '' ) ); ?></td></tr><?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>
			<?php if ( $alloc->is_test ) : ?>
				<p class="description"><?php esc_html_e( 'Test orders can never be marked as paid.', 'btali-dealer-distribution' ); ?></p>
			<?php elseif ( 'paid' !== $alloc->payment_status ) : ?>
				<p class="description"><?php esc_html_e( 'Use only for COD collections or bank/UPI transfers you have verified in your bank statement. Online gateway payments are recorded automatically.', 'btali-dealer-distribution' ); ?></p>
				<?php Btali_DD_Admin_UI::form_open( 'manual_payment', array( 'order_id' => $order_id ) ); ?>
					<p><label><?php esc_html_e( 'UTR / reference', 'btali-dealer-distribution' ); ?><br><input name="reference" class="widefat" minlength="6" required></label></p>
					<p><label><?php esc_html_e( 'Amount received', 'btali-dealer-distribution' ); ?><br><input name="amount" type="number" step="0.01" value="<?php echo esc_attr( $order->get_total() ); ?>" required></label></p>
					<p><label><input type="checkbox" name="confirm_verified" value="1" required> <?php esc_html_e( 'I have verified this payment was received.', 'btali-dealer-distribution' ); ?></label></p>
					<p><button class="button button-primary" type="submit"><?php esc_html_e( 'Record verified payment', 'btali-dealer-distribution' ); ?></button></p>
				</form>
			<?php endif; ?>
			<?php if ( $tr_rows ) : ?>
				<h4><?php esc_html_e( 'Dealer transfers', 'btali-dealer-distribution' ); ?></h4>
				<table class="widefat striped"><tbody>
					<?php foreach ( $tr_rows as $t ) : ?><tr><td><?php echo esc_html( $t->transfer_id ? $t->transfer_id : '—' ); ?></td><td><?php echo esc_html( Btali_DD_Utils::money( $t->amount / 100, $t->currency ) ); ?></td><td><?php echo esc_html( $t->status ); ?></td><td><small><?php echo esc_html( (string) $t->last_error ); ?></small></td></tr><?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>
		</div>

		<div class="btali-box">
			<h3><?php esc_html_e( 'GST invoice (dealer-issued)', 'btali-dealer-distribution' ); ?></h3>
			<?php if ( $versions ) : ?>
				<table class="widefat striped"><tbody>
					<?php foreach ( $versions as $iv ) : ?><tr><td>v<?php echo esc_html( (string) $iv->version ); ?><?php echo $iv->is_current ? ' ★' : ''; ?></td><td><?php echo esc_html( $iv->invoice_number ); ?></td><td><?php echo esc_html( (string) $iv->invoice_date ); ?></td><td><a href="<?php echo esc_url( Btali_DD_Dealer_Invoice::download_url( $iv ) ); ?>"><?php esc_html_e( 'PDF', 'btali-dealer-distribution' ); ?></a></td></tr><?php endforeach; ?>
				</tbody></table>
			<?php else : ?>
				<p><?php esc_html_e( 'No invoice uploaded yet.', 'btali-dealer-distribution' ); ?></p>
			<?php endif; ?>
			<?php if ( $invoice && ! $alloc->invoice_replace_allowed ) : ?>
				<?php Btali_DD_Admin_UI::form_open( 'invoice_allow_replace', array( 'order_id' => $order_id ), 'btali-inline' ); ?><button class="button" type="submit"><?php esc_html_e( 'Allow dealer to replace', 'btali-dealer-distribution' ); ?></button></form>
			<?php elseif ( $alloc->invoice_replace_allowed ) : ?>
				<p class="description"><?php esc_html_e( 'Replacement allowed (once).', 'btali-dealer-distribution' ); ?></p>
			<?php endif; ?>
			<details><summary><?php esc_html_e( 'Upload on behalf of dealer', 'btali-dealer-distribution' ); ?></summary>
				<?php Btali_DD_Admin_UI::form_open( 'invoice_upload', array( 'order_id' => $order_id ), '', true ); ?>
					<p><input name="invoice_number" placeholder="<?php esc_attr_e( 'Invoice number', 'btali-dealer-distribution' ); ?>" maxlength="16" required> <input type="date" name="invoice_date" required> <input type="number" step="0.01" name="invoice_amount" value="<?php echo esc_attr( $alloc->order_total ); ?>"></p>
					<p><input type="file" name="invoice_file" accept="application/pdf" required></p>
					<p><button class="button" type="submit"><?php esc_html_e( 'Upload', 'btali-dealer-distribution' ); ?></button></p>
				</form>
			</details>
		</div>

		<div class="btali-box">
			<h3><?php esc_html_e( 'Dispatch & tracking', 'btali-dealer-distribution' ); ?></h3>
			<?php Btali_DD_Admin_UI::form_open( 'tracking_save', array( 'order_id' => $order_id ) ); ?>
				<p><input name="courier_name" placeholder="<?php esc_attr_e( 'Courier', 'btali-dealer-distribution' ); ?>" value="<?php echo esc_attr( $dispatch->courier_name ?? '' ); ?>" required> <input name="tracking_number" placeholder="<?php esc_attr_e( 'Tracking no.', 'btali-dealer-distribution' ); ?>" value="<?php echo esc_attr( $dispatch->tracking_number ?? '' ); ?>" required></p>
				<p><input type="url" class="widefat" name="tracking_url" placeholder="https://" value="<?php echo esc_attr( $dispatch->tracking_url ?? '' ); ?>"></p>
				<p><label><?php esc_html_e( 'Dispatched', 'btali-dealer-distribution' ); ?> <input type="date" name="dispatch_date" value="<?php echo esc_attr( $dispatch->dispatch_date ?? '' ); ?>"></label> <label><?php esc_html_e( 'ETA', 'btali-dealer-distribution' ); ?> <input type="date" name="estimated_delivery" value="<?php echo esc_attr( $dispatch->estimated_delivery ?? '' ); ?>"></label></p>
				<p><textarea name="remarks" class="widefat" rows="2" placeholder="<?php esc_attr_e( 'Remarks', 'btali-dealer-distribution' ); ?>"><?php echo esc_textarea( $dispatch->remarks ?? '' ); ?></textarea></p>
				<p><button class="button" type="submit"><?php esc_html_e( 'Save tracking', 'btali-dealer-distribution' ); ?></button></p>
			</form>
		</div>
	</div>
</div>
