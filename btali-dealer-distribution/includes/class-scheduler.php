<?php
/**
 * Background jobs via Action Scheduler.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers recurring jobs: reservation cleanup, session purge, SLA reminders.
 */
class Btali_DD_Scheduler {

	const GROUP = 'btali-dealer-distribution';

	/**
	 * Recurring hooks and intervals (seconds).
	 *
	 * @return array
	 */
	public static function recurring() {
		return array(
			'btali_dd_cleanup_reservations' => 5 * MINUTE_IN_SECONDS,
			'btali_dd_purge_sessions'       => DAY_IN_SECONDS,
			'btali_dd_sla_reminders'        => HOUR_IN_SECONDS,
		);
	}

	/**
	 * Hook names.
	 *
	 * @return string[]
	 */
	public static function recurring_hooks() {
		return array_keys( self::recurring() );
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'ensure_scheduled' ) );
		add_action( 'btali_dd_purge_sessions', array( 'Btali_DD_Customer_Session', 'purge_expired' ) );
		add_action( 'btali_dd_sla_reminders', array( 'Btali_DD_Notifications', 'send_sla_reminders' ) );
	}

	/**
	 * Schedule recurring actions once (checked at most every 10 minutes).
	 */
	public static function ensure_scheduled() {
		if ( ! function_exists( 'as_has_scheduled_action' ) || get_transient( 'btali_dd_sched_ok' ) ) {
			return;
		}
		foreach ( self::recurring() as $hook => $interval ) {
			if ( ! as_has_scheduled_action( $hook, array(), self::GROUP ) ) {
				as_schedule_recurring_action( time() + 60, $interval, $hook, array(), self::GROUP, true );
			}
		}
		set_transient( 'btali_dd_sched_ok', 1, 10 * MINUTE_IN_SECONDS );
	}
}
