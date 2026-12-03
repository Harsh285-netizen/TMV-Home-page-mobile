<?php
/**
 * Admin dealers list / edit.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
$edit = Btali_DD_Admin_UI::get( 'edit' );
if ( '' !== $edit ) {
	include __DIR__ . '/dealer-edit.php';
	return;
}
$per = 20;
$res = Btali_DD_Dealer_Manager::query(
	array(
		'status'   => Btali_DD_Admin_UI::get( 'status' ),
		'search'   => Btali_DD_Admin_UI::get( 's' ),
		'orderby'  => Btali_DD_Admin_UI::get( 'orderby' ),
		'order'    => Btali_DD_Admin_UI::get( 'order' ),
		'page'     => Btali_DD_Admin_UI::paged(),
		'per_page' => $per,
	)
);
$labels = Btali_DD_Dealer_Manager::status_labels();
?>
<a href="<?php echo esc_url( Btali_DD_Admin_UI::url( 'btali-dd-dealers', array( 'edit' => 'new' ) ) ); ?>" class="page-title-action btali-title-action"><?php esc_html_e( 'Add dealer', 'btali-dealer-distribution' ); ?></a>
<?php Btali_DD_Admin_UI::filters_open( 'btali-dd-dealers' ); ?>
<?php Btali_DD_Admin_UI::input( 's', __( 'Search name, code, email, city, GSTIN', 'btali-dealer-distribution' ) ); ?>
<?php Btali_DD_Admin_UI::select( 'status', $labels, Btali_DD_Admin_UI::get( 'status' ), __( 'All statuses', 'btali-dealer-distribution' ) ); ?>
<?php Btali_DD_Admin_UI::filters_close( 'btali-dd-dealers', Btali_DD_Admin_UI::export_url( 'dealers' ) ); ?>

<table class="widefat striped btali-table">
	<thead><tr>
		<?php
		echo Btali_DD_Admin_UI::th( __( 'Code', 'btali-dealer-distribution' ), 'dealer_code' ) . Btali_DD_Admin_UI::th( __( 'Business', 'btali-dealer-distribution' ), 'business_name' ) . Btali_DD_Admin_UI::th( __( 'Contact', 'btali-dealer-distribution' ) ) . Btali_DD_Admin_UI::th( __( 'City', 'btali-dealer-distribution' ), 'city' ) . Btali_DD_Admin_UI::th( __( 'GSTIN', 'btali-dealer-distribution' ) ) . Btali_DD_Admin_UI::th( __( 'PIN codes', 'btali-dealer-distribution' ), 'pincodes' ) . Btali_DD_Admin_UI::th( __( 'Login', 'btali-dealer-distribution' ) ) . Btali_DD_Admin_UI::th( __( 'Status', 'btali-dealer-distribution' ), 'status' ) . Btali_DD_Admin_UI::th( __( 'Created', 'btali-dealer-distribution' ), 'created_at' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		?>
	</tr></thead>
	<tbody>
	<?php if ( ! $res['rows'] ) : ?>
		<tr><td colspan="9"><?php esc_html_e( 'No dealers found.', 'btali-dealer-distribution' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $res['rows'] as $d ) : ?>
		<tr>
			<td><?php echo esc_html( $d->dealer_code ); ?></td>
			<td><strong><a href="<?php echo esc_url( Btali_DD_Admin_UI::url( 'btali-dd-dealers', array( 'edit' => $d->id ) ) ); ?>"><?php echo esc_html( $d->business_name ); ?></a></strong></td>
			<td><?php echo esc_html( $d->contact_person ); ?><br><small><?php echo esc_html( $d->email . ' · ' . $d->mobile ); ?></small></td>
			<td><?php echo esc_html( $d->city ); ?></td>
			<td><code><?php echo esc_html( $d->gstin ? $d->gstin : '—' ); ?></code></td>
			<td><a href="<?php echo esc_url( Btali_DD_Admin_UI::url( 'btali-dd-pincodes', array( 'dealer_id' => $d->id ) ) ); ?>"><?php echo esc_html( (string) $d->pincode_count ); ?></a></td>
			<td><?php echo $d->user_id ? esc_html( get_userdata( (int) $d->user_id ) ? get_userdata( (int) $d->user_id )->user_login : '#' . $d->user_id ) : '<em>' . esc_html__( 'none', 'btali-dealer-distribution' ) . '</em>'; ?></td>
			<td><?php echo Btali_DD_Admin_UI::badge( 'dealer-' . $d->status, $labels[ $d->status ] ?? $d->status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
			<td><?php echo esc_html( Btali_DD_Utils::format_datetime( $d->created_at, get_option( 'date_format' ) ) ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php Btali_DD_Admin_UI::pagination( $res['total'], $per ); ?>
