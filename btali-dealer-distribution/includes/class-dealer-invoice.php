<?php
/**
 * Dealer GST invoices (private storage).
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Dealers upload their own GST invoice PDF per order (issued under the dealer's GSTIN — never generated with Btali's).
 * Files are stored outside public listing with random names and served only through a permission-checked handler.
 */
class Btali_DD_Dealer_Invoice {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_btali_dd_invoice', array( __CLASS__, 'download' ) );
		add_action( 'admin_post_nopriv_btali_dd_invoice', array( __CLASS__, 'download' ) );
	}

	/**
	 * Private storage directory. Override with BTALI_DD_PRIVATE_DIR to keep files outside the web root.
	 *
	 * @return string
	 */
	public static function private_dir() {
		if ( defined( 'BTALI_DD_PRIVATE_DIR' ) ) {
			return trailingslashit( BTALI_DD_PRIVATE_DIR );
		}
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . 'btali-private/';
	}

	/**
	 * Create the directory with deny rules. Idempotent.
	 *
	 * @return bool
	 */
	public static function ensure_private_dir() {
		$dir = self::private_dir();
		if ( ! wp_mkdir_p( $dir . 'invoices' ) ) {
			return false;
		}
		$files = array(
			'.htaccess'  => "# Btali private files\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\nOptions -Indexes\n",
			'index.php'  => "<?php // Silence is golden.\n",
			'web.config' => "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $files as $name => $content ) {
			if ( ! file_exists( $dir . $name ) ) {
				file_put_contents( $dir . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
		if ( ! file_exists( $dir . 'invoices/index.php' ) ) {
			file_put_contents( $dir . 'invoices/index.php', "<?php // Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return true;
	}

	/**
	 * Is the private directory reachable over HTTP? Writes a probe file and requests it (cached 12 h).
	 * Servers that ignore .htaccess (e.g. nginx without a deny rule) fail this check.
	 *
	 * @param bool $force Skip the cache.
	 * @return string protected|exposed|unknown|custom
	 */
	public static function public_access_status( $force = false ) {
		if ( defined( 'BTALI_DD_PRIVATE_DIR' ) ) {
			$uploads = wp_upload_dir( null, false );
			if ( 0 !== strpos( wp_normalize_path( BTALI_DD_PRIVATE_DIR ), wp_normalize_path( ABSPATH ) ) && 0 !== strpos( wp_normalize_path( BTALI_DD_PRIVATE_DIR ), wp_normalize_path( $uploads['basedir'] ) ) ) {
				return 'custom';
			}
		}
		$cached = get_transient( 'btali_dd_private_probe' );
		if ( ! $force && $cached ) {
			return $cached;
		}
		if ( ! self::ensure_private_dir() ) {
			return 'unknown';
		}
		$name = 'probe-' . wp_generate_password( 12, false ) . '.txt';
		$path = self::private_dir() . $name;
		file_put_contents( $path, 'btali-probe' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$uploads = wp_upload_dir( null, false );
		$url     = str_replace( wp_normalize_path( $uploads['basedir'] ), $uploads['baseurl'], wp_normalize_path( $path ) );
		$status  = 'unknown';
		if ( 0 === strpos( $url, 'http' ) ) {
			$res = wp_remote_get( $url, array( 'timeout' => 5, 'sslverify' => false, 'redirection' => 0 ) );
			if ( ! is_wp_error( $res ) ) {
				$status = ( 200 === (int) wp_remote_retrieve_response_code( $res ) && false !== strpos( wp_remote_retrieve_body( $res ), 'btali-probe' ) ) ? 'exposed' : 'protected';
			}
		}
		wp_delete_file( $path );
		set_transient( 'btali_dd_private_probe', $status, 12 * HOUR_IN_SECONDS );
		return $status;
	}

	/**
	 * Current invoice for an order.
	 *
	 * @param int $order_id Order.
	 * @return object|null
	 */
	public static function current( $order_id ) {
		global $wpdb;
		$t   = Btali_DD_Database::table( 'dealer_invoices' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE order_id = %d AND is_current = 1 ORDER BY id DESC LIMIT 1", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ? $row : null;
	}

	/**
	 * All versions for an order.
	 *
	 * @param int $order_id Order.
	 * @return array
	 */
	public static function versions( $order_id ) {
		global $wpdb;
		$t = Btali_DD_Database::table( 'dealer_invoices' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE order_id = %d ORDER BY version DESC", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Validate and store an uploaded invoice.
	 *
	 * @param int   $dealer_id Dealer (from session).
	 * @param int   $order_id  Order.
	 * @param array $file      Entry from $_FILES.
	 * @param array $meta      invoice_number, invoice_date, invoice_amount.
	 * @param bool  $as_admin  Admin upload/replacement.
	 * @return int|WP_Error Invoice ID.
	 */
	public static function upload( $dealer_id, $order_id, array $file, array $meta, $as_admin = false ) {
		global $wpdb;
		$alloc = Btali_DD_Order_Allocation::get( $order_id, true );
		if ( ! $alloc || ( ! $as_admin && (int) $alloc->dealer_id !== (int) $dealer_id ) ) {
			return new WP_Error( 'forbidden', __( 'Order not found.', 'btali-dealer-distribution' ) );
		}
		if ( in_array( $alloc->fulfilment_status, array( 'new', 'awaiting_acceptance', 'cancelled' ), true ) ) {
			return new WP_Error( 'state', __( 'Accept the order before uploading an invoice.', 'btali-dealer-distribution' ) );
		}
		$existing = self::current( $order_id );
		if ( $existing && ! $as_admin && ! Btali_DD_Settings::bool( 'dealer_can_replace_invoice' ) && ! $alloc->invoice_replace_allowed ) {
			return new WP_Error( 'replace', __( 'An invoice is already uploaded. Ask the administrator to allow a replacement.', 'btali-dealer-distribution' ) );
		}

		$number = sanitize_text_field( $meta['invoice_number'] ?? '' );
		$date   = sanitize_text_field( $meta['invoice_date'] ?? '' );
		$amount = (float) wc_format_decimal( $meta['invoice_amount'] ?? 0 );
		if ( '' === $number || ! preg_match( '/^[A-Za-z0-9\/\-]{1,16}$/', $number ) ) {
			return new WP_Error( 'number', __( 'Enter the GST invoice number (up to 16 letters, digits, "/" or "-").', 'btali-dealer-distribution' ) );
		}
		$dt = DateTime::createFromFormat( 'Y-m-d', $date );
		if ( ! $dt || $dt->format( 'Y-m-d' ) !== $date ) {
			return new WP_Error( 'date', __( 'Enter a valid invoice date.', 'btali-dealer-distribution' ) );
		}

		$check = self::validate_file( $file );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		if ( ! self::ensure_private_dir() ) {
			return new WP_Error( 'storage', __( 'Invoice storage is not writable. Please contact the administrator.', 'btali-dealer-distribution' ) );
		}
		$rel_dir = 'invoices/' . (int) $alloc->dealer_id . '/';
		wp_mkdir_p( self::private_dir() . $rel_dir );
		$rel_path = $rel_dir . 'inv-' . (int) $order_id . '-' . wp_generate_password( 20, false, false ) . '.pdf';
		$dest     = self::private_dir() . $rel_path;
		if ( ! self::move_file( $file['tmp_name'], $dest ) ) {
			return new WP_Error( 'move', __( 'The file could not be saved. Please try again.', 'btali-dealer-distribution' ) );
		}
		chmod( $dest, 0640 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod

		$t       = Btali_DD_Database::table( 'dealer_invoices' );
		$version = $existing ? (int) $existing->version + 1 : 1;
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET is_current = 0 WHERE order_id = %d", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->insert(
			$t,
			array(
				'order_id'       => (int) $order_id,
				'dealer_id'      => (int) $alloc->dealer_id,
				'invoice_number' => $number,
				'invoice_date'   => $date,
				'invoice_amount' => $amount,
				'file_path'      => $rel_path,
				'original_name'  => substr( sanitize_file_name( $file['name'] ?? 'invoice.pdf' ), 0, 255 ),
				'file_size'      => (int) filesize( $dest ),
				'file_hash'      => hash_file( 'sha256', $dest ),
				'version'        => $version,
				'is_current'     => 1,
				'uploaded_by'    => get_current_user_id(),
				'created_at'     => Btali_DD_Database::now(),
			)
		);
		$invoice_id = (int) $wpdb->insert_id;
		$wpdb->update(
			Btali_DD_Database::table( 'order_allocations' ),
			array(
				'invoice_status'          => 'uploaded',
				'invoice_replace_allowed' => 0,
				'updated_at'              => Btali_DD_Database::now(),
			),
			array( 'order_id' => (int) $order_id )
		);
		Btali_DD_Order_Allocation::forget( $order_id );
		Btali_DD_Audit_Log::log( $existing ? 'invoice.replaced' : 'invoice.uploaded', 'order', $order_id, array( 'invoice' => $number, 'version' => $version ), (int) $alloc->dealer_id );
		if ( in_array( $alloc->fulfilment_status, array( 'accepted', 'processing' ), true ) ) {
			Btali_DD_Order_Manager::set_fulfilment_status( $order_id, 'invoice_uploaded' );
		}
		do_action( 'btali_dd_invoice_uploaded', (int) $order_id, $invoice_id, (bool) $existing );
		return $invoice_id;
	}

	/**
	 * Validate type, size and content of an uploaded PDF.
	 *
	 * @param array $file $_FILES entry.
	 * @return true|WP_Error
	 */
	public static function validate_file( array $file ) {
		if ( empty( $file['tmp_name'] ) || ( isset( $file['error'] ) && UPLOAD_ERR_OK !== (int) $file['error'] ) ) {
			return new WP_Error( 'upload', __( 'Please choose a PDF file to upload.', 'btali-dealer-distribution' ) );
		}
		$max = max( 1, Btali_DD_Settings::int( 'invoice_max_mb' ) ) * MB_IN_BYTES;
		if ( (int) $file['size'] > $max || filesize( $file['tmp_name'] ) > $max ) {
			/* translators: %d: MB */
			return new WP_Error( 'size', sprintf( __( 'Invoice must be smaller than %d MB.', 'btali-dealer-distribution' ), Btali_DD_Settings::int( 'invoice_max_mb' ) ) );
		}
		$ext = strtolower( pathinfo( (string) ( $file['name'] ?? '' ), PATHINFO_EXTENSION ) );
		if ( 'pdf' !== $ext ) {
			return new WP_Error( 'type', __( 'Only PDF invoices are accepted.', 'btali-dealer-distribution' ) );
		}
		$handle = fopen( $file['tmp_name'], 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$magic  = $handle ? fread( $handle, 5 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( $handle ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		if ( '%PDF-' !== $magic ) {
			return new WP_Error( 'type', __( 'The file is not a valid PDF document.', 'btali-dealer-distribution' ) );
		}
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			$mime  = finfo_file( $finfo, $file['tmp_name'] );
			finfo_close( $finfo );
			if ( ! in_array( $mime, array( 'application/pdf', 'application/x-pdf' ), true ) ) {
				return new WP_Error( 'type', __( 'The file is not a valid PDF document.', 'btali-dealer-distribution' ) );
			}
		}
		return true;
	}

	/**
	 * Move an uploaded file (is_uploaded_file enforced for real HTTP uploads).
	 *
	 * @param string $tmp  Temp path.
	 * @param string $dest Destination.
	 * @return bool
	 */
	private static function move_file( $tmp, $dest ) {
		if ( is_uploaded_file( $tmp ) ) {
			return move_uploaded_file( $tmp, $dest );
		}
		// Only CLI/tests may pass a local file.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return copy( $tmp, $dest );
		}
		return false;
	}

	/**
	 * Can the current visitor download this invoice?
	 *
	 * @param object $invoice Invoice row.
	 * @param string $order_key Order key for guest access.
	 * @return bool
	 */
	public static function can_download( $invoice, $order_key = '' ) {
		if ( Btali_DD_Permissions::is_admin_user() ) {
			return true;
		}
		$dealer = Btali_DD_Permissions::current_dealer();
		if ( $dealer && (int) $dealer->id === (int) $invoice->dealer_id ) {
			return true;
		}
		$order = wc_get_order( $invoice->order_id );
		if ( ! $order || ! $invoice->is_current ) {
			return false;
		}
		if ( is_user_logged_in() && (int) $order->get_customer_id() === get_current_user_id() ) {
			return true;
		}
		return '' !== $order_key && hash_equals( $order->get_order_key(), $order_key );
	}

	/**
	 * Signed-ish download URL (nonce for logged-in users, order key for guests).
	 *
	 * @param object $invoice   Invoice row.
	 * @param string $order_key Include order key (customer links).
	 * @return string
	 */
	public static function download_url( $invoice, $order_key = '' ) {
		$args = array(
			'action'  => 'btali_dd_invoice',
			'invoice' => (int) $invoice->id,
		);
		if ( $order_key ) {
			$args['key'] = $order_key;
		}
		$url = add_query_arg( $args, admin_url( 'admin-post.php' ) );
		return is_user_logged_in() ? wp_nonce_url( $url, 'btali_dd_invoice_' . (int) $invoice->id ) : $url;
	}

	/**
	 * Stream the PDF after permission checks.
	 */
	public static function download() {
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce verified below for logged-in users; guests prove access with the order key.
		$id  = isset( $_GET['invoice'] ) ? absint( $_GET['invoice'] ) : 0;
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		// phpcs:enable
		if ( is_user_logged_in() ) {
			check_admin_referer( 'btali_dd_invoice_' . $id );
		}
		$t       = Btali_DD_Database::table( 'dealer_invoices' );
		$invoice = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $invoice || ! self::can_download( $invoice, $key ) ) {
			wp_die( esc_html__( 'You are not allowed to download this invoice.', 'btali-dealer-distribution' ), '', array( 'response' => 403 ) );
		}
		$base = realpath( self::private_dir() );
		$path = realpath( self::private_dir() . $invoice->file_path );
		if ( ! $base || ! $path || 0 !== strpos( $path, $base ) || ! is_readable( $path ) ) {
			wp_die( esc_html__( 'Invoice file not found.', 'btali-dealer-distribution' ), '', array( 'response' => 404 ) );
		}
		Btali_DD_Utils::no_cache( 'btali invoice' );
		Btali_DD_Audit_Log::log( 'invoice.downloaded', 'order', (int) $invoice->order_id, array( 'invoice_id' => (int) $invoice->id ), (int) $invoice->dealer_id );
		$name = 'GST-Invoice-' . preg_replace( '/[^A-Za-z0-9\-]/', '-', $invoice->invoice_number ) . '.pdf';
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * Invoice listing.
	 *
	 * @param array $args dealer_id, order_id, search, page, per_page.
	 * @return array{rows: array, total: int}
	 */
	public static function query( array $args ) {
		global $wpdb;
		$t     = Btali_DD_Database::table( 'dealer_invoices' );
		$d     = Btali_DD_Database::table( 'dealers' );
		$a     = Btali_DD_Database::table( 'order_allocations' );
		$where = array( 'i.is_current = 1' );
		$vals  = array();
		if ( ! empty( $args['dealer_id'] ) ) {
			$where[] = 'i.dealer_id = %d';
			$vals[]  = (int) $args['dealer_id'];
		}
		if ( ! empty( $args['order_id'] ) ) {
			$where[] = 'i.order_id = %d';
			$vals[]  = (int) $args['order_id'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[] = '(i.invoice_number LIKE %s OR a.order_number LIKE %s)';
			$vals[]  = $like;
			$vals[]  = $like;
		}
		$per_page = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$w        = implode( ' AND ', $where );
		$from     = "FROM {$t} i INNER JOIN {$d} d ON d.id = i.dealer_id LEFT JOIN {$a} a ON a.order_id = i.order_id";
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( $vals ? $wpdb->prepare( "SELECT COUNT(*) {$from} WHERE {$w}", $vals ) : "SELECT COUNT(*) {$from} WHERE {$w}" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT i.*, d.business_name, d.dealer_code, a.order_number, a.order_total {$from} WHERE {$w} ORDER BY i.id DESC LIMIT %d OFFSET %d", array_merge( $vals, array( $per_page, ( $page - 1 ) * $per_page ) ) ) );
		// phpcs:enable
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Admin: allow the dealer to replace an invoice once.
	 *
	 * @param int $order_id Order.
	 */
	public static function allow_replacement( $order_id ) {
		global $wpdb;
		$wpdb->update( Btali_DD_Database::table( 'order_allocations' ), array( 'invoice_replace_allowed' => 1 ), array( 'order_id' => (int) $order_id ) );
		Btali_DD_Order_Allocation::forget( $order_id );
		$alloc = Btali_DD_Order_Allocation::get( $order_id );
		Btali_DD_Audit_Log::log( 'invoice.replacement_allowed', 'order', $order_id, array(), $alloc ? (int) $alloc->dealer_id : 0 );
	}
}
