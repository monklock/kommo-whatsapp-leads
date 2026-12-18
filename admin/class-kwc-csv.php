<?php
/**
 * CSV export using the same query conditions as the administrative table.
 */

defined( 'ABSPATH' ) || exit;

class KWC_CSV {

	private const FIELDS = array(
		'id'                   => 'ID',
		'code'                 => 'Code',
		'created_at_display'   => 'Clicked (Buenos Aires)',
		'converted_at_display' => 'Converted (Buenos Aires)',
		'expires_at_display'   => 'Expires (Buenos Aires)',
		'status'               => 'Status',
		'quality'              => 'Quality',
		'source'               => 'Button',
		'source_url'           => 'Click page',
		'gclid'                => 'GCLID',
		'gbraid'               => 'gbraid',
		'wbraid'               => 'wbraid',
		'landing_path'         => 'Landing page',
		'entry_referrer'       => 'Entry referrer',
		'device_type'          => 'Device',
		'browser'              => 'Browser',
		'os'                   => 'Operating system',
		'channel_origin'       => 'Origin',
		'ga_client_id'         => 'GA4 Client ID',
		'ga_session_id'        => 'GA4 Session ID',
		'ga4_display_status'   => 'GA4 status',
		'ga4_sent_at_display'  => 'GA4 sent (Buenos Aires)',
		'provider_message_id'  => 'Provider message ID',
	);

	private const CAMPAIGN_FIELDS = array(
		'captured_at_display', 'landing_path', 'referrer',
		'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id',
		'gclid', 'gbraid', 'wbraid',
	);

	public static function header(): array {
		$columns = array_values( self::FIELDS );
		foreach ( array( 'first', 'last' ) as $prefix ) {
			foreach ( self::CAMPAIGN_FIELDS as $field ) {
				$columns[] = $prefix . '_' . $field;
			}
		}
		return $columns;
	}

	/**
	 * Prevent spreadsheet evaluation of formulas in user-supplied values.
	 */
	private static function safe_cell( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		return preg_match( '/\A(?:[\t\r\n]|[\x00-\x20]*[=+\-@])/', $value ) ? "'" . $value : $value;
	}

	public static function row( array $lead ): array {
		$cells = array();
		foreach ( array_keys( self::FIELDS ) as $field ) {
			$cells[] = self::safe_cell( $lead[ $field ] ?? null );
		}
		foreach ( array( 'first_campaign_data', 'last_campaign_data' ) as $campaign ) {
			foreach ( self::CAMPAIGN_FIELDS as $field ) {
				$cells[] = self::safe_cell( $lead[ $campaign ][ $field ] ?? null );
			}
		}
		return $cells;
	}

	/**
	 * @param resource $output Writable stream.
	 */
	public static function stream( KWC_Report $report, $output ): void {
		fwrite( $output, "\xEF\xBB\xBF" );
		fputcsv( $output, self::header(), ',', '"', '' );
		foreach ( $report->export_rows() as $row ) {
			fputcsv( $output, self::row( $row ), ',', '"', '' );
		}
	}
}
