<?php
/**
 * GA4 Measurement Protocol delivery.
 */

defined( 'ABSPATH' ) || exit;

class KWC_GA4 {

	public const ACTION_GROUP = 'kommo-whatsapp-leads';
	private const ENDPOINT    = 'https://www.google-analytics.com/mp/collect';

	/**
	 * Queue one converted intent for GA4 delivery.
	 *
	 * @param int    $intent_id   Intent ID.
	 * @param string $converted_at Conversion time.
	 * @return void
	 */
	public function schedule_event( int $intent_id, string $converted_at = '' ): void {
		$intent = $this->load_intent( $intent_id );
		if ( ! is_array( $intent ) ) {
			return;
		}

		if ( empty( $intent['ga_client_id'] ) ) {
			$this->update_status( $intent_id, 'skipped', null );
			return;
		}

		$args = array( $intent_id );
		if ( $this->action_scheduler_available() ) {
			if ( ! as_has_scheduled_action( 'kwc_send_ga4_event', $args, self::ACTION_GROUP ) ) {
				as_enqueue_async_action( 'kwc_send_ga4_event', $args, self::ACTION_GROUP, true, 10 );
			}
			return;
		}

		if ( ! wp_next_scheduled( 'kwc_send_ga4_event', $args ) ) {
			wp_schedule_single_event( time() + 1, 'kwc_send_ga4_event', $args, true );
		}
	}

	/**
	 * Send one pending conversion event.
	 *
	 * @param int $intent_id Intent ID.
	 * @return void
	 */
	public function send_event( int $intent_id ): void {
		global $wpdb;

		$lock_name = 'kwc_ga4_' . $intent_id;
		$locked    = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock_name ) );
		if ( '1' !== (string) $locked ) {
			return;
		}

		try {
			$intent = $this->load_intent( $intent_id );
			if ( ! is_array( $intent ) ) {
				return;
			}

			if ( empty( $intent['ga_client_id'] ) ) {
				$this->update_status( $intent_id, 'skipped', null );
				return;
			}

			$config = $this->get_config();
			if ( null === $config ) {
				$this->update_status( $intent_id, 'failed', null );
				return;
			}

			$params = array(
				'engagement_time_msec' => 100,
				'whatsapp_source'      => (string) $intent['source'],
				'source_path'          => ! empty( $intent['source_url'] ) ? (string) $intent['source_url'] : '/',
				'lead_type'            => 'message',
				'provider'             => 'kommo',
			);

			if ( ! empty( $intent['ga_session_id'] ) ) {
				$params['session_id'] = (string) $intent['ga_session_id'];
			}

			$payload = array(
				'client_id' => (string) $intent['ga_client_id'],
				'events'    => array(
					array(
						'name'   => 'kommo_whatsapp_lead',
						'params' => $params,
					),
				),
			);
			$url     = add_query_arg(
				array(
					'measurement_id' => $config['measurement_id'],
					'api_secret'     => $config['api_secret'],
				),
				self::ENDPOINT
			);
			$response = wp_remote_post(
				$url,
				array(
					'timeout'     => 5,
					'redirection' => 0,
					'headers'     => array( 'Content-Type' => 'application/json' ),
					'body'        => wp_json_encode( $payload ),
				)
			);

			if ( is_wp_error( $response ) ) {
				$this->update_status( $intent_id, 'failed', null );
				return;
			}

			$status = wp_remote_retrieve_response_code( $response );
			if ( $status >= 200 && $status < 300 ) {
				$this->update_status( $intent_id, 'sent', gmdate( 'Y-m-d H:i:s' ) );
				return;
			}

			$this->update_status( $intent_id, 'failed', null );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
	}

	/**
	 * Requeue converted intents whose pending job was lost.
	 *
	 * @return void
	 */
	public function schedule_pending_events(): void {
		global $wpdb;

		$table_name = $wpdb->prefix . 'kwc_intents';
		$intent_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table_name} WHERE status = %s AND ga4_status = %s ORDER BY id ASC LIMIT 100",
				'converted',
				'pending'
			)
		);

		foreach ( $intent_ids as $intent_id ) {
			$this->schedule_event( (int) $intent_id );
		}
	}

	/**
	 * Check whether Action Scheduler is initialized and usable.
	 *
	 * @return bool
	 */
	private function action_scheduler_available(): bool {
		return function_exists( 'as_enqueue_async_action' )
			&& function_exists( 'as_has_scheduled_action' )
			&& ( ! function_exists( 'did_action' ) || did_action( 'action_scheduler_init' ) > 0 );
	}

	/**
	 * Load one converted intent awaiting GA4 delivery.
	 *
	 * @param int $intent_id Intent ID.
	 * @return array<string, mixed>|null
	 */
	private function load_intent( int $intent_id ): ?array {
		global $wpdb;

		$table_name = $wpdb->prefix . 'kwc_intents';
		$row        = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, source, source_url, ga_client_id, ga_session_id
				FROM {$table_name}
				WHERE id = %d AND status = %s AND ga4_status = %s",
				$intent_id,
				'converted',
				'pending'
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Read and validate server-side GA4 configuration.
	 *
	 * @return array{measurement_id: string, api_secret: string}|null
	 */
	private function get_config(): ?array {
		if (
			! defined( 'KWC_GA4_MEASUREMENT_ID' ) || ! is_scalar( KWC_GA4_MEASUREMENT_ID ) ||
			! defined( 'KWC_GA4_API_SECRET' ) || ! is_scalar( KWC_GA4_API_SECRET )
		) {
			return null;
		}

		$measurement_id = strtoupper( trim( sanitize_text_field( (string) KWC_GA4_MEASUREMENT_ID ) ) );
		$api_secret     = trim( (string) KWC_GA4_API_SECRET );
		if ( ! preg_match( '/\AG-[A-Z0-9]+\z/', $measurement_id ) || strlen( $api_secret ) < 16 || strlen( $api_secret ) > 255 ) {
			return null;
		}

		return compact( 'measurement_id', 'api_secret' );
	}

	/**
	 * Update delivery state only while it remains pending.
	 *
	 * @param int         $intent_id Intent ID.
	 * @param string      $status    Delivery status.
	 * @param string|null $sent_at   UTC delivery time.
	 * @return void
	 */
	private function update_status( int $intent_id, string $status, ?string $sent_at ): void {
		global $wpdb;

		$table_name = $wpdb->prefix . 'kwc_intents';
		$wpdb->update(
			$table_name,
			array(
				'ga4_status'  => $status,
				'ga4_sent_at' => $sent_at,
			),
			array(
				'id'         => $intent_id,
				'ga4_status' => 'pending',
			),
			array( '%s', '%s' ),
			array( '%d', '%s' )
		);
	}
}
