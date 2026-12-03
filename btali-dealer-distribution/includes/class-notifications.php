<?php
/**
 * Notification service.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Event → recipients → channels. Every notification is logged; emails are sent in the background through
 * Action Scheduler using WooCommerce's email wrapper. Additional channels (e.g. WhatsApp) plug in through the
 * `btali_dd_notification_channels` and `btali_dd_notification_channels_for` filters.
 */
class Btali_DD_Notifications {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'btali_dd_order_allocated', array( __CLASS__, 'on_allocated' ), 10, 2 );
		add_action( 'btali_dd_fulfilment_status_changed', array( __CLASS__, 'on_status' ), 10, 4 );
		add_action( 'btali_dd_invoice_uploaded', array( __CLASS__, 'on_invoice' ), 10, 3 );
		add_action( 'btali_dd_tracking_updated', array( __CLASS__, 'on_tracking' ), 10, 2 );
		add_action( 'btali_dd_low_stock', array( __CLASS__, 'on_low_stock' ), 10, 3 );
		add_action( 'btali_dd_payment_failed', array( __CLASS__, 'on_payment_failed' ), 10, 2 );
		add_action( 'btali_dd_transfer_failed', array( __CLASS__, 'on_transfer_failed' ), 10, 2 );
		add_action( 'btali_dd_payment_status_changed', array( __CLASS__, 'on_payment_status' ), 10, 3 );
		add_action( 'btali_dd_dealer_registered', array( __CLASS__, 'on_dealer_registered' ) );
		add_action( 'btali_dd_send_notification', array( __CLASS__, 'deliver' ) );
	}

	/**
	 * Event catalogue: key => [label, audience].
	 *
	 * @return array
	 */
	public static function events() {
		return array(
			'dealer_new_order'           => array( __( 'New order assigned', 'btali-dealer-distribution' ), 'dealer' ),
			'dealer_acceptance_reminder' => array( __( 'Order awaiting acceptance (reminder)', 'btali-dealer-distribution' ), 'dealer' ),
			'dealer_order_cancelled'     => array( __( 'Customer/order cancellation', 'btali-dealer-distribution' ), 'dealer' ),
			'dealer_low_stock'           => array( __( 'Low stock', 'btali-dealer-distribution' ), 'dealer' ),
			'dealer_invoice_pending'     => array( __( 'Invoice pending (reminder)', 'btali-dealer-distribution' ), 'dealer' ),
			'dealer_dispatch_pending'    => array( __( 'Dispatch pending (reminder)', 'btali-dealer-distribution' ), 'dealer' ),
			'dealer_payment_update'      => array( __( 'Payment / settlement update', 'btali-dealer-distribution' ), 'dealer' ),
			'customer_accepted'          => array( __( 'Dealer accepted order', 'btali-dealer-distribution' ), 'customer' ),
			'customer_processing'        => array( __( 'Order processing', 'btali-dealer-distribution' ), 'customer' ),
			'customer_invoice'           => array( __( 'Invoice uploaded', 'btali-dealer-distribution' ), 'customer' ),
			'customer_dispatched'        => array( __( 'Order dispatched', 'btali-dealer-distribution' ), 'customer' ),
			'customer_tracking'          => array( __( 'Tracking details updated', 'btali-dealer-distribution' ), 'customer' ),
			'customer_delivered'         => array( __( 'Order delivered', 'btali-dealer-distribution' ), 'customer' ),
			'admin_new_order'            => array( __( 'New order', 'btali-dealer-distribution' ), 'admin' ),
			'admin_new_dealer'           => array( __( 'New dealer registration', 'btali-dealer-distribution' ), 'admin' ),
			'admin_stock_issue'          => array( __( 'Dealer rejection / stock unavailable', 'btali-dealer-distribution' ), 'admin' ),
			'admin_intervention'         => array( __( 'Admin intervention requested', 'btali-dealer-distribution' ), 'admin' ),
			'admin_dispatch_delay'       => array( __( 'Delayed dispatch', 'btali-dealer-distribution' ), 'admin' ),
			'admin_missing_invoice'      => array( __( 'Missing invoice', 'btali-dealer-distribution' ), 'admin' ),
			'admin_low_stock'            => array( __( 'Low stock alert', 'btali-dealer-distribution' ), 'admin' ),
			'admin_payment_failed'       => array( __( 'Payment failure', 'btali-dealer-distribution' ), 'admin' ),
			'admin_transfer_failed'      => array( __( 'Transfer failure', 'btali-dealer-distribution' ), 'admin' ),
		);
	}

	/**
	 * Is an event switched on?
	 *
	 * @param string $event Event.
	 * @return bool
	 */
	public static function enabled( $event ) {
		$disabled = (array) Btali_DD_Settings::get( 'disabled_events', array() );
		return ! in_array( $event, $disabled, true );
	}

	/**
	 * Delivery channels.
	 *
	 * @return array channel => callable( object $notification ): true|WP_Error
	 */
	public static function channels() {
		return apply_filters(
			'btali_dd_notification_channels',
			array(
				'email' => array( __CLASS__, 'send_email' ),
			)
		);
	}

	/**
	 * Queue a notification for a recipient.
	 *
	 * @param string $event          Event key.
	 * @param string $recipient_type dealer|customer|admin.
	 * @param int    $recipient_id   Dealer ID / customer user ID / 0.
	 * @param string $address        Email address.
	 * @param string $subject        Subject.
	 * @param string $body           HTML body.
	 * @param int    $order_id       Related order.
	 */
	public static function notify( $event, $recipient_type, $recipient_id, $address, $subject, $body, $order_id = 0 ) {
		global $wpdb;
		if ( ! self::enabled( $event ) ) {
			return;
		}
		$t        = Btali_DD_Database::table( 'notifications' );
		$channels = array( 'email' );
		if ( 'dealer' === $recipient_type ) {
			$channels[] = 'inapp';
		}
		/**
		 * Channels for this notification (add 'whatsapp' once a WhatsApp channel is registered).
		 */
		$channels = (array) apply_filters( 'btali_dd_notification_channels_for', $channels, $event, $recipient_type, $recipient_id, $order_id );
		foreach ( array_unique( $channels ) as $channel ) {
			if ( 'email' === $channel && ! is_email( $address ) ) {
				continue;
			}
			$wpdb->insert(
				$t,
				array(
					'event'             => $event,
					'recipient_type'    => $recipient_type,
					'recipient_id'      => (int) $recipient_id,
					'recipient_address' => (string) $address,
					'channel'           => $channel,
					'subject'           => $subject,
					'body'              => $body,
					'order_id'          => (int) $order_id,
					'status'            => 'inapp' === $channel ? 'sent' : 'queued',
					'created_at'        => Btali_DD_Database::now(),
					'sent_at'           => 'inapp' === $channel ? Btali_DD_Database::now() : null,
				)
			);
			$id = (int) $wpdb->insert_id;
			if ( 'inapp' !== $channel && $id ) {
				if ( function_exists( 'as_enqueue_async_action' ) ) {
					as_enqueue_async_action( 'btali_dd_send_notification', array( $id ), Btali_DD_Scheduler::GROUP );
				} else {
					self::deliver( $id );
				}
			}
		}
	}

	/**
	 * Background delivery.
	 *
	 * @param int $id Notification ID.
	 */
	public static function deliver( $id ) {
		global $wpdb;
		$t = Btali_DD_Database::table( 'notifications' );
		// Claim the row so retries/duplicate jobs never send twice.
		$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = 'sending' WHERE id = %d AND status = 'queued'", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 1 !== (int) $claimed ) {
			return;
		}
		$n        = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$channels = self::channels();
		$result   = isset( $channels[ $n->channel ] ) ? call_user_func( $channels[ $n->channel ], $n ) : new WP_Error( 'channel', 'Unknown channel ' . $n->channel );
		$wpdb->update(
			$t,
			array(
				'status'  => is_wp_error( $result ) ? 'failed' : 'sent',
				'error'   => is_wp_error( $result ) ? $result->get_error_message() : null,
				'sent_at' => Btali_DD_Database::now(),
			),
			array( 'id' => (int) $id )
		);
	}

	/**
	 * Email channel.
	 *
	 * @param object $n Notification row.
	 * @return true|WP_Error
	 */
	public static function send_email( $n ) {
		$body = $n->body;
		if ( function_exists( 'WC' ) && WC()->mailer() ) {
			$body = WC()->mailer()->wrap_message( $n->subject, $body );
		}
		$ok = wp_mail( $n->recipient_address, $n->subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
		return $ok ? true : new WP_Error( 'mail', 'wp_mail() failed.' );
	}

	/**
	 * Admin recipient address.
	 *
	 * @return string
	 */
	public static function admin_email() {
		$e = (string) Btali_DD_Settings::get( 'admin_notification_email' );
		return is_email( $e ) ? $e : (string) get_option( 'admin_email' );
	}

	/**
	 * Notify the dealer of an order.
	 *
	 * @param string $event   Event.
	 * @param int    $order_id Order.
	 * @param string $subject Subject.
	 * @param string $message Message (plain text paragraph).
	 */
	private static function to_dealer( $event, $order_id, $subject, $message ) {
		$alloc  = Btali_DD_Order_Allocation::get( $order_id );
		$dealer = $alloc ? Btali_DD_Dealer_Manager::get( (int) $alloc->dealer_id ) : null;
		if ( ! $dealer ) {
			return;
		}
		$url  = Btali_DD_Dealer_Dashboard::url( 'orders', array( 'order' => (int) $order_id ) );
		$body = '<p>' . esc_html( $message ) . '</p><p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Open in dealer dashboard', 'btali-dealer-distribution' ) . '</a></p>';
		self::notify( $event, 'dealer', (int) $dealer->id, $dealer->email, $subject, $body, $order_id );
	}

	/**
	 * Notify the customer of an order.
	 *
	 * @param string $event    Event.
	 * @param int    $order_id Order.
	 * @param string $subject  Subject.
	 * @param string $message  Message.
	 * @param string $extra    Extra HTML (already escaped).
	 */
	private static function to_customer( $event, $order_id, $subject, $message, $extra = '' ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$url  = $order->get_customer_id() ? $order->get_view_order_url() : $order->get_checkout_order_received_url();
		$body = '<p>' . esc_html( sprintf( /* translators: %s name */ __( 'Hi %s,', 'btali-dealer-distribution' ), $order->get_billing_first_name() ) ) . '</p><p>' . esc_html( $message ) . '</p>' . $extra
			. '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'View your order', 'btali-dealer-distribution' ) . '</a></p>';
		self::notify( $event, 'customer', $order->get_customer_id(), $order->get_billing_email(), $subject, $body, $order_id );
	}

	/**
	 * Notify the administrator.
	 *
	 * @param string $event    Event.
	 * @param string $subject  Subject.
	 * @param string $message  Message.
	 * @param int    $order_id Order.
	 */
	private static function to_admin( $event, $subject, $message, $order_id = 0 ) {
		$link = $order_id ? '<p><a href="' . esc_url( admin_url( 'admin.php?page=btali-dd-orders&order=' . (int) $order_id ) ) . '">' . esc_html__( 'Review order', 'btali-dealer-distribution' ) . '</a></p>' : '';
		self::notify( $event, 'admin', 0, self::admin_email(), $subject, '<p>' . esc_html( $message ) . '</p>' . $link, $order_id );
	}

	/**
	 * Order number for messages.
	 *
	 * @param int $order_id Order.
	 * @return string
	 */
	private static function num( $order_id ) {
		$alloc = Btali_DD_Order_Allocation::get( $order_id );
		return $alloc ? $alloc->order_number : (string) $order_id;
	}

	/**
	 * New allocation.
	 *
	 * @param int $order_id  Order.
	 * @param int $dealer_id Dealer.
	 */
	public static function on_allocated( $order_id, $dealer_id ) {
		$alloc = Btali_DD_Order_Allocation::get( $order_id, true );
		$test  = $alloc && $alloc->is_test ? ' [TEST]' : '';
		/* translators: %s order number */
		self::to_dealer( 'dealer_new_order', $order_id, sprintf( __( 'New order #%s assigned to you', 'btali-dealer-distribution' ), self::num( $order_id ) ) . $test, __( 'A new order has been allocated to you. Please review and accept it from your dealer dashboard.', 'btali-dealer-distribution' ) );
		$dealer = Btali_DD_Dealer_Manager::get( $dealer_id );
		/* translators: 1: order, 2: dealer */
		self::to_admin( 'admin_new_order', sprintf( __( 'New order #%1$s allocated to %2$s', 'btali-dealer-distribution' ), self::num( $order_id ), $dealer ? $dealer->business_name : '' ) . $test, __( 'A new order was placed and allocated to a dealer.', 'btali-dealer-distribution' ), $order_id );
	}

	/**
	 * Fulfilment status change.
	 *
	 * @param int    $order_id Order.
	 * @param string $status   New.
	 * @param string $old      Old.
	 * @param string $note     Note.
	 */
	public static function on_status( $order_id, $status, $old, $note ) {
		$n = self::num( $order_id );
		switch ( $status ) {
			case 'accepted':
				/* translators: %s order */
				self::to_customer( 'customer_accepted', $order_id, sprintf( __( 'Your order #%s has been accepted', 'btali-dealer-distribution' ), $n ), __( 'Our authorised dealer has accepted your order and will prepare it for dispatch.', 'btali-dealer-distribution' ) );
				break;
			case 'processing':
				/* translators: %s order */
				self::to_customer( 'customer_processing', $order_id, sprintf( __( 'Your order #%s is being processed', 'btali-dealer-distribution' ), $n ), __( 'Your order is now being processed by our authorised dealer.', 'btali-dealer-distribution' ) );
				break;
			case 'dispatched':
				/* translators: %s order */
				self::to_customer( 'customer_dispatched', $order_id, sprintf( __( 'Your order #%s has been dispatched', 'btali-dealer-distribution' ), $n ), __( 'Good news — your order is on its way.', 'btali-dealer-distribution' ), self::tracking_html( $order_id ) );
				break;
			case 'delivered':
				/* translators: %s order */
				self::to_customer( 'customer_delivered', $order_id, sprintf( __( 'Your order #%s has been delivered', 'btali-dealer-distribution' ), $n ), __( 'Your order has been delivered. Thank you for choosing Btali.', 'btali-dealer-distribution' ) );
				break;
			case 'cancelled':
				/* translators: %s order */
				self::to_dealer( 'dealer_order_cancelled', $order_id, sprintf( __( 'Order #%s has been cancelled', 'btali-dealer-distribution' ), $n ), __( 'This order has been cancelled. Do not dispatch it. Any reserved stock has been released.', 'btali-dealer-distribution' ) );
				break;
			case 'stock_issue':
				/* translators: %s order */
				self::to_admin( 'admin_stock_issue', sprintf( __( 'Stock issue on order #%s', 'btali-dealer-distribution' ), $n ), $note ? $note : __( 'The dealer reported that stock is unavailable for this order.', 'btali-dealer-distribution' ), $order_id );
				break;
			case 'admin_intervention':
				/* translators: %s order */
				self::to_admin( 'admin_intervention', sprintf( __( 'Admin intervention required on order #%s', 'btali-dealer-distribution' ), $n ), $note ? $note : __( 'Intervention was requested on this order.', 'btali-dealer-distribution' ), $order_id );
				break;
		}
	}

	/**
	 * Invoice uploaded.
	 *
	 * @param int  $order_id   Order.
	 * @param int  $invoice_id Invoice.
	 * @param bool $replaced   Replacement.
	 */
	public static function on_invoice( $order_id, $invoice_id, $replaced ) {
		/* translators: %s order */
		self::to_customer( 'customer_invoice', $order_id, sprintf( __( 'GST invoice available for order #%s', 'btali-dealer-distribution' ), self::num( $order_id ) ), $replaced ? __( 'An updated GST invoice for your order is available to download from your order page.', 'btali-dealer-distribution' ) : __( 'The GST invoice for your order is available to download from your order page.', 'btali-dealer-distribution' ) );
	}

	/**
	 * Tracking updated after dispatch.
	 *
	 * @param int  $order_id Order.
	 * @param bool $updated  Existing record updated.
	 */
	public static function on_tracking( $order_id, $updated ) {
		$alloc = Btali_DD_Order_Allocation::get( $order_id, true );
		if ( $updated && $alloc && in_array( $alloc->fulfilment_status, array( 'dispatched' ), true ) ) {
			/* translators: %s order */
			self::to_customer( 'customer_tracking', $order_id, sprintf( __( 'Tracking updated for order #%s', 'btali-dealer-distribution' ), self::num( $order_id ) ), __( 'The shipment tracking details for your order have been updated.', 'btali-dealer-distribution' ), self::tracking_html( $order_id ) );
		}
	}

	/**
	 * Low stock.
	 *
	 * @param int $dealer_id  Dealer.
	 * @param int $product_id Product.
	 * @param int $qty        Physical now.
	 */
	public static function on_low_stock( $dealer_id, $product_id, $qty ) {
		$dealer = Btali_DD_Dealer_Manager::get( $dealer_id );
		if ( ! $dealer ) {
			return;
		}
		$label = Btali_DD_Inventory_Manager::product_label( $product_id );
		/* translators: 1: product, 2: qty */
		$msg = sprintf( __( 'Stock of %1$s is low (%2$d left).', 'btali-dealer-distribution' ), $label, $qty );
		self::notify( 'dealer_low_stock', 'dealer', (int) $dealer->id, $dealer->email, __( 'Low stock alert', 'btali-dealer-distribution' ), '<p>' . esc_html( $msg ) . '</p>' );
		/* translators: %s dealer */
		self::to_admin( 'admin_low_stock', sprintf( __( 'Low stock at %s', 'btali-dealer-distribution' ), $dealer->business_name ), $msg );
	}

	/**
	 * Payment failed.
	 *
	 * @param int    $order_id Order.
	 * @param string $reason   Reason.
	 */
	public static function on_payment_failed( $order_id, $reason ) {
		/* translators: %s order */
		self::to_admin( 'admin_payment_failed', sprintf( __( 'Payment failed for order #%s', 'btali-dealer-distribution' ), self::num( $order_id ) ), $reason, $order_id );
	}

	/**
	 * Transfer failed.
	 *
	 * @param int    $order_id Order.
	 * @param string $reason   Reason.
	 */
	public static function on_transfer_failed( $order_id, $reason ) {
		/* translators: %s order */
		self::to_admin( 'admin_transfer_failed', sprintf( __( 'Dealer transfer failed for order #%s', 'btali-dealer-distribution' ), self::num( $order_id ) ), $reason, $order_id );
	}

	/**
	 * Payment status → dealer update.
	 *
	 * @param int    $order_id Order.
	 * @param string $status   New.
	 * @param string $old      Old.
	 */
	public static function on_payment_status( $order_id, $status, $old ) {
		if ( 'paid' === $status ) {
			/* translators: %s order */
			self::to_dealer( 'dealer_payment_update', $order_id, sprintf( __( 'Payment received for order #%s', 'btali-dealer-distribution' ), self::num( $order_id ) ), __( 'Payment for this order has been verified. You may proceed with fulfilment.', 'btali-dealer-distribution' ) );
		}
	}

	/**
	 * Dealer application submitted.
	 *
	 * @param int $dealer_id Dealer.
	 */
	public static function on_dealer_registered( $dealer_id ) {
		$dealer = Btali_DD_Dealer_Manager::get( $dealer_id );
		if ( $dealer ) {
			/* translators: %s business */
			self::to_admin( 'admin_new_dealer', sprintf( __( 'New dealer registration: %s', 'btali-dealer-distribution' ), $dealer->business_name ), __( 'A new dealer application is pending verification in Btali Distribution → Dealers.', 'btali-dealer-distribution' ) );
		}
	}

	/**
	 * Tracking snippet for emails.
	 *
	 * @param int $order_id Order.
	 * @return string
	 */
	private static function tracking_html( $order_id ) {
		$d = Btali_DD_Dispatch_Manager::get( $order_id );
		if ( ! $d ) {
			return '';
		}
		$html = '<p><strong>' . esc_html__( 'Courier:', 'btali-dealer-distribution' ) . '</strong> ' . esc_html( $d->courier_name ) . '<br><strong>' . esc_html__( 'Tracking number:', 'btali-dealer-distribution' ) . '</strong> ' . esc_html( $d->tracking_number );
		if ( $d->tracking_url ) {
			$html .= '<br><a href="' . esc_url( $d->tracking_url ) . '">' . esc_html__( 'Track shipment', 'btali-dealer-distribution' ) . '</a>';
		}
		return $html . '</p>';
	}

	/**
	 * Scheduled reminders + admin alerts for SLA breaches (each order reminded at most once a day).
	 */
	public static function send_sla_reminders() {
		global $wpdb;
		$a     = Btali_DD_Database::table( 'order_allocations' );
		$now   = time();
		$since = gmdate( 'Y-m-d H:i:s', $now - DAY_IN_SECONDS + 300 );
		$base  = "(last_reminder_at IS NULL OR last_reminder_at < %s)";
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$checks = array(
			'acceptance' => $wpdb->prepare( "SELECT order_id FROM {$a} WHERE fulfilment_status IN ('new','awaiting_acceptance') AND created_at < %s AND {$base} LIMIT 200", gmdate( 'Y-m-d H:i:s', $now - max( 1, Btali_DD_Settings::int( 'acceptance_sla_hours' ) ) * HOUR_IN_SECONDS ), $since ),
			'invoice'    => $wpdb->prepare( "SELECT order_id FROM {$a} WHERE invoice_status <> 'uploaded' AND fulfilment_status IN ('accepted','processing') AND accepted_at < %s AND {$base} LIMIT 200", gmdate( 'Y-m-d H:i:s', $now - max( 1, Btali_DD_Settings::int( 'invoice_sla_days' ) ) * DAY_IN_SECONDS ), $since ),
			'dispatch'   => $wpdb->prepare( "SELECT order_id FROM {$a} WHERE fulfilment_status IN ('accepted','processing','invoice_uploaded','ready_for_dispatch') AND accepted_at < %s AND {$base} LIMIT 200", gmdate( 'Y-m-d H:i:s', $now - max( 1, Btali_DD_Settings::int( 'dispatch_sla_days' ) ) * DAY_IN_SECONDS ), $since ),
		);
		$reminded = array();
		foreach ( $checks as $type => $sql ) {
			foreach ( $wpdb->get_col( $sql ) as $order_id ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				if ( isset( $reminded[ $order_id ] ) ) {
					continue;
				}
				$reminded[ $order_id ] = true;
				$n                      = self::num( $order_id );
				if ( 'acceptance' === $type ) {
					/* translators: %s order */
					self::to_dealer( 'dealer_acceptance_reminder', $order_id, sprintf( __( 'Reminder: order #%s is awaiting your acceptance', 'btali-dealer-distribution' ), $n ), __( 'Please accept or report an issue for this order.', 'btali-dealer-distribution' ) );
				} elseif ( 'invoice' === $type ) {
					/* translators: %s order */
					self::to_dealer( 'dealer_invoice_pending', $order_id, sprintf( __( 'Reminder: upload the GST invoice for order #%s', 'btali-dealer-distribution' ), $n ), __( 'The GST invoice for this order has not been uploaded yet.', 'btali-dealer-distribution' ) );
					/* translators: %s order */
					self::to_admin( 'admin_missing_invoice', sprintf( __( 'Missing invoice on order #%s', 'btali-dealer-distribution' ), $n ), __( 'The dealer has not uploaded the GST invoice within the expected time.', 'btali-dealer-distribution' ), $order_id );
				} else {
					/* translators: %s order */
					self::to_dealer( 'dealer_dispatch_pending', $order_id, sprintf( __( 'Reminder: order #%s is pending dispatch', 'btali-dealer-distribution' ), $n ), __( 'This order has not been dispatched within the expected time.', 'btali-dealer-distribution' ) );
					/* translators: %s order */
					self::to_admin( 'admin_dispatch_delay', sprintf( __( 'Dispatch delayed on order #%s', 'btali-dealer-distribution' ), $n ), __( 'This order has not been dispatched within the expected time.', 'btali-dealer-distribution' ), $order_id );
				}
				$wpdb->update( $a, array( 'last_reminder_at' => Btali_DD_Database::now() ), array( 'order_id' => (int) $order_id ) );
			}
		}
		// phpcs:enable
	}

	/**
	 * In-app notifications for a dealer.
	 *
	 * @param int $dealer_id Dealer.
	 * @param int $limit     Limit.
	 * @return array
	 */
	public static function for_dealer( $dealer_id, $limit = 30 ) {
		global $wpdb;
		$t = Btali_DD_Database::table( 'notifications' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE recipient_type = 'dealer' AND recipient_id = %d AND channel = 'inapp' ORDER BY id DESC LIMIT %d", $dealer_id, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Unread count for a dealer.
	 *
	 * @param int $dealer_id Dealer.
	 * @return int
	 */
	public static function unread_count( $dealer_id ) {
		global $wpdb;
		$t = Btali_DD_Database::table( 'notifications' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE recipient_type = 'dealer' AND recipient_id = %d AND channel = 'inapp' AND is_read = 0", $dealer_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Mark all read.
	 *
	 * @param int $dealer_id Dealer.
	 */
	public static function mark_read( $dealer_id ) {
		global $wpdb;
		$wpdb->update(
			Btali_DD_Database::table( 'notifications' ),
			array( 'is_read' => 1 ),
			array(
				'recipient_type' => 'dealer',
				'recipient_id'   => (int) $dealer_id,
				'channel'        => 'inapp',
				'is_read'        => 0,
			)
		);
	}
}
