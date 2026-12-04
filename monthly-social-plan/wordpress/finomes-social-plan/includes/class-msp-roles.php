<?php
/**
 * Who is who. Team = anyone with the `msp_team` capability (administrators,
 * editors and the "Social Plan team" role). Clients = the "Social Plan client"
 * role, linked to one or more client ids through user meta `msp_client_ids`.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MSP_Roles {

	const CLIENT_ROLE = 'msp_client';
	const TEAM_ROLE   = 'msp_team';
	const TEAM_CAP    = 'msp_team';

	public static function install() {
		add_role( self::CLIENT_ROLE, 'Social Plan client', array( 'read' => true ) );
		add_role(
			self::TEAM_ROLE,
			'Social Plan team',
			array(
				'read'          => true,
				'upload_files'  => true,
				self::TEAM_CAP  => true,
			)
		);
		foreach ( array( 'administrator', 'editor' ) as $r ) {
			$role = get_role( $r );
			if ( $role && ! $role->has_cap( self::TEAM_CAP ) ) {
				$role->add_cap( self::TEAM_CAP );
			}
		}
	}

	public static function hooks() {
		add_filter( 'show_admin_bar', array( __CLASS__, 'admin_bar' ) );
		add_action( 'admin_init', array( __CLASS__, 'keep_clients_out_of_admin' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
	}

	public static function is_team( $user_id = 0 ) {
		$user_id = $user_id ? $user_id : get_current_user_id();
		return $user_id && user_can( $user_id, self::TEAM_CAP );
	}

	public static function is_client( $user_id = 0 ) {
		$user_id = $user_id ? $user_id : get_current_user_id();
		if ( ! $user_id || self::is_team( $user_id ) ) {
			return false;
		}
		$user = get_userdata( $user_id );
		return $user && in_array( self::CLIENT_ROLE, (array) $user->roles, true );
	}

	public static function has_access( $user_id = 0 ) {
		return self::is_team( $user_id ) || self::is_client( $user_id );
	}

	/** Client ids a client user may see. */
	public static function client_ids( $user_id = 0 ) {
		$user_id = $user_id ? $user_id : get_current_user_id();
		$ids     = get_user_meta( $user_id, 'msp_client_ids', true );
		if ( ! is_array( $ids ) ) {
			$ids = array();
		}
		return array_values( array_filter( array_map( 'sanitize_key', $ids ) ) );
	}

	public static function set_client_ids( $user_id, array $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'sanitize_key', $ids ) ) ) );
		update_user_meta( $user_id, 'msp_client_ids', $ids );
	}

	/** Users linked to a client (recipients of client updates). */
	public static function client_users( $client_id ) {
		$users = get_users( array( 'role' => self::CLIENT_ROLE, 'fields' => 'all' ) );
		return array_values(
			array_filter(
				$users,
				function ( $u ) use ( $client_id ) {
					return in_array( $client_id, self::client_ids( $u->ID ), true );
				}
			)
		);
	}

	/** Team members who want notifications. */
	public static function team_users() {
		$users = get_users( array( 'capability' => self::TEAM_CAP, 'fields' => 'all' ) );
		return array_values(
			array_filter(
				$users,
				function ( $u ) {
					return '0' !== (string) get_user_meta( $u->ID, 'msp_notify', true );
				}
			)
		);
	}

	public static function display_name( $user_id = 0 ) {
		$user = get_userdata( $user_id ? $user_id : get_current_user_id() );
		if ( ! $user ) {
			return '';
		}
		$name = trim( $user->first_name . ' ' . $user->last_name );
		return $name ? $name : $user->display_name;
	}

	public static function admin_bar( $show ) {
		return self::is_client() ? false : $show;
	}

	public static function keep_clients_out_of_admin() {
		if ( wp_doing_ajax() || ! self::is_client() ) {
			return;
		}
		wp_safe_redirect( MSP_App::url() );
		exit;
	}

	public static function login_redirect( $redirect_to, $requested, $user ) {
		if ( $user instanceof WP_User && ! is_wp_error( $user ) ) {
			if ( self::is_client( $user->ID ) ) {
				return MSP_App::url();
			}
			if ( self::is_team( $user->ID ) && ( '' === $requested || admin_url() === $requested ) ) {
				return MSP_App::url();
			}
		}
		return $redirect_to;
	}
}
