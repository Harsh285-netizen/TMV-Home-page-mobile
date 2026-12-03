<?php
/**
 * Small rendering helpers shared by admin views.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI helpers.
 */
class Btali_DD_Admin_UI {

	/**
	 * Admin page URL.
	 *
	 * @param string $page Page slug.
	 * @param array  $args Query args.
	 * @return string
	 */
	public static function url( $page, array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Store a notice and redirect.
	 *
	 * @param string $type    success|error|warning.
	 * @param string $message Message.
	 * @param string $url     Target.
	 */
	public static function redirect( $type, $message, $url ) {
		set_transient(
			'btali_dd_admin_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			5 * MINUTE_IN_SECONDS
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Print the pending notice.
	 */
	public static function print_notice() {
		$key    = 'btali_dd_admin_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! $notice ) {
			return;
		}
		delete_transient( $key );
		$type = in_array( $notice['type'], array( 'success', 'error', 'warning', 'info' ), true ) ? $notice['type'] : 'info';
		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $notice['message'] ) . '</p></div>';
	}

	/**
	 * Open an admin-post form.
	 *
	 * @param string $do      Action.
	 * @param array  $hidden  Hidden fields.
	 * @param string $class   CSS class.
	 * @param bool   $files   Multipart.
	 */
	public static function form_open( $do, array $hidden = array(), $class = '', $files = false ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $class ) . '"' . ( $files ? ' enctype="multipart/form-data"' : '' ) . '>';
		echo '<input type="hidden" name="action" value="btali_dd_admin">';
		echo '<input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		wp_nonce_field( 'btali_dd_admin_' . $do, '_btali_admin_nonce' );
		echo '<input type="hidden" name="_back" value="' . esc_attr( self::current_url() ) . '">';
		foreach ( $hidden as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $v ) . '">';
		}
	}

	/**
	 * Current admin URL (for redirect-back).
	 *
	 * @return string
	 */
	public static function current_url() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return remove_query_arg( array( '_wpnonce' ), home_url( $uri ) );
	}

	/**
	 * Read a GET filter value.
	 *
	 * @param string $key     Key.
	 * @param string $default Default.
	 * @return string
	 */
	public static function get( $key, $default = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $default;
	}

	/**
	 * Read a Y-m-d GET date.
	 *
	 * @param string $key     Key.
	 * @param string $default Default.
	 * @return string
	 */
	public static function get_date( $key, $default = '' ) {
		$v = self::get( $key );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : $default;
	}

	/**
	 * Current page number.
	 *
	 * @return int
	 */
	public static function paged() {
		return max( 1, absint( self::get( 'paged', '1' ) ) );
	}

	/**
	 * Sortable column header.
	 *
	 * @param string $label Label.
	 * @param string $key   Orderby key ('' = not sortable).
	 * @return string
	 */
	public static function th( $label, $key = '' ) {
		if ( ! $key ) {
			return '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		$cur   = self::get( 'orderby' );
		$order = 'asc' === strtolower( self::get( 'order' ) ) ? 'asc' : 'desc';
		$next  = ( $cur === $key && 'asc' === $order ) ? 'desc' : 'asc';
		$url   = add_query_arg( array( 'orderby' => $key, 'order' => $next, 'paged' => 1 ), self::current_url() );
		$cls   = $cur === $key ? 'sorted ' . $order : 'sortable ' . ( 'asc' === $next ? 'desc' : 'asc' );
		return '<th scope="col" class="manage-column ' . esc_attr( $cls ) . '"><a href="' . esc_url( $url ) . '"><span>' . esc_html( $label ) . '</span><span class="sorting-indicators"><span class="sorting-indicator asc" aria-hidden="true"></span><span class="sorting-indicator desc" aria-hidden="true"></span></span></a></th>';
	}

	/**
	 * Pagination.
	 *
	 * @param int $total    Total.
	 * @param int $per_page Per page.
	 */
	public static function pagination( $total, $per_page ) {
		$pages = (int) ceil( $total / max( 1, $per_page ) );
		$cur   = self::paged();
		echo '<div class="tablenav bottom"><div class="tablenav-pages">';
		/* translators: %s count */
		echo '<span class="displaying-num">' . esc_html( sprintf( _n( '%s item', '%s items', $total, 'btali-dealer-distribution' ), number_format_i18n( $total ) ) ) . '</span>';
		if ( $pages > 1 ) {
			echo wp_kses_post(
				paginate_links(
					array(
						'base'      => add_query_arg( 'paged', '%#%', self::current_url() ),
						'format'    => '',
						'current'   => $cur,
						'total'     => $pages,
						'prev_text' => '&lsaquo;',
						'next_text' => '&rsaquo;',
					)
				)
			);
		}
		echo '</div></div>';
	}

	/**
	 * Open a GET filter bar for a page.
	 *
	 * @param string $page Page slug.
	 */
	public static function filters_open( $page ) {
		echo '<form method="get" class="btali-filters" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="' . esc_attr( $page ) . '">';
		foreach ( array( 'orderby', 'order' ) as $k ) {
			if ( self::get( $k ) ) {
				echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( self::get( $k ) ) . '">';
			}
		}
	}

	/**
	 * Close a filter bar.
	 *
	 * @param string $page   Page slug.
	 * @param string $export Optional export URL.
	 */
	public static function filters_close( $page, $export = '' ) {
		echo '<button class="button" type="submit">' . esc_html__( 'Filter', 'btali-dealer-distribution' ) . '</button> ';
		echo '<a class="button-link" href="' . esc_url( self::url( $page ) ) . '">' . esc_html__( 'Reset', 'btali-dealer-distribution' ) . '</a>';
		if ( $export ) {
			echo ' <a class="button" href="' . esc_url( $export ) . '">' . esc_html__( 'Export CSV', 'btali-dealer-distribution' ) . '</a>';
		}
		echo '</form>';
	}

	/**
	 * Text/search input.
	 *
	 * @param string $name        Name.
	 * @param string $placeholder Placeholder.
	 * @param string $type        Type.
	 */
	public static function input( $name, $placeholder = '', $type = 'search' ) {
		echo '<label class="screen-reader-text" for="bf-' . esc_attr( $name ) . '">' . esc_html( $placeholder ) . '</label>';
		echo '<input id="bf-' . esc_attr( $name ) . '" type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( self::get( $name ) ) . '" placeholder="' . esc_attr( $placeholder ) . '"> ';
	}

	/**
	 * Select element.
	 *
	 * @param string $name     Name.
	 * @param array  $options  value => label.
	 * @param string $selected Selected value.
	 * @param string $empty    Empty option label ('' for none).
	 * @param array  $attrs    Extra attributes.
	 */
	public static function select( $name, array $options, $selected, $empty = '', array $attrs = array() ) {
		$a = '';
		foreach ( $attrs as $k => $v ) {
			$a .= ' ' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
		}
		echo '<select name="' . esc_attr( $name ) . '"' . $a . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		if ( '' !== $empty ) {
			echo '<option value="">' . esc_html( $empty ) . '</option>';
		}
		foreach ( $options as $v => $l ) {
			echo '<option value="' . esc_attr( (string) $v ) . '"' . selected( (string) $selected, (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select> ';
	}

	/**
	 * Dealer dropdown options.
	 *
	 * @param bool $active_only Active only.
	 * @return array
	 */
	public static function dealer_options( $active_only = false ) {
		$out = array();
		foreach ( Btali_DD_Dealer_Manager::all( $active_only ) as $d ) {
			$out[ $d->id ] = $d->business_name . ' (' . $d->dealer_code . ')' . ( 'active' !== $d->status && ! $active_only ? ' – ' . $d->status : '' );
		}
		return $out;
	}

	/**
	 * Status badge.
	 *
	 * @param string $key   Status key.
	 * @param string $label Label.
	 * @return string
	 */
	public static function badge( $key, $label ) {
		return '<span class="btali-badge btali-badge--' . esc_attr( $key ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Link to an order in the admin (HPOS aware).
	 *
	 * @param int    $order_id Order.
	 * @param string $label    Label.
	 * @return string
	 */
	public static function order_link( $order_id, $label = '' ) {
		$label = $label ? $label : '#' . $order_id;
		return '<a href="' . esc_url( self::url( 'btali-dd-orders', array( 'order' => (int) $order_id ) ) ) . '">' . esc_html( $label ) . '</a>';
	}

	/**
	 * WooCommerce edit-order URL.
	 *
	 * @param int $order_id Order.
	 * @return string
	 */
	public static function wc_order_url( $order_id ) {
		$order = wc_get_order( $order_id );
		return $order ? $order->get_edit_order_url() : '';
	}

	/**
	 * Export URL for the report/export endpoint.
	 *
	 * @param string $type Type.
	 * @param array  $args Args.
	 * @return string
	 */
	public static function export_url( $type, array $args = array() ) {
		return wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'btali_dd_export', 'type' => $type ), array_filter( $args, 'strlen' ) ), admin_url( 'admin-post.php' ) ), 'btali_dd_export' );
	}
}
