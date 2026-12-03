<?php
/**
 * Admin PIN code management.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
$per       = 50;
$dealer_id = absint( Btali_DD_Admin_UI::get( 'dealer_id' ) );
$res       = Btali_DD_Pincode_Manager::query(
	array(
		'dealer_id' => $dealer_id,
		'search'    => Btali_DD_Admin_UI::get( 's' ),
		'page'      => Btali_DD_Admin_UI::paged(),
		'per_page'  => $per,
	)
);
$dealers   = Btali_DD_Admin_UI::dealer_options();
$check     = Btali_DD_Utils::normalize_pincode( Btali_DD_Admin_UI::get( 'check' ) );
?>
<div class="btali-cols">
	<div class="btali-col btali-box">
		<h2><?php esc_html_e( 'Assign PIN codes', 'btali-dealer-distribution' ); ?></h2>
		<?php Btali_DD_Admin_UI::form_open( 'pincode_assign' ); ?>
			<p><label><?php esc_html_e( 'Dealer', 'btali-dealer-distribution' ); ?><br><?php Btali_DD_Admin_UI::select( 'dealer_id', $dealers, (string) $dealer_id, __( '— Select dealer —', 'btali-dealer-distribution' ), array( 'required' => 'required' ) ); ?></label></p>
			<p><label><?php esc_html_e( 'PIN codes', 'btali-dealer-distribution' ); ?><br><textarea name="pincodes" rows="4" class="large-text code" required placeholder="452001, 452002"></textarea></label></p>
			<?php if ( Btali_DD_Settings::bool( 'territory_priority' ) ) : ?>
				<p><label><?php esc_html_e( 'Priority (lower wins)', 'btali-dealer-distribution' ); ?> <input type="number" name="priority" min="1" max="999" value="10"></label></p>
			<?php endif; ?>
			<p><button class="button button-primary" type="submit"><?php esc_html_e( 'Assign', 'btali-dealer-distribution' ); ?></button></p>
		</form>
	</div>
	<div class="btali-col btali-box">
		<h2><?php esc_html_e( 'Bulk import (CSV)', 'btali-dealer-distribution' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Columns: pincode, dealer_code, priority (optional). A header row is allowed. Conflicting PINs are skipped and reported.', 'btali-dealer-distribution' ); ?></p>
		<?php Btali_DD_Admin_UI::form_open( 'pincode_import', array(), '', true ); ?>
			<p><input type="file" name="csv" accept=".csv,text/csv" required></p>
			<p><label><input type="checkbox" name="replace" value="1"> <?php esc_html_e( 'Replace each listed dealer’s existing PIN list', 'btali-dealer-distribution' ); ?></label></p>
			<p><button class="button" type="submit"><?php esc_html_e( 'Import', 'btali-dealer-distribution' ); ?></button> <a href="<?php echo esc_url( Btali_DD_Admin_UI::export_url( 'pincodes' ) ); ?>"><?php esc_html_e( 'Export current assignments', 'btali-dealer-distribution' ); ?></a></p>
		</form>
	</div>
	<div class="btali-col btali-box">
		<h2><?php esc_html_e( 'Check a PIN code', 'btali-dealer-distribution' ); ?></h2>
		<form method="get"><input type="hidden" name="page" value="btali-dd-pincodes"><input name="check" maxlength="6" inputmode="numeric" value="<?php echo esc_attr( $check ); ?>"> <button class="button" type="submit"><?php esc_html_e( 'Check', 'btali-dealer-distribution' ); ?></button></form>
		<?php
		if ( $check ) :
			$d = Btali_DD_Utils::is_valid_pincode( $check ) ? Btali_DD_Pincode_Manager::resolve_dealer( $check ) : 0;
			$o = $d ? Btali_DD_Dealer_Manager::get( $d ) : null;
			?>
			<p><?php echo $o ? esc_html( sprintf( /* translators: 1: pin 2: dealer */ __( '%1$s is served by %2$s.', 'btali-dealer-distribution' ), $check, $o->business_name ) ) : esc_html( sprintf( /* translators: %s pin */ __( '%s is not serviceable (no active dealer).', 'btali-dealer-distribution' ), $check ) ); ?></p>
		<?php endif; ?>
	</div>
</div>

<?php Btali_DD_Admin_UI::filters_open( 'btali-dd-pincodes' ); ?>
<?php Btali_DD_Admin_UI::input( 's', __( 'PIN prefix', 'btali-dealer-distribution' ) ); ?>
<?php Btali_DD_Admin_UI::select( 'dealer_id', $dealers, (string) $dealer_id, __( 'All dealers', 'btali-dealer-distribution' ) ); ?>
<?php Btali_DD_Admin_UI::filters_close( 'btali-dd-pincodes', Btali_DD_Admin_UI::export_url( 'pincodes', array( 'dealer_id' => $dealer_id ? (string) $dealer_id : '' ) ) ); ?>

<table class="widefat striped btali-table">
	<thead><tr><th><?php esc_html_e( 'PIN code', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Dealer', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Dealer status', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Priority', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Active dealers on PIN', 'btali-dealer-distribution' ); ?></th><th></th></tr></thead>
	<tbody>
	<?php if ( ! $res['rows'] ) : ?><tr><td colspan="6"><?php esc_html_e( 'No PIN codes assigned.', 'btali-dealer-distribution' ); ?></td></tr><?php endif; ?>
	<?php foreach ( $res['rows'] as $p ) : ?>
		<tr class="<?php echo (int) $p->active_dealers > 1 ? 'btali-row-warn' : ''; ?>">
			<td><strong><?php echo esc_html( $p->pincode ); ?></strong></td>
			<td><a href="<?php echo esc_url( Btali_DD_Admin_UI::url( 'btali-dd-dealers', array( 'edit' => $p->dealer_id ) ) ); ?>"><?php echo esc_html( $p->business_name . ' (' . $p->dealer_code . ')' ); ?></a></td>
			<td><?php echo esc_html( $p->dealer_status ); ?></td>
			<td><?php echo esc_html( (string) $p->priority ); ?></td>
			<td><?php echo esc_html( (string) $p->active_dealers ); ?><?php echo (int) $p->active_dealers > 1 ? ' ' . esc_html__( '(shared – resolved by priority)', 'btali-dealer-distribution' ) : ''; ?></td>
			<td><?php Btali_DD_Admin_UI::form_open( 'pincode_remove', array( 'dealer_id' => $p->dealer_id, 'pincode' => $p->pincode ), 'btali-inline' ); ?><button class="button-link button-link-delete" type="submit" data-btali-confirm><?php esc_html_e( 'Remove', 'btali-dealer-distribution' ); ?></button></form></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php Btali_DD_Admin_UI::pagination( $res['total'], $per ); ?>
