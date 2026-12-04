<?php
/**
 * Document store. Same paths as the page uses everywhere:
 *   settings/app · clients/{clientId} · plans/{clientId}--{YYYY-MM} · plans/{planId}/posts/{postId}
 * Every document has a version (optimistic locking: a write must name the
 * version it last saw) and a global sequence number (clients poll for
 * changes since the last sequence they saw). Deletes leave a tombstone so
 * polling clients learn about them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MSP_Store {

	const MAX_DOC_BYTES = 1048576;

	public static function docs_table() {
		global $wpdb;
		return $wpdb->prefix . 'msp_docs';
	}

	public static function seq_table() {
		global $wpdb;
		return $wpdb->prefix . 'msp_seq';
	}

	public static function activity_table() {
		global $wpdb;
		return $wpdb->prefix . 'msp_activity';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$docs    = self::docs_table();
		$seq     = self::seq_table();
		$act     = self::activity_table();
		dbDelta(
			"CREATE TABLE $docs (
  path varchar(191) NOT NULL,
  collection varchar(191) NOT NULL,
  client_id varchar(64) NOT NULL DEFAULT '',
  data longtext NULL,
  version int(10) unsigned NOT NULL DEFAULT 1,
  seq bigint(20) unsigned NOT NULL DEFAULT 0,
  deleted tinyint(1) NOT NULL DEFAULT 0,
  updated_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
  updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (path),
  KEY seq (seq),
  KEY client_id (client_id),
  KEY collection (collection)
) $charset;"
		);
		dbDelta(
			"CREATE TABLE $seq (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
  PRIMARY KEY  (id)
) $charset;"
		);
		dbDelta(
			"CREATE TABLE $act (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  client_id varchar(64) NOT NULL DEFAULT '',
  plan_id varchar(191) NOT NULL DEFAULT '',
  post_id varchar(64) NOT NULL DEFAULT '',
  type varchar(32) NOT NULL DEFAULT '',
  audience varchar(16) NOT NULL DEFAULT '',
  title varchar(255) NOT NULL DEFAULT '',
  detail text NULL,
  actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
  actor_name varchar(191) NOT NULL DEFAULT '',
  created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
  notified tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY client_id (client_id),
  KEY notified (notified)
) $charset;"
		);
		update_option( 'msp_db_version', MSP_DB_VERSION, false );
	}

	/** Daily: prune the sequence table and old activity / tombstones. */
	public static function cleanup() {
		global $wpdb;
		$seq  = self::seq_table();
		$max  = (int) $wpdb->get_var( "SELECT MAX(id) FROM $seq" );
		if ( $max > 1000 ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM $seq WHERE id < %d", $max - 1000 ) ); // phpcs:ignore
		}
		$cut = gmdate( 'Y-m-d H:i:s', time() - 180 * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::activity_table() . ' WHERE created_at < %s', $cut ) ); // phpcs:ignore
		$cut = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::docs_table() . ' WHERE deleted = 1 AND updated_at < %s', $cut ) ); // phpcs:ignore
	}

	// ------------------------------------------------------------------ paths

	/**
	 * @return array|WP_Error kind, collection, doc_id, client_id, plan_id
	 */
	public static function parse_path( $path ) {
		$path = (string) $path;
		$slug = '[a-z0-9][a-z0-9-]{0,59}';
		if ( 'settings/app' === $path ) {
			return array( 'kind' => 'settings', 'collection' => 'settings', 'doc_id' => 'app', 'client_id' => '', 'plan_id' => '' );
		}
		if ( preg_match( "#^clients/($slug)$#", $path, $m ) ) {
			return array( 'kind' => 'client', 'collection' => 'clients', 'doc_id' => $m[1], 'client_id' => $m[1], 'plan_id' => '' );
		}
		if ( preg_match( "#^plans/(($slug)--\d{4}-\d{2})$#", $path, $m ) ) {
			return array( 'kind' => 'plan', 'collection' => 'plans', 'doc_id' => $m[1], 'client_id' => $m[2], 'plan_id' => $m[1] );
		}
		if ( preg_match( "#^plans/(($slug)--\d{4}-\d{2})/posts/([A-Za-z0-9][A-Za-z0-9_-]{0,63})$#", $path, $m ) ) {
			return array( 'kind' => 'post', 'collection' => 'plans/' . $m[1] . '/posts', 'doc_id' => $m[3], 'client_id' => $m[2], 'plan_id' => $m[1] );
		}
		return new WP_Error( 'msp_bad_path', 'Unknown document path: ' . $path, array( 'status' => 400 ) );
	}

	// ------------------------------------------------------------------ reads

	public static function row( $path ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::docs_table() . ' WHERE path = %s', $path ), ARRAY_A ); // phpcs:ignore
		return $row ? $row : null;
	}

	/** Current data of a live document, or null. */
	public static function get( $path ) {
		$row = self::row( $path );
		if ( ! $row || (int) $row['deleted'] ) {
			return null;
		}
		$data = json_decode( $row['data'], true );
		return is_array( $data ) ? $data : null;
	}

	/** Rows changed after $since (all rows when 0), oldest first. */
	public static function rows_since( $since ) {
		global $wpdb;
		$since = max( 0, (int) $since );
		$sql   = $since
			? $wpdb->prepare( 'SELECT * FROM ' . self::docs_table() . ' WHERE seq > %d ORDER BY seq ASC', $since ) // phpcs:ignore
			: 'SELECT * FROM ' . self::docs_table() . ' WHERE deleted = 0 ORDER BY seq ASC';
		$rows  = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore
		return $rows ? $rows : array();
	}

	public static function max_seq() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT MAX(seq) FROM ' . self::docs_table() ); // phpcs:ignore
	}

	/** All live client documents (id => data). */
	public static function clients() {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT path, data FROM " . self::docs_table() . " WHERE collection = 'clients' AND deleted = 0", ARRAY_A ); // phpcs:ignore
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$d = json_decode( $r['data'], true );
			if ( is_array( $d ) ) {
				$out[ substr( $r['path'], 8 ) ] = $d;
			}
		}
		ksort( $out );
		return $out;
	}

	// ------------------------------------------------------------------ writes

	private static function next_seq() {
		global $wpdb;
		$wpdb->insert( self::seq_table(), array( 'created_at' => current_time( 'mysql', true ) ) );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Checks and normalises a document before it is stored.
	 * @return array|WP_Error
	 */
	public static function normalise( array $p, $data ) {
		if ( ! is_array( $data ) || ( array() !== $data && array_keys( $data ) === range( 0, count( $data ) - 1 ) ) ) {
			return new WP_Error( 'msp_bad_data', 'A document must be a JSON object.', array( 'status' => 400 ) );
		}
		if ( in_array( $p['kind'], array( 'client', 'plan', 'post' ), true ) ) {
			$data['id'] = $p['doc_id'];
		}
		if ( 'plan' === $p['kind'] ) {
			$data['clientId'] = $p['client_id'];
		}
		if ( 'post' === $p['kind'] ) {
			$data['planId'] = $p['plan_id'];
		}
		$json = wp_json_encode( $data );
		if ( false === $json ) {
			return new WP_Error( 'msp_bad_data', 'The document could not be encoded.', array( 'status' => 400 ) );
		}
		if ( strlen( $json ) > self::MAX_DOC_BYTES ) {
			return new WP_Error( 'msp_too_big', 'The document is larger than 1 MB. Upload images instead of embedding them.', array( 'status' => 413 ) );
		}
		return $data;
	}

	/**
	 * Applies one set/delete. Does not check permissions (callers do).
	 * $if_version: the version the writer last saw; null/0 = "I believe it doesn't exist".
	 * @return array|WP_Error ['path','version','old','new','deleted']
	 */
	public static function apply( $op, $path, $data, $if_version, $actor_id ) {
		global $wpdb;
		$p = self::parse_path( $path );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$row     = self::row( $path );
		$exists  = $row && ! (int) $row['deleted'];
		$current = $row ? (int) $row['version'] : 0;
		$old     = $exists ? json_decode( $row['data'], true ) : null;
		$want    = (int) $if_version;

		if ( $exists && $want !== $current ) {
			return self::conflict( $path, $row );
		}
		if ( ! $exists && $want && $row && $want !== $current ) {
			return self::conflict( $path, $row );
		}

		$now  = current_time( 'mysql', true );
		$seq  = self::next_seq();
		$tbl  = self::docs_table();

		if ( 'delete' === $op ) {
			if ( ! $exists ) {
				return array( 'path' => $path, 'version' => $current, 'old' => null, 'new' => null, 'deleted' => true );
			}
			$n = $wpdb->query( $wpdb->prepare( "UPDATE $tbl SET deleted = 1, data = NULL, version = version + 1, seq = %d, updated_at = %s, updated_by = %d WHERE path = %s AND version = %d", $seq, $now, $actor_id, $path, $current ) ); // phpcs:ignore
			if ( 1 !== (int) $n ) {
				return self::conflict( $path, self::row( $path ) );
			}
			return array( 'path' => $path, 'version' => $current + 1, 'old' => $old, 'new' => null, 'deleted' => true );
		}

		$data = self::normalise( $p, $data );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$json = wp_json_encode( $data );

		if ( $row ) {
			$n = $wpdb->query( $wpdb->prepare( "UPDATE $tbl SET data = %s, collection = %s, client_id = %s, deleted = 0, version = version + 1, seq = %d, updated_at = %s, updated_by = %d WHERE path = %s AND version = %d", $json, $p['collection'], $p['client_id'], $seq, $now, $actor_id, $path, $current ) ); // phpcs:ignore
			if ( 1 !== (int) $n ) {
				return self::conflict( $path, self::row( $path ) );
			}
			$version = $current + 1;
		} else {
			$ok = $wpdb->insert(
				$tbl,
				array(
					'path'       => $path,
					'collection' => $p['collection'],
					'client_id'  => $p['client_id'],
					'data'       => $json,
					'version'    => 1,
					'seq'        => $seq,
					'deleted'    => 0,
					'updated_at' => $now,
					'updated_by' => $actor_id,
				)
			);
			if ( ! $ok ) {
				return self::conflict( $path, self::row( $path ) );
			}
			$version = 1;
		}
		return array( 'path' => $path, 'version' => $version, 'old' => $old, 'new' => $data, 'deleted' => false );
	}

	private static function conflict( $path, $row ) {
		$exists = $row && ! (int) $row['deleted'];
		return new WP_Error(
			'msp_conflict',
			'Someone else changed this just now. The page has been refreshed with their version: please make your change again.',
			array(
				'status'  => 409,
				'path'    => $path,
				'version' => $row ? (int) $row['version'] : 0,
				'exists'  => $exists,
			)
		);
	}

	/**
	 * Several writes, all or nothing. Each: [op, path, data, if_version].
	 * @return array|WP_Error list of apply() results
	 */
	public static function batch( array $writes, $actor_id ) {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		$results = array();
		foreach ( $writes as $i => $w ) {
			$r = self::apply( $w['op'], $w['path'], isset( $w['data'] ) ? $w['data'] : null, isset( $w['if_version'] ) ? $w['if_version'] : 0, $actor_id );
			if ( is_wp_error( $r ) ) {
				$wpdb->query( 'ROLLBACK' );
				$d          = (array) $r->get_error_data();
				$d['index'] = $i;
				$r->add_data( $d );
				return $r;
			}
			$results[] = $r;
		}
		$wpdb->query( 'COMMIT' );
		return $results;
	}
}
