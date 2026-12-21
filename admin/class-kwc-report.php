<?php
/**
 * Lead report filters, queries and display data.
 */

defined( 'ABSPATH' ) || exit;

class KWC_Report {

	public const PAGE_SIZE = 50;
	private const SORT_COLUMNS = array( 'created_at', 'converted_at', 'status', 'channel_origin', 'ga4_status', 'lead_quality' );

	private bool $schema_ready;
	private string $table;
	private array $range;
	private array $filters;
	private array $statistics_errors = array();

	public function __construct( array $input ) {
		global $wpdb;

		$this->schema_ready = KWC_Activator::schema_ready();
		$this->table        = $wpdb->prefix . 'kwc_intents';
		$sort = self::read_value( $input, 'sort' );
		$direction = strtolower( self::read_value( $input, 'direction' ) );
		if ( ! in_array( $sort, self::SORT_COLUMNS, true ) ) {
			$sort = 'created_at';
			$direction = 'desc';
		}
		if ( ! in_array( $direction, array( 'asc', 'desc' ), true ) ) {
			$direction = in_array( $sort, array( 'created_at', 'converted_at' ), true ) ? 'desc' : 'asc';
		}
		$this->filters      = array(
			'date_from' => $this->read_date( $input, 'date_from' ),
			'date_to'   => $this->read_date( $input, 'date_to' ),
			'status'    => self::read_value( $input, 'status' ) === 'converted' ? 'converted' : 'all',
			'quality'   => self::read_value( $input, 'quality' ),
			'sort'      => $sort,
			'direction' => $direction,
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
	 * Sort keys match the displayed categories, including legacy rows.
	 */
	private function sort_expression(): string {
		switch ( $this->filters['sort'] ) {
			case 'converted_at':
				$empty = 'asc' === $this->filters['direction'] ? '9999-12-31 23:59:59' : '1000-01-01 00:00:00';
				return "COALESCE(converted_at, '{$empty}')";
			case 'status':
				return "CASE status WHEN 'converted' THEN 1 WHEN 'pending' THEN 2 WHEN 'expired' THEN 3 ELSE 4 END";
			case 'channel_origin':
				return "COALESCE(channel_origin, '')";
			case 'ga4_status':
				return "CASE WHEN status <> 'converted' THEN 5 WHEN ga4_status = 'sent' THEN 1 WHEN ga4_status = 'pending' THEN 2 WHEN ga4_status = 'failed' THEN 3 WHEN ga4_status = 'skipped' THEN 4 ELSE 5 END";
			case 'lead_quality':
				if ( ! $this->schema_ready ) {
					return "CASE WHEN status = 'converted' THEN 3 ELSE 4 END";
				}
				return "CASE WHEN status <> 'converted' THEN 4 WHEN lead_quality = 'qualified' THEN 1 WHEN lead_quality = 'irrelevant' THEN 2 ELSE 3 END";
			default:
				return 'created_at';
		}
	}

	private function order_clause(): string {
		$direction = strtoupper( $this->filters['direction'] );
		return " ORDER BY kwc_sort_value {$direction}, created_at DESC, id DESC";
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
		$row = $wpdb->get_row( $this->prepare( $sql, $this->range['params'] ), ARRAY_A );
		if ( is_array( $row ) && '' === $wpdb->last_error ) {
			return $this->normalize_metrics( $row );
		}

		$this->statistics_errors[] = $wpdb->last_error ?: __( 'Не удалось получить общую статистику.', 'kommo-whatsapp-conversions' );
		return $this->fallback_metrics();
	}

	/**
	 * Recover available counters independently when the combined query fails.
	 */
	private function fallback_metrics(): array {
		global $wpdb;
		$counts = array(
			'intents'        => array( 'COUNT(*)', '' ),
			'converted'      => array( 'COUNT(*)', " AND status = 'converted'" ),
			'unique_senders' => array( 'COUNT(DISTINCT sender_hash)', " AND status = 'converted'" ),
			'ga4_sent'       => array( 'COUNT(*)', " AND status = 'converted' AND ga4_status = 'sent'" ),
			'ga4_failed'     => array( 'COUNT(*)', " AND status = 'converted' AND ga4_status = 'failed'" ),
			'ga4_skipped'    => array( 'COUNT(*)', " AND status = 'converted' AND ga4_status = 'skipped'" ),
		);
		if ( $this->schema_ready ) {
			$counts['qualified']  = array( 'COUNT(*)', " AND status = 'converted' AND lead_quality = 'qualified'" );
			$counts['irrelevant'] = array( 'COUNT(*)', " AND status = 'converted' AND lead_quality = 'irrelevant'" );
		}
		$metrics = array( 'qualified' => 0, 'irrelevant' => 0 );
		foreach ( $counts as $key => list( $aggregate, $condition ) ) {
			$sql = "SELECT {$aggregate} FROM {$this->table} WHERE 1=1" . $this->range['sql'] . $condition;
			$value = $wpdb->get_var( $this->prepare( $sql, $this->range['params'] ) );
			$metrics[$key] = null !== $value ? (int) $value : null;
			if ( '' !== $wpdb->last_error ) {
				$this->statistics_errors[] = $wpdb->last_error;
			}
		}
		if ( isset( $metrics['intents'], $metrics['converted'] ) ) {
			$metrics['conversion_rate'] = $metrics['intents'] > 0 ? round( 100 * $metrics['converted'] / $metrics['intents'], 2 ) : 0.0;
		}
		if ( isset( $metrics['converted'], $metrics['qualified'], $metrics['irrelevant'] ) ) {
			$metrics['unchecked'] = $metrics['converted'] - $metrics['qualified'] - $metrics['irrelevant'];
		}
		return $metrics;
	}

	/** @return string[] SQL diagnostics for failed statistics queries. */
	public function statistics_errors(): array {
		return array_values( array_unique( $this->statistics_errors ) );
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
		if ( '' !== $wpdb->last_error ) {
			$this->statistics_errors[] = $wpdb->last_error;
			return array();
		}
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
		$sql = "SELECT *, {$this->sort_expression()} AS kwc_sort_value FROM {$this->table} WHERE 1=1" . $range['sql'] . $this->order_clause() . ' LIMIT %d OFFSET %d';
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
		$sort = $this->sort_expression();
		$comparison = 'asc' === $this->filters['direction'] ? '>' : '<';
		do {
			$sql = "SELECT *, {$sort} AS kwc_sort_value FROM {$this->table} WHERE 1=1" . $range['sql'] . ' AND id <= %d';
			$params = array_merge( $range['params'], array( $max_id ) );
			if ( null !== $cursor ) {
				$sql .= " AND (({$sort}) {$comparison} %s OR (({$sort}) = %s AND (created_at < %s OR (created_at = %s AND id < %d))))";
				$params = array_merge( $params, array( $cursor['kwc_sort_value'], $cursor['kwc_sort_value'], $cursor['created_at'], $cursor['created_at'], (int) $cursor['id'] ) );
			}
			$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql . $this->order_clause() . ' LIMIT 500', $params ), ARRAY_A );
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
		unset( $row['kwc_sort_value'] );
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
