<?php
/**
 * Table registry and schema.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Database helper.
 */
class Btali_DD_Database {

	/**
	 * Logical table keys.
	 */
	const TABLES = array(
		'dealers',
		'dealer_pincodes',
		'dealer_inventory',
		'inventory_log',
		'stock_reservations',
		'customer_sessions',
		'order_allocations',
		'order_allocation_items',
		'dealer_invoices',
		'dispatch_details',
		'route_transfers',
		'payment_transactions',
		'dealer_activity',
		'notifications',
		'support_tickets',
	);

	/**
	 * Fully-qualified table name.
	 *
	 * @param string $key Logical key, e.g. 'dealers'.
	 * @return string
	 */
	public static function table( $key ) {
		global $wpdb;
		return $wpdb->prefix . 'btali_' . $key;
	}

	/**
	 * Current UTC time in MySQL format.
	 *
	 * @return string
	 */
	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Schema for dbDelta. dbDelta is additive and idempotent: re-running never duplicates tables or data.
	 *
	 * @return string[]
	 */
	public static function schema() {
		global $wpdb;
		$c = $wpdb->get_charset_collate();
		$t = array();
		foreach ( self::TABLES as $key ) {
			$t[ $key ] = self::table( $key );
		}

		return array(
			"CREATE TABLE {$t['dealers']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  dealer_code varchar(32) NOT NULL,
  user_id bigint(20) unsigned DEFAULT NULL,
  business_name varchar(191) NOT NULL,
  contact_person varchar(191) NOT NULL DEFAULT '',
  email varchar(191) NOT NULL DEFAULT '',
  mobile varchar(20) NOT NULL DEFAULT '',
  address text NULL,
  city varchar(100) NOT NULL DEFAULT '',
  state varchar(10) NOT NULL DEFAULT '',
  dealer_pincode varchar(6) NOT NULL DEFAULT '',
  gstin varchar(15) NOT NULL DEFAULT '',
  pan varchar(10) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'pending',
  onboarding_status varchar(30) NOT NULL DEFAULT 'not_started',
  razorpay_account_id varchar(64) NOT NULL DEFAULT '',
  notes text NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY dealer_code (dealer_code),
  UNIQUE KEY user_id (user_id),
  KEY status (status)
) $c;",
			"CREATE TABLE {$t['dealer_pincodes']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  dealer_id bigint(20) unsigned NOT NULL,
  pincode char(6) NOT NULL,
  priority smallint(5) unsigned NOT NULL DEFAULT 10,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY dealer_pincode (dealer_id,pincode),
  KEY pincode (pincode,is_active)
) $c;",
			"CREATE TABLE {$t['dealer_inventory']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  dealer_id bigint(20) unsigned NOT NULL,
  product_id bigint(20) unsigned NOT NULL,
  sku varchar(100) NOT NULL DEFAULT '',
  physical_stock int(11) NOT NULL DEFAULT 0,
  reserved_stock int(11) NOT NULL DEFAULT 0,
  low_stock_threshold int(11) NOT NULL DEFAULT 5,
  is_enabled tinyint(1) NOT NULL DEFAULT 1,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY dealer_product (dealer_id,product_id),
  KEY product_id (product_id)
) $c;",
			"CREATE TABLE {$t['inventory_log']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  dealer_id bigint(20) unsigned NOT NULL,
  product_id bigint(20) unsigned NOT NULL,
  change_type varchar(30) NOT NULL,
  quantity_change int(11) NOT NULL DEFAULT 0,
  physical_before int(11) NOT NULL DEFAULT 0,
  physical_after int(11) NOT NULL DEFAULT 0,
  reference varchar(100) NOT NULL DEFAULT '',
  note varchar(255) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY dealer_product (dealer_id,product_id),
  KEY created_at (created_at)
) $c;",
			"CREATE TABLE {$t['stock_reservations']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  reservation_key varchar(100) NOT NULL,
  session_key varchar(64) NOT NULL DEFAULT '',
  dealer_id bigint(20) unsigned NOT NULL,
  product_id bigint(20) unsigned NOT NULL,
  quantity int(11) NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'active',
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  expires_at datetime NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY reservation_key (reservation_key),
  KEY status_expires (status,expires_at),
  KEY session_key (session_key),
  KEY order_id (order_id),
  KEY dealer_product (dealer_id,product_id)
) $c;",
			"CREATE TABLE {$t['customer_sessions']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  token_hash char(64) NOT NULL,
  pincode char(6) NOT NULL DEFAULT '',
  dealer_id bigint(20) unsigned NOT NULL DEFAULT 0,
  verified tinyint(1) NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  ip_hash char(64) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  expires_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash),
  KEY expires_at (expires_at),
  KEY user_id (user_id)
) $c;",
			"CREATE TABLE {$t['order_allocations']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  order_id bigint(20) unsigned NOT NULL,
  order_number varchar(64) NOT NULL DEFAULT '',
  dealer_id bigint(20) unsigned NOT NULL,
  pincode char(6) NOT NULL DEFAULT '',
  customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
  customer_name varchar(191) NOT NULL DEFAULT '',
  customer_email varchar(191) NOT NULL DEFAULT '',
  customer_phone varchar(30) NOT NULL DEFAULT '',
  order_subtotal decimal(14,2) NOT NULL DEFAULT 0,
  order_tax decimal(14,2) NOT NULL DEFAULT 0,
  order_shipping decimal(14,2) NOT NULL DEFAULT 0,
  order_total decimal(14,2) NOT NULL DEFAULT 0,
  currency char(3) NOT NULL DEFAULT 'INR',
  payment_method varchar(64) NOT NULL DEFAULT '',
  payment_status varchar(30) NOT NULL DEFAULT 'pending',
  fulfilment_status varchar(30) NOT NULL DEFAULT 'new',
  invoice_status varchar(20) NOT NULL DEFAULT 'pending',
  invoice_replace_allowed tinyint(1) NOT NULL DEFAULT 0,
  is_test tinyint(1) NOT NULL DEFAULT 0,
  stock_committed tinyint(1) NOT NULL DEFAULT 0,
  accepted_at datetime NULL,
  dispatched_at datetime NULL,
  delivered_at datetime NULL,
  cancelled_at datetime NULL,
  paid_at datetime NULL,
  last_reminder_at datetime NULL,
  notes text NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY order_id (order_id),
  KEY dealer_status (dealer_id,fulfilment_status),
  KEY fulfilment_status (fulfilment_status),
  KEY payment_status (payment_status),
  KEY pincode (pincode),
  KEY created_at (created_at)
) $c;",
			"CREATE TABLE {$t['order_allocation_items']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  allocation_id bigint(20) unsigned NOT NULL,
  order_id bigint(20) unsigned NOT NULL,
  order_item_id bigint(20) unsigned NOT NULL,
  dealer_id bigint(20) unsigned NOT NULL,
  product_id bigint(20) unsigned NOT NULL,
  stock_product_id bigint(20) unsigned NOT NULL,
  sku varchar(100) NOT NULL DEFAULT '',
  product_name varchar(255) NOT NULL DEFAULT '',
  quantity int(11) NOT NULL DEFAULT 0,
  line_subtotal decimal(14,2) NOT NULL DEFAULT 0,
  line_tax decimal(14,2) NOT NULL DEFAULT 0,
  line_total decimal(14,2) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY order_item_id (order_item_id),
  KEY allocation_id (allocation_id),
  KEY dealer_product (dealer_id,stock_product_id)
) $c;",
			"CREATE TABLE {$t['dealer_invoices']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  order_id bigint(20) unsigned NOT NULL,
  dealer_id bigint(20) unsigned NOT NULL,
  invoice_number varchar(64) NOT NULL DEFAULT '',
  invoice_date date NULL,
  invoice_amount decimal(14,2) NOT NULL DEFAULT 0,
  file_path varchar(255) NOT NULL,
  original_name varchar(255) NOT NULL DEFAULT '',
  file_size int(10) unsigned NOT NULL DEFAULT 0,
  file_hash char(64) NOT NULL DEFAULT '',
  version smallint(5) unsigned NOT NULL DEFAULT 1,
  is_current tinyint(1) NOT NULL DEFAULT 1,
  uploaded_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY order_current (order_id,is_current),
  KEY dealer_id (dealer_id)
) $c;",
			"CREATE TABLE {$t['dispatch_details']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  order_id bigint(20) unsigned NOT NULL,
  dealer_id bigint(20) unsigned NOT NULL,
  courier_name varchar(100) NOT NULL DEFAULT '',
  tracking_number varchar(100) NOT NULL DEFAULT '',
  tracking_url varchar(500) NOT NULL DEFAULT '',
  dispatch_date date NULL,
  estimated_delivery date NULL,
  delivered_date date NULL,
  remarks text NULL,
  updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY order_id (order_id),
  KEY dealer_id (dealer_id)
) $c;",
			"CREATE TABLE {$t['route_transfers']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  idempotency_key varchar(120) NOT NULL,
  order_id bigint(20) unsigned NOT NULL,
  dealer_id bigint(20) unsigned NOT NULL,
  linked_account_id varchar(64) NOT NULL DEFAULT '',
  provider varchar(30) NOT NULL DEFAULT 'razorpay',
  payment_id varchar(64) NOT NULL DEFAULT '',
  transfer_id varchar(64) NOT NULL DEFAULT '',
  amount bigint(20) NOT NULL DEFAULT 0,
  currency char(3) NOT NULL DEFAULT 'INR',
  status varchar(30) NOT NULL DEFAULT 'pending',
  on_hold tinyint(1) NOT NULL DEFAULT 0,
  on_hold_until datetime NULL,
  reversed_amount bigint(20) NOT NULL DEFAULT 0,
  attempts smallint(5) unsigned NOT NULL DEFAULT 0,
  last_error text NULL,
  settled_at datetime NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY idempotency_key (idempotency_key),
  KEY transfer_id (transfer_id),
  KEY order_id (order_id),
  KEY dealer_status (dealer_id,status)
) $c;",
			"CREATE TABLE {$t['payment_transactions']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_key varchar(120) NOT NULL,
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  provider varchar(30) NOT NULL,
  type varchar(40) NOT NULL,
  provider_payment_id varchar(64) NOT NULL DEFAULT '',
  provider_order_id varchar(64) NOT NULL DEFAULT '',
  amount bigint(20) NOT NULL DEFAULT 0,
  currency char(3) NOT NULL DEFAULT 'INR',
  status varchar(30) NOT NULL DEFAULT '',
  verified tinyint(1) NOT NULL DEFAULT 0,
  raw longtext NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY event_key (event_key),
  KEY order_id (order_id),
  KEY provider_payment_id (provider_payment_id)
) $c;",
			"CREATE TABLE {$t['dealer_activity']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  actor_type varchar(20) NOT NULL DEFAULT 'system',
  dealer_id bigint(20) unsigned NOT NULL DEFAULT 0,
  object_type varchar(40) NOT NULL DEFAULT '',
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(60) NOT NULL,
  details longtext NULL,
  ip_address varchar(45) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY dealer_id (dealer_id),
  KEY object (object_type,object_id),
  KEY action (action),
  KEY created_at (created_at)
) $c;",
			"CREATE TABLE {$t['notifications']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event varchar(60) NOT NULL,
  recipient_type varchar(20) NOT NULL,
  recipient_id bigint(20) unsigned NOT NULL DEFAULT 0,
  recipient_address varchar(191) NOT NULL DEFAULT '',
  channel varchar(20) NOT NULL DEFAULT 'email',
  subject varchar(255) NOT NULL DEFAULT '',
  body longtext NULL,
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'queued',
  error text NULL,
  is_read tinyint(1) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  sent_at datetime NULL,
  PRIMARY KEY  (id),
  KEY recipient (recipient_type,recipient_id,is_read),
  KEY status (status),
  KEY order_id (order_id)
) $c;",
			"CREATE TABLE {$t['support_tickets']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  dealer_id bigint(20) unsigned NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  requester_type varchar(20) NOT NULL DEFAULT 'dealer',
  subject varchar(191) NOT NULL,
  message text NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'open',
  admin_reply text NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY dealer_status (dealer_id,status)
) $c;",
		);
	}
}
