<?php
/**
 * Reports & analytics.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reports are computed from allocation, allocation-item, inventory, invoice and transfer tables — not from order
 * meta — so they stay accurate and fast under HPOS. Cancelled orders are excluded from sales figures.
 */
class Btali_DD_Report_Manager {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_btali_dd_export', array( __CLASS__, 'export' ) );
	}

	/**
	 * Report catalogue.
	 *
	 * @return array key => label
	 */
	public static function reports() {
		return array(
			'dealer_sales'     => __( 'Dealer-wise sales', 'btali-dealer-distribution' ),
			'product_sales'    => __( 'Product-wise sales', 'btali-dealer-distribution' ),
			'pincode_orders'   => __( 'PIN-code-wise orders', 'btali-dealer-distribution' ),
			'inventory'        => __( 'Dealer inventory', 'btali-dealer-distribution' ),
			'low_stock'        => __( 'Low-stock products', 'btali-dealer-distribution' ),
			'out_of_stock'     => __( 'Out-of-stock products', 'btali-dealer-distribution' ),
			'fulfilment'       => __( 'Order fulfilment performance', 'btali-dealer-distribution' ),
			'dispatch_delays'  => __( 'Dispatch delays', 'btali-dealer-distribution' ),
			'cancellations'    => __( 'Cancellations', 'btali-dealer-distribution' ),
			'invoices'         => __( 'Invoice completion', 'btali-dealer-distribution' ),
			'dealer_payments'  => __( 'Dealer payments', 'btali-dealer-distribution' ),
		);
	}

	/**
	 * Build a report.
	 *
	 * @param string $key  Report key.
	 * @param array  $args date_from, date_to (Y-m-d, site timezone), dealer_id, include_test.
	 * @return array{headers: string[], rows: array}
	 */
	public static function build( $key, array $args ) {
		global $wpdb;
		$a    = Btali_DD_Database::table( 'order_allocations' );
		$ai   = Btali_DD_Database::table( 'order_allocation_items' );
		$d    = Btali_DD_Database::table( 'dealers' );
		$inv  = Btali_DD_Database::table( 'dealer_inventory' );
		$tr   = Btali_DD_Database::table( 'route_transfers' );
		$cond = array( '1=1' );
		$vals = array();
		if ( ! empty( $args['date_from'] ) ) {
			$cond[] = 'a.created_at >= %s';
			$vals[] = get_gmt_from_date( $args['date_from'] . ' 00:00:00' );
		}
		if ( ! empty( $args['date_to'] ) ) {
			$cond[] = 'a.created_at <= %s';
			$vals[] = get_gmt_from_date( $args['date_to'] . ' 23:59:59' );
		}
		if ( ! empty( $args['dealer_id'] ) ) {
			$cond[] = 'a.dealer_id = %d';
			$vals[] = (int) $args['dealer_id'];
		}
		if ( empty( $args['include_test'] ) ) {
			$cond[] = 'a.is_test = 0';
		}
		$w       = implode( ' AND ', $cond );
		$dealerw = ! empty( $args['dealer_id'] ) ? $wpdb->prepare( ' AND i.dealer_id = %d', (int) $args['dealer_id'] ) : '';
		$prep    = static function ( $sql ) use ( $wpdb, $vals ) {
			return $vals ? $wpdb->prepare( $sql, $vals ) : $sql; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		};
		$sla     = max( 1, Btali_DD_Settings::int( 'dispatch_sla_days' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
		switch ( $key ) {
			case 'dealer_sales':
				$rows = $wpdb->get_results( $prep( "SELECT d.dealer_code, d.business_name, COUNT(*) AS orders, SUM(a.order_subtotal) AS subtotal, SUM(a.order_tax) AS tax, SUM(a.order_shipping) AS shipping, SUM(a.order_total) AS total, SUM(a.payment_status = 'paid') AS paid_orders FROM {$a} a INNER JOIN {$d} d ON d.id = a.dealer_id WHERE {$w} AND a.fulfilment_status <> 'cancelled' GROUP BY a.dealer_id ORDER BY total DESC" ), ARRAY_A );
				return array( 'headers' => array( 'Dealer code', 'Dealer', 'Orders', 'Subtotal', 'Tax', 'Shipping', 'Total', 'Paid orders' ), 'rows' => $rows );

			case 'product_sales':
				$rows = $wpdb->get_results( $prep( "SELECT ai.sku, ai.product_name, SUM(ai.quantity) AS qty, SUM(ai.line_total) AS net, SUM(ai.line_tax) AS tax, COUNT(DISTINCT ai.order_id) AS orders FROM {$ai} ai INNER JOIN {$a} a ON a.order_id = ai.order_id WHERE {$w} AND a.fulfilment_status <> 'cancelled' GROUP BY ai.stock_product_id ORDER BY qty DESC" ), ARRAY_A );
				return array( 'headers' => array( 'SKU', 'Product', 'Units', 'Net sales', 'Tax', 'Orders' ), 'rows' => $rows );

			case 'pincode_orders':
				$rows = $wpdb->get_results( $prep( "SELECT a.pincode, d.business_name, COUNT(*) AS orders, SUM(a.order_total) AS total, SUM(a.fulfilment_status = 'cancelled') AS cancelled FROM {$a} a INNER JOIN {$d} d ON d.id = a.dealer_id WHERE {$w} GROUP BY a.pincode, a.dealer_id ORDER BY orders DESC" ), ARRAY_A );
				return array( 'headers' => array( 'PIN code', 'Dealer', 'Orders', 'Total value', 'Cancelled' ), 'rows' => $rows );

			case 'inventory':
			case 'low_stock':
			case 'out_of_stock':
				$filter = 'inventory' === $key ? '' : ( 'low_stock' === $key ? ' AND (i.physical_stock - i.reserved_stock) > 0 AND (i.physical_stock - i.reserved_stock) <= i.low_stock_threshold' : ' AND (i.physical_stock - i.reserved_stock) <= 0' );
				$rows   = $wpdb->get_results( "SELECT d.business_name, i.sku, p.post_title, i.physical_stock, i.reserved_stock, (i.physical_stock - i.reserved_stock) AS available, i.low_stock_threshold, IF(i.is_enabled, 'yes', 'no') AS listed, i.updated_at FROM {$inv} i INNER JOIN {$d} d ON d.id = i.dealer_id LEFT JOIN {$wpdb->posts} p ON p.ID = i.product_id WHERE 1=1 {$dealerw} {$filter} ORDER BY d.business_name, p.post_title", ARRAY_A );
				return array( 'headers' => array( 'Dealer', 'SKU', 'Product', 'Physical', 'Reserved', 'Available', 'Low threshold', 'Listed', 'Updated (UTC)' ), 'rows' => $rows );

			case 'fulfilment':
				$rows = $wpdb->get_results( $prep( "SELECT d.business_name, COUNT(*) AS orders, SUM(a.accepted_at IS NOT NULL) AS accepted, SUM(a.fulfilment_status IN ('dispatched','delivered')) AS dispatched, SUM(a.fulfilment_status = 'delivered') AS delivered, SUM(a.fulfilment_status IN ('stock_issue','admin_intervention')) AS issues, ROUND(AVG(TIMESTAMPDIFF(MINUTE, a.created_at, a.accepted_at)) / 60, 1) AS avg_hours_to_accept, ROUND(AVG(TIMESTAMPDIFF(MINUTE, a.accepted_at, a.dispatched_at)) / 60, 1) AS avg_hours_to_dispatch FROM {$a} a INNER JOIN {$d} d ON d.id = a.dealer_id WHERE {$w} AND a.fulfilment_status <> 'cancelled' GROUP BY a.dealer_id ORDER BY orders DESC" ), ARRAY_A );
				return array( 'headers' => array( 'Dealer', 'Orders', 'Accepted', 'Dispatched', 'Delivered', 'Issues', 'Avg hours to accept', 'Avg hours accept→dispatch' ), 'rows' => $rows );

			case 'dispatch_delays':
				$limit = gmdate( 'Y-m-d H:i:s', time() - $sla * DAY_IN_SECONDS );
				$sql   = "SELECT a.order_number, d.business_name, a.pincode, a.fulfilment_status, a.accepted_at, a.dispatched_at, ROUND(TIMESTAMPDIFF(HOUR, a.accepted_at, COALESCE(a.dispatched_at, UTC_TIMESTAMP())) / 24, 1) AS days_to_dispatch FROM {$a} a INNER JOIN {$d} d ON d.id = a.dealer_id WHERE {$w} AND a.accepted_at IS NOT NULL AND ( (a.dispatched_at IS NULL AND a.fulfilment_status NOT IN ('cancelled','delivered') AND a.accepted_at < %s) OR TIMESTAMPDIFF(HOUR, a.accepted_at, a.dispatched_at) > %d ) ORDER BY days_to_dispatch DESC";
				$rows  = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $vals, array( $limit, $sla * 24 ) ) ), ARRAY_A );
				return array( 'headers' => array( 'Order', 'Dealer', 'PIN', 'Status', 'Accepted (UTC)', 'Dispatched (UTC)', 'Days to dispatch' ), 'rows' => $rows );

			case 'cancellations':
				$rows = $wpdb->get_results( $prep( "SELECT a.order_number, d.business_name, a.pincode, a.order_total, a.payment_status, a.created_at, a.cancelled_at FROM {$a} a INNER JOIN {$d} d ON d.id = a.dealer_id WHERE {$w} AND a.fulfilment_status = 'cancelled' ORDER BY a.cancelled_at DESC" ), ARRAY_A );
				return array( 'headers' => array( 'Order', 'Dealer', 'PIN', 'Total', 'Payment', 'Created (UTC)', 'Cancelled (UTC)' ), 'rows' => $rows );

			case 'invoices':
				$rows = $wpdb->get_results( $prep( "SELECT d.business_name, COUNT(*) AS accepted_orders, SUM(a.invoice_status = 'uploaded') AS invoiced, SUM(a.invoice_status <> 'uploaded') AS missing, ROUND(100 * SUM(a.invoice_status = 'uploaded') / COUNT(*), 1) AS completion_pct FROM {$a} a INNER JOIN {$d} d ON d.id = a.dealer_id WHERE {$w} AND a.fulfilment_status NOT IN ('cancelled','new','awaiting_acceptance') GROUP BY a.dealer_id ORDER BY completion_pct ASC" ), ARRAY_A );
				return array( 'headers' => array( 'Dealer', 'Accepted orders', 'Invoiced', 'Missing', 'Completion %' ), 'rows' => $rows );

			case 'dealer_payments':
				$rows = $wpdb->get_results( $prep( "SELECT d.business_name, a.order_number, a.order_total, a.payment_status, a.paid_at, t.transfer_id, ROUND(t.amount / 100, 2) AS transfer_amount, ROUND(t.reversed_amount / 100, 2) AS reversed, t.status AS transfer_status, t.settled_at FROM {$a} a INNER JOIN {$d} d ON d.id = a.dealer_id LEFT JOIN {$tr} t ON t.order_id = a.order_id WHERE {$w} AND a.payment_status IN ('paid','refunded') ORDER BY a.paid_at DESC" ), ARRAY_A );
				return array( 'headers' => array( 'Dealer', 'Order', 'Order total', 'Payment', 'Paid at (UTC)', 'Transfer ID', 'Transfer amount', 'Reversed', 'Transfer status', 'Settled at (UTC)' ), 'rows' => $rows );
		}
		// phpcs:enable
		return array(
			'headers' => array(),
			'rows'    => array(),
		);
	}

	/**
	 * Headline numbers for dashboards.
	 *
	 * @param int $dealer_id Dealer (0 = all).
	 * @return array
	 */
	public static function totals( $dealer_id = 0 ) {
		global $wpdb;
		$a   = Btali_DD_Database::table( 'order_allocations' );
		$sql = "SELECT COUNT(*) AS orders, COALESCE(SUM(CASE WHEN fulfilment_status <> 'cancelled' AND is_test = 0 THEN order_total ELSE 0 END),0) AS sales, COALESCE(SUM(CASE WHEN invoice_status <> 'uploaded' AND fulfilment_status NOT IN ('cancelled','new','awaiting_acceptance') THEN 1 ELSE 0 END),0) AS pending_invoices FROM {$a}";
		if ( $dealer_id ) {
			$sql .= $wpdb->prepare( ' WHERE dealer_id = %d', $dealer_id );
		}
		$row = $wpdb->get_row( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return array(
			'orders'           => (int) $row->orders,
			'sales'            => (float) $row->sales,
			'pending_invoices' => (int) $row->pending_invoices,
		);
	}

	/**
	 * Admin CSV export.
	 */
	public static function export() {
		if ( ! Btali_DD_Permissions::is_admin_user() ) {
			wp_die( esc_html__( 'Not allowed.', 'btali-dealer-distribution' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'btali_dd_export' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified above.
		$type = sanitize_key( $_GET['type'] ?? '' );
		$args = array(
			'date_from'    => sanitize_text_field( wp_unslash( $_GET['date_from'] ?? '' ) ),
			'date_to'      => sanitize_text_field( wp_unslash( $_GET['date_to'] ?? '' ) ),
			'dealer_id'    => absint( $_GET['dealer_id'] ?? 0 ),
			'include_test' => ! empty( $_GET['include_test'] ),
		);
		// phpcs:enable
		foreach ( array( 'date_from', 'date_to' ) as $k ) {
			if ( $args[ $k ] && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $args[ $k ] ) ) {
				$args[ $k ] = '';
			}
		}
		$filename = 'btali-' . $type . '-' . wp_date( 'Ymd-His' ) . '.csv';
		Btali_DD_Audit_Log::log( 'report.exported', 'report', 0, array( 'type' => $type ) );

		if ( isset( self::reports()[ $type ] ) ) {
			$r = self::build( $type, $args );
			Btali_DD_Utils::send_csv( $filename, $r['headers'], $r['rows'] );
		}
		switch ( $type ) {
			case 'orders':
				$res  = Btali_DD_Order_Manager::query( array_merge( $args, array( 'no_limit' => true, 'is_test' => $args['include_test'] ? '' : 0 ) ) );
				$rows = array();
				foreach ( $res['rows'] as $o ) {
					$rows[] = array( $o->order_number, $o->business_name, $o->customer_name, $o->customer_phone, $o->pincode, $o->order_total, $o->payment_status, $o->fulfilment_status, $o->invoice_status, $o->courier_name, $o->tracking_number, $o->is_test ? 'yes' : 'no', $o->created_at );
				}
				Btali_DD_Utils::send_csv( $filename, array( 'Order', 'Dealer', 'Customer', 'Phone', 'PIN', 'Total', 'Payment', 'Fulfilment', 'Invoice', 'Courier', 'Tracking', 'Test', 'Created (UTC)' ), $rows );
				break;
			case 'dealers':
				$res  = Btali_DD_Dealer_Manager::query( array( 'per_page' => 10000 ) );
				$rows = array();
				foreach ( $res['rows'] as $dl ) {
					$rows[] = array( $dl->dealer_code, $dl->business_name, $dl->contact_person, $dl->email, $dl->mobile, $dl->city, $dl->state, $dl->gstin, $dl->status, $dl->onboarding_status, $dl->pincode_count, $dl->created_at );
				}
				Btali_DD_Utils::send_csv( $filename, array( 'Code', 'Business', 'Contact', 'Email', 'Mobile', 'City', 'State', 'GSTIN', 'Status', 'Onboarding', 'PIN codes', 'Created (UTC)' ), $rows );
				break;
			case 'pincodes':
				$res  = Btali_DD_Pincode_Manager::query( array( 'per_page' => 100000, 'dealer_id' => $args['dealer_id'] ) );
				$rows = array();
				foreach ( $res['rows'] as $p ) {
					$rows[] = array( $p->pincode, $p->dealer_code, $p->business_name, $p->priority, $p->is_active ? 'yes' : 'no' );
				}
				Btali_DD_Utils::send_csv( $filename, array( 'pincode', 'dealer_code', 'dealer', 'priority', 'active' ), $rows );
				break;
			case 'audit':
				$res  = Btali_DD_Audit_Log::query( array_merge( $args, array( 'per_page' => 50000 ) ) );
				$rows = array();
				foreach ( $res['rows'] as $l ) {
					$rows[] = array( $l->created_at, $l->actor_type, $l->user_id, $l->dealer_id, $l->action, $l->object_type, $l->object_id, $l->details, $l->ip_address );
				}
				Btali_DD_Utils::send_csv( $filename, array( 'Time (UTC)', 'Actor', 'User', 'Dealer', 'Action', 'Object', 'Object ID', 'Details', 'IP' ), $rows );
				break;
			case 'reconciliation':
				$rows = array();
				foreach ( Btali_DD_Reconciliation::rows( $args ) as $r ) {
					$rows[] = array( $r->order_number, $r->business_name, $r->order_total, $r->payment_status, $r->transfer_id, null === $r->transfer_amount ? '' : $r->transfer_amount / 100, null === $r->expected_transfer ? '' : $r->expected_transfer / 100, $r->transfer_status, implode( '; ', $r->issues ) );
				}
				Btali_DD_Utils::send_csv( $filename, array( 'Order', 'Dealer', 'Order total', 'Payment', 'Transfer ID', 'Transferred', 'Expected', 'Transfer status', 'Issues' ), $rows );
				break;
		}
		wp_die( esc_html__( 'Unknown export.', 'btali-dealer-distribution' ) );
	}
}
