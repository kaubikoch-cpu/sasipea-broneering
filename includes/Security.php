<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

final class Security {

	/** IP räsi (IP-d ennast ei salvestata). */
	public static function ip_hash(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
		return substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 20 );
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
