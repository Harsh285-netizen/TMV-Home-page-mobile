<?php
/**
 * Admin reports.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
$reports = Btali_DD_Report_Manager::reports();
$key     = Btali_DD_Admin_UI::get( 'report', 'dealer_sales' );
$key     = isset( $reports[ $key ] ) ? $key : 'dealer_sales';
$args    = array(
	'date_from'    => Btali_DD_Admin_UI::get_date( 'date_from', wp_date( 'Y-m-01' ) ),
	'date_to'      => Btali_DD_Admin_UI::get_date( 'date_to', wp_date( 'Y-m-d' ) ),
	'dealer_id'    => absint( Btali_DD_Admin_UI::get( 'dealer_id' ) ),
	'include_test' => (bool) Btali_DD_Admin_UI::get( 'include_test' ),
);
$data    = Btali_DD_Report_Manager::build( $key, $args );
?>
<?php Btali_DD_Admin_UI::filters_open( 'btali-dd-reports' ); ?>
<?php Btali_DD_Admin_UI::select( 'report', $reports, $key ); ?>
<?php Btali_DD_Admin_UI::select( 'dealer_id', Btali_DD_Admin_UI::dealer_options(), (string) $args['dealer_id'], __( 'All dealers', 'btali-dealer-distribution' ) ); ?>
<label><?php esc_html_e( 'From', 'btali-dealer-distribution' ); ?> <input type="date" name="date_from" value="<?php echo esc_attr( $args['date_from'] ); ?>"></label>
<label><?php esc_html_e( 'To', 'btali-dealer-distribution' ); ?> <input type="date" name="date_to" value="<?php echo esc_attr( $args['date_to'] ); ?>"></label>
<label><input type="checkbox" name="include_test" value="1" <?php checked( $args['include_test'] ); ?>> <?php esc_html_e( 'Include test orders', 'btali-dealer-distribution' ); ?></label>
<?php
Btali_DD_Admin_UI::filters_close(
	'btali-dd-reports',
	Btali_DD_Admin_UI::export_url(
		$key,
		array(
			'date_from'    => $args['date_from'],
			'date_to'      => $args['date_to'],
			'dealer_id'    => $args['dealer_id'] ? (string) $args['dealer_id'] : '',
			'include_test' => $args['include_test'] ? '1' : '',
		)
	)
);
?>
<?php if ( in_array( $key, array( 'inventory', 'low_stock', 'out_of_stock' ), true ) ) : ?>
	<p class="description"><?php esc_html_e( 'Inventory reports show current stock and ignore the date range.', 'btali-dealer-distribution' ); ?></p>
<?php endif; ?>
<h2><?php echo esc_html( $reports[ $key ] ); ?></h2>
<table class="widefat striped btali-table">
	<thead><tr><?php foreach ( $data['headers'] as $h ) : ?><th><?php echo esc_html( $h ); ?></th><?php endforeach; ?></tr></thead>
	<tbody>
	<?php if ( ! $data['rows'] ) : ?><tr><td colspan="<?php echo esc_attr( (string) max( 1, count( $data['headers'] ) ) ); ?>"><?php esc_html_e( 'No data for this selection.', 'btali-dealer-distribution' ); ?></td></tr><?php endif; ?>
	<?php foreach ( array_slice( $data['rows'], 0, 500 ) as $row ) : ?>
		<tr><?php foreach ( $row as $cell ) : ?><td><?php echo esc_html( (string) $cell ); ?></td><?php endforeach; ?></tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php if ( count( $data['rows'] ) > 500 ) : ?><p class="description"><?php esc_html_e( 'Showing the first 500 rows. Export CSV for the full report.', 'btali-dealer-distribution' ); ?></p><?php endif; ?>
