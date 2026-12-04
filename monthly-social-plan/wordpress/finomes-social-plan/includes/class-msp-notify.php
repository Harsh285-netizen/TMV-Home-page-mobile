<?php
/**
 * Email and WhatsApp updates. Activity entries are collected for a few
 * minutes (digest delay) so a client gets one message for "18 posts ready to
 * review", not 18 messages. Runs on WP-Cron.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MSP_Notify {

	const CRON_HOOK = 'msp_send_digests';
	const LOG_KEY   = 'msp_delivery_log';

	const LABELS = array(
		'sent'             => array( 'Ready for your review', 'ready for review' ),
		'revised'          => array( 'Changes made', 'updated as you asked' ),
		'scheduled'        => array( 'Scheduled', 'scheduled' ),
		'posted'           => array( 'Live on Instagram', 'live' ),
		'approved'         => array( 'Approved by the client', 'approved' ),
		'unapproved'       => array( 'Approval undone', 'approval undone' ),
		'change_requested' => array( 'Changes requested', 'changes requested' ),
	);

	public static function hooks() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'flush' ) );
	}

	public static function schedule() {
		if ( wp_next_scheduled( self::CRON_HOOK ) ) {
			return;
		}
		$delay = max( 0, (int) MSP_Options::get( 'digest_minutes' ) ) * MINUTE_IN_SECONDS;
		wp_schedule_single_event( time() + $delay, self::CRON_HOOK );
	}

	/** Sends every pending digest. */
	public static function flush() {
		global $wpdb;
		$t    = MSP_Store::activity_table();
		$rows = $wpdb->get_results( "SELECT * FROM $t WHERE notified = 0 ORDER BY id ASC LIMIT 500", ARRAY_A ); // phpcs:ignore
		if ( ! $rows ) {
			return;
		}
		$ids = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
		$wpdb->query( "UPDATE $t SET notified = 1 WHERE id IN (" . implode( ',', $ids ) . ')' ); // phpcs:ignore

		$groups = array();
		foreach ( $rows as $r ) {
			$groups[ $r['audience'] . '|' . $r['client_id'] ][] = $r;
		}
		$clients = MSP_Store::clients();
		foreach ( $groups as $key => $events ) {
			list( $audience, $client_id ) = explode( '|', $key, 2 );
			$client = isset( $clients[ $client_id ] ) ? $clients[ $client_id ] : array( 'name' => $client_id );
			if ( 'client' === $audience ) {
				foreach ( MSP_Roles::client_users( $client_id ) as $u ) {
					self::deliver( $u, $client, $events, 'client' );
				}
			} elseif ( 'team' === $audience ) {
				$sent_to = array();
				foreach ( MSP_Roles::team_users() as $u ) {
					self::deliver( $u, $client, $events, 'team' );
					$sent_to[] = strtolower( $u->user_email );
				}
				$inbox = sanitize_email( (string) MSP_Options::get( 'team_inbox' ) );
				if ( $inbox && ! in_array( strtolower( $inbox ), $sent_to, true ) ) {
					self::email( $inbox, 'Team', $client, $events, 'team' );
				}
			}
		}
	}

	private static function deliver( WP_User $u, array $client, array $events, $audience ) {
		$name = MSP_Roles::display_name( $u->ID );
		if ( '0' !== (string) get_user_meta( $u->ID, 'msp_notify_email', true ) ) {
			self::email( $u->user_email, $name, $client, $events, $audience );
		}
		$phone = (string) get_user_meta( $u->ID, 'msp_whatsapp', true );
		if ( $phone && '0' !== (string) get_user_meta( $u->ID, 'msp_notify_whatsapp', true ) ) {
			self::whatsapp( $phone, $name, $client, $events, $audience );
		}
	}

	// ------------------------------------------------------------------ text

	/** "12 posts ready for review, 2 posts updated as you asked". */
	public static function summary( array $events ) {
		$counts = array();
		foreach ( $events as $e ) {
			$counts[ $e['type'] ][ $e['post_id'] ] = true;
		}
		$parts = array();
		foreach ( self::LABELS as $type => $l ) {
			if ( empty( $counts[ $type ] ) ) {
				continue;
			}
			$n       = count( $counts[ $type ] );
			$parts[] = $n . ' ' . ( 1 === $n ? 'post' : 'posts' ) . ' ' . $l[1];
		}
		return implode( ', ', $parts );
	}

	private static function subject( array $client, array $events, $audience ) {
		$name  = isset( $client['name'] ) ? $client['name'] : 'Your brand';
		$types = array_unique( wp_list_pluck( $events, 'type' ) );
		if ( 'client' === $audience && array( 'sent' ) === array_values( $types ) ) {
			$month = self::month_label( $events[0]['plan_id'] );
			$n     = count( array_unique( wp_list_pluck( $events, 'post_id' ) ) );
			return sprintf( '%s: %s Instagram plan ready for review (%d %s)', $name, $month, $n, 1 === $n ? 'post' : 'posts' );
		}
		return $name . ': ' . self::summary( $events );
	}

	public static function month_label( $plan_id ) {
		if ( preg_match( '/--(\d{4})-(\d{2})$/', (string) $plan_id, $m ) ) {
			return gmdate( 'F Y', gmmktime( 12, 0, 0, (int) $m[2], 1, (int) $m[1] ) );
		}
		return '';
	}

	private static function link( array $events, $audience ) {
		$hash = 'plan';
		if ( 'team' === $audience && in_array( 'change_requested', wp_list_pluck( $events, 'type' ), true ) ) {
			$hash = 'requests';
		}
		return MSP_App::url() . '#' . $hash;
	}

	// ------------------------------------------------------------------ email

	public static function email( $to, $name, array $client, array $events, $audience ) {
		if ( ! MSP_Options::get( 'email_enabled' ) || ! is_email( $to ) ) {
			return;
		}
		$subject = self::subject( $client, $events, $audience );
		$html    = self::email_html( $name, $client, $events, $audience );
		$ok      = self::send_mail( $to, $subject, $html );
		self::log( 'email', $to, $ok, $ok ? $subject : 'wp_mail() failed. Check the site\'s mail setup (SMTP).' );
	}

	public static function send_mail( $to, $subject, $html ) {
		$from      = sanitize_email( (string) MSP_Options::get( 'email_from' ) );
		$from_name = (string) MSP_Options::get( 'email_from_name' );
		$set_from  = function () use ( $from ) {
			return $from;
		};
		$set_name  = function () use ( $from_name ) {
			return $from_name;
		};
		if ( $from ) {
			add_filter( 'wp_mail_from', $set_from, 99 );
		}
		if ( $from_name ) {
			add_filter( 'wp_mail_from_name', $set_name, 99 );
		}
		$ok = wp_mail( $to, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
		remove_filter( 'wp_mail_from', $set_from, 99 );
		remove_filter( 'wp_mail_from_name', $set_name, 99 );
		return (bool) $ok;
	}

	public static function email_html( $name, array $client, array $events, $audience ) {
		$agency  = (string) MSP_Options::get( 'agency_name' );
		$cname   = isset( $client['name'] ) ? $client['name'] : '';
		$month   = self::month_label( $events[0]['plan_id'] );
		$link    = self::link( $events, $audience );
		$by_type = array();
		foreach ( $events as $e ) {
			$by_type[ $e['type'] ][] = $e;
		}
		$intro = 'client' === $audience
			? sprintf( 'Here\'s what\'s new on %s\'s Instagram plan%s.', esc_html( $cname ), $month ? ' for ' . esc_html( $month ) : '' )
			: sprintf( '%s has been busy on the %s plan.', esc_html( $cname ), esc_html( $month ) );
		$cta   = 'client' === $audience
			? ( isset( $by_type['sent'] ) ? 'Review and approve' : 'Open your plan' )
			: ( isset( $by_type['change_requested'] ) ? 'Open the requests' : 'Open the plan' );

		$sections = '';
		foreach ( self::LABELS as $type => $l ) {
			if ( empty( $by_type[ $type ] ) ) {
				continue;
			}
			$items = '';
			$seen  = array();
			foreach ( $by_type[ $type ] as $e ) {
				$k = $e['post_id'] . '|' . $e['detail'];
				if ( isset( $seen[ $k ] ) ) {
					continue;
				}
				$seen[ $k ] = true;
				$detail     = $e['detail'] ? '<div style="color:#6b6177;font-size:13px;margin-top:2px">' . esc_html( $e['detail'] ) . '</div>' : '';
				$who        = ( 'team' === $audience && $e['actor_name'] ) ? ' <span style="color:#6b6177;font-size:12px">· ' . esc_html( $e['actor_name'] ) . '</span>' : '';
				$items     .= '<li style="margin:0 0 10px"><b>' . esc_html( $e['title'] ) . '</b>' . $who . $detail . '</li>';
			}
			$sections .= '<h3 style="font:600 14px/1.3 Arial,sans-serif;color:#3B1A6B;margin:22px 0 8px;text-transform:uppercase;letter-spacing:.04em">' . esc_html( $l[0] ) . '</h3><ul style="padding-left:18px;margin:0;font:15px/1.45 Arial,sans-serif;color:#231b2e">' . $items . '</ul>';
		}

		return '<!doctype html><html><body style="margin:0;background:#F7EFE8;padding:24px 12px">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:16px;overflow:hidden">'
			. '<tr><td style="background:#3B1A6B;padding:22px 28px;color:#fff;font:600 13px Arial,sans-serif;letter-spacing:.06em;text-transform:uppercase">' . esc_html( $agency ) . ' · Social Plan</td></tr>'
			. '<tr><td style="padding:28px">'
			. '<h1 style="font:600 24px/1.25 Georgia,serif;color:#231b2e;margin:0 0 10px">' . esc_html( $cname ) . ( $month ? ' · ' . esc_html( $month ) : '' ) . '</h1>'
			. '<p style="font:15px/1.5 Arial,sans-serif;color:#231b2e;margin:0">Hi ' . esc_html( $name ) . ', ' . $intro . '</p>'
			. $sections
			. '<p style="margin:28px 0 8px"><a href="' . esc_url( $link ) . '" style="display:inline-block;background:#3B1A6B;color:#ffffff;text-decoration:none;font:600 15px Arial,sans-serif;padding:13px 22px;border-radius:999px">' . esc_html( $cta ) . '</a></p>'
			. '<p style="font:12px/1.5 Arial,sans-serif;color:#6b6177;margin:18px 0 0">You get this because you have a login for ' . esc_html( $agency ) . '\'s Social Plan. Reply to this email with any questions.</p>'
			. '</td></tr></table></td></tr></table></body></html>';
	}

	// ------------------------------------------------------------------ whatsapp

	/** Template parameters: {{1}} name, {{2}} client, {{3}} summary, {{4}} link. */
	public static function whatsapp_params( $name, array $client, array $events, $audience ) {
		$clean = function ( $s ) {
			$s = preg_replace( '/\s+/u', ' ', (string) $s );
			return trim( mb_substr( $s, 0, 900 ) );
		};
		return array(
			$clean( $name ? $name : 'there' ),
			$clean( isset( $client['name'] ) ? $client['name'] : 'your brand' ),
			$clean( self::summary( $events ) ),
			self::link( $events, $audience ),
		);
	}

	public static function whatsapp( $phone, $name, array $client, array $events, $audience ) {
		$params = self::whatsapp_params( $name, $client, $events, $audience );
		$r      = self::send_whatsapp( $phone, $params );
		if ( null !== $r ) {
			self::log( 'whatsapp', $phone, $r['ok'], $r['info'] );
		}
	}

	public static function digits( $phone ) {
		$d  = preg_replace( '/\D+/', '', (string) $phone );
		$cc = preg_replace( '/\D+/', '', (string) MSP_Options::get( 'wa_country_code' ) );
		if ( 10 === strlen( $d ) && $cc ) {
			$d = $cc . $d; // local number: add the default country code
		}
		return $d;
	}

	/**
	 * Sends one template message. Returns null when WhatsApp is off,
	 * else ['ok' => bool, 'info' => string].
	 */
	public static function send_whatsapp( $phone, array $params ) {
		$o        = MSP_Options::all();
		$provider = $o['wa_provider'];
		if ( 'none' === $provider ) {
			return null;
		}
		$to = self::digits( $phone );
		if ( strlen( $to ) < 8 ) {
			return array( 'ok' => false, 'info' => 'Invalid phone number.' );
		}
		$cc = preg_replace( '/\D+/', '', (string) $o['wa_country_code'] );

		if ( 'meta' === $provider ) {
			$url  = 'https://graph.facebook.com/v21.0/' . rawurlencode( $o['wa_meta_phone_id'] ) . '/messages';
			$args = array(
				'headers' => array( 'Authorization' => 'Bearer ' . $o['wa_meta_token'], 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'messaging_product' => 'whatsapp',
						'to'                => $to,
						'type'              => 'template',
						'template'          => array(
							'name'       => $o['wa_template'],
							'language'   => array( 'code' => $o['wa_language'] ),
							'components' => array(
								array(
									'type'       => 'body',
									'parameters' => array_map(
										function ( $t ) {
											return array( 'type' => 'text', 'text' => $t );
										},
										$params
									),
								),
							),
						),
					)
				),
			);
		} elseif ( 'interakt' === $provider ) {
			$local = ( $cc && 0 === strpos( $to, $cc ) ) ? substr( $to, strlen( $cc ) ) : $to;
			$url   = 'https://api.interakt.ai/v1/public/message/';
			$args  = array(
				'headers' => array( 'Authorization' => 'Basic ' . $o['wa_interakt_key'], 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'countryCode' => '+' . $cc,
						'phoneNumber' => $local,
						'type'        => 'Template',
						'template'    => array(
							'name'         => $o['wa_template'],
							'languageCode' => $o['wa_language'],
							'bodyValues'   => $params,
						),
					)
				),
			);
		} elseif ( 'aisensy' === $provider ) {
			$url  = 'https://backend.aisensy.com/campaign/t1/api/v2';
			$args = array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'apiKey'         => $o['wa_aisensy_key'],
						'campaignName'   => $o['wa_aisensy_campaign'],
						'destination'    => $to,
						'userName'       => $params[0],
						'templateParams' => $params,
					)
				),
			);
		} else {
			return array( 'ok' => false, 'info' => 'Unknown WhatsApp provider.' );
		}
		$args['timeout'] = 15;
		$res             = wp_remote_post( $url, $args );
		if ( is_wp_error( $res ) ) {
			return array( 'ok' => false, 'info' => $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = mb_substr( wp_strip_all_tags( (string) wp_remote_retrieve_body( $res ) ), 0, 300 );
		return array( 'ok' => $code >= 200 && $code < 300, 'info' => 'HTTP ' . $code . ': ' . $body );
	}

	// ------------------------------------------------------------------ log

	public static function log( $channel, $to, $ok, $info ) {
		$log = get_option( self::LOG_KEY, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift(
			$log,
			array(
				'time'    => gmdate( 'c' ),
				'channel' => $channel,
				'to'      => $to,
				'ok'      => (bool) $ok,
				'info'    => mb_substr( (string) $info, 0, 300 ),
			)
		);
		update_option( self::LOG_KEY, array_slice( $log, 0, 50 ), false );
	}
}
