<?php
/**
 * Dealer records.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Dealer CRUD and lookups.
 */
class Btali_DD_Dealer_Manager {

	const STATUSES = array( 'active', 'pending', 'suspended', 'inactive' );

	const ONBOARDING = array( 'not_started', 'documents_pending', 'kyc_submitted', 'linked_account_created', 'activated', 'rejected' );

	/**
	 * Request-level cache.
	 *
	 * @var array<int,object>
	 */
	private static $cache = array();

	/**
	 * Human labels for statuses.
	 *
	 * @return array
	 */
	public static function status_labels() {
		return array(
			'active'    => __( 'Active', 'btali-dealer-distribution' ),
			'pending'   => __( 'Pending Verification', 'btali-dealer-distribution' ),
			'suspended' => __( 'Suspended', 'btali-dealer-distribution' ),
			'inactive'  => __( 'Inactive', 'btali-dealer-distribution' ),
		);
	}

	/**
	 * Onboarding labels.
	 *
	 * @return array
	 */
	public static function onboarding_labels() {
		return array(
			'not_started'            => __( 'Not started', 'btali-dealer-distribution' ),
			'documents_pending'      => __( 'Documents pending', 'btali-dealer-distribution' ),
			'kyc_submitted'          => __( 'KYC submitted', 'btali-dealer-distribution' ),
			'linked_account_created' => __( 'Linked account created', 'btali-dealer-distribution' ),
			'activated'              => __( 'Activated for settlements', 'btali-dealer-distribution' ),
			'rejected'               => __( 'Rejected', 'btali-dealer-distribution' ),
		);
	}

	/**
	 * Get dealer by ID.
	 *
	 * @param int  $id    ID.
	 * @param bool $fresh Bypass cache.
	 * @return object|null
	 */
	public static function get( $id, $fresh = false ) {
		global $wpdb;
		$id = (int) $id;
		if ( ! $id ) {
			return null;
		}
		if ( ! $fresh && isset( self::$cache[ $id ] ) ) {
			return self::$cache[ $id ];
		}
		$table = Btali_DD_Database::table( 'dealers' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		self::$cache[ $id ] = $row ? $row : null;
		return self::$cache[ $id ];
	}

	/**
	 * Dealer linked to a WP user.
	 *
	 * @param int $user_id User.
	 * @return object|null
	 */
	public static function get_by_user( $user_id ) {
		global $wpdb;
		$table = Btali_DD_Database::table( 'dealers' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d", (int) $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ? $row : null;
	}

	/**
	 * Dealer by code.
	 *
	 * @param string $code Code.
	 * @return object|null
	 */
	public static function get_by_code( $code ) {
		global $wpdb;
		$table = Btali_DD_Database::table( 'dealers' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE dealer_code = %s", (string) $code ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ? $row : null;
	}

	/**
	 * Is the dealer allowed to receive orders?
	 *
	 * @param object|int|null $dealer Dealer or ID.
	 * @return bool
	 */
	public static function is_active( $dealer ) {
		if ( is_numeric( $dealer ) ) {
			$dealer = self::get( (int) $dealer );
		}
		return $dealer && 'active' === $dealer->status;
	}

	/**
	 * List dealers.
	 *
	 * @param array $args status, search, orderby, order, per_page, page.
	 * @return array{rows: array, total: int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$table = Btali_DD_Database::table( 'dealers' );
		$pins  = Btali_DD_Database::table( 'dealer_pincodes' );
		$where = array( '1=1' );
		$vals  = array();
		if ( ! empty( $args['status'] ) && in_array( $args['status'], self::STATUSES, true ) ) {
			$where[] = 'd.status = %s';
			$vals[]  = $args['status'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[] = '(d.business_name LIKE %s OR d.dealer_code LIKE %s OR d.email LIKE %s OR d.city LIKE %s OR d.gstin LIKE %s OR d.mobile LIKE %s)';
			array_push( $vals, $like, $like, $like, $like, $like, $like );
		}
		$orderby_map = array(
			'business_name' => 'd.business_name',
			'dealer_code'   => 'd.dealer_code',
			'status'        => 'd.status',
			'city'          => 'd.city',
			'created_at'    => 'd.created_at',
			'pincodes'      => 'pincode_count',
		);
		$orderby  = $orderby_map[ $args['orderby'] ?? '' ] ?? 'd.business_name';
		$order    = ( isset( $args['order'] ) && 'desc' === strtolower( $args['order'] ) ) ? 'DESC' : 'ASC';
		$per_page = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$w        = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- whitelisted fragments.
		$count_sql = "SELECT COUNT(*) FROM {$table} d WHERE {$w}";
		$total     = (int) $wpdb->get_var( $vals ? $wpdb->prepare( $count_sql, $vals ) : $count_sql );
		$sql       = "SELECT d.*, (SELECT COUNT(*) FROM {$pins} p WHERE p.dealer_id = d.id AND p.is_active = 1) AS pincode_count
			FROM {$table} d WHERE {$w} ORDER BY {$orderby} {$order}, d.id ASC LIMIT %d OFFSET %d";
		$rows      = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $vals, array( $per_page, ( $page - 1 ) * $per_page ) ) ) );
		// phpcs:enable
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * All dealers for dropdowns.
	 *
	 * @param bool $active_only Only active.
	 * @return array
	 */
	public static function all( $active_only = false ) {
		global $wpdb;
		$table = Btali_DD_Database::table( 'dealers' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = "SELECT id, dealer_code, business_name, status FROM {$table}" . ( $active_only ? " WHERE status = 'active'" : '' ) . ' ORDER BY business_name ASC';
		return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Sanitise and validate admin-supplied dealer data.
	 *
	 * @param array $raw  Raw input (unslashed).
	 * @param int   $id   Existing dealer (0 for new).
	 * @return array|WP_Error Clean data.
	 */
	public static function validate( array $raw, $id = 0 ) {
		$errors = new WP_Error();
		$data   = array(
			'business_name'       => sanitize_text_field( $raw['business_name'] ?? '' ),
			'contact_person'      => sanitize_text_field( $raw['contact_person'] ?? '' ),
			'email'               => sanitize_email( $raw['email'] ?? '' ),
			'mobile'              => Btali_DD_Utils::normalize_mobile( $raw['mobile'] ?? '' ),
			'address'             => sanitize_textarea_field( $raw['address'] ?? '' ),
			'city'                => sanitize_text_field( $raw['city'] ?? '' ),
			'state'               => sanitize_text_field( $raw['state'] ?? '' ),
			'dealer_pincode'      => Btali_DD_Utils::normalize_pincode( $raw['dealer_pincode'] ?? '' ),
			'gstin'               => strtoupper( preg_replace( '/\s+/', '', sanitize_text_field( $raw['gstin'] ?? '' ) ) ),
			'pan'                 => strtoupper( preg_replace( '/\s+/', '', sanitize_text_field( $raw['pan'] ?? '' ) ) ),
			'status'              => sanitize_key( $raw['status'] ?? 'pending' ),
			'onboarding_status'   => sanitize_key( $raw['onboarding_status'] ?? 'not_started' ),
			'razorpay_account_id' => sanitize_text_field( $raw['razorpay_account_id'] ?? '' ),
			'notes'               => sanitize_textarea_field( $raw['notes'] ?? '' ),
		);
		if ( '' === $data['business_name'] ) {
			$errors->add( 'business_name', __( 'Business name is required.', 'btali-dealer-distribution' ) );
		}
		if ( '' === $data['email'] || ! is_email( $data['email'] ) ) {
			$errors->add( 'email', __( 'A valid email address is required.', 'btali-dealer-distribution' ) );
		}
		if ( '' !== ( $raw['mobile'] ?? '' ) && '' === $data['mobile'] ) {
			$errors->add( 'mobile', __( 'Mobile number must be a valid 10-digit Indian mobile number.', 'btali-dealer-distribution' ) );
		}
		if ( '' !== $data['gstin'] && ! Btali_DD_Utils::is_valid_gstin( $data['gstin'] ) ) {
			$errors->add( 'gstin', __( 'GSTIN format is invalid.', 'btali-dealer-distribution' ) );
		}
		if ( '' !== $data['pan'] && ! Btali_DD_Utils::is_valid_pan( $data['pan'] ) ) {
			$errors->add( 'pan', __( 'PAN format is invalid.', 'btali-dealer-distribution' ) );
		}
		if ( '' !== $data['gstin'] && '' !== $data['pan'] && substr( $data['gstin'], 2, 10 ) !== $data['pan'] ) {
			$errors->add( 'pan', __( 'PAN does not match the PAN embedded in the GSTIN.', 'btali-dealer-distribution' ) );
		}
		if ( '' !== $data['dealer_pincode'] && ! Btali_DD_Utils::is_valid_pincode( $data['dealer_pincode'] ) ) {
			$errors->add( 'dealer_pincode', __( 'Business address PIN code is invalid.', 'btali-dealer-distribution' ) );
		}
		$states = Btali_DD_Utils::states();
		if ( '' !== $data['state'] && $states && ! isset( $states[ $data['state'] ] ) ) {
			$errors->add( 'state', __( 'Select a valid state.', 'btali-dealer-distribution' ) );
		}
		if ( ! in_array( $data['status'], self::STATUSES, true ) ) {
			$data['status'] = 'pending';
		}
		if ( ! in_array( $data['onboarding_status'], self::ONBOARDING, true ) ) {
			$data['onboarding_status'] = 'not_started';
		}
		if ( '' !== $data['razorpay_account_id'] && ! preg_match( '/^acc_[A-Za-z0-9]{6,40}$/', $data['razorpay_account_id'] ) ) {
			$errors->add( 'razorpay_account_id', __( 'Razorpay linked account IDs look like acc_XXXXXXXXXXXXXX.', 'btali-dealer-distribution' ) );
		}
		if ( 'active' === $data['status'] && '' === $data['gstin'] ) {
			$errors->add( 'gstin', __( 'An active dealer must have a GSTIN, because dealers issue GST invoices to customers.', 'btali-dealer-distribution' ) );
		}
		return $errors->has_errors() ? $errors : $data;
	}

	/**
	 * Create a dealer.
	 *
	 * @param array $data Clean data from validate().
	 * @return int|WP_Error Dealer ID.
	 */
	public static function create( array $data ) {
		global $wpdb;
		$now                 = Btali_DD_Database::now();
		$data['dealer_code'] = self::next_code();
		$data['created_at']  = $now;
		$data['updated_at']  = $now;
		$requested_status    = $data['status'];
		$data['status']      = 'active' === $requested_status ? 'pending' : $requested_status; // Activated below after PIN checks.
		$ok                  = $wpdb->insert( Btali_DD_Database::table( 'dealers' ), $data );
		if ( ! $ok ) {
			return new WP_Error( 'db', __( 'Could not save dealer.', 'btali-dealer-distribution' ) );
		}
		$id = (int) $wpdb->insert_id;
		Btali_DD_Audit_Log::log( 'dealer.created', 'dealer', $id, array( 'business_name' => $data['business_name'] ), $id );
		if ( 'active' === $requested_status ) {
			$res = self::set_status( $id, 'active' );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		return $id;
	}

	/**
	 * Update a dealer. Status changes go through set_status() so territory conflicts are enforced.
	 *
	 * @param int   $id   Dealer.
	 * @param array $data Clean data.
	 * @return true|WP_Error
	 */
	public static function update( $id, array $data ) {
		global $wpdb;
		$existing = self::get( $id, true );
		if ( ! $existing ) {
			return new WP_Error( 'not_found', __( 'Dealer not found.', 'btali-dealer-distribution' ) );
		}
		$new_status = $data['status'] ?? $existing->status;
		unset( $data['status'], $data['dealer_code'], $data['id'], $data['created_at'] );
		$data['updated_at'] = Btali_DD_Database::now();
		$wpdb->update( Btali_DD_Database::table( 'dealers' ), $data, array( 'id' => (int) $id ) );

		$changes = array();
		foreach ( $data as $k => $v ) {
			if ( 'updated_at' !== $k && isset( $existing->$k ) && (string) $existing->$k !== (string) $v ) {
				$changes[ $k ] = in_array( $k, array( 'razorpay_account_id', 'pan' ), true ) ? '(changed)' : array( $existing->$k, $v );
			}
		}
		if ( $changes ) {
			Btali_DD_Audit_Log::log( 'dealer.updated', 'dealer', $id, $changes, $id );
		}
		unset( self::$cache[ (int) $id ] );
		if ( $new_status !== $existing->status ) {
			return self::set_status( $id, $new_status );
		}
		return true;
	}

	/**
	 * Change status. Activation is refused if any of the dealer's PIN codes is already served by another active dealer
	 * (unless territory priority is enabled and priorities differ).
	 *
	 * @param int    $id     Dealer.
	 * @param string $status New status.
	 * @return true|WP_Error
	 */
	public static function set_status( $id, $status ) {
		global $wpdb;
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return new WP_Error( 'status', __( 'Invalid status.', 'btali-dealer-distribution' ) );
		}
		$dealer = self::get( $id, true );
		if ( ! $dealer ) {
			return new WP_Error( 'not_found', __( 'Dealer not found.', 'btali-dealer-distribution' ) );
		}
		if ( 'active' === $status ) {
			if ( '' === $dealer->gstin ) {
				return new WP_Error( 'gstin', __( 'Add the dealer GSTIN before activating.', 'btali-dealer-distribution' ) );
			}
			$conflicts = Btali_DD_Pincode_Manager::activation_conflicts( $id );
			if ( $conflicts ) {
				return new WP_Error(
					'conflict',
					sprintf(
						/* translators: %s: list of PIN codes and dealers */
						__( 'Cannot activate: these PIN codes are already served by another active dealer: %s', 'btali-dealer-distribution' ),
						implode( ', ', $conflicts )
					)
				);
			}
		}
		$wpdb->update(
			Btali_DD_Database::table( 'dealers' ),
			array(
				'status'     => $status,
				'updated_at' => Btali_DD_Database::now(),
			),
			array( 'id' => (int) $id )
		);
		unset( self::$cache[ (int) $id ] );
		Btali_DD_Pincode_Manager::flush_cache();
		if ( $dealer->status !== $status ) {
			Btali_DD_Audit_Log::log( 'dealer.status_changed', 'dealer', $id, array( $dealer->status, $status ), $id );
			do_action( 'btali_dd_dealer_status_changed', (int) $id, $status, $dealer->status );
		}
		return true;
	}

	/**
	 * Link (or create) the WordPress login for a dealer.
	 *
	 * @param int    $dealer_id Dealer.
	 * @param string $login     Existing username/email, or new username.
	 * @param bool   $create    Create a new user when not found.
	 * @return int|WP_Error User ID.
	 */
	public static function link_user( $dealer_id, $login, $create = true ) {
		global $wpdb;
		$dealer = self::get( $dealer_id, true );
		if ( ! $dealer ) {
			return new WP_Error( 'not_found', __( 'Dealer not found.', 'btali-dealer-distribution' ) );
		}
		$login = trim( (string) $login );
		$user  = is_email( $login ) ? get_user_by( 'email', $login ) : get_user_by( 'login', $login );
		if ( ! $user && ! $create ) {
			return new WP_Error( 'no_user', __( 'User not found.', 'btali-dealer-distribution' ) );
		}
		if ( ! $user ) {
			$username = is_email( $login ) ? sanitize_user( strtolower( $dealer->dealer_code ), true ) : sanitize_user( $login, true );
			if ( '' === $username || username_exists( $username ) ) {
				return new WP_Error( 'username', __( 'That username is not available.', 'btali-dealer-distribution' ) );
			}
			if ( email_exists( $dealer->email ) ) {
				return new WP_Error( 'email_exists', __( 'A user with the dealer email already exists — enter that username or email to link it instead.', 'btali-dealer-distribution' ) );
			}
			$user_id = wp_insert_user(
				array(
					'user_login'   => $username,
					'user_email'   => $dealer->email,
					'user_pass'    => wp_generate_password( 24, true, true ),
					'display_name' => $dealer->business_name,
					'first_name'   => $dealer->contact_person,
					'role'         => Btali_DD_Permissions::DEALER_ROLE,
				)
			);
			if ( is_wp_error( $user_id ) ) {
				return $user_id;
			}
			// Dealer sets their own password through the standard WordPress reset flow.
			wp_new_user_notification( $user_id, null, 'user' );
			$user = get_userdata( $user_id );
		} else {
			if ( user_can( $user, 'manage_options' ) ) {
				return new WP_Error( 'admin_user', __( 'Administrator accounts cannot be linked as dealer logins.', 'btali-dealer-distribution' ) );
			}
			$other = self::get_by_user( $user->ID );
			if ( $other && (int) $other->id !== (int) $dealer_id ) {
				return new WP_Error( 'linked', __( 'That user is already linked to another dealer.', 'btali-dealer-distribution' ) );
			}
			$user->add_role( Btali_DD_Permissions::DEALER_ROLE );
		}
		$wpdb->update(
			Btali_DD_Database::table( 'dealers' ),
			array(
				'user_id'    => $user->ID,
				'updated_at' => Btali_DD_Database::now(),
			),
			array( 'id' => (int) $dealer_id )
		);
		unset( self::$cache[ (int) $dealer_id ] );
		Btali_DD_Audit_Log::log( 'dealer.user_linked', 'dealer', $dealer_id, array( 'user_id' => $user->ID ), $dealer_id );
		return (int) $user->ID;
	}

	/**
	 * Dealer-editable profile fields only. Business identity, GSTIN, PAN, status and payment IDs are admin-controlled.
	 *
	 * @param int   $dealer_id Dealer.
	 * @param array $raw       Raw input (unslashed).
	 * @return true|WP_Error
	 */
	public static function update_profile_by_dealer( $dealer_id, array $raw ) {
		global $wpdb;
		$dealer = self::get( $dealer_id, true );
		if ( ! $dealer ) {
			return new WP_Error( 'not_found', __( 'Dealer not found.', 'btali-dealer-distribution' ) );
		}
		$mobile = Btali_DD_Utils::normalize_mobile( $raw['mobile'] ?? '' );
		if ( '' === $mobile ) {
			return new WP_Error( 'mobile', __( 'Enter a valid 10-digit mobile number.', 'btali-dealer-distribution' ) );
		}
		$data = array(
			'contact_person' => sanitize_text_field( $raw['contact_person'] ?? $dealer->contact_person ),
			'mobile'         => $mobile,
			'address'        => sanitize_textarea_field( $raw['address'] ?? $dealer->address ),
			'city'           => sanitize_text_field( $raw['city'] ?? $dealer->city ),
			'updated_at'     => Btali_DD_Database::now(),
		);
		$wpdb->update( Btali_DD_Database::table( 'dealers' ), $data, array( 'id' => (int) $dealer_id ) );
		unset( self::$cache[ (int) $dealer_id ] );
		Btali_DD_Audit_Log::log( 'dealer.profile_updated', 'dealer', $dealer_id, array_keys( $data ), $dealer_id );
		return true;
	}

	/**
	 * Next sequential dealer code, e.g. BTD-0001.
	 *
	 * @return string
	 */
	private static function next_code() {
		global $wpdb;
		$table = Btali_DD_Database::table( 'dealers' );
		$max   = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$n     = $max + 1;
		do {
			$code = sprintf( 'BTD-%04d', $n++ );
		} while ( self::get_by_code( $code ) );
		return $code;
	}
}
