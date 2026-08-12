<?php
/**
 * Plugin activation and schema upgrades.
 */

defined( 'ABSPATH' ) || exit;

class KWC_Activator {

	/**
	 * Activate the plugin.
	 *
	 * @return void
	 */
	public static function activate(): void {
		self::create_table();
		self::schedule_fallback();
	}

	/**
	 * Upgrade the database when the schema version changes.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( KWC_DB_VERSION !== get_option( 'kwc_db_version' ) ) {
			self::create_table();
		}
	}

	/**
	 * Create or update the intents table.
	 *
	 * @return void
	 */
	public static function create_table(): void {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'kwc_intents';
		$charset_collate = $wpdb->get_charset_collate();
		$sql             = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			token varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
			source varchar(32) NOT NULL,
			source_url text NULL,
			gclid varchar(255) NULL,
			gbraid varchar(255) NULL,
			wbraid varchar(255) NULL,
			ga_client_id varchar(128) NULL,
			ga_session_id varchar(32) NULL,
			status varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'pending',
			sender_hash char(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
			provider_message_id varchar(255) CHARACTER SET ascii COLLATE ascii_bin NULL,
			channel_origin varchar(100) NULL,
			created_at datetime NOT NULL,
			expires_at datetime NOT NULL,
			converted_at datetime NULL,
			ga4_status varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'pending',
			ga4_sent_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			UNIQUE KEY provider_message_id (provider_message_id),
			KEY status (status),
			KEY sender_hash (sender_hash),
			KEY created_at (created_at),
			KEY converted_at (converted_at),
			KEY ga4_status (ga4_status)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
		update_option( 'kwc_db_version', KWC_DB_VERSION, false );
	}

	/**
	 * Schedule the WordPress cron fallback.
	 *
	 * @return void
	 */
	private static function schedule_fallback(): void {
		if ( ! wp_next_scheduled( 'kwc_daily_maintenance' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'kwc_daily_maintenance' );
		}
	}
}
