<?php
namespace SL;

defined( 'ABSPATH' ) || exit;

/** Google'i kalendri API teenuskontoga (service account). Võti on seadetes, mitte koodis. */
final class Google {

	public static function creds(): ?array {
		$raw = get_option( 'sl_gcal_key' );
		$c   = is_string( $raw ) ? json_decode( $raw, true ) : null;
		return ( is_array( $c ) && ! empty( $c['client_email'] ) && ! empty( $c['private_key'] ) ) ? $c : null;
	}

	public static function calendar_id(): string {
		return trim( (string) get_option( 'sl_gcal_id', '' ) );
	}

	public static function has_key(): bool {
		return null !== self::creds();
	}

	public static function configured(): bool {
		return self::has_key() && '' !== self::calendar_id();
	}

	private static function base(): string {
		return rtrim( (string) apply_filters( 'sl_gcal_base', defined( 'SL_GCAL_BASE' ) ? SL_GCAL_BASE : 'https://www.googleapis.com/calendar/v3' ), '/' );
	}

	private static function b64( string $s ): string {
		return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' );
	}

	/** @return string|\WP_Error */
	public static function token() {
		$c = self::creds();
		if ( ! $c ) {
			return new \WP_Error( 'sl_no_key', 'Teenuskonto võti on seadetes sisestamata.' );
		}
		$cache = 'sl_gtok_' . md5( $c['client_email'] . ( $c['private_key_id'] ?? '' ) );
		$tok   = get_transient( $cache );
		if ( is_string( $tok ) && '' !== $tok ) {
			return $tok;
		}
		$url   = defined( 'SL_GCAL_TOKEN_URL' ) ? SL_GCAL_TOKEN_URL : 'https://oauth2.googleapis.com/token';
		$now   = time();
		$head  = self::b64( (string) wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
		$claim = self::b64(
			(string) wp_json_encode(
				array(
					'iss'   => $c['client_email'],
					'scope' => 'https://www.googleapis.com/auth/calendar',
					'aud'   => 'https://oauth2.googleapis.com/token',
					'iat'   => $now,
					'exp'   => $now + 3600,
				)
			)
		);
		$sig   = '';
		if ( ! function_exists( 'openssl_sign' ) || ! @openssl_sign( $head . '.' . $claim, $sig, $c['private_key'], OPENSSL_ALGO_SHA256 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return new \WP_Error( 'sl_sign', 'Teenuskonto võtit ei saanud kasutada. Kontrolli, et kleepisid terve JSON-faili sisu.' );
		}
		$res = wp_remote_post(
			$url,
			array(
				'timeout' => 8,
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $head . '.' . $claim . '.' . self::b64( $sig ),
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'sl_net', 'Google\'iga ei saanud ühendust: ' . $res->get_error_message() );
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) || empty( $body['access_token'] ) ) {
			return new \WP_Error( 'sl_auth', 'Google ei andnud ligipääsu: ' . ( $body['error_description'] ?? $body['error'] ?? 'tundmatu viga' ) );
		}
		set_transient( $cache, (string) $body['access_token'], max( 60, (int) ( $body['expires_in'] ?? 3600 ) - 300 ) );
		return (string) $body['access_token'];
	}

	/**
	 * @return array|\WP_Error Vastuse keha; veal on andmetes HTTP kood ('status').
	 */
	public static function request( string $method, string $path, ?array $body = null, array $query = array() ) {
		$tok = self::token();
		if ( is_wp_error( $tok ) ) {
			return $tok;
		}
		$url  = self::base() . $path . ( $query ? '?' . http_build_query( $query ) : '' );
		$args = array(
			'method'  => $method,
			'timeout' => 8,
			'headers' => array(
				'Authorization' => 'Bearer ' . $tok,
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = (string) wp_json_encode( $body, JSON_UNESCAPED_UNICODE );
		}
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'sl_net', 'Google\'iga ei saanud ühendust: ' . $res->get_error_message(), array( 'status' => 0 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code >= 200 && $code < 300 ) {
			return is_array( $data ) ? $data : array();
		}
		$msg = is_array( $data ) ? (string) ( $data['error']['message'] ?? '' ) : '';
		if ( 404 === $code ) {
			$msg = 'Kalendrit või sündmust ei leitud. Kontrolli kalendri ID-d ja seda, et kalender on teenuskontoga jagatud.';
		} elseif ( 403 === $code ) {
			$msg = 'Teenuskontol pole õigust kalendrit muuta. Jaga kalender teenuskontoga õigusega "Sündmuste muutmine". (' . $msg . ')';
		}
		return new \WP_Error( 'sl_http', 'Google vastas veaga ' . $code . ': ' . $msg, array( 'status' => $code ) );
	}

	public static function status( \WP_Error $e ): int {
		$d = $e->get_error_data();
		return is_array( $d ) ? (int) ( $d['status'] ?? 0 ) : 0;
	}

	public static function events_path( string $calendar_id, string $event_id = '' ): string {
		return '/calendars/' . rawurlencode( $calendar_id ) . '/events' . ( '' !== $event_id ? '/' . rawurlencode( $event_id ) : '' );
	}
}
