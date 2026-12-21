<?php
/**
 * CLI regression for the additive upgrade and report against a disposable database.
 * Usage: php tests/report-integration.php 127.0.0.1:33319 kwc_test root
 */

if ( PHP_SAPI !== 'cli' || $argc !== 4 || $argv[2] !== 'kwc_test' ) {
	exit( 1 );
}

define( 'ABSPATH', dirname( __DIR__, 4 ) . '/' );
define( 'WPINC', 'wp-includes' );
define( 'WP_DEBUG', false );
define( 'WP_CONTENT_DIR', ABSPATH . 'wp-content' );
define( 'KWC_DB_VERSION', '1.1.1' );
define( 'KWC_PHONE_NUMBER', '541234567890' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'KWC_KOMMO_WEBHOOK_SECRET', str_repeat( 'test-', 12 ) );
define( 'KWC_GA4_MEASUREMENT_ID', 'G-TEST123' );
define( 'KWC_GA4_API_SECRET', 'test-api-secret-1234' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );

require ABSPATH . WPINC . '/compat.php';
require ABSPATH . WPINC . '/plugin.php';
require ABSPATH . WPINC . '/class-wpdb.php';
require ABSPATH . WPINC . '/class-wp-error.php';

$test_options = array( 'kwc_db_version' => '1.0.0' );

function get_option( $key, $default = false ) { global $test_options; return $test_options[$key] ?? $default; }
function update_option( $key, $value, $autoload = null ) { global $test_options; $test_options[$key] = $value; return true; }
function delete_option( $key ) { global $test_options; unset( $test_options[$key] ); return true; }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ); }
function wp_unslash( $value ) { return stripslashes( $value ); }
function wp_debug_backtrace_summary() { return ''; }
function is_multisite() { return false; }
function is_admin() { return true; }
function absint( $value ) { return abs( (int) $value ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function mbstring_binary_safe_encoding( $reset = false ) {}
function reset_mbstring_encoding() {}
function __( $value, $domain = '' ) { return $value; }
function wp_load_translations_early() {}
function _doing_it_wrong( $function, $message, $version ) { throw new RuntimeException( $message ); }
function wp_die( $message ) { throw new RuntimeException( $message ); }
function wp_salt( $scheme ) { return 'fixture-salt'; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function wp_next_scheduled( $hook, $args ) { return false; }
function wp_schedule_single_event( $time, $hook, $args, $wp_error ) { global $jobs; $jobs[] = $args[0]; return true; }
function wp_remote_post( $url, $args ) { global $ga_payloads; $ga_payloads[] = json_decode( $args['body'], true ); return array( 'response' => array( 'code' => 204 ) ); }
function wp_remote_retrieve_response_code( $response ) { return $response['response']['code']; }
function current_user_can( $capability ) { global $test_can_manage; return $test_can_manage; }
function check_admin_referer( $action ) { if ( 'valid-' . $action !== ( $_POST['_wpnonce'] ?? '' ) ) { throw new RuntimeException( 'Invalid nonce.' ); } }
function esc_html__( $value, $domain = '' ) { return $value; }
function admin_url( $path ) { return 'https://fixture.local/wp-admin/' . $path; }
function wp_safe_redirect( $url ) { throw new KWC_Test_Redirect( $url ); }
function wp_has_consent( $category ) { global $test_marketing_consent; return $test_marketing_consent; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function home_url( $path ) { return 'https://fixture.local' . $path; }
function esc_url_raw( $url, $protocols = array() ) { return $url; }
function wp_get_referer() { return $_SERVER['HTTP_REFERER'] ?? false; }
function is_page( $slug ) { return 'go-whatsapp' === $slug; }
function get_queried_object() { return new WP_Post(); }
function nocache_headers() {}

class WP_Post { public string $post_status = 'publish'; }

class KWC_Test_Redirect extends RuntimeException {}

/** Test stand-in for an incoming REST delivery. */
class WP_REST_Request {
	public function __construct( private array $payload ) {}
	public function get_param( $name ) { return KWC_KOMMO_WEBHOOK_SECRET; }
	public function get_body() { return json_encode( $this->payload ); }
	public function get_body_params() { return $this->payload; }
}
class WP_REST_Response {
	public function __construct( public array $data, public int $status ) {}
}

function check( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

require dirname( __DIR__ ) . '/includes/class-kwc-activator.php';
require dirname( __DIR__ ) . '/includes/class-kwc-attribution.php';
require dirname( __DIR__ ) . '/admin/class-kwc-report.php';
require dirname( __DIR__ ) . '/admin/class-kwc-csv.php';
require dirname( __DIR__ ) . '/admin/class-kwc-admin.php';
require dirname( __DIR__ ) . '/public/class-kwc-public.php';
require dirname( __DIR__ ) . '/includes/class-kwc-kommo-webhook.php';
require dirname( __DIR__ ) . '/includes/class-kwc-ga4.php';

$wpdb = new wpdb( $argv[3], getenv( 'KWC_TEST_DB_PASSWORD' ) ?: '', $argv[2], $argv[1] );
$wpdb->set_prefix( 'kwcfixture_' . bin2hex( random_bytes( 4 ) ) . '_' );
$table = $wpdb->prefix . 'kwc_intents';

try {
	// Original 1.0.0 schema and a representative range of historical rows.
	check( false !== $wpdb->query( "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		token varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
		source varchar(32) NOT NULL, source_url text NULL,
		gclid varchar(255) NULL, gbraid varchar(255) NULL, wbraid varchar(255) NULL,
		ga_client_id varchar(128) NULL, ga_session_id varchar(32) NULL,
		status varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'pending',
		sender_hash char(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
		provider_message_id varchar(255) CHARACTER SET ascii COLLATE ascii_bin NULL,
		channel_origin varchar(100) NULL, created_at datetime NOT NULL, expires_at datetime NOT NULL,
		converted_at datetime NULL, ga4_status varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'pending',
		ga4_sent_at datetime NULL, PRIMARY KEY (id), UNIQUE KEY token (token), UNIQUE KEY provider_message_id (provider_message_id),
		KEY status (status), KEY sender_hash (sender_hash), KEY created_at (created_at), KEY converted_at (converted_at), KEY ga4_status (ga4_status)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4" ), $wpdb->last_error );
	for ( $i = 0; $i < 57; $i++ ) {
		$created = match ( $i ) { 0 => '2026-09-30 02:59:59', 56 => '2026-10-01 03:00:00', default => '2026-09-30 03:00:00' };
		$confirmed = 0 === $i % 3;
		check( false !== $wpdb->insert( $table, array(
			'token' => 'KWC-' . str_pad( (string) $i, 8, '0', STR_PAD_LEFT ), 'source' => 'header', 'source_url' => '/product/test/',
			'gclid' => 'Full-GCLID-' . $i, 'gbraid' => 'GB-' . $i, 'wbraid' => 'WB-' . $i,
			'ga_client_id' => '100.200', 'ga_session_id' => '123', 'status' => $confirmed ? 'converted' : 'pending',
			'sender_hash' => $confirmed ? str_repeat( 'a', 64 ) : null, 'provider_message_id' => $confirmed ? 'message-' . $i : null,
			'created_at' => $created, 'expires_at' => '2026-10-07 03:00:00', 'converted_at' => $confirmed ? '2026-09-30 03:01:00' : null,
			'ga4_status' => $confirmed ? 'sent' : 'pending', 'ga4_sent_at' => $confirmed ? '2026-09-30 03:02:00' : null,
		) ), $wpdb->last_error );
	}
	$before = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id", ARRAY_A );
	$columns = implode( ', ', array_keys( $before[0] ) );
	$legacy = new KWC_Report( array( 'quality' => 'qualified' ) );
	check( $legacy->page()['total'] === 57 && $legacy->search( '00000000' )['lead']['gclid'] === 'Full-GCLID-0', 'Report fallback failed before schema upgrade.' );
	$legacy_sort = new KWC_Report( array( 'sort' => 'lead_quality', 'direction' => 'asc' ) );
	check( $legacy_sort->page()['leads'][0]['quality'] === 'unchecked', 'Quality sorting failed on legacy schema.' );
	$index_names = array_unique( array_column( $wpdb->get_results( "SHOW INDEX FROM {$table}", ARRAY_A ), 'Key_name' ) );
	// Simulate restoring an older table while the plugin schema option remains current.
	$test_options['kwc_db_version'] = KWC_DB_VERSION;
	$stale_schema = new KWC_Report( array() );
	check( ! $stale_schema->schema_ready() && $stale_schema->metrics()['intents'] === $stale_schema->page()['total'], 'Statistics returned zeros despite existing rows.' );
	KWC_Activator::maybe_upgrade();
	check( KWC_Activator::schema_ready(), 'Migration did not complete.' );
	check( $before === $wpdb->get_results( "SELECT {$columns} FROM {$table} ORDER BY id", ARRAY_A ), 'Historical data changed.' );
	check( ! array_diff( $index_names, array_column( $wpdb->get_results( "SHOW INDEX FROM {$table}", ARRAY_A ), 'Key_name' ) ), 'Historical indexes changed.' );
	KWC_Activator::create_table();
	check( $before === $wpdb->get_results( "SELECT {$columns} FROM {$table} ORDER BY id", ARRAY_A ), 'Repeated migration changed historical data.' );

	$filter = array( 'date_from' => '2026-09-30', 'date_to' => '2026-09-30' );
	$report = new KWC_Report( $filter );
	$page = $report->page();
	check( $page['total'] === 55 && count( $page['leads'] ) === 50 && $page['total_pages'] === 2, 'Local date boundaries or page size incorrect.' );
	$metrics = $report->metrics();
	check( $metrics['intents'] === 55 && $metrics['converted'] === 18 && $metrics['unique_senders'] === 1 && $metrics['ga4_sent'] === 18, 'Incorrect report metrics: ' . json_encode( $metrics ) . ' DB error: ' . $wpdb->last_error );
	$series = $report->series();
	check( $series['intents'] === array( 55 ) && $series['converted'] === array( 18 ), 'Incorrect daily series: ' . json_encode( $series ) . ' DB error: ' . $wpdb->last_error );
	$fail_statistics = static function ( $query ) use ( $table ) {
		return str_contains( $query, 'COUNT(*) AS intents' ) ? "SELECT nonexistent_statistics_column FROM {$table}" : $query;
	};
	add_filter( 'query', $fail_statistics );
	$previous_suppression = $wpdb->suppress_errors();
	try {
		$failed_report = new KWC_Report( $filter );
		$failed_metrics = $failed_report->metrics();
		check( $failed_metrics['intents'] === 55 && $failed_metrics['converted'] === 18 && $failed_metrics['unique_senders'] === 1 && $failed_metrics['ga4_sent'] === 18 && empty( $failed_report->series() ) && count( $failed_report->statistics_errors() ) > 0, 'Statistics recovery failed or hid the query error.' );
	} finally {
		remove_filter( 'query', $fail_statistics );
		$wpdb->suppress_errors( $previous_suppression );
	}
	$second = ( new KWC_Report( $filter + array( 'paged' => 2 ) ) )->page();
	check( count( $second['leads'] ) === 5, 'Second page incorrect.' );
	$old = $report->search( '00000000' )['lead'];
	check( $old['gclid'] === 'Full-GCLID-0' && $old['created_at_display'] === '2026-09-29 23:59:59-03:00', 'Historical code or date incorrect.' );
	check( null === $old['capture_context'], 'Historical capture context must not be invented.' );
	check( $report->search( 'KWC-00000000' )['lead']['id'] === $old['id'], 'Prefixed code lookup failed.' );
	check( $report->search( 'INVALID' )['error'] === 'invalid' && $report->search( 'ZZZZZZZZ' )['error'] === 'missing', 'Search validation failed.' );
	$export = iterator_to_array( $report->export_rows(), false );
	check( array_column( $export, 'code' ) === array_column( array_merge( $page['leads'], $second['leads'] ), 'code' ), 'Report and export differ.' );
	$wpdb->update( $table, array( 'lead_quality' => 'qualified' ), array( 'token' => 'KWC-00000003' ) );
	$quality = new KWC_Report( $filter + array( 'quality' => 'qualified' ) );
	check( $quality->page()['total'] === 1 && count( iterator_to_array( $quality->export_rows(), false ) ) === 1, 'Quality filter or CSV selection failed.' );
	check( $quality->search( '00000000' )['lead']['id'] === $old['id'], 'Search incorrectly applies other filters.' );
	$stream = fopen( 'php://temp', 'w+' );
	KWC_CSV::stream( $report, $stream );
	rewind( $stream );
	check( fread( $stream, 3 ) === "\xEF\xBB\xBF", 'CSV BOM missing.' );
	$rows = array();
	while ( ( $row = fgetcsv( $stream, 0, ',', '"', '' ) ) !== false ) { $rows[] = $row; }
	fclose( $stream );
	check( count( $rows ) === 56 && in_array( 'Full-GCLID-55', $rows[1], true ), 'CSV row count or full GCLID incorrect.' );
	check( $rows[0][0] === 'ID' && $rows[1][0] === (string) $page['leads'][0]['id'], 'CSV record ID missing.' );
	$jobs = $ga_payloads = array();
	$ga = new KWC_GA4();
	add_action( 'kwc_intent_converted', array( $ga, 'schedule_event' ), 10, 2 );
	$created = gmdate( 'Y-m-d H:i:s' );
	foreach ( array( 'NEWTEST1' => '101.202', 'NEWTEST2' => null ) as $code => $client ) {
		check( false !== $wpdb->insert( $table, array( 'token' => 'KWC-' . $code, 'source' => 'header', 'source_url' => '/test/', 'ga_client_id' => $client, 'ga_session_id' => '123', 'created_at' => $created, 'expires_at' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) ), 'Could not create webhook fixture.' );
		$url = KWC_Public::build_whatsapp_url( '541234567890', 'KWC-' . $code );
		parse_str( parse_url( $url, PHP_URL_QUERY ), $query );
		check( $query['text'] === 'Mi código de atención es ' . $code . "\n", 'WhatsApp message changed.' );
		$request = new WP_REST_Request( array( 'message' => array( 'add' => array( array( 'id' => $code, 'contact_id' => 'test-contact', 'type' => 'incoming', 'message_type' => 'text', 'text' => $query['text'], 'origin' => 'waba', 'created_at' => time() ) ) ) ) );
		$webhook = new KWC_Kommo_Webhook();
		check( $webhook->handle_webhook( $request )->status === 200 && $webhook->handle_webhook( $request )->status === 200, 'Webhook or duplicate failed.' );
		check( $report->search( $code )['lead']['status'] === 'converted', 'Webhook did not convert the new intent.' );
	}
	check( count( $jobs ) === 1 && $report->search( 'NEWTEST2' )['lead']['ga4_status'] === 'skipped', 'GA4 scheduling or missing client ID regression.' );
	$wpdb->update( $table, array( 'expires_at' => '2020-01-01 00:00:00' ), array( 'token' => 'KWC-00000001' ) );
	$expired_request = new WP_REST_Request( array( 'message' => array( 'add' => array( array( 'id' => 'expired-message', 'contact_id' => 'test-contact', 'type' => 'incoming', 'message_type' => 'text', 'text' => 'Mi código de atención es 00000001', 'created_at' => time() ) ) ) ) );
	check( $webhook->handle_webhook( $expired_request )->status === 200 && $report->search( '00000001' )['lead']['status'] === 'expired' && count( $jobs ) === 1, 'Expired intent produced a conversion.' );
	$ga->send_event( $jobs[0] );
	check( count( $ga_payloads ) === 1 && $ga_payloads[0]['events'][0]['name'] === 'kommo_whatsapp_lead' && $ga_payloads[0]['events'][0]['params']['source_path'] === '/test/', 'GA4 event changed.' );
	check( $report->search( 'NEWTEST1' )['lead']['ga4_status'] === 'sent', 'GA4 delivery state failed.' );
	// Exercise every sort across both the page size and export batch size.
	for ( $i = 0; $i < 520; $i++ ) {
		$status = array( 'converted', 'pending', 'expired' )[ $i % 3 ];
		$confirmed = 'converted' === $status;
		check( false !== $wpdb->insert( $table, array(
			'token' => 'KWC-S' . str_pad( (string) $i, 7, '0', STR_PAD_LEFT ),
			'source' => 'footer', 'status' => $status, 'created_at' => '2026-09-30 04:00:00', 'expires_at' => '2026-10-07 04:00:00',
			'converted_at' => $confirmed ? '2026-09-30 04:' . str_pad( (string) ( $i % 5 ), 2, '0', STR_PAD_LEFT ) . ':00' : null,
			'channel_origin' => array( 'waba', 'whatsapp', null )[ $i % 3 ],
			'ga4_status' => array( 'sent', 'pending', 'failed', 'skipped' )[ $i % 4 ],
			'lead_quality' => $confirmed ? array( 'qualified', 'irrelevant', null )[ intdiv( $i, 3 ) % 3 ] : null,
		) ), 'Could not create sorted export fixture.' );
	}
	$all = iterator_to_array( ( new KWC_Report( $filter ) )->export_rows(), false );
	check( count( $all ) > 500, 'Sort test requires multiple export batches.' );
	$sort_value = static function ( array $lead, string $column, string $direction ) {
		return match ( $column ) {
			'created_at' => $lead['created_at'],
			'converted_at' => $lead['converted_at'] ?? ( 'asc' === $direction ? '9999-12-31 23:59:59' : '1000-01-01 00:00:00' ),
			'status' => array( 'converted' => 1, 'pending' => 2, 'expired' => 3 )[ $lead['status'] ],
			'channel_origin' => $lead['channel_origin'] ?? '',
			'ga4_status' => array( 'sent' => 1, 'pending' => 2, 'failed' => 3, 'skipped' => 4, 'na' => 5 )[ $lead['ga4_display_status'] ],
			'lead_quality' => array( 'qualified' => 1, 'irrelevant' => 2, 'unchecked' => 3, 'na' => 4 )[ $lead['quality'] ],
		};
	};
	foreach ( array( 'created_at', 'converted_at', 'status', 'channel_origin', 'ga4_status', 'lead_quality' ) as $column ) {
		foreach ( array( 'asc', 'desc' ) as $direction ) {
			$input = $filter + array( 'sort' => $column, 'direction' => $direction );
			$sorted = new KWC_Report( $input );
			$expected = $all;
			usort( $expected, static function ( $a, $b ) use ( $sort_value, $column, $direction ) {
				$primary = $sort_value( $a, $column, $direction ) <=> $sort_value( $b, $column, $direction );
				return ( 'asc' === $direction ? $primary : -$primary ) ?: ( $b['created_at'] <=> $a['created_at'] ) ?: ( $b['id'] <=> $a['id'] );
			} );
			$pages = array();
			$total_pages = $sorted->page()['total_pages'];
			for ( $p = 1; $p <= $total_pages; $p++ ) {
				$pages = array_merge( $pages, ( new KWC_Report( $input + array( 'paged' => $p ) ) )->page()['leads'] );
			}
			check( array_column( $expected, 'id' ) === array_column( $pages, 'id' ), "Page sorting failed: {$column} {$direction}." );
			check( array_column( $expected, 'id' ) === array_column( iterator_to_array( $sorted->export_rows(), false ), 'id' ), "Export sorting failed: {$column} {$direction}." );
		}
	}
	$unsafe = new KWC_Report( $filter + array( 'sort' => 'id; DROP TABLE', 'direction' => 'invalid' ) );
	check( $unsafe->filter_args()['sort'] === 'created_at' && $unsafe->filter_args()['direction'] === 'desc', 'Invalid sort did not fall back safely.' );
	// Verify the admin deletion endpoint against disposable rows only.
	$test_can_manage = true;
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$admin = new KWC_Admin();
	$remove = static function ( array $input ) use ( $admin ): array {
		$_POST = $input;
		try {
			$admin->delete_leads();
		} catch ( KWC_Test_Redirect $redirect ) {
			parse_str( parse_url( $redirect->getMessage(), PHP_URL_QUERY ), $query );
			return $query;
		}
		throw new RuntimeException( 'Deletion did not redirect.' );
	};
	$first_id = (string) $report->search( 'NEWTEST1' )['lead']['id'];
	$second_id = (string) $report->search( 'NEWTEST2' )['lead']['id'];
	$third_id = (string) $report->search( 'S0000000' )['lead']['id'];
	$before_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	$nonce = array( '_wpnonce' => 'valid-kwc_delete_leads' );
	check( 'invalid' === $remove( $nonce + array( 'delete_id' => $first_id, 'delete_confirmed' => '0' ) )['delete_notice'], 'Unconfirmed deletion accepted.' );
	check( 'invalid' === $remove( $nonce + array( 'delete_selected' => '1', 'delete_ids' => array( $first_id, 'invalid' ), 'delete_confirmed' => '1' ) )['delete_notice'], 'Invalid selection accepted.' );
	try {
		$remove( array( 'delete_id' => $first_id, 'delete_confirmed' => '1', '_wpnonce' => 'invalid' ) );
		throw new LogicException( 'Invalid nonce accepted.' );
	} catch ( RuntimeException $error ) {
		check( $error->getMessage() === 'Invalid nonce.', 'Wrong nonce failure.' );
	}
	$test_can_manage = false;
	try {
		$remove( $nonce + array( 'delete_id' => $first_id, 'delete_confirmed' => '1' ) );
		throw new LogicException( 'Unauthorized deletion accepted.' );
	} catch ( RuntimeException $error ) {
		check( $error->getMessage() === 'You are not allowed to view this report.', 'Wrong authorization failure.' );
	}
	$test_can_manage = true;
	$_SERVER['REQUEST_METHOD'] = 'GET';
	try {
		$remove( $nonce + array( 'delete_id' => $first_id, 'delete_confirmed' => '1' ) );
		throw new LogicException( 'GET deletion accepted.' );
	} catch ( RuntimeException $error ) {
		check( $error->getMessage() === 'Invalid request.', 'Wrong method failure.' );
	}
	$_SERVER['REQUEST_METHOD'] = 'POST';
	check( $before_count === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ), 'Rejected requests removed data.' );
	$single = $remove( $nonce + array( 'delete_id' => $first_id, 'delete_ids' => array( $second_id ), 'delete_confirmed' => '1', 'sort' => 'status', 'direction' => 'asc' ) );
	check( '1' === $single['deleted_count'] && 'status' === $single['sort'] && 'missing' === $report->search( 'NEWTEST1' )['error'] && $report->search( 'NEWTEST2' )['lead'], 'Single deletion affected the wrong rows or filters.' );
	$bulk = $remove( $nonce + array( 'delete_selected' => '1', 'delete_ids' => array( $second_id, $third_id, $second_id ), 'delete_confirmed' => '1' ) );
	check( '2' === $bulk['deleted_count'] && 'missing' === $report->search( 'NEWTEST2' )['error'] && 'missing' === $report->search( 'S0000000' )['error'], 'Bulk deletion failed.' );
	check( $before_count - 3 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ), 'Deletion changed unselected records.' );

	// Exercise the real redirect entry point with and without marketing consent.
	$click = static function () use ( $report ): array {
		try {
			( new KWC_Public() )->handle_redirect();
		} catch ( KWC_Test_Redirect $redirect ) {
			parse_str( parse_url( $redirect->getMessage(), PHP_URL_QUERY ), $query );
			$token = KWC_Kommo_Webhook::extract_token( $query['text'] );
			return $report->search( $token )['lead'];
		}
		throw new RuntimeException( 'WhatsApp redirect did not occur.' );
	};
	$_GET = array( 'from' => 'footer' );
	$_COOKIE = array(
		'kwc_entry' => json_encode( array( 'landing_path' => '/landing/', 'referrer' => 'https://www.google.com/' ) ),
		'kwc_first_campaign' => json_encode( array( 'captured_at' => gmdate( 'Y-m-d H:i:s' ), 'utm_source' => 'google', 'gclid' => 'first-click' ) ),
		'kwc_last_campaign' => json_encode( array( 'captured_at' => gmdate( 'Y-m-d H:i:s' ), 'utm_source' => 'instagram', 'wbraid' => 'last-click' ) ),
	);
	$_SERVER['REQUEST_URI'] = '/go-whatsapp?from=footer';
	$_SERVER['HTTP_REFERER'] = 'https://fixture.local/product/test/';
	$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 Chrome/130.0.0.0 Mobile Safari/537.36';
	$test_marketing_consent = false;
	$denied = $click();
	$context = json_decode( $denied['capture_context'], true );
	check( $denied['device_type'] === 'mobile' && $denied['browser'] === 'Chrome' && $denied['os'] === 'Android', 'Technical device metadata was lost without marketing consent.' );
	check( 'denied' === $context['marketing'] && 'present' === $context['user_agent'] && null === $denied['first_campaign'] && null === $denied['landing_path'], 'Denied marketing consent was not recorded or campaign cookies were used.' );
	$test_marketing_consent = true;
	$allowed = $click();
	$context = json_decode( $allowed['capture_context'], true );
	check( $allowed['device_type'] === 'mobile' && $allowed['browser'] === 'Chrome' && $allowed['os'] === 'Android' && $allowed['landing_path'] === '/landing/', 'Allowed click did not store technical and entry data.' );
	check( 'allowed' === $context['marketing'] && 'received' === $context['entry'] && 'received' === $context['first_campaign'] && 'received' === $context['last_campaign'] && $allowed['first_campaign_data']['gclid'] === 'first-click' && $allowed['last_campaign_data']['wbraid'] === 'last-click', 'Campaign attribution or its reason metadata changed.' );
	$fail_attribution = static function ( $query ) use ( $table ) {
		return str_starts_with( $query, "INSERT INTO `{$table}`" ) && str_contains( $query, '`first_campaign`' ) ? "INSERT INTO {$table} (nonexistent_attribution_column) VALUES (1)" : $query;
	};
	add_filter( 'query', $fail_attribution );
	try {
		$partial = $click();
		$context = json_decode( $partial['capture_context'], true );
		check( $partial['device_type'] === 'mobile' && $partial['browser'] === 'Chrome' && $partial['os'] === 'Android' && 'partial' === $context['storage'] && null === $partial['first_campaign'], 'Fallback insert lost technical metadata or its diagnostic.' );
	} finally {
		remove_filter( 'query', $fail_attribution );
	}
	$_COOKIE = array();
	unset( $_SERVER['HTTP_USER_AGENT'] );
	$unavailable = $click();
	$context = json_decode( $unavailable['capture_context'], true );
	check( null === $unavailable['device_type'] && null === $unavailable['browser'] && null === $unavailable['os'] && 'missing' === $context['user_agent'] && 'unavailable' === $context['entry'] && 'unavailable' === $context['first_campaign'], 'Missing request facts were not recorded correctly.' );
	$_COOKIE = array( 'kwc_entry' => 'invalid-json', 'kwc_first_campaign' => 'invalid-json', 'kwc_last_campaign' => json_encode( array( 'captured_at' => '2020-01-01 00:00:00', 'gclid' => 'old-click' ) ) );
	$invalid = $click();
	$context = json_decode( $invalid['capture_context'], true );
	check( 'invalid' === $context['entry'] && 'invalid' === $context['first_campaign'] && 'invalid' === $context['last_campaign'], 'Invalid or expired cookies were not distinguished from absent cookies.' );
	$old_prefix = $wpdb->prefix;
	$wpdb->set_prefix( $old_prefix . 'fresh_' );
	$fresh_table = $wpdb->prefix . 'kwc_intents';
	try {
		delete_option( 'kwc_db_version' );
		KWC_Activator::create_table();
		check( KWC_Activator::schema_ready() && in_array( 'capture_context', $wpdb->get_col( "SHOW COLUMNS FROM {$fresh_table}" ), true ), 'Fresh installation failed.' );
		// Recreate the 1.1.0 schema in this disposable table and verify an additive upgrade.
		check( false !== $wpdb->query( "ALTER TABLE {$fresh_table} DROP COLUMN capture_context" ), 'Could not prepare 1.1.0 fixture.' );
		check( false !== $wpdb->insert( $fresh_table, array( 'token' => 'KWC-OLDAT001', 'source' => 'footer', 'device_type' => 'desktop', 'browser' => 'Firefox', 'os' => 'Windows', 'created_at' => '2026-09-30 04:00:00', 'expires_at' => '2026-10-07 04:00:00', 'first_campaign' => '{"utm_source":"google"}' ) ), 'Could not prepare existing attribution fixture.' );
		$old_attribution = $wpdb->get_row( "SELECT * FROM {$fresh_table}", ARRAY_A );
		$test_options['kwc_db_version'] = '1.1.0';
		KWC_Activator::maybe_upgrade();
		$upgraded_attribution = $wpdb->get_row( "SELECT * FROM {$fresh_table}", ARRAY_A );
		check( KWC_Activator::schema_ready() && null === $upgraded_attribution['capture_context'] && $old_attribution === array_intersect_key( $upgraded_attribution, $old_attribution ), 'Upgrade changed existing 1.1.0 attribution.' );
	} finally {
		$wpdb->query( "DROP TABLE IF EXISTS {$fresh_table}" );
		$wpdb->set_prefix( $old_prefix );
	}
	echo "Migration, historical data, exact search, local date boundaries, pagination, sorting, quality, confirmed deletion, capture context, CSV, webhook and mock GA4 passed.\n";
} finally {
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
}
