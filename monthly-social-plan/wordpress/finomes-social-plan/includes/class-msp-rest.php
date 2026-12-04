<?php
/**
 * REST API (namespace msp/v1) used by the page and by Claude's sync script.
 *
 * GET    /bootstrap               everything the current user may see + cursor
 * GET    /changes?since=&activity_after=   changes since a cursor (polling)
 * PUT    /doc     {path,data,if_version}   write one document
 * DELETE /doc     ?path=&if_version=       delete (team)
 * POST   /batch   {writes:[{op,path,data,if_version}]}  all-or-nothing (team)
 * POST   /upload  multipart file           media upload (team) → {id: url}
 * DELETE /upload  ?id=<url>                delete an uploaded file (team)
 *
 * Team members see and change everything. Clients see only their own
 * clients' plans and the posts that have been sent to them (never drafts),
 * and may only approve, undo an approval, or add a change request.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MSP_Rest {

	const NS = 'msp/v1';

	public static function hooks() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_ajax_msp_nonce', array( __CLASS__, 'ajax_nonce' ) );
	}

	public static function routes() {
		$auth = array( __CLASS__, 'can_access' );
		$team = array( __CLASS__, 'can_team' );
		register_rest_route( self::NS, '/bootstrap', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'bootstrap' ), 'permission_callback' => $auth ) );
		register_rest_route( self::NS, '/changes', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'changes' ), 'permission_callback' => $auth ) );
		register_rest_route(
			self::NS,
			'/doc',
			array(
				array( 'methods' => 'PUT,POST', 'callback' => array( __CLASS__, 'put_doc' ), 'permission_callback' => $auth ),
				array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'delete_doc' ), 'permission_callback' => $team ),
			)
		);
		register_rest_route( self::NS, '/batch', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'batch' ), 'permission_callback' => $team ) );
		register_rest_route(
			self::NS,
			'/upload',
			array(
				array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'upload' ), 'permission_callback' => $team ),
				array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'delete_upload' ), 'permission_callback' => $team ),
			)
		);
	}

	public static function can_access() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'msp_login', 'Please log in again.', array( 'status' => 401 ) );
		}
		return MSP_Roles::has_access() ? true : new WP_Error( 'msp_forbidden', 'Your account has no access to the Social Plan yet.', array( 'status' => 403 ) );
	}

	public static function can_team() {
		$ok = self::can_access();
		if ( true !== $ok ) {
			return $ok;
		}
		return MSP_Roles::is_team() ? true : new WP_Error( 'msp_forbidden', 'Only the agency team can do this.', array( 'status' => 403 ) );
	}

	public static function ajax_nonce() {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'logged out' ), 401 );
		}
		wp_send_json_success( array( 'nonce' => wp_create_nonce( 'wp_rest' ) ) );
	}

	// ------------------------------------------------------------------ helpers

	public static function me() {
		$uid  = get_current_user_id();
		$user = wp_get_current_user();
		$team = MSP_Roles::is_team( $uid );
		return array(
			'id'        => $uid,
			'name'      => MSP_Roles::display_name( $uid ),
			'email'     => $user->user_email,
			'role'      => $team ? 'team' : 'client',
			'clientIds' => $team ? null : MSP_Roles::client_ids( $uid ),
		);
	}

	/**
	 * What the current user may see of a row.
	 * Returns ['path','version','data'] | ['path','version','deleted'=>true] | null (not theirs).
	 */
	private static function view( array $row, $me ) {
		$path    = $row['path'];
		$version = (int) $row['version'];
		$gone    = array( 'path' => $path, 'version' => $version, 'deleted' => true );
		if ( (int) $row['deleted'] ) {
			if ( 'team' === $me['role'] || in_array( $row['client_id'], $me['clientIds'], true ) ) {
				return $gone;
			}
			return null;
		}
		$data = json_decode( $row['data'], true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		if ( 'team' === $me['role'] ) {
			return array( 'path' => $path, 'version' => $version, 'data' => $data );
		}
		$p = MSP_Store::parse_path( $path );
		if ( is_wp_error( $p ) ) {
			return null;
		}
		if ( 'settings' === $p['kind'] ) {
			$safe = array_intersect_key( $data, array_flip( array( 'agencyName', 'agencyCity' ) ) );
			return array( 'path' => $path, 'version' => $version, 'data' => $safe );
		}
		if ( ! in_array( $p['client_id'], $me['clientIds'], true ) ) {
			return null;
		}
		if ( 'plan' === $p['kind'] ) {
			unset( $data['todos'] );
		}
		if ( 'post' === $p['kind'] && ( ! isset( $data['status'] ) || 'draft' === $data['status'] ) ) {
			return $gone; // not sent to the client yet
		}
		return array( 'path' => $path, 'version' => $version, 'data' => $data );
	}

	private static function views( array $rows, $me ) {
		$out = array();
		foreach ( $rows as $row ) {
			$v = self::view( $row, $me );
			if ( $v ) {
				$out[] = $v;
			}
		}
		return $out;
	}

	private static function after_writes( array $results, $uid ) {
		foreach ( $results as $r ) {
			MSP_Events::from_write( $r, $uid );
		}
	}

	// ------------------------------------------------------------------ reads

	public static function bootstrap( WP_REST_Request $req ) {
		$me = self::me();
		return rest_ensure_response(
			array(
				'me'       => $me,
				'docs'     => self::views( MSP_Store::rows_since( 0 ), $me ),
				'cursor'   => MSP_Store::max_seq(),
				'activity' => MSP_Events::recent( 'team' === $me['role'] ? null : $me['clientIds'], 0, 60 ),
				'appUrl'   => MSP_App::url(),
			)
		);
	}

	public static function changes( WP_REST_Request $req ) {
		$me    = self::me();
		$since = (int) $req->get_param( 'since' );
		$rows  = MSP_Store::rows_since( $since );
		$last  = $rows ? (int) end( $rows )['seq'] : $since;
		return rest_ensure_response(
			array(
				'docs'     => self::views( $rows, $me ),
				'cursor'   => max( $since, $last ),
				'activity' => MSP_Events::recent( 'team' === $me['role'] ? null : $me['clientIds'], (int) $req->get_param( 'activity_after' ), 60 ),
				'role'     => $me['role'],
			)
		);
	}

	// ------------------------------------------------------------------ writes

	public static function put_doc( WP_REST_Request $req ) {
		$body = $req->get_json_params();
		$path = isset( $body['path'] ) ? (string) $body['path'] : '';
		$data = isset( $body['data'] ) ? $body['data'] : null;
		$ver  = isset( $body['if_version'] ) ? (int) $body['if_version'] : 0;
		$uid  = get_current_user_id();
		$p    = MSP_Store::parse_path( $path );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		if ( ! MSP_Roles::is_team( $uid ) ) {
			$data = self::client_post_change( $p, $data, $uid );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
		}
		$r = MSP_Store::apply( 'set', $path, $data, $ver, $uid );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		self::after_writes( array( $r ), $uid );
		$view = self::view( MSP_Store::row( $path ), self::me() );
		return rest_ensure_response( array( 'path' => $path, 'version' => $r['version'], 'data' => isset( $view['data'] ) ? $view['data'] : null ) );
	}

	/**
	 * A client's write to a post: only status (approve / undo / changes) and
	 * new change requests are taken; everything else stays as stored.
	 */
	private static function client_post_change( array $p, $incoming, $uid ) {
		$deny = new WP_Error( 'msp_forbidden', 'You can approve posts or ask for changes. Everything else is edited by the agency.', array( 'status' => 403 ) );
		if ( 'post' !== $p['kind'] || ! in_array( $p['client_id'], MSP_Roles::client_ids( $uid ), true ) || ! is_array( $incoming ) ) {
			return $deny;
		}
		$path    = 'plans/' . $p['plan_id'] . '/posts/' . $p['doc_id'];
		$current = MSP_Store::get( $path );
		if ( ! $current || ! isset( $current['status'] ) || 'draft' === $current['status'] ) {
			return new WP_Error( 'msp_not_found', 'This post is no longer available.', array( 'status' => 404 ) );
		}
		$merged = $current;
		$was    = $current['status'];

		$old_req = isset( $current['changeRequests'] ) && is_array( $current['changeRequests'] ) ? array_values( $current['changeRequests'] ) : array();
		$new_req = isset( $incoming['changeRequests'] ) && is_array( $incoming['changeRequests'] ) ? array_values( $incoming['changeRequests'] ) : $old_req;
		if ( count( $new_req ) < count( $old_req ) ) {
			return $deny;
		}
		$added = array_slice( $new_req, count( $old_req ) );
		if ( count( $added ) > 5 ) {
			return $deny;
		}
		foreach ( $added as $r ) {
			$note = is_array( $r ) && isset( $r['note'] ) ? trim( wp_strip_all_tags( (string) $r['note'] ) ) : '';
			if ( '' === $note ) {
				return new WP_Error( 'msp_bad_data', 'Please write what you would like changed.', array( 'status' => 400 ) );
			}
			$old_req[] = array(
				'note'     => mb_substr( $note, 0, 2000 ),
				'at'       => gmdate( 'c' ),
				'resolved' => false,
				'by'       => MSP_Roles::display_name( $uid ),
			);
		}
		$merged['changeRequests'] = $old_req;

		$want = isset( $incoming['status'] ) ? (string) $incoming['status'] : $was;
		if ( $want !== $was ) {
			$allowed = array(
				'awaiting' => array( 'approved', 'changes' ),
				'changes'  => array( 'approved' ),
				'approved' => array( 'awaiting', 'changes' ),
			);
			if ( ! isset( $allowed[ $was ] ) || ! in_array( $want, $allowed[ $was ], true ) ) {
				return $deny;
			}
			if ( 'changes' === $want && ! $added ) {
				return new WP_Error( 'msp_bad_data', 'Please write what you would like changed.', array( 'status' => 400 ) );
			}
			$merged['status'] = $want;
		}
		if ( $added && in_array( $merged['status'], array( 'awaiting', 'approved' ), true ) ) {
			$merged['status'] = 'changes';
		}
		$merged['updatedAt'] = gmdate( 'c' );
		return $merged;
	}

	public static function delete_doc( WP_REST_Request $req ) {
		$uid = get_current_user_id();
		$r   = MSP_Store::apply( 'delete', (string) $req->get_param( 'path' ), null, (int) $req->get_param( 'if_version' ), $uid );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return rest_ensure_response( array( 'path' => $r['path'], 'version' => $r['version'], 'deleted' => true ) );
	}

	public static function batch( WP_REST_Request $req ) {
		$body   = $req->get_json_params();
		$writes = isset( $body['writes'] ) && is_array( $body['writes'] ) ? $body['writes'] : array();
		if ( ! $writes || count( $writes ) > 200 ) {
			return new WP_Error( 'msp_bad_data', 'Send 1 to 200 writes.', array( 'status' => 400 ) );
		}
		$clean = array();
		$seen  = array();
		foreach ( $writes as $w ) {
			$op   = isset( $w['op'] ) ? $w['op'] : 'set';
			$path = isset( $w['path'] ) ? (string) $w['path'] : '';
			if ( ! in_array( $op, array( 'set', 'delete' ), true ) || isset( $seen[ $path ] ) ) {
				return new WP_Error( 'msp_bad_data', 'Each write needs op set|delete and a path used once: ' . $path, array( 'status' => 400 ) );
			}
			$seen[ $path ] = true;
			$clean[]       = array(
				'op'         => $op,
				'path'       => $path,
				'data'       => isset( $w['data'] ) ? $w['data'] : null,
				'if_version' => isset( $w['if_version'] ) ? (int) $w['if_version'] : 0,
			);
		}
		$uid     = get_current_user_id();
		$results = MSP_Store::batch( $clean, $uid );
		if ( is_wp_error( $results ) ) {
			return $results;
		}
		self::after_writes( $results, $uid );
		return rest_ensure_response(
			array(
				'results' => array_map(
					function ( $r ) {
						return array( 'path' => $r['path'], 'version' => $r['version'], 'deleted' => $r['deleted'] );
					},
					$results
				),
				'cursor'  => MSP_Store::max_seq(),
			)
		);
	}

	// ------------------------------------------------------------------ uploads

	public static function upload( WP_REST_Request $req ) {
		$files = $req->get_file_params();
		if ( empty( $files['file'] ) ) {
			return new WP_Error( 'msp_bad_data', 'No file received.', array( 'status' => 400 ) );
		}
		$f   = $files['file'];
		$max = max( 1, (int) MSP_Options::get( 'max_upload_mb' ) ) * 1024 * 1024;
		if ( (int) $f['size'] > $max ) {
			return new WP_Error( 'msp_too_big', sprintf( '%s is over %d MB.', $f['name'], $max / 1048576 ), array( 'status' => 413 ) );
		}
		$type = wp_check_filetype_and_ext( $f['tmp_name'], $f['name'] );
		if ( empty( $type['type'] ) || ! preg_match( '#^(image|video)/#', $type['type'] ) ) {
			return new WP_Error( 'msp_bad_type', 'Only images and videos can be uploaded.', array( 'status' => 415 ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$_FILES = array( 'file' => $f ); // media_handle_upload reads $_FILES
		$id     = media_handle_upload( 'file', 0, array(), array( 'test_form' => false ) );
		if ( is_wp_error( $id ) ) {
			$id->add_data( array( 'status' => 400 ) );
			return $id;
		}
		update_post_meta( $id, '_msp_upload', 1 );
		return rest_ensure_response( array( 'id' => wp_get_attachment_url( $id ), 'attachment_id' => $id, 'type' => $type['type'] ) );
	}

	public static function delete_upload( WP_REST_Request $req ) {
		$url = esc_url_raw( (string) $req->get_param( 'id' ) );
		$aid = $url ? attachment_url_to_postid( $url ) : 0;
		if ( ! $aid || ! get_post_meta( $aid, '_msp_upload', true ) ) {
			return new WP_Error( 'msp_not_found', 'File not found.', array( 'status' => 404 ) );
		}
		wp_delete_attachment( $aid, true );
		return rest_ensure_response( array( 'deleted' => true ) );
	}
}
