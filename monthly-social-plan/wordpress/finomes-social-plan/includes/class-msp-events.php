<?php
/**
 * Turns document changes into activity entries ("Plan sent for review",
 * "Client approved X", "Changes made to Y", "Scheduled"). Activity shows in
 * the page's Updates feed and feeds the email / WhatsApp digests.
 *
 * audience: who gets notified. 'client' = the client's logins, 'team' = the agency.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MSP_Events {

	/** Called after a successful write (or after a batch commits). */
	public static function from_write( array $result, $actor_id ) {
		$p = MSP_Store::parse_path( $result['path'] );
		if ( is_wp_error( $p ) || 'post' !== $p['kind'] ) {
			return;
		}
		$old = is_array( $result['old'] ) ? $result['old'] : null;
		$new = is_array( $result['new'] ) ? $result['new'] : null;
		if ( ! $new ) {
			return; // deletions are not announced
		}
		$by_client  = MSP_Roles::is_client( $actor_id );
		$actor_name = MSP_Roles::display_name( $actor_id );
		$was        = $old ? ( isset( $old['status'] ) ? $old['status'] : 'draft' ) : 'draft';
		$now        = isset( $new['status'] ) ? $new['status'] : 'draft';
		$title      = isset( $new['title'] ) ? (string) $new['title'] : 'A post';
		$base       = array(
			'client_id'  => $p['client_id'],
			'plan_id'    => $p['plan_id'],
			'post_id'    => $p['doc_id'],
			'title'      => $title,
			'actor_id'   => $actor_id,
			'actor_name' => $actor_name,
		);
		$date = isset( $new['date'] ) ? $new['date'] : '';

		// change requests added / resolved
		$old_req  = ( $old && isset( $old['changeRequests'] ) && is_array( $old['changeRequests'] ) ) ? $old['changeRequests'] : array();
		$new_req  = ( isset( $new['changeRequests'] ) && is_array( $new['changeRequests'] ) ) ? $new['changeRequests'] : array();
		$resolved = array();
		foreach ( $new_req as $i => $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$before = isset( $old_req[ $i ] ) && is_array( $old_req[ $i ] ) ? $old_req[ $i ] : null;
			if ( ! $before && empty( $r['resolved'] ) ) {
				self::add( $base + array( 'type' => 'change_requested', 'audience' => $by_client ? 'team' : 'none', 'detail' => isset( $r['note'] ) ? (string) $r['note'] : '' ) );
			}
			if ( $before && empty( $before['resolved'] ) && ! empty( $r['resolved'] ) ) {
				$resolved[] = isset( $r['reply'] ) && $r['reply'] ? (string) $r['reply'] : '';
			}
		}
		if ( $resolved ) {
			$detail = trim( implode( ' ', array_filter( $resolved ) ) );
			self::add( $base + array( 'type' => 'revised', 'audience' => 'client', 'detail' => $detail ? $detail : 'Your requested changes have been made.' ) );
		}

		if ( $was === $now ) {
			return;
		}
		switch ( $now ) {
			case 'awaiting':
				if ( 'approved' === $was && $by_client ) {
					self::add( $base + array( 'type' => 'unapproved', 'audience' => 'team', 'detail' => 'Approval undone.' ) );
				} elseif ( ! $resolved && in_array( $was, array( 'draft', 'changes' ), true ) ) {
					self::add( $base + array( 'type' => 'sent', 'audience' => 'client', 'detail' => $date ? 'Planned for ' . self::nice_date( $date ) . '.' : '' ) );
				}
				break;
			case 'approved':
				if ( ! in_array( $was, array( 'scheduled', 'posted' ), true ) ) {
					self::add( $base + array( 'type' => 'approved', 'audience' => $by_client ? 'team' : 'none', 'detail' => '' ) );
				}
				break;
			case 'scheduled':
				$time = isset( $new['time'] ) && $new['time'] ? ' at ' . $new['time'] : '';
				self::add( $base + array( 'type' => 'scheduled', 'audience' => 'client', 'detail' => $date ? 'Goes live ' . self::nice_date( $date ) . $time . '.' : '' ) );
				break;
			case 'posted':
				self::add( $base + array( 'type' => 'posted', 'audience' => 'client', 'detail' => 'Now live on Instagram.' ) );
				break;
		}
	}

	public static function nice_date( $ymd ) {
		$t = strtotime( $ymd . ' 12:00:00' );
		return $t ? gmdate( 'D j M', $t ) : $ymd;
	}

	public static function add( array $e ) {
		global $wpdb;
		$wpdb->insert(
			MSP_Store::activity_table(),
			array(
				'client_id'  => $e['client_id'],
				'plan_id'    => $e['plan_id'],
				'post_id'    => $e['post_id'],
				'type'       => $e['type'],
				'audience'   => $e['audience'],
				'title'      => mb_substr( (string) $e['title'], 0, 250 ),
				'detail'     => mb_substr( (string) $e['detail'], 0, 2000 ),
				'actor_id'   => (int) $e['actor_id'],
				'actor_name' => mb_substr( (string) $e['actor_name'], 0, 190 ),
				'created_at' => current_time( 'mysql', true ),
				'notified'   => 'none' === $e['audience'] ? 1 : 0,
			)
		);
		if ( 'none' !== $e['audience'] ) {
			MSP_Notify::schedule();
		}
	}

	/** Recent activity for the given client ids (all when null), newest first. */
	public static function recent( $client_ids, $after_id = 0, $limit = 60 ) {
		global $wpdb;
		$t     = MSP_Store::activity_table();
		$where = $wpdb->prepare( 'id > %d', (int) $after_id );
		if ( is_array( $client_ids ) ) {
			if ( ! $client_ids ) {
				return array();
			}
			$in     = implode( ',', array_fill( 0, count( $client_ids ), '%s' ) );
			$where .= $wpdb->prepare( " AND client_id IN ($in)", $client_ids ); // phpcs:ignore
		}
		$rows = $wpdb->get_results( "SELECT id, client_id, plan_id, post_id, type, title, detail, actor_name, created_at FROM $t WHERE $where ORDER BY id DESC LIMIT " . (int) $limit, ARRAY_A ); // phpcs:ignore
		foreach ( (array) $rows as &$r ) {
			$r['id']         = (int) $r['id'];
			$r['created_at'] = gmdate( 'c', strtotime( $r['created_at'] . ' UTC' ) );
		}
		return $rows ? $rows : array();
	}
}
