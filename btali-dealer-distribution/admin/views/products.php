<?php
/**
 * Admin product → dealer mapping.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
global $wpdb;
$dealers   = Btali_DD_Admin_UI::dealer_options();
$dealer_id = absint( Btali_DD_Admin_UI::get( 'dealer_id' ) );
$products  = Btali_DD_Inventory_Manager::mappable_products();
$inv       = Btali_DD_Database::table( 'dealer_inventory' );
$d         = Btali_DD_Database::table( 'dealers' );
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$map = $wpdb->get_results( "SELECT i.product_id, COUNT(*) AS dealers, SUM(i.is_enabled = 1 AND dl.status = 'active') AS active_dealers, SUM(GREATEST(i.physical_stock - i.reserved_stock, 0)) AS available FROM {$inv} i INNER JOIN {$d} dl ON dl.id = i.dealer_id GROUP BY i.product_id", OBJECT_K );
$s        = strtolower( Btali_DD_Admin_UI::get( 's' ) );
?>
<div class="btali-box">
	<h2><?php esc_html_e( 'Add products to a dealer catalogue', 'btali-dealer-distribution' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Simple products and individual variations can be mapped. Variable parents are represented by their variations. Stock starts at 0 until the dealer (or you) sets it.', 'btali-dealer-distribution' ); ?></p>
	<?php Btali_DD_Admin_UI::form_open( 'product_map' ); ?>
		<p><?php Btali_DD_Admin_UI::select( 'dealer_id', $dealers, (string) $dealer_id, __( '— Select dealer —', 'btali-dealer-distribution' ), array( 'required' => 'required' ) ); ?></p>
		<p><select name="product_ids[]" multiple size="10" class="btali-multi" required>
			<?php foreach ( $products as $pid => $label ) : ?><option value="<?php echo esc_attr( (string) $pid ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
		</select><br><span class="description"><?php esc_html_e( 'Hold Ctrl / Cmd to select several.', 'btali-dealer-distribution' ); ?></span></p>
		<p><button class="button button-primary" type="submit"><?php esc_html_e( 'Map products', 'btali-dealer-distribution' ); ?></button></p>
	</form>
</div>

<h2><?php esc_html_e( 'Catalogue coverage', 'btali-dealer-distribution' ); ?></h2>
<form method="get" class="btali-filters"><input type="hidden" name="page" value="btali-dd-products"><?php Btali_DD_Admin_UI::input( 's', __( 'Filter products', 'btali-dealer-distribution' ) ); ?><button class="button"><?php esc_html_e( 'Filter', 'btali-dealer-distribution' ); ?></button></form>
<table class="widefat striped btali-table">
	<thead><tr><th><?php esc_html_e( 'Product', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Dealers mapped', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Active & selling', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Total available (all dealers)', 'btali-dealer-distribution' ); ?></th><th></th></tr></thead>
	<tbody>
	<?php
	$shown = 0;
	foreach ( $products as $pid => $label ) :
		if ( $s && false === strpos( strtolower( $label ), $s ) ) {
			continue;
		}
		++$shown;
		$m = $map[ $pid ] ?? null;
		?>
		<tr class="<?php echo ( ! $m || ! (int) $m->active_dealers ) ? 'btali-row-muted' : ''; ?>">
			<td><a href="<?php echo esc_url( get_edit_post_link( wp_get_post_parent_id( $pid ) ? wp_get_post_parent_id( $pid ) : $pid ) ); ?>"><?php echo esc_html( $label ); ?></a></td>
			<td><?php echo esc_html( $m ? (string) $m->dealers : '0' ); ?></td>
			<td><?php echo esc_html( $m ? (string) (int) $m->active_dealers : '0' ); ?></td>
			<td><?php echo esc_html( $m ? (string) (int) $m->available : '0' ); ?></td>
			<td><a href="<?php echo esc_url( Btali_DD_Admin_UI::url( 'btali-dd-inventory', array( 'product_id' => $pid ) ) ); ?>"><?php esc_html_e( 'Dealer stock', 'btali-dealer-distribution' ); ?></a></td>
		</tr>
	<?php endforeach; ?>
	<?php if ( ! $shown ) : ?><tr><td colspan="5"><?php esc_html_e( 'No products.', 'btali-dealer-distribution' ); ?></td></tr><?php endif; ?>
	</tbody>
</table>
