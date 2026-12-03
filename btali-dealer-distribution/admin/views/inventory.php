<?php
/**
 * Admin dealer inventory (with override).
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
$per        = 30;
$dealer_id  = absint( Btali_DD_Admin_UI::get( 'dealer_id' ) );
$product_id = absint( Btali_DD_Admin_UI::get( 'product_id' ) );
if ( 'history' === Btali_DD_Admin_UI::get( 'view' ) ) {
	$h = Btali_DD_Inventory_Manager::history( array( 'dealer_id' => $dealer_id, 'product_id' => $product_id, 'page' => Btali_DD_Admin_UI::paged(), 'per_page' => 50 ) );
	echo '<p><a href="' . esc_url( remove_query_arg( array( 'view', 'paged' ), Btali_DD_Admin_UI::current_url() ) ) . '">&larr; ' . esc_html__( 'Back to inventory', 'btali-dealer-distribution' ) . '</a></p>';
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Time', 'btali-dealer-distribution' ) . '</th><th>' . esc_html__( 'Product', 'btali-dealer-distribution' ) . '</th><th>' . esc_html__( 'Type', 'btali-dealer-distribution' ) . '</th><th>' . esc_html__( 'Change', 'btali-dealer-distribution' ) . '</th><th>' . esc_html__( 'Before → after', 'btali-dealer-distribution' ) . '</th><th>' . esc_html__( 'By', 'btali-dealer-distribution' ) . '</th><th>' . esc_html__( 'Reference / note', 'btali-dealer-distribution' ) . '</th></tr></thead><tbody>';
	foreach ( $h['rows'] as $r ) {
		echo '<tr><td>' . esc_html( Btali_DD_Utils::format_datetime( $r->created_at ) ) . '</td><td>' . esc_html( $r->product_label ) . '</td><td>' . esc_html( $r->change_type ) . '</td><td>' . esc_html( ( $r->quantity_change > 0 ? '+' : '' ) . $r->quantity_change ) . '</td><td>' . esc_html( $r->physical_before . ' → ' . $r->physical_after ) . '</td><td>' . esc_html( $r->user_name ? $r->user_name : __( 'system', 'btali-dealer-distribution' ) ) . '</td><td>' . esc_html( trim( $r->reference . ' ' . $r->note ) ) . '</td></tr>';
	}
	if ( ! $h['rows'] ) {
		echo '<tr><td colspan="7">' . esc_html__( 'No history.', 'btali-dealer-distribution' ) . '</td></tr>';
	}
	echo '</tbody></table>';
	Btali_DD_Admin_UI::pagination( $h['total'], 50 );
	return;
}
$res = Btali_DD_Inventory_Manager::query(
	array(
		'dealer_id'  => $dealer_id,
		'product_id' => $product_id,
		'search'     => Btali_DD_Admin_UI::get( 's' ),
		'status'     => Btali_DD_Admin_UI::get( 'stock' ),
		'orderby'    => Btali_DD_Admin_UI::get( 'orderby', 'dealer' ),
		'order'      => Btali_DD_Admin_UI::get( 'order', 'asc' ),
		'page'       => Btali_DD_Admin_UI::paged(),
		'per_page'   => $per,
	)
);
$stock_opts = array(
	'in'         => __( 'In stock', 'btali-dealer-distribution' ),
	'low'        => __( 'Low stock', 'btali-dealer-distribution' ),
	'out'        => __( 'Out of stock', 'btali-dealer-distribution' ),
	'low_or_out' => __( 'Low or out', 'btali-dealer-distribution' ),
);
?>
<?php Btali_DD_Admin_UI::filters_open( 'btali-dd-inventory' ); ?>
<?php Btali_DD_Admin_UI::input( 's', __( 'Product or SKU', 'btali-dealer-distribution' ) ); ?>
<?php Btali_DD_Admin_UI::select( 'dealer_id', Btali_DD_Admin_UI::dealer_options(), (string) $dealer_id, __( 'All dealers', 'btali-dealer-distribution' ) ); ?>
<?php Btali_DD_Admin_UI::select( 'stock', $stock_opts, Btali_DD_Admin_UI::get( 'stock' ), __( 'Any stock level', 'btali-dealer-distribution' ) ); ?>
<?php if ( $product_id ) : ?><input type="hidden" name="product_id" value="<?php echo esc_attr( (string) $product_id ); ?>"><?php endif; ?>
<?php Btali_DD_Admin_UI::filters_close( 'btali-dd-inventory', Btali_DD_Admin_UI::export_url( 'inventory', array( 'dealer_id' => $dealer_id ? (string) $dealer_id : '' ) ) ); ?>
<p><a href="<?php echo esc_url( add_query_arg( 'view', 'history', Btali_DD_Admin_UI::current_url() ) ); ?>"><?php esc_html_e( 'View stock history', 'btali-dealer-distribution' ); ?></a></p>

<table class="widefat striped btali-table">
	<thead><tr>
		<?php echo Btali_DD_Admin_UI::th( __( 'Dealer', 'btali-dealer-distribution' ), 'dealer' ) . Btali_DD_Admin_UI::th( __( 'Product', 'btali-dealer-distribution' ), 'product' ) . Btali_DD_Admin_UI::th( __( 'SKU', 'btali-dealer-distribution' ), 'sku' ) . Btali_DD_Admin_UI::th( __( 'Physical', 'btali-dealer-distribution' ), 'physical' ) . Btali_DD_Admin_UI::th( __( 'Reserved', 'btali-dealer-distribution' ), 'reserved' ) . Btali_DD_Admin_UI::th( __( 'Available', 'btali-dealer-distribution' ), 'available' ) . Btali_DD_Admin_UI::th( __( 'Status', 'btali-dealer-distribution' ) ) . Btali_DD_Admin_UI::th( __( 'Updated', 'btali-dealer-distribution' ), 'updated' ) . Btali_DD_Admin_UI::th( __( 'Override', 'btali-dealer-distribution' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</tr></thead>
	<tbody>
	<?php if ( ! $res['rows'] ) : ?><tr><td colspan="9"><?php esc_html_e( 'No inventory rows.', 'btali-dealer-distribution' ); ?></td></tr><?php endif; ?>
	<?php foreach ( $res['rows'] as $r ) : ?>
		<tr class="<?php echo $r->is_enabled ? '' : 'btali-row-muted'; ?>">
			<td><?php echo esc_html( $r->business_name ); ?></td>
			<td><?php echo esc_html( $r->product_label ); ?><?php echo $r->is_enabled ? '' : ' <em>(' . esc_html__( 'disabled', 'btali-dealer-distribution' ) . ')</em>'; ?></td>
			<td><?php echo esc_html( $r->sku ); ?></td>
			<td><?php echo esc_html( (string) $r->physical_stock ); ?></td>
			<td><?php echo esc_html( (string) $r->reserved_stock ); ?></td>
			<td><strong><?php echo esc_html( (string) $r->available ); ?></strong></td>
			<td><?php echo Btali_DD_Admin_UI::badge( 'stock-' . $r->status_key, $r->status_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
			<td><?php echo esc_html( Btali_DD_Utils::format_datetime( $r->updated_at ) ); ?></td>
			<td>
				<details class="btali-details"><summary class="button button-small"><?php esc_html_e( 'Adjust', 'btali-dealer-distribution' ); ?></summary>
					<?php Btali_DD_Admin_UI::form_open( 'stock_set', array( 'dealer_id' => $r->dealer_id, 'product_id' => $r->product_id ), 'btali-pop' ); ?>
						<p><select name="mode"><option value="set"><?php esc_html_e( 'Set physical to', 'btali-dealer-distribution' ); ?></option><option value="add"><?php esc_html_e( 'Add', 'btali-dealer-distribution' ); ?></option><option value="remove"><?php esc_html_e( 'Remove', 'btali-dealer-distribution' ); ?></option></select> <input type="number" name="quantity" min="0" max="1000000" required style="width:90px"></p>
						<p><label><?php esc_html_e( 'Low-stock threshold', 'btali-dealer-distribution' ); ?> <input type="number" name="low_stock_threshold" min="0" value="<?php echo esc_attr( (string) $r->low_stock_threshold ); ?>" style="width:70px"></label></p>
						<p><label><input type="checkbox" name="is_enabled" value="1" <?php checked( (int) $r->is_enabled, 1 ); ?>> <?php esc_html_e( 'Listed for sale', 'btali-dealer-distribution' ); ?></label></p>
						<p><label><input type="checkbox" name="override" value="1"> <?php esc_html_e( 'Allow below reserved (override)', 'btali-dealer-distribution' ); ?></label></p>
						<p><input name="note" class="widefat" placeholder="<?php esc_attr_e( 'Reason (recorded in audit log)', 'btali-dealer-distribution' ); ?>"></p>
						<p><button class="button button-primary" type="submit"><?php esc_html_e( 'Save', 'btali-dealer-distribution' ); ?></button></p>
					</form>
				</details>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php Btali_DD_Admin_UI::pagination( $res['total'], $per ); ?>
