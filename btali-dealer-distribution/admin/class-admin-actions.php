<?php
/**
 * Admin POST action handlers (admin-post.php?action=btali_dd_admin&do=…).
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every handler runs after a capability and nonce check, then redirects back with a notice (PRG).
 */
class Btali_DD_Admin_Actions {

	/**
	 * Map of do => method.
	 *
	 * @return array
	 */
	private static function handlers() {
		return array(
			'dealer_save'           => 'dealer_save',
			'dealer_status'         => 'dealer_status',
			'dealer_link_user'      => 'dealer_link_user',
			'pincode_assign'        => 'pincode_assign',
			'pincode_import'        => 'pincode_import',
			'pincode_remove'        => 'pincode_remove',
			'product_map'           => 'product_map',
			'stock_set'             => 'stock_set',
			'order_status'          => 'order_status',
			'order_assign'          => 'order_assign',
			'manual_payment'        => 'manual_payment',
			'invoice_allow_replace' => 'invoice_allow_replace',
			'invoice_upload'        => 'invoice_upload',
			'tracking_save'         => 'tracking_save',
			'transfer_retry'        => 'transfer_retry',
			'transfer_reverse'      => 'transfer_reverse',
			'ticket_reply'          => 'ticket_reply',
			'notification_resend'   => 'notification_resend',
			'settings_save'         => 'settings_save',
			'run_cleanup'           => 'run_cleanup',
		);
	}

	/**
	 * Entry point.
	 */
	public static function dispatch() {
		if ( ! Btali_DD_Permissions::is_admin_user() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'btali-dealer-distribution' ), '', array( 'response' => 403 ) );
		}
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( ! isset( self::handlers()[ $do ] ) ) {
			wp_die( esc_html__( 'Unknown action.', 'btali-dealer-distribution' ), '', array( 'response' => 400 ) );
		}
		check_admin_referer( 'btali_dd_admin_' . $do, '_btali_admin_nonce' );
		$back  = isset( $_POST['_back'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['_back'] ) ), admin_url( 'admin.php?page=btali-dd' ) ) : admin_url( 'admin.php?page=btali-dd' );
		$input = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each handler sanitises its fields.
		$res   = call_user_func( array( __CLASS__, self::handlers()[ $do ] ), $input, $back );
		wp_cache_delete( 'attention', 'btali_dd' );
		if ( is_wp_error( $res ) ) {
			Btali_DD_Admin_UI::redirect( 'error', $res->get_error_message(), $back );
		}
		if ( is_array( $res ) ) {
			Btali_DD_Admin_UI::redirect( $res[0], $res[1], $res[2] ?? $back );
		}
		Btali_DD_Admin_UI::redirect( 'success', is_string( $res ) ? $res : __( 'Saved.', 'btali-dealer-distribution' ), $back );
	}

	/**
	 * Create/update a dealer, optionally replacing its PIN list.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function dealer_save( array $in ) {
		$id   = absint( $in['dealer_id'] ?? 0 );
		$data = Btali_DD_Dealer_Manager::validate( $in, $id );
		if ( is_wp_error( $data ) ) {
			return new WP_Error( 'invalid', implode( ' ', $data->get_error_messages() ) );
		}
		$status = $data['status'];
		if ( $id ) {
			// Save fields first (status applied after PINs so activation sees the final list).
			$data['status'] = Btali_DD_Dealer_Manager::get( $id, true )->status ?? 'pending';
			$res            = Btali_DD_Dealer_Manager::update( $id, $data );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		} else {
			$data['status'] = 'active' === $status ? 'pending' : $status;
			$id             = Btali_DD_Dealer_Manager::create( $data );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
		}
		$msgs = array();
		if ( isset( $in['pincodes'] ) ) {
			$pins     = Btali_DD_Utils::parse_pincode_list( (string) $in['pincodes'] );
			$priority = absint( $in['priority'] ?? 10 );
			$r        = Btali_DD_Pincode_Manager::sync( $id, $pins['valid'], $priority ? $priority : 10 );
			if ( $pins['invalid'] ) {
				/* translators: %s list */
				$msgs[] = sprintf( __( 'Ignored invalid PIN codes: %s.', 'btali-dealer-distribution' ), implode( ', ', array_slice( $pins['invalid'], 0, 20 ) ) );
			}
			if ( $r['conflicts'] ) {
				/* translators: %s list */
				$msgs[] = sprintf( __( 'Not assigned because another active dealer serves them: %s.', 'btali-dealer-distribution' ), implode( ', ', array_slice( $r['conflicts'], 0, 20 ) ) );
			}
		}
		$current = Btali_DD_Dealer_Manager::get( $id, true );
		if ( $current && $status !== $current->status ) {
			$s = Btali_DD_Dealer_Manager::set_status( $id, $status );
			if ( is_wp_error( $s ) ) {
				$msgs[] = $s->get_error_message();
			}
		}
		$login = trim( sanitize_text_field( $in['link_login'] ?? '' ) );
		if ( '' !== $login ) {
			$u = Btali_DD_Dealer_Manager::link_user( $id, $login, true );
			$msgs[] = is_wp_error( $u ) ? $u->get_error_message() : __( 'Dealer login linked. A password-setup email was sent if a new account was created.', 'btali-dealer-distribution' );
		}
		$url = Btali_DD_Admin_UI::url( 'btali-dd-dealers', array( 'edit' => $id ) );
		if ( $msgs ) {
			return array( 'warning', __( 'Dealer saved.', 'btali-dealer-distribution' ) . ' ' . implode( ' ', $msgs ), $url );
		}
		return array( 'success', __( 'Dealer saved.', 'btali-dealer-distribution' ), $url );
	}

	/**
	 * Quick status change.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function dealer_status( array $in ) {
		$res = Btali_DD_Dealer_Manager::set_status( absint( $in['dealer_id'] ?? 0 ), sanitize_key( $in['status'] ?? '' ) );
		return is_wp_error( $res ) ? $res : __( 'Dealer status updated.', 'btali-dealer-distribution' );
	}

	/**
	 * Link a WordPress user.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function dealer_link_user( array $in ) {
		$res = Btali_DD_Dealer_Manager::link_user( absint( $in['dealer_id'] ?? 0 ), sanitize_text_field( $in['link_login'] ?? '' ), true );
		return is_wp_error( $res ) ? $res : __( 'Dealer login linked.', 'btali-dealer-distribution' );
	}

	/**
	 * Add PINs to a dealer.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function pincode_assign( array $in ) {
		$dealer_id = absint( $in['dealer_id'] ?? 0 );
		if ( ! Btali_DD_Dealer_Manager::get( $dealer_id ) ) {
			return new WP_Error( 'dealer', __( 'Select a dealer.', 'btali-dealer-distribution' ) );
		}
		$pins = Btali_DD_Utils::parse_pincode_list( (string) ( $in['pincodes'] ?? '' ) );
		$r    = Btali_DD_Pincode_Manager::assign( $dealer_id, $pins['valid'], absint( $in['priority'] ?? 10 ) );
		return self::assign_summary( $r, $pins['invalid'] );
	}

	/**
	 * Summarise assign() results.
	 *
	 * @param array $r       Result.
	 * @param array $invalid Invalid PINs.
	 * @return array
	 */
	private static function assign_summary( array $r, array $invalid ) {
		/* translators: %d count */
		$msg = sprintf( _n( '%d PIN code assigned.', '%d PIN codes assigned.', count( $r['added'] ), 'btali-dealer-distribution' ), count( $r['added'] ) );
		if ( $r['conflicts'] ) {
			/* translators: %s list */
			$msg .= ' ' . sprintf( __( 'Conflicts (not assigned): %s.', 'btali-dealer-distribution' ), implode( ', ', array_slice( $r['conflicts'], 0, 25 ) ) );
		}
		$bad = array_merge( $invalid, $r['skipped'] );
		if ( $bad ) {
			/* translators: %s list */
			$msg .= ' ' . sprintf( __( 'Invalid: %s.', 'btali-dealer-distribution' ), implode( ', ', array_slice( $bad, 0, 25 ) ) );
		}
		return array( ( $r['conflicts'] || $bad ) ? 'warning' : 'success', $msg );
	}

	/**
	 * Bulk CSV import: pincode,dealer_code[,priority].
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function pincode_import( array $in ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in dispatch().
		$file = $_FILES['csv'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! $file || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error( 'file', __( 'Choose a CSV file to import.', 'btali-dealer-distribution' ) );
		}
		if ( (int) $file['size'] > 2 * MB_IN_BYTES ) {
			return new WP_Error( 'size', __( 'CSV file is too large (max 2 MB).', 'btali-dealer-distribution' ) );
		}
		$fh = fopen( $file['tmp_name'], 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			return new WP_Error( 'file', __( 'Could not read the file.', 'btali-dealer-distribution' ) );
		}
		$by_dealer = array();
		$errors    = array();
		$line      = 0;
		$replace   = ! empty( $in['replace'] );
		while ( false !== ( $row = fgetcsv( $fh, 1000, ',', '"', '\\' ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			++$line;
			if ( $line > 20000 ) {
				$errors[] = __( 'Stopped after 20,000 lines.', 'btali-dealer-distribution' );
				break;
			}
			$pin  = Btali_DD_Utils::normalize_pincode( preg_replace( '/^\xEF\xBB\xBF/', '', (string) ( $row[0] ?? '' ) ) );
			$code = strtoupper( trim( (string) ( $row[1] ?? '' ) ) );
			if ( 1 === $line && ! Btali_DD_Utils::is_valid_pincode( $pin ) ) {
				continue; // Header row.
			}
			if ( '' === $pin && '' === $code ) {
				continue;
			}
			$dealer = Btali_DD_Dealer_Manager::get_by_code( $code );
			if ( ! Btali_DD_Utils::is_valid_pincode( $pin ) || ! $dealer ) {
				/* translators: %d line */
				$errors[] = sprintf( __( 'line %d', 'btali-dealer-distribution' ), $line );
				continue;
			}
			$prio                                        = absint( $row[2] ?? 10 );
			$by_dealer[ (int) $dealer->id ][ $prio ? $prio : 10 ][] = $pin;
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		$added     = 0;
		$conflicts = array();
		foreach ( $by_dealer as $dealer_id => $groups ) {
			if ( $replace ) {
				$all     = array_merge( ...array_values( $groups ) );
				$current = wp_list_pluck( Btali_DD_Pincode_Manager::for_dealer( $dealer_id ), 'pincode' );
				$remove  = array_diff( $current, $all );
				if ( $remove ) {
					Btali_DD_Pincode_Manager::unassign( $dealer_id, $remove );
				}
			}
			foreach ( $groups as $prio => $pins ) {
				$r          = Btali_DD_Pincode_Manager::assign( $dealer_id, array_values( array_unique( $pins ) ), $prio );
				$added     += count( $r['added'] );
				$conflicts  = array_merge( $conflicts, $r['conflicts'] );
			}
		}
		Btali_DD_Audit_Log::log( 'pincode.imported', 'pincode', 0, array( 'rows' => $line, 'added' => $added, 'conflicts' => count( $conflicts ), 'errors' => count( $errors ) ) );
		/* translators: %d count */
		$msg = sprintf( __( 'Import finished: %d assignments saved.', 'btali-dealer-distribution' ), $added );
		if ( $conflicts ) {
			/* translators: %s list */
			$msg .= ' ' . sprintf( __( 'Conflicts: %s.', 'btali-dealer-distribution' ), implode( ', ', array_slice( $conflicts, 0, 20 ) ) . ( count( $conflicts ) > 20 ? '…' : '' ) );
		}
		if ( $errors ) {
			/* translators: %s list */
			$msg .= ' ' . sprintf( __( 'Rows skipped (invalid PIN or unknown dealer code): %s.', 'btali-dealer-distribution' ), implode( ', ', array_slice( $errors, 0, 20 ) ) . ( count( $errors ) > 20 ? '…' : '' ) );
		}
		return array( ( $conflicts || $errors ) ? 'warning' : 'success', $msg );
	}

	/**
	 * Remove one PIN from a dealer.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function pincode_remove( array $in ) {
		$pin = Btali_DD_Utils::normalize_pincode( $in['pincode'] ?? '' );
		$n   = Btali_DD_Pincode_Manager::unassign( absint( $in['dealer_id'] ?? 0 ), array( $pin ) );
		return $n ? __( 'PIN code removed.', 'btali-dealer-distribution' ) : new WP_Error( 'none', __( 'Nothing removed.', 'btali-dealer-distribution' ) );
	}

	/**
	 * Map products to a dealer catalogue.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function product_map( array $in ) {
		$dealer_id = absint( $in['dealer_id'] ?? 0 );
		if ( ! Btali_DD_Dealer_Manager::get( $dealer_id ) ) {
			return new WP_Error( 'dealer', __( 'Select a dealer.', 'btali-dealer-distribution' ) );
		}
		$allowed = Btali_DD_Inventory_Manager::mappable_products();
		$ids     = array_filter( array_map( 'absint', (array) ( $in['product_ids'] ?? array() ) ) );
		$n       = 0;
		foreach ( $ids as $pid ) {
			if ( isset( $allowed[ $pid ] ) && Btali_DD_Inventory_Manager::ensure_row( $dealer_id, $pid ) ) {
				++$n;
			}
		}
		if ( $n ) {
			Btali_DD_Audit_Log::log( 'inventory.products_mapped', 'dealer', $dealer_id, array( 'products' => array_values( $ids ) ), $dealer_id );
		}
		/* translators: %d count */
		return sprintf( _n( '%d product mapped.', '%d products mapped.', $n, 'btali-dealer-distribution' ), $n );
	}

	/**
	 * Admin stock override.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function stock_set( array $in ) {
		$dealer_id  = absint( $in['dealer_id'] ?? 0 );
		$product_id = absint( $in['product_id'] ?? 0 );
		if ( ! Btali_DD_Inventory_Manager::get( $dealer_id, $product_id ) ) {
			return new WP_Error( 'row', __( 'Inventory row not found.', 'btali-dealer-distribution' ) );
		}
		$qty  = (int) ( $in['quantity'] ?? 0 );
		$mode = sanitize_key( $in['mode'] ?? 'set' );
		$note = '[' . __( 'Admin', 'btali-dealer-distribution' ) . '] ' . sanitize_text_field( $in['note'] ?? '' );
		if ( $qty < 0 || $qty > 1000000 ) {
			return new WP_Error( 'qty', __( 'Enter a quantity between 0 and 1,000,000.', 'btali-dealer-distribution' ) );
		}
		if ( 'add' === $mode ) {
			$r = Btali_DD_Inventory_Manager::adjust( $dealer_id, $product_id, $qty, 'admin_increase', $note );
		} elseif ( 'remove' === $mode ) {
			$r = Btali_DD_Inventory_Manager::adjust( $dealer_id, $product_id, -$qty, 'admin_decrease', $note );
		} else {
			$r = Btali_DD_Inventory_Manager::set_stock( $dealer_id, $product_id, $qty, $note, ! empty( $in['override'] ) );
		}
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( isset( $in['low_stock_threshold'] ) ) {
			Btali_DD_Inventory_Manager::update_meta( $dealer_id, $product_id, absint( $in['low_stock_threshold'] ), ! empty( $in['is_enabled'] ) );
		}
		return __( 'Inventory updated.', 'btali-dealer-distribution' );
	}

	/**
	 * Fulfilment status override.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function order_status( array $in ) {
		$note = trim( sanitize_textarea_field( $in['note'] ?? '' ) );
		if ( '' === $note ) {
			return new WP_Error( 'note', __( 'Enter the reason for overriding the fulfilment status.', 'btali-dealer-distribution' ) );
		}
		$res = Btali_DD_Order_Manager::admin_set_status( absint( $in['order_id'] ?? 0 ), sanitize_key( $in['status'] ?? '' ), $note );
		return is_wp_error( $res ) ? $res : __( 'Fulfilment status updated.', 'btali-dealer-distribution' );
	}

	/**
	 * Assign/reassign an order.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function order_assign( array $in ) {
		$res = Btali_DD_Order_Allocation::admin_assign( absint( $in['order_id'] ?? 0 ), absint( $in['dealer_id'] ?? 0 ) );
		return is_wp_error( $res ) ? $res : __( 'Order allocated to the selected dealer.', 'btali-dealer-distribution' );
	}

	/**
	 * Record a verified offline payment.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function manual_payment( array $in ) {
		if ( empty( $in['confirm_verified'] ) ) {
			return new WP_Error( 'confirm', __( 'Confirm that you have verified the payment in your bank statement or payment dashboard.', 'btali-dealer-distribution' ) );
		}
		$res = Btali_DD_Payment_Manager::record_manual_payment( absint( $in['order_id'] ?? 0 ), (string) ( $in['reference'] ?? '' ), (float) wc_format_decimal( $in['amount'] ?? 0 ) );
		return is_wp_error( $res ) ? $res : __( 'Payment recorded and marked as verified.', 'btali-dealer-distribution' );
	}

	/**
	 * Allow one invoice replacement.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function invoice_allow_replace( array $in ) {
		$order_id = absint( $in['order_id'] ?? 0 );
		Btali_DD_Dealer_Invoice::allow_replacement( $order_id );
		return __( 'The dealer may now upload a replacement invoice.', 'btali-dealer-distribution' );
	}

	/**
	 * Admin uploads the dealer's invoice on their behalf.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function invoice_upload( array $in ) {
		$order_id = absint( $in['order_id'] ?? 0 );
		$alloc    = Btali_DD_Order_Allocation::get( $order_id, true );
		if ( ! $alloc ) {
			return new WP_Error( 'order', __( 'Order not found.', 'btali-dealer-distribution' ) );
		}
		$res = Btali_DD_Dealer_Invoice::upload( (int) $alloc->dealer_id, $order_id, $_FILES['invoice_file'] ?? array(), $in, true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- validated by the invoice module; nonce checked in dispatch().
		return is_wp_error( $res ) ? $res : __( 'Invoice uploaded on behalf of the dealer.', 'btali-dealer-distribution' );
	}

	/**
	 * Admin tracking edit.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function tracking_save( array $in ) {
		$order_id = absint( $in['order_id'] ?? 0 );
		$alloc    = Btali_DD_Order_Allocation::get( $order_id, true );
		if ( ! $alloc ) {
			return new WP_Error( 'order', __( 'Order not found.', 'btali-dealer-distribution' ) );
		}
		$res = Btali_DD_Dispatch_Manager::save( $order_id, (int) $alloc->dealer_id, $in );
		return is_wp_error( $res ) ? $res : __( 'Tracking details saved.', 'btali-dealer-distribution' );
	}

	/**
	 * Retry transfer creation.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function transfer_retry( array $in ) {
		$provider = Btali_DD_Payment_Manager::active();
		if ( ! $provider->supports_transfers() ) {
			return new WP_Error( 'disabled', __( 'Online transfers are not enabled.', 'btali-dealer-distribution' ) );
		}
		$res = $provider->create_transfers( absint( $in['order_id'] ?? 0 ) );
		return is_wp_error( $res ) ? $res : __( 'Transfer request sent (duplicates are prevented automatically).', 'btali-dealer-distribution' );
	}

	/**
	 * Reverse a transfer.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function transfer_reverse( array $in ) {
		global $wpdb;
		$provider = Btali_DD_Payment_Manager::active();
		if ( ! $provider->supports_transfers() ) {
			return new WP_Error( 'disabled', __( 'Online transfers are not enabled.', 'btali-dealer-distribution' ) );
		}
		$t   = Btali_DD_Database::table( 'route_transfers' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", absint( $in['transfer_row'] ?? 0 ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row ) {
			return new WP_Error( 'row', __( 'Transfer not found.', 'btali-dealer-distribution' ) );
		}
		$amount = '' !== (string) ( $in['amount'] ?? '' ) ? (int) round( (float) wc_format_decimal( $in['amount'] ) * 100 ) : null;
		$res    = $provider->reverse_transfer( $row, $amount );
		return is_wp_error( $res ) ? $res : __( 'Reversal requested.', 'btali-dealer-distribution' );
	}

	/**
	 * Reply to / close a support ticket.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function ticket_reply( array $in ) {
		global $wpdb;
		$t      = Btali_DD_Database::table( 'support_tickets' );
		$id     = absint( $in['ticket_id'] ?? 0 );
		$ticket = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $ticket ) {
			return new WP_Error( 'ticket', __( 'Request not found.', 'btali-dealer-distribution' ) );
		}
		$reply  = sanitize_textarea_field( $in['admin_reply'] ?? '' );
		$status = in_array( $in['status'] ?? '', array( 'open', 'answered', 'closed' ), true ) ? $in['status'] : ( $reply ? 'answered' : $ticket->status );
		$wpdb->update(
			$t,
			array(
				'admin_reply' => $reply ? $reply : $ticket->admin_reply,
				'status'      => $status,
				'updated_at'  => Btali_DD_Database::now(),
			),
			array( 'id' => $id )
		);
		Btali_DD_Audit_Log::log( 'support.updated', 'ticket', $id, array( 'status' => $status ), (int) $ticket->dealer_id );
		if ( $reply && $ticket->dealer_id ) {
			$dealer = Btali_DD_Dealer_Manager::get( (int) $ticket->dealer_id );
			if ( $dealer ) {
				Btali_DD_Notifications::notify(
					'admin_intervention',
					'dealer',
					(int) $dealer->id,
					$dealer->email,
					/* translators: %s subject */
					sprintf( __( 'Reply to your request: %s', 'btali-dealer-distribution' ), $ticket->subject ),
					'<p>' . nl2br( esc_html( $reply ) ) . '</p><p><a href="' . esc_url( Btali_DD_Dealer_Dashboard::url( 'support' ) ) . '">' . esc_html__( 'Open the dealer portal', 'btali-dealer-distribution' ) . '</a></p>',
					(int) $ticket->order_id
				);
			}
		}
		return __( 'Support request updated.', 'btali-dealer-distribution' );
	}

	/**
	 * Re-queue a failed notification.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function notification_resend( array $in ) {
		global $wpdb;
		$t  = Btali_DD_Database::table( 'notifications' );
		$id = absint( $in['notification_id'] ?? 0 );
		$n  = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = 'queued', error = NULL WHERE id = %d AND status IN ('failed','sent')", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $n ) {
			return new WP_Error( 'state', __( 'This notification cannot be resent.', 'btali-dealer-distribution' ) );
		}
		Btali_DD_Notifications::deliver( $id );
		return __( 'Notification resent.', 'btali-dealer-distribution' );
	}

	/**
	 * Run housekeeping now.
	 *
	 * @return mixed
	 */
	private static function run_cleanup() {
		$n = Btali_DD_Stock_Reservation::cleanup_expired();
		Btali_DD_Customer_Session::purge_expired();
		/* translators: %d count */
		return sprintf( __( 'Cleanup complete. %d expired reservations released.', 'btali-dealer-distribution' ), (int) $n );
	}

	/**
	 * Settings form field types.
	 *
	 * @return array
	 */
	public static function setting_types() {
		return array(
			'bool'   => array( 'popup_enabled', 'header_bar_enabled', 'territory_priority', 'show_exact_stock', 'dealer_can_add_products', 'test_mode', 'require_invoice_before_dispatch', 'dealer_can_mark_delivered', 'complete_wc_order_on_delivery', 'dealer_can_replace_invoice', 'razorpay_enabled', 'route_enabled', 'route_include_shipping', 'route_include_tax', 'route_on_hold', 'delete_data_on_uninstall' ),
			'int'    => array(
				'pin_cookie_days'             => array( 1, 365 ),
				'default_low_stock_threshold' => array( 0, 100000 ),
				'reservation_minutes'         => array( 2, 120 ),
				'order_hold_hours'            => array( 1, 720 ),
				'dispatch_sla_days'           => array( 1, 60 ),
				'acceptance_sla_hours'        => array( 1, 720 ),
				'invoice_sla_days'            => array( 1, 60 ),
				'invoice_max_mb'              => array( 1, 20 ),
				'route_settlement_delay_days' => array( 0, 60 ),
			),
			'float'  => array(
				'route_share_percent'   => array( 0, 100 ),
				'route_fixed_deduction' => array( 0, 1000000 ),
			),
			'choice' => array(
				'payment_provider' => array_keys( Btali_DD_Payment_Manager::providers() ),
				'razorpay_mode'    => array( 'test', 'live' ),
			),
			'text'   => array( 'admin_notification_email', 'razorpay_key_id' ),
			'secret' => Btali_DD_Settings::SECRET_KEYS,
		);
	}

	/**
	 * Save settings. Secrets are write-only: blank keeps the stored value.
	 *
	 * @param array $in Input.
	 * @return mixed
	 */
	private static function settings_save( array $in ) {
		$types = self::setting_types();
		$s     = $in['s'] ?? array();
		$old   = Btali_DD_Settings::all();
		$new   = array();
		// Fields missing from the request are left unchanged (each checkbox is preceded by a hidden "0").
		foreach ( $types['bool'] as $k ) {
			if ( array_key_exists( $k, $s ) ) {
				$new[ $k ] = empty( $s[ $k ] ) ? 0 : 1;
			}
		}
		foreach ( $types['int'] as $k => $range ) {
			if ( isset( $s[ $k ] ) && '' !== $s[ $k ] ) {
				$new[ $k ] = max( $range[0], min( $range[1], (int) $s[ $k ] ) );
			}
		}
		foreach ( $types['float'] as $k => $range ) {
			if ( isset( $s[ $k ] ) && '' !== $s[ $k ] ) {
				$new[ $k ] = max( $range[0], min( $range[1], (float) wc_format_decimal( $s[ $k ] ) ) );
			}
		}
		foreach ( $types['choice'] as $k => $choices ) {
			if ( isset( $s[ $k ] ) && in_array( $s[ $k ], $choices, true ) ) {
				$new[ $k ] = $s[ $k ];
			}
		}
		if ( isset( $s['admin_notification_email'] ) ) {
			$email                           = sanitize_email( $s['admin_notification_email'] );
			$new['admin_notification_email'] = is_email( $email ) ? $email : '';
		}
		if ( isset( $s['razorpay_key_id'] ) ) {
			$key_id = sanitize_text_field( $s['razorpay_key_id'] );
			if ( '' !== $key_id && ! preg_match( '/^rzp_(test|live)_[A-Za-z0-9]+$/', $key_id ) ) {
				return new WP_Error( 'key', __( 'Razorpay Key ID should look like rzp_test_… or rzp_live_….', 'btali-dealer-distribution' ) );
			}
			$new['razorpay_key_id'] = $key_id;
		}
		foreach ( $types['secret'] as $k ) {
			$v = trim( (string) ( $s[ $k ] ?? '' ) );
			if ( ! empty( $s[ $k . '_clear' ] ) ) {
				$new[ $k ] = '';
			} elseif ( '' !== $v ) {
				$new[ $k ] = sanitize_text_field( $v );
			}
		}
		if ( ! empty( $s['_events_present'] ) ) {
			$events                 = array_keys( Btali_DD_Notifications::events() );
			$enabled                = array_map( 'sanitize_key', (array) ( $s['enabled_events'] ?? array() ) );
			$new['disabled_events'] = array_values( array_diff( $events, $enabled ) );
		}

		// Safety: Route cannot be enabled without Razorpay being enabled and keys present.
		$merged = array_merge( $old, $new );
		if ( ! empty( $merged['route_enabled'] ) && ( empty( $merged['razorpay_enabled'] ) || 'razorpay' !== $merged['payment_provider'] ) ) {
			$new['route_enabled'] = 0;
		}
		if ( 'live' === ( $new['razorpay_mode'] ?? '' ) && 'live' !== $old['razorpay_mode'] && empty( $s['confirm_live'] ) ) {
			$new['razorpay_mode'] = $old['razorpay_mode'];
			Btali_DD_Settings::update( $new );
			return array( 'warning', __( 'Settings saved, but live mode was not enabled: tick the live-mode confirmation box to switch Razorpay to live.', 'btali-dealer-distribution' ) );
		}

		$changed = array();
		foreach ( $new as $k => $v ) {
			if ( ( $old[ $k ] ?? null ) != $v ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual
				$changed[ $k ] = in_array( $k, Btali_DD_Settings::SECRET_KEYS, true ) ? '(changed)' : array( $old[ $k ] ?? null, $v );
			}
		}
		Btali_DD_Settings::update( $new );
		if ( $changed ) {
			Btali_DD_Audit_Log::log( 'settings.updated', 'settings', 0, $changed );
		}
		if ( isset( $changed['popup_enabled'] ) || isset( $changed['header_bar_enabled'] ) ) {
			flush_rewrite_rules( false );
		}
		return __( 'Settings saved.', 'btali-dealer-distribution' );
	}
}
