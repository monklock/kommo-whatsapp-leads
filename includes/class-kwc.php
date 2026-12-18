<?php
/**
 * Core plugin orchestration.
 */

defined( 'ABSPATH' ) || exit;

require_once KWC_PLUGIN_DIR . 'includes/class-kwc-loader.php';
require_once KWC_PLUGIN_DIR . 'includes/class-kwc-kommo-webhook.php';
require_once KWC_PLUGIN_DIR . 'includes/class-kwc-ga4.php';
require_once KWC_PLUGIN_DIR . 'includes/class-kwc-attribution.php';
require_once KWC_PLUGIN_DIR . 'public/class-kwc-public.php';

if ( is_admin() ) {
	require_once KWC_PLUGIN_DIR . 'admin/class-kwc-report.php';
	require_once KWC_PLUGIN_DIR . 'admin/class-kwc-csv.php';
	require_once KWC_PLUGIN_DIR . 'admin/class-kwc-admin.php';
}

class KWC {

	private KWC_Loader $loader;
	private KWC_GA4 $ga4;

	/**
	 * Build plugin components and register hooks.
	 */
	public function __construct() {
		$this->loader = new KWC_Loader();
		$this->ga4     = new KWC_GA4();

		$this->define_public_hooks();
		$this->define_webhook_hooks();
		$this->define_ga4_hooks();
		$this->define_maintenance_hooks();
		$this->define_admin_hooks();
	}

	/**
	 * Attach registered hooks.
	 *
	 * @return void
	 */
	public function run(): void {
		$this->loader->run();
	}

	/**
	 * Ensure a single daily maintenance schedule.
	 *
	 * @return void
	 */
	public function ensure_daily_schedule(): void {
		if (
			function_exists( 'as_schedule_recurring_action' ) &&
			function_exists( 'as_has_scheduled_action' ) &&
			did_action( 'action_scheduler_init' ) > 0
		) {
			if ( ! as_has_scheduled_action( 'kwc_daily_maintenance', array(), KWC_GA4::ACTION_GROUP ) ) {
				as_schedule_recurring_action(
					time() + HOUR_IN_SECONDS,
					DAY_IN_SECONDS,
					'kwc_daily_maintenance',
					array(),
					KWC_GA4::ACTION_GROUP,
					true
				);
			}

			wp_clear_scheduled_hook( 'kwc_daily_maintenance' );
			return;
		}

		if ( ! wp_next_scheduled( 'kwc_daily_maintenance' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'kwc_daily_maintenance' );
		}
	}

	/**
	 * Expire stale intents and recover lost GA4 jobs.
	 *
	 * @return void
	 */
	public function run_daily_maintenance(): void {
		global $wpdb;

		$table_name = $wpdb->prefix . 'kwc_intents';
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table_name} SET status = %s WHERE status = %s AND expires_at < %s",
				'expired',
				'pending',
				gmdate( 'Y-m-d H:i:s' )
			)
		);

		$this->ga4->schedule_pending_events();
	}

	/**
	 * Register public hooks.
	 *
	 * @return void
	 */
	private function define_public_hooks(): void {
		$public = new KWC_Public();
		$attribution = new KWC_Attribution();
		$this->loader->add_action( 'wp_enqueue_scripts', $attribution, 'enqueue_script', PHP_INT_MAX );
		$this->loader->add_filter( 'allowed_redirect_hosts', $public, 'allow_whatsapp_host' );
		$this->loader->add_action( 'template_redirect', $public, 'handle_redirect', 1 );
	}

	/**
	 * Register Kommo webhook hooks.
	 *
	 * @return void
	 */
	private function define_webhook_hooks(): void {
		$webhook = new KWC_Kommo_Webhook();
		$this->loader->add_action( 'rest_api_init', $webhook, 'register_routes' );
	}

	/**
	 * Register GA4 hooks.
	 *
	 * @return void
	 */
	private function define_ga4_hooks(): void {
		$this->loader->add_action( 'kwc_intent_converted', $this->ga4, 'schedule_event', 10, 2 );
		$this->loader->add_action( 'kwc_send_ga4_event', $this->ga4, 'send_event' );
	}

	/**
	 * Register maintenance hooks.
	 *
	 * @return void
	 */
	private function define_maintenance_hooks(): void {
		$this->loader->add_action( 'init', $this, 'ensure_daily_schedule', 20 );
		$this->loader->add_action( 'action_scheduler_init', $this, 'ensure_daily_schedule' );
		$this->loader->add_action( 'kwc_daily_maintenance', $this, 'run_daily_maintenance' );
	}

	/**
	 * Register admin hooks only in the dashboard.
	 *
	 * @return void
	 */
	private function define_admin_hooks(): void {
		if ( ! is_admin() ) {
			return;
		}

		$admin = new KWC_Admin();
		$this->loader->add_action( 'admin_menu', $admin, 'add_menu' );
		$this->loader->add_action( 'admin_post_kwc_export_csv', $admin, 'export_csv' );
		$this->loader->add_action( 'admin_post_kwc_update_quality', $admin, 'update_quality' );
		$this->loader->add_action( 'admin_post_kwc_delete_leads', $admin, 'delete_leads' );
	}
}
