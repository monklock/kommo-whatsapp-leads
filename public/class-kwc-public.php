<?php
/**
 * Public WhatsApp intent handling.
 */

defined( 'ABSPATH' ) || exit;

class KWC_Public {

	private const SOURCES = array(
		'header',
		'footer',
		'product',
		'cart',
		'checkout',
		'contact',
		'mobile-menu',
		'single-product',
		'archive-product',
		'unknown',
	);

	/**
	 * Add the fixed WhatsApp redirect host to safe redirects.
	 *
	 * @param array<int, string> $hosts Allowed hosts.
	 * @return array<int, string>
	 */
	public function allow_whatsapp_host( array $hosts ): array {
		if ( ! in_array( 'wa.me', $hosts, true ) ) {
			$hosts[] = 'wa.me';
		}

		return $hosts;
	}

	/**
	 * Create an intent for the published redirect page and open WhatsApp.
	 *
	 * @return void
	 */
	public function handle_redirect(): void {
		if ( ! is_page( 'go-whatsapp' ) ) {
			return;
		}

		$page = get_queried_object();
		if ( ! $page instanceof WP_Post || 'publish' !== $page->post_status ) {
			return;
		}

		$phone = $this->get_phone_number();
		if ( null === $phone ) {
			$this->stop_request( 503, __( 'WhatsApp is temporarily unavailable.', 'kommo-whatsapp-conversions' ) );
		}

		$source = self::normalize_source( $this->get_query_value( 'from' ) );
		$token  = $this->create_intent(
			array(
				'source'        => $source,
				'source_url'    => $this->get_internal_source_path(),
				'gclid'         => $this->get_tracking_value( 'gclid' ),
				'gbraid'        => $this->get_tracking_value( 'gbraid' ),
				'wbraid'        => $this->get_tracking_value( 'wbraid' ),
				'ga_client_id'  => self::extract_ga_client_id( $this->get_cookie_value( '_ga' ) ),
				'ga_session_id' => $this->get_ga_session_id(),
			)
		);

		if ( null === $token ) {
			$this->stop_request( 500, __( 'Unable to start the WhatsApp conversation.', 'kommo-whatsapp-conversions' ) );
		}

		$url = self::build_whatsapp_url( $phone, $token );

		nocache_headers();
		wp_safe_redirect( $url, 302, 'Kommo WhatsApp Conversions' );
		exit;
	}

	/**
	 * Normalize a public source value.
	 *
	 * @param mixed $source Source input.
	 * @return string
	 */
	public static function normalize_source( $source ): string {
		if ( ! is_scalar( $source ) ) {
			return 'unknown';
		}

		$source = sanitize_key( (string) $source );

		return in_array( $source, self::SOURCES, true ) ? $source : 'unknown';
	}

	/**
	 * Generate a cryptographically secure public intent token.
	 *
	 * @return string
	 */
	public static function generate_token(): string {
		$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
		$token    = 'KWC-';
		$max      = strlen( $alphabet ) - 1;

		for ( $index = 0; $index < 8; $index++ ) {
			$token .= $alphabet[ random_int( 0, $max ) ];
		}

		return $token;
	}

	/**
	 * Build a redirect URL with a fixed HTTPS destination.
	 *
	 * @param string $phone WhatsApp phone number.
	 * @param string $token Intent token.
	 * @return string
	 */
	public static function build_whatsapp_url( string $phone, string $token ): string {
		$code    = str_starts_with( $token, 'KWC-' ) ? substr( $token, 4 ) : $token;
		$message = "Mi código de atención es {$code}\n";

		return 'https://wa.me/' . $phone . '?text=' . rawurlencode( $message );
	}

	/**
	 * Extract a GA client ID from the standard cookie format.
	 *
	 * @param string|null $value Cookie value.
	 * @return string|null
	 */
	public static function extract_ga_client_id( ?string $value ): ?string {
		if ( null === $value || strlen( $value ) > 128 ) {
			return null;
		}

		if ( preg_match( '/\AGA\d+\.\d+\.(\d+\.\d+)\z/', $value, $matches ) ) {
			return $matches[1];
		}

		return preg_match( '/\A[A-Za-z0-9._-]{1,128}\z/', $value ) ? $value : null;
	}

	/**
	 * Extract a GA session ID from a GS1 or GS2 cookie.
	 *
	 * @param string|null $value Cookie value.
	 * @return string|null
	 */
	public static function extract_ga_session_id( ?string $value ): ?string {
		if ( null === $value || strlen( $value ) > 255 ) {
			return null;
		}

		if ( preg_match( '/\AGS1\.\d+\.(\d+)/', $value, $matches ) ) {
			return $matches[1];
		}

		if ( preg_match( '/\AGS2\.\d+\.s(\d+)(?:\$|\z)/', $value, $matches ) ) {
			return $matches[1];
		}

		return null;
	}

	/**
	 * Return a configured WhatsApp phone number.
	 *
	 * @return string|null
	 */
	private function get_phone_number(): ?string {
		if ( ! defined( 'KWC_PHONE_NUMBER' ) || ! is_scalar( KWC_PHONE_NUMBER ) ) {
			return null;
		}

		$phone = preg_replace( '/\D+/', '', (string) KWC_PHONE_NUMBER );

		return is_string( $phone ) && preg_match( '/\A\d{8,15}\z/', $phone ) ? $phone : null;
	}

	/**
	 * Read a tracking ID with query parameters taking precedence over cookies.
	 *
	 * @param string $key Tracking key.
	 * @return string|null
	 */
	private function get_tracking_value( string $key ): ?string {
		$value = $this->get_query_value( $key );
		if ( null === $value ) {
			$value = $this->get_cookie_value( $key );
		}

		if ( null === $value || ! preg_match( '/\A[A-Za-z0-9._~-]{1,255}\z/', $value ) ) {
			return null;
		}

		return $value;
	}

	/**
	 * Return a same-host referer path without query parameters.
	 *
	 * @return string|null
	 */
	private function get_internal_source_path(): ?string {
		$referer = wp_get_referer();
		if ( false === $referer ) {
			return null;
		}

		$referer_host = wp_parse_url( $referer, PHP_URL_HOST );
		$home_host    = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		if ( ! is_string( $referer_host ) || ! is_string( $home_host ) || 0 !== strcasecmp( $referer_host, $home_host ) ) {
			return null;
		}

		$path = wp_parse_url( $referer, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path ) {
			return '/';
		}

		return substr( '/' . ltrim( $path, '/' ), 0, 2048 );
	}

	/**
	 * Read a GA session ID from the measurement-specific cookie.
	 *
	 * @return string|null
	 */
	private function get_ga_session_id(): ?string {
		if ( ! defined( 'KWC_GA4_MEASUREMENT_ID' ) || ! is_scalar( KWC_GA4_MEASUREMENT_ID ) ) {
			return null;
		}

		$measurement_id = strtoupper( sanitize_text_field( (string) KWC_GA4_MEASUREMENT_ID ) );
		if ( ! preg_match( '/\AG-([A-Z0-9]+)\z/', $measurement_id, $matches ) ) {
			return null;
		}

		return self::extract_ga_session_id( $this->get_cookie_value( '_ga_' . $matches[1] ) );
	}

	/**
	 * Persist an intent and return its unique token.
	 *
	 * @param array<string, string|null> $data Intent attributes.
	 * @return string|null
	 */
	private function create_intent( array $data ): ?string {
		global $wpdb;

		$table_name  = $wpdb->prefix . 'kwc_intents';
		$created_at  = gmdate( 'Y-m-d H:i:s' );
		$expires_at  = gmdate( 'Y-m-d H:i:s', time() + ( 7 * DAY_IN_SECONDS ) );
		$snapshot = KWC_Attribution::snapshot();
		$attribution = array_intersect_key( $snapshot, array_flip( KWC_Activator::available_columns() ) );
		if ( count( $attribution ) !== count( $snapshot ) ) {
			$attribution = KWC_Attribution::mark_partial( $attribution );
		}
		$technical = KWC_Attribution::mark_partial( array_intersect_key( $attribution, array_flip( array( 'device_type', 'browser', 'os', 'capture_context' ) ) ) );

		for ( $attempt = 0; $attempt < 10; $attempt++ ) {
			$token  = self::generate_token();
			$values = array(
				'token'         => $token,
				'source'        => $data['source'],
				'source_url'    => $data['source_url'],
				'gclid'         => $data['gclid'],
				'gbraid'        => $data['gbraid'],
				'wbraid'        => $data['wbraid'],
				'ga_client_id'  => $data['ga_client_id'],
				'ga_session_id' => $data['ga_session_id'],
				'status'        => 'pending',
				'created_at'    => $created_at,
				'expires_at'    => $expires_at,
				'ga4_status'    => 'pending',
			);
			$previous_suppression = $wpdb->suppress_errors();
			try {
				$record = array_merge( $values, $attribution );
				$result = $wpdb->insert( $table_name, $record, array_fill( 0, count( $record ), '%s' ) );
				if ( false === $result && $technical && $technical !== $attribution ) {
					$record = array_merge( $values, $technical );
					$result = $wpdb->insert( $table_name, $record, array_fill( 0, count( $record ), '%s' ) );
				}
				if ( false === $result && $attribution ) {
					// Extra attribution must not prevent the original intent from being registered.
					$result = $wpdb->insert( $table_name, $values, array_fill( 0, count( $values ), '%s' ) );
				}
			} finally {
				$wpdb->suppress_errors( $previous_suppression );
			}

			if ( 1 === $result ) {
				return $token;
			}
		}

		return null;
	}

	/**
	 * Read a scalar query parameter.
	 *
	 * @param string $key Query key.
	 * @return string|null
	 */
	private function get_query_value( string $key ): ?string {
		if ( ! isset( $_GET[ $key ] ) || ! is_scalar( $_GET[ $key ] ) ) {
			return null;
		}

		$value = trim( sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ) );

		return '' === $value ? null : $value;
	}

	/**
	 * Read a scalar first-party cookie.
	 *
	 * @param string $key Cookie key.
	 * @return string|null
	 */
	private function get_cookie_value( string $key ): ?string {
		if ( ! isset( $_COOKIE[ $key ] ) || ! is_scalar( $_COOKIE[ $key ] ) ) {
			return null;
		}

		$value = trim( sanitize_text_field( wp_unslash( (string) $_COOKIE[ $key ] ) ) );

		return '' === $value ? null : $value;
	}

	/**
	 * Stop a failed redirect request without exposing internal details.
	 *
	 * @param int    $status  HTTP status.
	 * @param string $message Public message.
	 * @return void
	 */
	private function stop_request( int $status, string $message ): void {
		status_header( $status );
		nocache_headers();
		wp_die( esc_html( $message ), esc_html__( 'WhatsApp unavailable', 'kommo-whatsapp-conversions' ), array( 'response' => $status ) );
		exit;
	}
}
