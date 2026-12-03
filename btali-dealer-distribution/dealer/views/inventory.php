<?php
/**
 * Dealer inventory management.
 *
 * @package BtaliDealerDistribution
 * @var object $dealer
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
$f = array(
	's'     => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
	'stock' => isset( $_GET['stock'] ) ? sanitize_key( $_GET['stock'] ) : '',
	'view'  => isset( $_GET['view'] ) && 'history' === $_GET['view'] ? 'history' : '',
);
$pg = max( 1, absint( $_GET['pg'] ?? 1 ) );
// phpcs:enable
$did      = (int) $dealer->id;
$per      = 25;
$statuses = array(
	''           => __( 'All', 'btali-dealer-distribution' ),
	'in'         => __( 'In stock', 'btali-dealer-distribution' ),
	'low'        => __( 'Low stock', 'btali-dealer-distribution' ),
	'out'        => __( 'Out of stock', 'btali-dealer-distribution' ),
	'low_or_out' => __( 'Low or out', 'btali-dealer-distribution' ),
);
$labels   = array(
	'in_stock'     => __( 'In stock', 'btali-dealer-distribution' ),
	'limited'      => __( 'Low stock', 'btali-dealer-distribution' ),
	'out_of_stock' => __( 'Out of stock', 'btali-dealer-distribution' ),
);
?>
<nav class="bd-tabs" aria-label="<?php esc_attr_e( 'Inventory views', 'btali-dealer-distribution' ); ?>">
	<a class="bd-tabs__link<?php echo 'history' !== $f['view'] ? ' is-active' : ''; ?>" href="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( 'inventory' ) ); ?>"><?php esc_html_e( 'Stock levels', 'btali-dealer-distribution' ); ?></a>
	<a class="bd-tabs__link<?php echo 'history' === $f['view'] ? ' is-active' : ''; ?>" href="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( 'inventory', array( 'view' => 'history' ) ) ); ?>"><?php esc_html_e( 'Stock history', 'btali-dealer-distribution' ); ?></a>
</nav>

<?php
if ( 'history' === $f['view'] ) :
	$h = Btali_DD_Inventory_Manager::history( array( 'dealer_id' => $did, 'page' => $pg, 'per_page' => $per ) );
	?>
	<section class="bd-panel">
		<?php if ( ! $h['rows'] ) : ?>
			<div class="bd-empty"><p><?php esc_html_e( 'No stock movements yet.', 'btali-dealer-distribution' ); ?></p></div>
		<?php else : ?>
			<div class="bd-table-wrap"><table class="bd-table">
				<thead><tr><th><?php esc_html_e( 'Date', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Product', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Type', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Change', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Stock after', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Reference / note', 'btali-dealer-distribution' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $h['rows'] as $r ) : ?>
					<tr>
						<td data-label="<?php esc_attr_e( 'Date', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( Btali_DD_Utils::format_datetime( $r->created_at ) ); ?></td>
						<td data-label="<?php esc_attr_e( 'Product', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $r->product_label ); ?></td>
						<td data-label="<?php esc_attr_e( 'Type', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( ucwords( str_replace( '_', ' ', $r->change_type ) ) ); ?></td>
						<td data-label="<?php esc_attr_e( 'Change', 'btali-dealer-distribution' ); ?>" class="<?php echo $r->quantity_change < 0 ? 'bd-neg' : 'bd-pos'; ?>"><?php echo esc_html( ( $r->quantity_change > 0 ? '+' : '' ) . $r->quantity_change ); ?></td>
						<td data-label="<?php esc_attr_e( 'Stock after', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( (string) $r->physical_after ); ?></td>
						<td data-label="<?php esc_attr_e( 'Reference / note', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( trim( $r->reference . ' ' . $r->note ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
			<?php Btali_DD_Dealer_Dashboard::pagination( $h['total'], $per, $pg, 'inventory', array( 'view' => 'history' ) ); ?>
		<?php endif; ?>
	</section>
	<?php
	return;
endif;

$res = Btali_DD_Inventory_Manager::query(
	array(
		'dealer_id' => $did,
		'search'    => $f['s'],
		'status'    => $f['stock'],
		'page'      => $pg,
		'per_page'  => $per,
	)
);
?>
<form class="bd-filters" method="get" action="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( 'inventory' ) ); ?>" role="search">
	<?php if ( ! get_option( 'permalink_structure' ) ) : ?>
		<input type="hidden" name="btali_portal" value="dashboard"><input type="hidden" name="btali_tab" value="inventory">
	<?php endif; ?>
	<div class="bd-field"><label for="inv-s"><?php esc_html_e( 'Search', 'btali-dealer-distribution' ); ?></label><input id="inv-s" type="search" name="s" value="<?php echo esc_attr( $f['s'] ); ?>" placeholder="<?php esc_attr_e( 'Product or SKU', 'btali-dealer-distribution' ); ?>"></div>
	<div class="bd-field"><label for="inv-st"><?php esc_html_e( 'Stock', 'btali-dealer-distribution' ); ?></label>
		<select id="inv-st" name="stock"><?php foreach ( $statuses as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f['stock'], $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select></div>
	<div class="bd-filters__actions"><button class="bd-btn bd-btn--primary" type="submit"><?php esc_html_e( 'Filter', 'btali-dealer-distribution' ); ?></button>
		<a class="bd-btn" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'btali_dd_dealer_export', 'type' => 'inventory' ), admin_url( 'admin-post.php' ) ), 'btali_dd_dealer_export' ) ); ?>"><?php esc_html_e( 'Export CSV', 'btali-dealer-distribution' ); ?></a></div>
</form>

<section class="bd-panel">
	<?php if ( ! $res['rows'] ) : ?>
		<div class="bd-empty">
			<p><?php esc_html_e( 'No products in your catalogue match.', 'btali-dealer-distribution' ); ?></p>
			<a class="bd-btn bd-btn--primary" href="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( 'products' ) ); ?>"><?php esc_html_e( 'Add products', 'btali-dealer-distribution' ); ?></a>
		</div>
	<?php else : ?>
		<p class="bd-muted"><?php esc_html_e( 'Available = physical stock − stock reserved for carts and open orders. Customers only see availability labels, never your quantities.', 'btali-dealer-distribution' ); ?></p>
		<form method="post" id="bd-bulk-form"><?php Btali_DD_Dealer_Dashboard::form_fields( 'stock_bulk' ); ?></form>
		<div class="bd-table-wrap"><table class="bd-table bd-table--inventory">
			<thead><tr>
				<th><?php esc_html_e( 'Product', 'btali-dealer-distribution' ); ?></th>
				<th><?php esc_html_e( 'SKU', 'btali-dealer-distribution' ); ?></th>
				<th><?php esc_html_e( 'Physical', 'btali-dealer-distribution' ); ?></th>
				<th><?php esc_html_e( 'Reserved', 'btali-dealer-distribution' ); ?></th>
				<th><?php esc_html_e( 'Available', 'btali-dealer-distribution' ); ?></th>
				<th><?php esc_html_e( 'Status', 'btali-dealer-distribution' ); ?></th>
				<th><?php esc_html_e( 'Set physical stock', 'btali-dealer-distribution' ); ?></th>
				<th><span class="screen-reader-text"><?php esc_html_e( 'More', 'btali-dealer-distribution' ); ?></span></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $res['rows'] as $r ) : ?>
				<tr class="<?php echo $r->is_enabled ? '' : 'is-disabled'; ?>">
					<td data-label="<?php esc_attr_e( 'Product', 'btali-dealer-distribution' ); ?>"><strong><?php echo esc_html( $r->product_label ); ?></strong><?php echo $r->is_enabled ? '' : ' <span class="bd-pill">' . esc_html__( 'Disabled', 'btali-dealer-distribution' ) . '</span>'; ?></td>
					<td data-label="<?php esc_attr_e( 'SKU', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $r->sku ? $r->sku : '—' ); ?></td>
					<td data-label="<?php esc_attr_e( 'Physical', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( (string) $r->physical_stock ); ?></td>
					<td data-label="<?php esc_attr_e( 'Reserved', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( (string) $r->reserved_stock ); ?></td>
					<td data-label="<?php esc_attr_e( 'Available', 'btali-dealer-distribution' ); ?>"><strong><?php echo esc_html( (string) max( 0, (int) $r->available ) ); ?></strong></td>
					<td data-label="<?php esc_attr_e( 'Status', 'btali-dealer-distribution' ); ?>"><?php echo Btali_DD_Dealer_Dashboard::pill( 'stock-' . $r->status_key, $labels[ $r->status_key ] ?? $r->status_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<td data-label="<?php esc_attr_e( 'Set physical stock', 'btali-dealer-distribution' ); ?>"><input class="bd-qty" form="bd-bulk-form" type="number" min="<?php echo esc_attr( (string) $r->reserved_stock ); ?>" max="1000000" step="1" name="stock[<?php echo esc_attr( (string) $r->product_id ); ?>]" value="<?php echo esc_attr( (string) $r->physical_stock ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s product */ __( 'Physical stock for %s', 'btali-dealer-distribution' ), $r->product_label ) ); ?>"></td>
					<td>
						<details class="bd-details bd-details--pop">
							<summary class="bd-btn bd-btn--small"><?php esc_html_e( 'Adjust', 'btali-dealer-distribution' ); ?></summary>
							<form method="post" class="bd-form bd-pop">
								<?php Btali_DD_Dealer_Dashboard::form_fields( 'stock' ); ?>
								<input type="hidden" name="product_id" value="<?php echo esc_attr( (string) $r->product_id ); ?>">
								<div class="bd-form-row">
									<div class="bd-field"><label><?php esc_html_e( 'Mode', 'btali-dealer-distribution' ); ?></label>
										<select name="mode"><option value="add"><?php esc_html_e( 'Add stock', 'btali-dealer-distribution' ); ?></option><option value="remove"><?php esc_html_e( 'Remove stock', 'btali-dealer-distribution' ); ?></option><option value="set"><?php esc_html_e( 'Set exact', 'btali-dealer-distribution' ); ?></option></select></div>
									<div class="bd-field"><label><?php esc_html_e( 'Quantity', 'btali-dealer-distribution' ); ?></label><input type="number" name="quantity" min="0" max="1000000" required></div>
								</div>
								<div class="bd-form-row">
									<div class="bd-field"><label><?php esc_html_e( 'Low-stock alert at', 'btali-dealer-distribution' ); ?></label><input type="number" name="low_stock_threshold" min="0" value="<?php echo esc_attr( (string) $r->low_stock_threshold ); ?>"></div>
									<div class="bd-field bd-field--check"><label><input type="checkbox" name="is_enabled" value="1" <?php checked( (int) $r->is_enabled, 1 ); ?>> <?php esc_html_e( 'Sell this product', 'btali-dealer-distribution' ); ?></label></div>
								</div>
								<div class="bd-field"><label><?php esc_html_e( 'Note', 'btali-dealer-distribution' ); ?></label><input name="note" maxlength="200" placeholder="<?php esc_attr_e( 'e.g. New consignment received', 'btali-dealer-distribution' ); ?>"></div>
								<button class="bd-btn bd-btn--primary" type="submit"><?php esc_html_e( 'Save', 'btali-dealer-distribution' ); ?></button>
							</form>
						</details>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
		<div class="bd-sticky-actions"><button class="bd-btn bd-btn--primary" type="submit" form="bd-bulk-form"><?php esc_html_e( 'Save stock changes', 'btali-dealer-distribution' ); ?></button></div>
		<?php Btali_DD_Dealer_Dashboard::pagination( $res['total'], $per, $pg, 'inventory', array_filter( $f ) ); ?>
	<?php endif; ?>
</section>
