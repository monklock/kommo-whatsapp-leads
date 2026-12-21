<?php
/**
 * Plugin activation and schema upgrades.
 */

defined( 'ABSPATH' ) || exit;

class KWC_Activator {

	private const NEW_COLUMNS = array(
		'landing_path'   => 'text NULL',
		'entry_referrer' => 'text NULL',
		'first_campaign' => 'text NULL',
		'last_campaign'  => 'text NULL',
		'device_type'    => 'varchar(20) NULL',
		'browser'        => 'varchar(64) NULL',
		'os'             => 'varchar(64) NULL',
		'capture_context' => 'text NULL',
		'lead_quality'   => 'varchar(16) NULL',
	);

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
		if ( KWC_DB_VERSION !== get_option( 'kwc_db_version' ) || ( is_admin() && ! self::has_required_columns() ) ) {
			self::create_table();
		}
	}

	/**
	 * Check whether the additive migration has completed.
	 *
	 * @return bool
	 */
	public static function schema_ready(): bool {
		return KWC_DB_VERSION === get_option( 'kwc_db_version' ) && self::has_required_columns();
	}

	/**
	 * Verify the installed table even when its recorded schema version is current.
	 */
	private static function has_required_columns(): bool {
		return ! array_diff( array_keys( self::NEW_COLUMNS ), self::available_columns() );
	}

	/** @return string[] Installed table columns, even during an incomplete upgrade. */
	public static function available_columns(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'kwc_intents';
		$previous_suppression = $wpdb->suppress_errors();
		try {
			$columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" );
			return '' === $wpdb->last_error && is_array( $columns ) ? $columns : array();
		} finally {
			$wpdb->suppress_errors( $previous_suppression );
		}
	}

	/**
	 * Inform administrators when the new columns are unavailable.
	 *
	 * @return void
	 */
	public static function migration_notice(): void {
		if ( self::schema_ready() || ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) ) ) {
			return;
		}

		$message = get_option( 'kwc_db_upgrade_error', '' );
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Kommo WhatsApp Leads: the database upgrade could not be completed. Existing data remains available. The upgrade will be retried.', 'kommo-whatsapp-conversions' ) . '</p>';
		if ( is_string( $message ) && '' !== $message ) {
			echo '<p>' . esc_html( $message ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Create a new table or add only missing columns to an existing table.
	 *
	 * @return void
	 */
	public static function create_table(): void {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'kwc_intents';
		$charset_collate = $wpdb->get_charset_collate();
		$sql             = "CREATE TABLE IF NOT EXISTS {$table_name} (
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
			landing_path text NULL,
			entry_referrer text NULL,
			first_campaign text NULL,
			last_campaign text NULL,
			device_type varchar(20) NULL,
			browser varchar(64) NULL,
			os varchar(64) NULL,
			capture_context text NULL,
			lead_quality varchar(16) NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			UNIQUE KEY provider_message_id (provider_message_id),
			KEY status (status),
			KEY sender_hash (sender_hash),
			KEY created_at (created_at),
			KEY converted_at (converted_at),
			KEY ga4_status (ga4_status)
		) {$charset_collate};";

		// Suppress database output to keep redirects and REST responses intact.
		$previous_suppression = $wpdb->suppress_errors();
		try {
			$existing_table = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) ) );
			if ( '' !== $wpdb->last_error ) {
				self::record_error( $wpdb->last_error );
				return;
			}

			if ( $table_name !== $existing_table && false === $wpdb->query( $sql ) ) {
				self::record_error( $wpdb->last_error );
				return;
			}

			$columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table_name}" );
			if ( ! is_array( $columns ) || ! $columns || '' !== $wpdb->last_error ) {
				self::record_error( $wpdb->last_error );
				return;
			}

			$additions = array();
			foreach ( self::NEW_COLUMNS as $column => $definition ) {
				if ( ! in_array( $column, $columns, true ) ) {
					$additions[] = "ADD COLUMN {$column} {$definition}";
				}
			}

			$error = '';
			if ( $additions ) {
				$wpdb->query( "ALTER TABLE {$table_name} " . implode( ', ', $additions ) );
				$error   = $wpdb->last_error;
				$columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table_name}" );
			}

			// The schema check also handles another request completing the migration.
			if ( '' !== $wpdb->last_error || array_diff( array_keys( self::NEW_COLUMNS ), $columns ) ) {
				self::record_error( $error ?: $wpdb->last_error );
				return;
			}

			update_option( 'kwc_db_version', KWC_DB_VERSION, false );
			delete_option( 'kwc_db_upgrade_error' );
		} finally {
			$wpdb->suppress_errors( $previous_suppression );
		}
	}

	/**
	 * Retain a diagnostic without advancing the schema version.
	 *
	 * @param string $message SQL diagnostic.
	 * @return void
	 */
	private static function record_error( string $message ): void {
		update_option( 'kwc_db_upgrade_error', sanitize_text_field( $message ), false );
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
