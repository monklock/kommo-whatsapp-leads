<?php
/**
 * Kommo incoming-message webhook handling.
 */

defined( 'ABSPATH' ) || exit;

class KWC_Kommo_Webhook {

	private const REST_NAMESPACE = 'kommo-whatsapp-conversions/v1';
	private const MAX_BODY_BYTES = 262144;

	/**
	 * Register the Kommo webhook route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/webhook/(?P<secret>[^/]+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_webhook' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Validate and process one Kommo delivery.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function handle_webhook( WP_REST_Request $request ): WP_REST_Response {
		$secret = $request->get_param( 'secret' );
		if ( ! $this->is_valid_secret( is_scalar( $secret ) ? (string) $secret : '' ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 403 );
		}

		$body = $request->get_body();
		if ( strlen( $body ) > self::MAX_BODY_BYTES ) {
			return new WP_REST_Response( array( 'ok' => false ), 413 );
		}

		try {
			$body_params = $request->get_body_params();
			$payload     = self::decode_payload( $body, is_array( $body_params ) ? $body_params : array() );
			$has_add     = (
				isset( $payload['message']['add'] ) && is_array( $payload['message']['add'] )
			) || (
				isset( $payload['add'] ) && is_array( $payload['add'] )
			);
			$messages    = self::extract_messages( $payload );
			$received_at = gmdate( 'Y-m-d H:i:s' );

			update_option( 'kwc_last_webhook_received', $received_at, false );
			$this->debug_log(
				array(
					'date'          => $received_at,
					'has_add'       => $has_add,
					'message_count' => count( $messages ),
				)
			);

			foreach ( $messages as $message ) {
				if ( ! is_array( $message ) ) {
					continue;
				}

				$result = $this->process_message( $message );
				$this->debug_message_result( $message, $result );
			}
		} catch ( Throwable $exception ) {
			$this->debug_log( array( 'date' => gmdate( 'Y-m-d H:i:s' ), 'result' => 'internal_error' ) );

			return new WP_REST_Response( array( 'ok' => false ), 500 );
		}

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Decode form-urlencoded data with a JSON fallback for local verification.
	 *
	 * @param string               $body        Raw request body.
	 * @param array<string, mixed> $body_params Parsed REST body parameters.
	 * @return array<string, mixed>
	 */
	public static function decode_payload( string $body, array $body_params ): array {
		if ( $body_params ) {
			return $body_params;
		}

		$trimmed = ltrim( $body );
		if ( '' !== $trimmed && ( '{' === $trimmed[0] || '[' === $trimmed[0] ) ) {
			$decoded = json_decode( $body, true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}

		$payload = array();
		wp_parse_str( $body, $payload );

		return is_array( $payload ) ? $payload : array();
	}

	/**
	 * Extract messages from supported Kommo webhook envelopes.
	 *
	 * @param array<string, mixed> $payload Decoded webhook payload.
	 * @return array<int, mixed>
	 */
	private static function extract_messages( array $payload ): array {
		if (
			isset( $payload['message'] ) && is_array( $payload['message'] ) &&
			isset( $payload['message']['add'] ) && is_array( $payload['message']['add'] )
		) {
			return $payload['message']['add'];
		}

		return isset( $payload['add'] ) && is_array( $payload['add'] ) ? $payload['add'] : array();
	}

	/**
	 * Extract and normalize an intent token from message text.
	 *
	 * @param string $text Message text.
	 * @return string|null
	 */
	public static function extract_token( string $text ): ?string {
		if ( preg_match( '/\bKWC-[A-Z0-9]{8}\b/i', $text, $matches ) ) {
			return strtoupper( $matches[0] );
		}

		if ( preg_match( '/\bMi\s+c[oó]digo\s+de\s+atenci[oó]n\s+es\s*:?\s*([A-Z0-9]{8})\b/iu', $text, $matches ) ) {
			return 'KWC-' . strtoupper( $matches[1] );
		}

		return null;
	}

	/**
	 * Process one incoming text message.
	 *
	 * @param array<string, mixed> $message Kommo message.
	 * @return string
	 */
	private function process_message( array $message ): string {
		if (
			! isset( $message['id'] ) || ! is_string( $message['id'] ) || '' === trim( $message['id'] ) ||
			! isset( $message['contact_id'] ) || ! is_scalar( $message['contact_id'] ) || '' === trim( (string) $message['contact_id'] ) ||
			! isset( $message['text'] ) || ! is_string( $message['text'] ) ||
			! isset( $message['type'] ) || 'incoming' !== $message['type'] ||
			! isset( $message['message_type'] ) || 'text' !== $message['message_type']
		) {
			return 'ignored';
		}

		if ( isset( $message['author'] ) ) {
			if ( ! is_array( $message['author'] ) ) {
				return 'ignored';
			}

			if ( isset( $message['author']['type'] ) && 'external' !== $message['author']['type'] ) {
				return 'ignored';
			}
		}

		$origin = '';
		if ( isset( $message['origin'] ) && is_scalar( $message['origin'] ) ) {
			$origin = substr( sanitize_text_field( (string) $message['origin'] ), 0, 100 );
		}

		if ( ! $this->is_allowed_origin( $origin ) ) {
			return 'ignored';
		}

		$token = self::extract_token( $message['text'] );
		if ( null === $token ) {
			return 'ignored';
		}

		$message_id = trim( $message['id'] );
		if ( ! preg_match( '/\A[\x21-\x7E]{1,255}\z/', $message_id ) ) {
			return 'ignored';
		}

		return $this->convert_intent(
			$token,
			$message_id,
			(string) $message['contact_id'],
			$origin,
			self::resolve_conversion_time( $message['created_at'] ?? null )
		);
	}

	/**
	 * Resolve a safe UTC conversion timestamp.
	 *
	 * @param mixed $created_at Kommo Unix timestamp.
	 * @return string
	 */
	public static function resolve_conversion_time( $created_at ): string {
		$now       = time();
		$timestamp = is_scalar( $created_at ) && preg_match( '/\A\d{1,12}\z/', (string) $created_at ) ? (int) $created_at : 0;

		if ( $timestamp < ( $now - DAY_IN_SECONDS ) || $timestamp > ( $now + ( 5 * MINUTE_IN_SECONDS ) ) ) {
			$timestamp = $now;
		}

		return gmdate( 'Y-m-d H:i:s', $timestamp );
	}

	/**
	 * Atomically convert one pending, unexpired intent.
	 *
	 * @param string $token        Intent token.
	 * @param string $message_id   Kommo message ID.
	 * @param string $contact_id   Kommo contact ID.
	 * @param string $origin       Provider-specific origin.
	 * @param string $converted_at UTC conversion time.
	 * @return string
	 */
	private function convert_intent( string $token, string $message_id, string $contact_id, string $origin, string $converted_at ): string {
		global $wpdb;

		$table_name = $wpdb->prefix . 'kwc_intents';
		$intent     = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, status, expires_at FROM {$table_name} WHERE token = %s LIMIT 1",
				$token
			),
			ARRAY_A
		);

		if ( ! is_array( $intent ) ) {
			return 'ignored';
		}

		if ( 'pending' !== $intent['status'] ) {
			return 'duplicate';
		}

		$now = gmdate( 'Y-m-d H:i:s' );
		if ( $intent['expires_at'] < $now ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table_name} SET status = 'expired' WHERE id = %d AND status = 'pending' AND expires_at < %s",
					(int) $intent['id'],
					$now
				)
			);

			return 'expired';
		}

		$sender_hash = hash_hmac( 'sha256', 'kommo:' . $contact_id, wp_salt( 'auth' ) );
		$updated     = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table_name} AS target
				LEFT JOIN {$table_name} AS used ON used.provider_message_id = %s
				SET target.status = 'converted',
					target.sender_hash = %s,
					target.provider_message_id = %s,
					target.channel_origin = NULLIF(%s, ''),
					target.converted_at = %s
				WHERE target.id = %d
					AND target.token = %s
					AND target.status = 'pending'
					AND target.expires_at >= %s
					AND target.provider_message_id IS NULL
					AND used.id IS NULL",
				$message_id,
				$sender_hash,
				$message_id,
				$origin,
				$converted_at,
				(int) $intent['id'],
				$token,
				$now
			)
		);

		if ( false === $updated ) {
			throw new RuntimeException( 'Intent conversion failed.' );
		}

		if ( 1 !== $updated ) {
			return 'duplicate';
		}

		if ( '' !== $origin ) {
			update_option( 'kwc_last_accepted_origin', $origin, false );
		}

		do_action( 'kwc_intent_converted', (int) $intent['id'], $converted_at );

		return 'converted';
	}

	/**
	 * Validate the endpoint secret.
	 *
	 * @param string $provided Provided route secret.
	 * @return bool
	 */
	private function is_valid_secret( string $provided ): bool {
		if ( ! defined( 'KWC_KOMMO_WEBHOOK_SECRET' ) || ! is_scalar( KWC_KOMMO_WEBHOOK_SECRET ) ) {
			return false;
		}

		$expected = (string) KWC_KOMMO_WEBHOOK_SECRET;

		return strlen( $expected ) >= 48 && hash_equals( $expected, $provided );
	}

	/**
	 * Validate an origin against the optional allowlist.
	 *
	 * @param string $origin Webhook origin.
	 * @return bool
	 */
	private function is_allowed_origin( string $origin ): bool {
		if ( ! defined( 'KWC_ALLOWED_ORIGINS' ) || ! is_scalar( KWC_ALLOWED_ORIGINS ) || '' === trim( (string) KWC_ALLOWED_ORIGINS ) ) {
			return true;
		}

		$allowed = array_filter(
			array_map(
				static fn( string $value ): string => substr( sanitize_text_field( trim( $value ) ), 0, 100 ),
				explode( ',', (string) KWC_ALLOWED_ORIGINS )
			)
		);

		return in_array( $origin, $allowed, true );
	}

	/**
	 * Log only the explicitly safe message metadata.
	 *
	 * @param array<string, mixed> $message Message data.
	 * @param string               $result  Processing result.
	 * @return void
	 */
	private function debug_message_result( array $message, string $result ): void {
		$message_id = isset( $message['id'] ) && is_string( $message['id'] ) ? $message['id'] : '';
		$text       = isset( $message['text'] ) && is_string( $message['text'] ) ? $message['text'] : '';
		$this->debug_log(
			array(
				'date'          => gmdate( 'Y-m-d H:i:s' ),
				'type'          => isset( $message['type'] ) && is_scalar( $message['type'] ) ? sanitize_key( (string) $message['type'] ) : '',
				'message_type'  => isset( $message['message_type'] ) && is_scalar( $message['message_type'] ) ? sanitize_key( (string) $message['message_type'] ) : '',
				'origin'        => isset( $message['origin'] ) && is_scalar( $message['origin'] ) ? substr( sanitize_text_field( (string) $message['origin'] ), 0, 100 ) : '',
				'token_found'   => null !== self::extract_token( $text ),
				'result'        => $result,
				'message_hash'  => '' !== $message_id ? hash( 'sha256', $message_id ) : '',
			)
		);
	}

	/**
	 * Write a safe diagnostic record when debug mode is enabled.
	 *
	 * @param array<string, mixed> $context Safe context only.
	 * @return void
	 */
	private function debug_log( array $context ): void {
		if ( ! defined( 'KWC_DEBUG' ) || true !== KWC_DEBUG ) {
			return;
		}

		$message = wp_json_encode( $context, JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $message ) ) {
			return;
		}

		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->debug( $message, array( 'source' => 'kommo-whatsapp-leads' ) );
			return;
		}

		if ( defined( 'WP_DEBUG_LOG' ) && true === WP_DEBUG_LOG ) {
			error_log( 'Kommo WhatsApp Leads: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}
