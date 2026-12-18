<?php
/**
 * Lead report filters, queries and display data.
 */

defined( 'ABSPATH' ) || exit;

class KWC_Report {

	public const PAGE_SIZE = 50;

	private bool $schema_ready;
	private string $table;
	private array $range;
	private array $filters;

	public function __construct( array $input ) {
		global $wpdb;

		$this->schema_ready = KWC_Activator::schema_ready();
		$this->table        = $wpdb->prefix . 'kwc_intents';
		$this->filters      = array(
			'date_from' => $this->read_date( $input, 'date_from' ),
			'date_to'   => $this->read_date( $input, 'date_to' ),
			'status'    => self::read_value( $input, 'status' ) === 'converted' ? 'converted' : 'all',
			'quality'   => self::read_value( $input, 'quality' ),
			'paged'     => max( 1, (int) self::read_value( $input, 'paged' ) ),
		);
		if ( ! $this->schema_ready || ! in_array( $this->filters['quality'], array( 'qualified', 'irrelevant', 'unchecked' ), true ) ) {
			$this->filters['quality'] = 'all';
		}

		$this->range = $this->build_date_range();
	}

	public function schema_ready(): bool {
		return $this->schema_ready;
	}

	public function filter_args(): array {
		return array( 'page' => 'kommo-whatsapp-leads' ) + $this->filters;
	}

	/**
	 * Read a scalar request parameter.
	 */
	public static function read_value( array $input, string $key ): string {
		return isset( $input[ $key ] ) && is_scalar( $input[ $key ] )
			? trim( sanitize_text_field( wp_unslash( (string) $input[ $key ] ) ) )
			: '';
	}

	private function read_date( array $input, string $key ): ?string {
		$value = self::read_value( $input, $key );
		if ( ! preg_match( '/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $matches ) ) {
			return null;
		}

		return checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] ) ? $value : null;
	}

	/**
	 * Convert a stored UTC datetime to the report timezone.
	 */
	public static function format_date( ?string $value ): string {
		if ( empty( $value ) ) {
			return '';
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		if ( false === $date || $date->format( 'Y-m-d H:i:s' ) !== $value ) {
			return '';
		}
		return $date->setTimezone( self::timezone() )->format( 'Y-m-d H:i:sP' );
	}

	private static function timezone(): DateTimeZone {
		return new DateTimeZone( 'America/Argentina/Buenos_Aires' );
	}

	private function build_date_range(): array {
		$range = array( 'sql' => '', 'params' => array() );
		$utc   = new DateTimeZone( 'UTC' );

		foreach ( array( 'date_from', 'date_to' ) as $key ) {
			$value = $this->filters[ $key ];
			if ( null === $value ) {
				continue;
			}
			$date = new DateTimeImmutable( $value . ' 00:00:00', self::timezone() );
			if ( 'date_to' === $key ) {
				$date = $date->modify( '+1 day' );
				$range['sql'] .= ' AND created_at < %s';
			} else {
				$range['sql'] .= ' AND created_at >= %s';
			}
			$range['params'][] = $date->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		}

		return $range;
	}

	/**
	 * Shared list and export conditions.
	 */
	private function list_range(): array {
		$range = $this->range;
		if ( 'converted' === $this->filters['status'] || 'all' !== $this->filters['quality'] ) {
			$range['sql'] .= " AND status = 'converted'";
		}
		if ( 'unchecked' === $this->filters['quality'] ) {
			$range['sql'] .= ' AND lead_quality IS NULL';
		} elseif ( 'all' !== $this->filters['quality'] ) {
			$range['sql']     .= ' AND lead_quality = %s';
			$range['params'][] = $this->filters['quality'];
		}
		return $range;
	}

	private function prepare( string $sql, array $params ): string {
		global $wpdb;
		return $params ? $wpdb->prepare( $sql, $params ) : $sql;
	}

	/**
	 * Aggregate the entire click cohort for the selected period.
	 */
	private function metrics_sql(): string {
		$quality = $this->schema_ready
			? ", SUM(CASE WHEN status = 'converted' AND lead_quality = 'qualified' THEN 1 ELSE 0 END) AS qualified,
				SUM(CASE WHEN status = 'converted' AND lead_quality = 'irrelevant' THEN 1 ELSE 0 END) AS irrelevant"
			: ', 0 AS qualified, 0 AS irrelevant';
		return "COUNT(*) AS intents,
			SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) AS converted,
			COUNT(DISTINCT CASE WHEN status = 'converted' THEN sender_hash END) AS unique_senders,
			SUM(CASE WHEN status = 'converted' AND ga4_status = 'sent' THEN 1 ELSE 0 END) AS ga4_sent,
			SUM(CASE WHEN status = 'converted' AND ga4_status = 'failed' THEN 1 ELSE 0 END) AS ga4_failed,
			SUM(CASE WHEN status = 'converted' AND ga4_status = 'skipped' THEN 1 ELSE 0 END) AS ga4_skipped" . $quality;
	}

	private function normalize_metrics( array $row ): array {
		$metrics = array();
		foreach ( array( 'intents', 'converted', 'unique_senders', 'ga4_sent', 'ga4_failed', 'ga4_skipped', 'qualified', 'irrelevant' ) as $key ) {
			$metrics[ $key ] = (int) ( $row[ $key ] ?? 0 );
		}
		$metrics['conversion_rate'] = $metrics['intents'] > 0 ? round( 100 * $metrics['converted'] / $metrics['intents'], 2 ) : 0.0;
		$metrics['unchecked']       = $metrics['converted'] - $metrics['qualified'] - $metrics['irrelevant'];
		return $metrics;
	}

	public function metrics(): array {
		global $wpdb;
		$sql = "SELECT {$this->metrics_sql()} FROM {$this->table} WHERE 1=1" . $this->range['sql'];
		return $this->normalize_metrics( (array) $wpdb->get_row( $this->prepare( $sql, $this->range['params'] ), ARRAY_A ) );
	}

	/**
	 * Daily series for up to the last 30 days of the selected period.
	 *
	 * Each local date uses UTC boundaries, including dates on an offset change.
	 */
	public function series(): array {
		global $wpdb;
		$end = new DateTimeImmutable( $this->filters['date_to'] ?: 'today', self::timezone() );
		$start = $end->modify( '-29 days' );
		if ( $this->filters['date_from'] ) {
			$start = max( $start, new DateTimeImmutable( $this->filters['date_from'], self::timezone() ) );
		}
		$utc = new DateTimeZone( 'UTC' );
		$boundaries = array();
		$series = array();
		for ( $day = $start; $day <= $end; $day = $day->modify( '+1 day' ) ) {
			$boundaries[] = $day->modify( '+1 day' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		}
		if ( ! $boundaries ) {
			return $series;
		}

		// Build date buckets in PHP so the database does not need timezone tables.
		$cases = array();
		foreach ( $boundaries as $index => $boundary ) {
			$cases[] = 'WHEN created_at < %s THEN ' . $index;
		}
		$params = array_merge( $boundaries, array( $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' ), end( $boundaries ) ) );
		$sql = 'SELECT CASE ' . implode( ' ', $cases ) . " END AS day_index, {$this->metrics_sql()}
			FROM {$this->table} WHERE created_at >= %s AND created_at < %s GROUP BY day_index";
		$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
		$by_day = array_column( $rows, null, 'day_index' );
		foreach ( $boundaries as $index => $boundary ) {
			$metrics = $this->normalize_metrics( $by_day[ $index ] ?? array() );
			foreach ( $metrics as $key => $value ) {
				$series[ $key ][] = $value;
			}
		}
		return $series;
	}

	/**
	 * Retrieve one stable page of the filtered collection.
	 */
	public function page(): array {
		global $wpdb;
		$range = $this->list_range();
		$total = (int) $wpdb->get_var( $this->prepare( "SELECT COUNT(*) FROM {$this->table} WHERE 1=1" . $range['sql'], $range['params'] ) );
		$total_pages = max( 1, (int) ceil( $total / self::PAGE_SIZE ) );
		$page = min( $this->filters['paged'], $total_pages );
		$sql = "SELECT * FROM {$this->table} WHERE 1=1" . $range['sql'] . ' ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d';
		$params = array_merge( $range['params'], array( self::PAGE_SIZE, ( $page - 1 ) * self::PAGE_SIZE ) );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
		return array(
			'total'       => $total,
			'total_pages' => $total_pages,
			'page_num'    => $page,
			'leads'       => array_map( array( self::class, 'decorate' ), $rows ),
		);
	}

	/**
	 * Exact lookup bypasses all list filters.
	 */
	public function search( string $query ): array {
		global $wpdb;
		if ( '' === $query ) {
			return array( 'lead' => null, 'error' => '' );
		}
		$query = strtoupper( $query );
		if ( ! preg_match( '/\A(?:KWC-)?([A-Z0-9]{8})\z/', $query, $matches ) ) {
			return array( 'lead' => null, 'error' => 'invalid' );
		}
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table} WHERE token = %s LIMIT 1", 'KWC-' . $matches[1] ), ARRAY_A );
		return is_array( $row )
			? array( 'lead' => self::decorate( $row ), 'error' => '' )
			: array( 'lead' => null, 'error' => 'missing' );
	}

	/**
	 * Export in small batches with a fixed maximum ID and cursor.
	 */
	public function export_rows(): Generator {
		global $wpdb;
		$range = $this->list_range();
		$max_id = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$this->table}" );
		$cursor = null;
		do {
			$sql = "SELECT * FROM {$this->table} WHERE 1=1" . $range['sql'] . ' AND id <= %d';
			$params = array_merge( $range['params'], array( $max_id ) );
			if ( null !== $cursor ) {
				$sql .= ' AND (created_at < %s OR (created_at = %s AND id < %d))';
				$params = array_merge( $params, array( $cursor['created_at'], $cursor['created_at'], (int) $cursor['id'] ) );
			}
			$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql . ' ORDER BY created_at DESC, id DESC LIMIT 500', $params ), ARRAY_A );
			foreach ( $rows as $row ) {
				$cursor = $row;
				yield self::decorate( $row );
			}
		} while ( count( $rows ) === 500 );
	}

	private static function decode_campaign( ?string $value ): array {
		$data = json_decode( $value ?? '', true );
		if ( ! is_array( $data ) ) {
			return array();
		}
		$data = array_filter( $data, 'is_string' );
		$data['captured_at_display'] = self::format_date( $data['captured_at'] ?? null );
		return $data;
	}

	public static function decorate( array $row ): array {
		$confirmed = 'converted' === ( $row['status'] ?? '' );
		$row['code'] = preg_replace( '/^KWC-/', '', $row['token'] );
		$row['quality'] = 'na';
		if ( $confirmed ) {
			$row['quality'] = in_array( $row['lead_quality'] ?? null, array( 'qualified', 'irrelevant' ), true ) ? $row['lead_quality'] : 'unchecked';
		}
		$row['ga4_display_status'] = $confirmed ? $row['ga4_status'] : 'na';
		foreach ( array( 'created_at', 'converted_at', 'expires_at', 'ga4_sent_at' ) as $key ) {
			$row[ $key . '_display' ] = self::format_date( $row[ $key ] ?? null );
		}
		foreach ( array( 'first_campaign', 'last_campaign' ) as $key ) {
			$row[ $key . '_data' ] = self::decode_campaign( $row[ $key ] ?? null );
		}
		return $row;
	}
}
