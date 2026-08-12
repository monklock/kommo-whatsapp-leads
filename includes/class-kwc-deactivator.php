<?php
/**
 * Plugin deactivation cleanup.
 */

defined( 'ABSPATH' ) || exit;

class KWC_Deactivator {

	/**
	 * Remove schedules without deleting conversion data.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'kwc_daily_maintenance' );
		wp_clear_scheduled_hook( 'kwc_send_ga4_event' );

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'kwc_daily_maintenance', array(), 'kommo-whatsapp-leads' );
			as_unschedule_all_actions( 'kwc_send_ga4_event', array(), 'kommo-whatsapp-leads' );
		}
	}
}
