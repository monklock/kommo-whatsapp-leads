<?php
/**
 * First and last campaign attribution and device information.
 */

defined( 'ABSPATH' ) || exit;

class KWC_Attribution {

	private const UTMS = array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id' );
	private const CLICK_IDS = array( 'gclid', 'gbraid', 'wbraid' );

	/**
	 * Capture attribution in the browser, including on cached pages.
	 *
	 * @return void
	 */
	public function enqueue_script(): void {
		$dependencies = wp_script_is( 'wp-consent-api', 'registered' ) ? array( 'wp-consent-api' ) : array();
		wp_enqueue_script( 'kwc-attribution', plugins_url( 'public/js/kwc-attribution.js', KWC_PLUGIN_FILE ), $dependencies, KWC_VERSION, true );
	}

	/**
	 * Collect validated attribution for the current intent.
	 *
	 * @return array<string, string|null>
	 */
	public static function snapshot(): array {
		$user_agent = self::read_string( $_SERVER, 'HTTP_USER_AGENT' );
		$device = self::detect_device( $user_agent );
		$context = array(
			'user_agent' => null !== $user_agent && '' !== trim( $user_agent ) ? 'present' : 'missing',
			'marketing'  => 'not_configured',
			'entry'      => 'unavailable',
			'first_campaign' => 'unavailable',
			'last_campaign'  => 'unavailable',
		);
		if ( function_exists( 'wp_has_consent' ) ) {
			$context['marketing'] = wp_has_consent( 'marketing' ) ? 'allowed' : 'denied';
		}
		if ( 'denied' === $context['marketing'] ) {
			return array_merge( $device, array( 'capture_context' => wp_json_encode( $context ) ?: null ) );
		}

		$entry = self::read_cookie( 'kwc_entry' );
		$first_cookie = self::read_cookie( 'kwc_first_campaign' );
		$last_cookie = self::read_cookie( 'kwc_last_campaign' );
		$first = self::clean_campaign( $first_cookie );
		$last  = self::clean_campaign( $last_cookie );
		$path  = self::clean_path( self::read_string( $_SERVER, 'REQUEST_URI' ) );
		$referrer = self::clean_external_referrer( self::read_string( $_SERVER, 'HTTP_REFERER' ) );

		// A marked redirect URL is itself a campaign visit. The older tracking cookie fields remain independent.
		$query = array();
		foreach ( array_merge( self::UTMS, self::CLICK_IDS ) as $key ) {
			$query[ $key ] = self::read_string( $_GET, $key );
		}
		$current = self::clean_campaign( array_merge( $query, array(
			'captured_at'  => gmdate( 'Y-m-d H:i:s' ),
			'landing_path' => $path,
			'referrer'     => $referrer,
		) ) );
		if ( $current ) {
			$first = $first ?: $last ?: $current;
			$last  = $current;
		}
		$first = $first ?: $last;

		$entry_path     = self::clean_path( $entry['landing_path'] ?? null );
		$entry_referrer = self::clean_external_referrer( $entry['referrer'] ?? null );

		if ( null === $entry_path && ( $first || $last ) ) {
			$known_entry    = $first ?: $last;
			$entry_path     = $known_entry['landing_path'] ?? null;
			$entry_referrer = $known_entry['referrer'] ?? null;
		}

		if ( null === $entry_path && null !== $referrer ) {
			$entry_path     = $path;
			$entry_referrer = $referrer;
		}
		$context['entry'] = null !== $entry_path || null !== $entry_referrer ? 'received' : ( isset( $_COOKIE['kwc_entry'] ) ? 'invalid' : 'unavailable' );
		$context['first_campaign'] = $first ? 'received' : ( isset( $_COOKIE['kwc_first_campaign'] ) ? 'invalid' : 'unavailable' );
		$context['last_campaign'] = $last ? 'received' : ( isset( $_COOKIE['kwc_last_campaign'] ) ? 'invalid' : 'unavailable' );

		return array_merge(
			array(
				'landing_path'   => $entry_path,
				'entry_referrer' => $entry_referrer,
				'first_campaign' => $first ? ( wp_json_encode( $first ) ?: null ) : null,
				'last_campaign'  => $last ? ( wp_json_encode( $last ) ?: null ) : null,
				'capture_context' => wp_json_encode( $context ) ?: null,
			),
			$device
		);
	}

	/**
	 * Record that some metadata could not be persisted without changing the technical values.
	 */
	public static function mark_partial( array $snapshot ): array {
		if ( ! empty( $snapshot['capture_context'] ) ) {
			$context = json_decode( $snapshot['capture_context'], true );
			if ( is_array( $context ) ) {
				$context['storage'] = 'partial';
				$snapshot['capture_context'] = wp_json_encode( $context ) ?: null;
			}
		}
		return $snapshot;
	}

	/**
	 * Filter input from browser cookies or a marked redirect URL.
	 *
	 * @param array $data Untrusted attribution values.
	 * @return array<string, string>
	 */
	private static function clean_campaign( array $data ): array {
		$campaign = array();
		foreach ( self::UTMS as $key ) {
			$value = $data[ $key ] ?? null;
			if ( is_string( $value ) && strlen( $value ) <= 1024 ) {
				$value = trim( sanitize_text_field( $value ) );
				if ( '' !== $value ) {
					$campaign[ $key ] = $value;
				}
			}
		}
		foreach ( self::CLICK_IDS as $key ) {
			$value = $data[ $key ] ?? null;
			if ( is_string( $value ) && preg_match( '/\A[A-Za-z0-9._~-]{1,255}\z/', $value ) ) {
				$campaign[ $key ] = $value;
			}
		}
		if ( ! $campaign ) {
			return array();
		}

		$captured_at = $data['captured_at'] ?? null;
		if ( ! is_string( $captured_at ) || ! preg_match( '/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $captured_at ) ) {
			return array();
		}

		$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $captured_at, new DateTimeZone( 'UTC' ) );
		if ( ! $date || $date->format( 'Y-m-d H:i:s' ) !== $captured_at || $date->getTimestamp() < time() - 90 * DAY_IN_SECONDS || $date->getTimestamp() > time() + 300 ) {
			return array();
		}

		$campaign['captured_at'] = $captured_at;
		$path = self::clean_path( $data['landing_path'] ?? null );
		$referrer = self::clean_external_referrer( $data['referrer'] ?? null );
		if ( null !== $path ) {
			$campaign['landing_path'] = $path;
		}
		if ( null !== $referrer ) {
			$campaign['referrer'] = $referrer;
		}
		return $campaign;
	}

	/**
	 * Decode one bounded browser cookie.
	 *
	 * @param string $name Cookie name.
	 * @return array
	 */
	private static function read_cookie( string $name ): array {
		$value = self::read_string( $_COOKIE, $name );
		if ( null === $value || strlen( $value ) > 4096 ) {
			return array();
		}
		$decoded = json_decode( $value, true, 4 );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Read a string from a WordPress request array.
	 *
	 * @param array  $values Request values.
	 * @param string $key Request key.
	 * @return string|null
	 */
	private static function read_string( array $values, string $key ): ?string {
		return isset( $values[ $key ] ) && is_string( $values[ $key ] ) ? wp_unslash( $values[ $key ] ) : null;
	}

	/**
	 * Keep only a local path without a query string or fragment.
	 *
	 * @param mixed $value Untrusted path.
	 * @return string|null
	 */
	private static function clean_path( $value ): ?string {
		if ( ! is_string( $value ) || strlen( $value ) > 4096 || ! str_starts_with( $value, '/' ) || str_starts_with( $value, '//' ) || preg_match( '/[\x00-\x1F\x7F\\\\]/', $value ) ) {
			return null;
		}
		$path = wp_parse_url( $value, PHP_URL_PATH );
		return is_string( $path ) && '' !== $path ? substr( $path, 0, 2048 ) : null;
	}

	/**
	 * Sanitize an external referrer, dropping credentials, query and fragment.
	 *
	 * @param mixed $value Untrusted URL.
	 * @return string|null
	 */
	private static function clean_external_referrer( $value ): ?string {
		if ( ! is_string( $value ) || strlen( $value ) > 4096 ) {
			return null;
		}
		$url = wp_parse_url( $value );
		if ( ! is_array( $url ) || empty( $url['host'] ) || ! in_array( strtolower( $url['scheme'] ?? '' ), array( 'http', 'https' ), true ) || isset( $url['user'] ) || isset( $url['pass'] ) ) {
			return null;
		}
		if ( 0 === strcasecmp( $url['host'], (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) ) {
			return null;
		}
		$port = isset( $url['port'] ) ? ':' . $url['port'] : '';
		$path = self::clean_path( $url['path'] ?? '/' ) ?: '/';
		return esc_url_raw( strtolower( $url['scheme'] ) . '://' . $url['host'] . $port . $path, array( 'http', 'https' ) ) ?: null;
	}

	/**
	 * Derive a device class, browser family and OS without retaining User-Agent.
	 *
	 * @param string|null $user_agent HTTP User-Agent.
	 * @return array<string, string|null>
	 */
	public static function detect_device( ?string $user_agent ): array {
		$ua = substr( $user_agent ?? '', 0, 1024 );
		$os = null;
		foreach ( array( 'iOS' => '/iPhone|iPad|iPod/i', 'Android' => '/Android/i', 'Windows' => '/Windows/i', 'Chrome OS' => '/CrOS/i', 'macOS' => '/Macintosh|Mac OS X/i', 'Linux' => '/Linux/i' ) as $name => $pattern ) {
			if ( preg_match( $pattern, $ua ) ) {
				$os = $name;
				break;
			}
		}

		$browser = null;
		foreach ( array( 'Edge' => '/Edg(?:e|A|iOS)?\//i', 'Opera' => '/OPR\/|Opera/i', 'Samsung Internet' => '/SamsungBrowser\//i', 'Firefox' => '/Firefox\/|FxiOS\//i', 'Chrome' => '/Chrome\/|CriOS\//i', 'Safari' => '/Safari\//i', 'Internet Explorer' => '/MSIE|Trident\//i' ) as $name => $pattern ) {
			if ( preg_match( $pattern, $ua ) ) {
				$browser = $name;
				break;
			}
		}

		$device = null;
		if ( preg_match( '/bot|spider|crawler/i', $ua ) ) {
			$device = 'bot';
		} elseif ( preg_match( '/iPad|Tablet/i', $ua ) || ( 'Android' === $os && false === stripos( $ua, 'mobile' ) ) ) {
			$device = 'tablet';
		} elseif ( preg_match( '/Mobile|iPhone|iPod/i', $ua ) || 'Android' === $os ) {
			$device = 'mobile';
		} elseif ( null !== $os ) {
			$device = 'desktop';
		}
		return array( 'device_type' => $device, 'browser' => $browser, 'os' => $os );
	}
}
