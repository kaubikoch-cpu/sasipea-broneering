<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

final class Security {

	/** Cloudflare'i servade aadressivahemikud: ainult neilt tulnud päringu puhul usaldame päist CF-Connecting-IP. */
	private const CLOUDFLARE = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
		'190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
		'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
	);

	/** Kas aadress kuulub vahemikku kujul "10.0.0.0/8" või "2400:cb00::/32". */
	public static function in_cidr( string $ip, string $cidr ): bool {
		[ $net, $bits ] = explode( '/', $cidr, 2 ) + array( '', '' );
		$a              = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- vigane aadress annab false.
		$b              = @inet_pton( $net ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( false === $a || false === $b || strlen( $a ) !== strlen( $b ) ) {
			return false;
		}
		$bits  = max( 0, min( strlen( $a ) * 8, (int) $bits ) );
		$bytes = intdiv( $bits, 8 );
		if ( 0 !== strncmp( $a, $b, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = 0xFF << ( 8 - $rest ) & 0xFF;
		return ( ord( $a[ $bytes ] ) & $mask ) === ( ord( $b[ $bytes ] ) & $mask );
	}

	/**
	 * Külastaja aadress. Päist CF-Connecting-IP saab igaüks ise kaasa panna, seepärast loetakse seda
	 * ainult siis, kui päring tuli päriselt Cloudflare'i servast. Puhas funktsioon (testitav).
	 */
	public static function resolve_ip( string $remote, string $cf_header ): string {
		if ( '' !== $cf_header && false !== filter_var( $cf_header, FILTER_VALIDATE_IP ) ) {
			foreach ( self::CLOUDFLARE as $range ) {
				if ( self::in_cidr( $remote, $range ) ) {
					return $cf_header;
				}
			}
		}
		return $remote;
	}

	public static function client_ip(): string {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
		$cf     = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : '';
		return self::resolve_ip( $remote, $cf );
	}

	/** IP räsi (IP-d ennast ei salvestata). */
	public static function ip_hash(): string {
		return substr( hash_hmac( 'sha256', self::client_ip(), wp_salt( 'nonce' ) ), 0, 20 );
	}

	/**
	 * Lihtne päringupiirang transientidega.
	 *
	 * @return true|\WP_Error
	 */
	public static function rate_limit( string $bucket, int $max, int $window ) {
		$key   = 'sb_rl_' . $bucket . '_' . self::ip_hash();
		$count = (int) get_transient( $key );
		if ( $count >= $max ) {
			return new \WP_Error( 'sb_rate', __( 'Liiga palju päringuid. Proovi mõne minuti pärast uuesti.', 'sasipea-broneering' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $count + 1, $window );
		return true;
	}

	/** Kas piirang on täis (ilma loendurit suurendamata). */
	public static function limited( string $bucket, int $max ): bool {
		return (int) get_transient( 'sb_rl_' . $bucket . '_' . self::ip_hash() ) >= $max;
	}

	/** Suurenda loendurit (nt ebaõnnestunud sisselogimine). */
	public static function hit( string $bucket, int $window ): void {
		$key = 'sb_rl_' . $bucket . '_' . self::ip_hash();
		set_transient( $key, (int) get_transient( $key ) + 1, $window );
	}

	/** Kas "Y-m-d" on päriselt olemasolev kuupäev (2026-02-31 ja 2026-13-01 ei ole). */
	public static function valid_date( string $d ): bool {
		return 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/** REST nonce kontroll avalikele POST päringutele. */
	public static function check_nonce( \WP_REST_Request $req ): bool {
		$nonce = $req->get_header( 'X-WP-Nonce' );
		return $nonce && wp_verify_nonce( $nonce, 'wp_rest' );
	}

	public static function clean_phone( string $p ): string {
		$p = preg_replace( '/[^\d+]/', '', $p );
		if ( $p !== '' && $p[0] !== '+' ) {
			$p = '+372' . ltrim( $p, '0' );
		}
		return $p;
	}
}
