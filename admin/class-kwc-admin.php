<?php
/**
 * Privacy-safe conversion reporting.
 */

defined( 'ABSPATH' ) || exit;

class KWC_Admin {

	private string $capability = 'manage_options';

	/**
	 * Register the report under WooCommerce or Tools.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		$woocommerce   = class_exists( 'WooCommerce' ) || defined( 'WC_VERSION' );
		$parent_slug   = $woocommerce ? 'woocommerce' : 'tools.php';
		$this->capability = $woocommerce ? 'manage_woocommerce' : 'manage_options';

		add_submenu_page(
			$parent_slug,
			__( 'Kommo WhatsApp Leads', 'kommo-whatsapp-conversions' ),
			__( 'Kommo WhatsApp Leads', 'kommo-whatsapp-conversions' ),
			$this->capability,
			'kommo-whatsapp-leads',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render the report.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( $this->capability ) ) {
			wp_die( esc_html__( 'You are not allowed to view this report.', 'kommo-whatsapp-conversions' ) );
		}

		wp_enqueue_script(
			'kwc-admin-report',
			plugins_url( 'admin/js/kwc-admin.js', KWC_PLUGIN_FILE ),
			array(),
			KWC_VERSION,
			true
		);

		$date_from = $this->read_date( 'date_from' );
		$date_to   = $this->read_date( 'date_to' );
		$range     = $this->build_date_range( $date_from, $date_to );
		$metrics   = $this->get_metrics( $range['sql'], $range['params'] );
		$leads     = $this->get_recent_leads( $range['sql'], $range['params'] );
		$last_webhook = (string) get_option( 'kwc_last_webhook_received', '' );
		$last_origin  = (string) get_option( 'kwc_last_accepted_origin', '' );

		require KWC_PLUGIN_DIR . 'admin/partials/kwc-admin-display.php';
	}

	/**
	 * Build date conditions for a created-at cohort.
	 *
	 * @param string|null $date_from Inclusive start date.
	 * @param string|null $date_to   Inclusive end date.
	 * @return array{sql: string, params: array<int, string>}
	 */
	private function build_date_range( ?string $date_from, ?string $date_to ): array {
		$conditions = array();
		$params     = array();

		if ( null !== $date_from ) {
			$conditions[] = 'created_at >= %s';
			$params[]     = $date_from . ' 00:00:00';
		}

		if ( null !== $date_to ) {
			$end          = new DateTimeImmutable( $date_to . ' 00:00:00', new DateTimeZone( 'UTC' ) );
			$conditions[] = 'created_at < %s';
			$params[]     = $end->modify( '+1 day' )->format( 'Y-m-d H:i:s' );
		}

		return array(
			'sql'    => $conditions ? ' AND ' . implode( ' AND ', $conditions ) : '',
			'params' => $params,
		);
	}

	/**
	 * Calculate report metrics.
	 *
	 * @param string             $range_sql Date SQL fragment.
	 * @param array<int, string> $params    Prepared values.
	 * @return array<string, int|float>
	 */
	private function get_metrics( string $range_sql, array $params ): array {
		global $wpdb;

		$table_name = $wpdb->prefix . 'kwc_intents';
		$sql        = "SELECT
			COUNT(*) AS intents,
			SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) AS converted,
			COUNT(DISTINCT CASE WHEN status = 'converted' THEN sender_hash END) AS unique_senders,
			SUM(CASE WHEN status = 'converted' AND ga4_status = 'sent' THEN 1 ELSE 0 END) AS ga4_sent,
			SUM(CASE WHEN status = 'converted' AND ga4_status = 'failed' THEN 1 ELSE 0 END) AS ga4_failed,
			SUM(CASE WHEN status = 'converted' AND ga4_status = 'skipped' THEN 1 ELSE 0 END) AS ga4_skipped
			FROM {$table_name} WHERE 1 = 1{$range_sql}";

		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params );
		}

		$row       = $wpdb->get_row( $sql, ARRAY_A );
		$intents   = is_array( $row ) ? (int) $row['intents'] : 0;
		$converted = is_array( $row ) ? (int) $row['converted'] : 0;

		return array(
			'intents'         => $intents,
			'converted'       => $converted,
			'unique_senders'  => is_array( $row ) ? (int) $row['unique_senders'] : 0,
			'conversion_rate' => $intents > 0 ? round( ( $converted / $intents ) * 100, 2 ) : 0.0,
			'ga4_sent'        => is_array( $row ) ? (int) $row['ga4_sent'] : 0,
			'ga4_failed'      => is_array( $row ) ? (int) $row['ga4_failed'] : 0,
			'ga4_skipped'     => is_array( $row ) ? (int) $row['ga4_skipped'] : 0,
		);
	}

	/**
	 * Load the latest converted intents without PII.
	 *
	 * @param string             $range_sql Date SQL fragment.
	 * @param array<int, string> $params    Prepared values.
	 * @return array<int, array<string, mixed>>
	 */
	private function get_recent_leads( string $range_sql, array $params ): array {
		global $wpdb;

		$table_name = $wpdb->prefix . 'kwc_intents';
		$sql        = "SELECT
			created_at,
			converted_at,
			source,
			source_url,
			gclid,
			channel_origin,
			ga4_status
			FROM {$table_name}
			WHERE status = 'converted'{$range_sql}
			ORDER BY converted_at DESC, id DESC
			LIMIT 20";

		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params );
		}

		$rows = $wpdb->get_results( $sql, ARRAY_A );

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map(
			function ( array $row ): array {
				$row['converted_at_display'] = $this->format_converted_at( (string) ( $row['converted_at'] ?? '' ) );

				return $row;
			},
			$rows
		);
	}

	/**
	 * Convert a stored UTC timestamp to the WordPress timezone.
	 *
	 * @param string $converted_at Stored UTC timestamp.
	 * @return string
	 */
	private function format_converted_at( string $converted_at ): string {
		$value = trim( $converted_at );
		if ( '' === $value ) {
			return '';
		}

		$date   = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		$errors = DateTimeImmutable::getLastErrors();

		if (
			false === $date ||
			( is_array( $errors ) && ( $errors['warning_count'] > 0 || $errors['error_count'] > 0 ) ) ||
			$date->format( 'Y-m-d H:i:s' ) !== $value
		) {
			return '';
		}

		return $date->setTimezone( wp_timezone() )->format( 'Y-m-d H:i:sP' );
	}

	/**
	 * Read a valid YYYY-MM-DD query value.
	 *
	 * @param string $key Query key.
	 * @return string|null
	 */
	private function read_date( string $key ): ?string {
		if ( ! isset( $_GET[ $key ] ) || ! is_scalar( $_GET[ $key ] ) ) {
			return null;
		}

		$value = sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) );
		if ( ! preg_match( '/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $matches ) ) {
			return null;
		}

		return checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] ) ? $value : null;
	}
}
