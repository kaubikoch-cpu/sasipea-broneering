<?php
namespace SB\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * sasipea.ee kinkekaardid (kood SASI-XXXX-XXXX). Kaart kehtib Tartu Sasipea Salongis, Sasipea Akadeemias ja
 * e-poes; jääk, kehtivus ja ajalugu on AINULT sasipea.ee-s. Siin on liidese klient: kontroll, kasutamine,
 * tagastus, müük ja tühistus. Autentimine käib veebipoe ühenduse API-võtmega (Woo::call), ainult serveri poolel.
 *
 * Liides: {pood}/wp-json/wc/sasipea-kk/v1/
 *   GET  kaart/{kood}            jääk ja kehtivus
 *   POST kaart/{kood}/kasuta     {summa, viide, koht, markus}
 *   POST kaart/{kood}/tagasta    {summa, viide, koht}
 *   POST kaart                   {summa, viide, koht, saaja, kellelt, tervitus, email, markus}
 *   POST kaart/{kood}/tyhista    {viide}
 * Sama viitega korduv päring ei tee midagi topelt (vastuses korduv:true).
 */
final class GiftApi {

	public const PLACE   = 'akadeemia';
	public const TIMEOUT = 10;
	public const MIN     = 100;
	public const MAX     = 100000;
	private const BASE   = 'wc/sasipea-kk/v1/';

	/* ================= Puhas arvutus (testitav) ================= */

	/** Kas kood on sasipea.ee kaart (eesliide SASI), mitte vana kassa SK-kaart. */
	public static function is_code( string $code ): bool {
		return 0 === strpos( (string) preg_replace( '/[^A-Z0-9]/', '', strtoupper( $code ) ), 'SASI' );
	}

	/** "sasi abcd 2345" -> "SASI-ABCD-2345". Muu kujuga kood jääb suurtähtedes nii, nagu kirjutati. */
	public static function normalize( string $code ): string {
		$c = (string) preg_replace( '/[^A-Z0-9]/', '', strtoupper( $code ) );
		if ( preg_match( '/^SASI([A-Z0-9]{4})([A-Z0-9]{4})$/', $c, $m ) ) {
			return 'SASI-' . $m[1] . '-' . $m[2];
		}
		return (string) preg_replace( '/[^A-Z0-9\-]/', '', strtoupper( $code ) );
	}

	/** Liidese summa (eurod: 12.5, "12,50") sentideks. */
	public static function cents( $eur ): int {
		return (int) round( (float) str_replace( ',', '.', (string) $eur ) * 100 );
	}

	/** Sendid liidese summaks (eurod kahe komakohaga). */
	public static function euros( int $cents ): float {
		return round( $cents / 100, 2 );
	}

	/** Makse viide: sama arve esimene katse AK-12, pärast tühistust tehtud uus makse AK-12-2 jne. */
	public static function use_ref( int $payment_id, int $earlier ): string {
		return 'AK-' . $payment_id . ( $earlier > 0 ? '-' . ( $earlier + 1 ) : '' );
	}

	/** Müügi viide: arve ja müügirida (ühel arvel võib olla mitu kinkekaarti). */
	public static function sale_ref( int $payment_id, int $sale_id ): string {
		return 'AK-' . $payment_id . '-M' . $sale_id;
	}

	/**
	 * Liidese kaardi vastus ühtsele kujule (summad sentides).
	 *
	 * @return array{code:string,amount_cents:int,balance_cents:int,expires_on:string,status:string,valid:bool,message:string,recipient:string,place:string,pdf:string,sent:bool,repeat:bool}
	 */
	public static function card( array $d ): array {
		$exp = (string) ( $d['kehtib_kuni'] ?? '' );
		return array(
			'code'          => self::normalize( (string) ( $d['kood'] ?? '' ) ),
			'amount_cents'  => self::cents( $d['algne'] ?? 0 ),
			'balance_cents' => self::cents( $d['jaak'] ?? 0 ),
			'expires_on'    => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $exp ) ? $exp : '',
			'status'        => (string) ( $d['staatus'] ?? '' ),
			'valid'         => ! empty( $d['kehtiv'] ),
			'message'       => trim( strip_tags( (string) ( $d['teade'] ?? '' ) ) ),
			'recipient'     => trim( strip_tags( (string) ( $d['saaja'] ?? '' ) ) ),
			'place'         => trim( strip_tags( (string) ( $d['muugikoht'] ?? '' ) ) ),
			'pdf'           => (string) ( $d['pdf'] ?? '' ),
			'sent'          => ! empty( $d['saadetud'] ),
			'repeat'        => ! empty( $d['korduv'] ),
		);
	}

	/**
	 * HTTP vastus tulemuseks: 2xx ja kaardi andmed -> kaart; muu -> WP_Error.
	 * Vea koodid: sb_gift_down (ei vastanud või vastus arusaamatu: tulemus teadmata), sb_gift_auth (võti),
	 * sb_gift_error (liides keeldus: teade sobib kassas näitamiseks; data.status, data.balance_cents).
	 *
	 * @param array{status:int,data:mixed}|\WP_Error $res
	 * @return array|\WP_Error
	 */
	public static function result( $res ) {
		$down = __( 'Kinkekaardi kontroll ei õnnestunud, proovi uuesti.', 'sasipea-broneering' );
		if ( is_wp_error( $res ) ) {
			return 'sb_woo_off' === $res->get_error_code()
				? new \WP_Error( 'sb_gift_off', __( 'sasipea.ee kinkekaardid vajavad veebipoe ühendust. Seadista see Seadistuses (Veebipoe ladu).', 'sasipea-broneering' ), array( 'status' => 400 ) )
				: new \WP_Error( 'sb_gift_down', $down, array( 'status' => 0 ) );
		}
		$code = (int) $res['status'];
		$data = $res['data'];
		if ( 401 === $code || 403 === $code ) {
			return new \WP_Error( 'sb_gift_auth', __( 'sasipea.ee ei võtnud veebipoe API-võtit vastu. Kontrolli võtit Seadistuses (Veebipoe ladu).', 'sasipea-broneering' ), array( 'status' => $code ) );
		}
		if ( $code >= 200 && $code < 300 && is_array( $data ) ) {
			return self::card( $data );
		}
		if ( $code >= 400 && $code < 500 && is_array( $data ) && ! empty( $data['message'] ) ) {
			$extra = array( 'status' => $code );
			if ( isset( $data['data']['jaak'] ) ) {
				$extra['balance_cents'] = self::cents( $data['data']['jaak'] );
			}
			return new \WP_Error( 'sb_gift_error', trim( strip_tags( (string) $data['message'] ) ), $extra );
		}
		return new \WP_Error( 'sb_gift_down', $down, array( 'status' => $code ) );
	}

	/** Kas viga tähendab, et tulemus on teadmata (sasipea.ee ei vastanud), mitte et liides keeldus. */
	public static function unknown( \WP_Error $e ): bool {
		return in_array( $e->get_error_code(), array( 'sb_gift_down', 'sb_gift_auth', 'sb_gift_off' ), true );
	}

	/** Kas kaardiga saab maksta: tagastab vea teksti või null. */
	public static function check_use( array $card, int $amount, int $payable ): ?string {
		if ( ! $card['valid'] ) {
			return '' !== $card['message'] ? $card['message'] : sprintf( /* translators: %s: status */ __( 'Kinkekaart ei kehti (%s).', 'sasipea-broneering' ), $card['status'] );
		}
		if ( $amount > $card['balance_cents'] ) {
			/* translators: %s: amount */
			return sprintf( __( 'Kinkekaardil on jääki %s. Ülejäänud osa maksa muu makseviisiga.', 'sasipea-broneering' ), \SB\Settings::money( $card['balance_cents'] ) );
		}
		if ( $amount > $payable ) {
			return $payable > 0
				/* translators: %s: amount */
				? sprintf( __( 'Kinkekaardiga saab sellel arvel maksta kuni %s. Uut kinkekaarti kinkekaardiga osta ei saa.', 'sasipea-broneering' ), \SB\Settings::money( $payable ) )
				: __( 'Uut kinkekaarti kinkekaardiga osta ei saa.', 'sasipea-broneering' );
		}
		return null;
	}

	/** Kassas näidatav rida: "Jääk 30,00 €, kehtib kuni 05.12.2027, saaja Mari". */
	public static function summary( array $card ): string {
		$parts = array( sprintf( /* translators: %s: amount */ __( 'Jääk %s', 'sasipea-broneering' ), \SB\Settings::money( $card['balance_cents'] ) ) );
		if ( '' !== $card['expires_on'] ) {
			/* translators: %s: date */
			$parts[] = sprintf( __( 'kehtib kuni %s', 'sasipea-broneering' ), ( new \DateTimeImmutable( $card['expires_on'] ) )->format( 'd.m.Y' ) );
		}
		if ( '' !== $card['recipient'] ) {
			/* translators: %s: recipient name */
			$parts[] = sprintf( __( 'saaja %s', 'sasipea-broneering' ), $card['recipient'] );
		}
		return implode( ', ', $parts );
	}

	/* ================= Päringud ================= */

	private static function send( string $op, string $method, string $path, ?array $body = null ) {
		$out = self::result( Woo::call( $method, self::BASE . $path, $body, self::TIMEOUT ) );
		if ( is_wp_error( $out ) ) {
			// Logisse läheb ainult toiming, viide ja vastus; võtit ega päiseid ei logita.
			error_log( sprintf( '[sasipea-broneering] kinkekaart %s %s viide=%s: %s (%s, HTTP %d)', $op, $path, (string) ( $body['viide'] ?? '-' ), $out->get_error_message(), $out->get_error_code(), (int) ( $out->get_error_data()['status'] ?? 0 ) ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		}
		return $out;
	}

	private static function path( string $code, string $tail = '' ): string {
		return 'kaart/' . rawurlencode( self::normalize( $code ) ) . $tail;
	}

	/** @return array|\WP_Error */
	public static function get( string $code ) {
		return self::send( 'kontroll', 'GET', self::path( $code ) );
	}

	/** @return array|\WP_Error */
	public static function use( string $code, int $cents, string $ref, string $note = '' ) {
		return self::send( 'kasuta', 'POST', self::path( $code, '/kasuta' ), array( 'summa' => self::euros( $cents ), 'viide' => $ref, 'koht' => self::PLACE, 'markus' => $note ) );
	}

	/** @return array|\WP_Error */
	public static function refund( string $code, int $cents, string $ref ) {
		return self::send( 'tagasta', 'POST', self::path( $code, '/tagasta' ), array( 'summa' => self::euros( $cents ), 'viide' => $ref, 'koht' => self::PLACE ) );
	}

	/**
	 * @param array{recipient?:string,sender?:string,greeting?:string,email?:string,note?:string} $extra
	 * @return array|\WP_Error
	 */
	public static function sell( int $cents, string $ref, array $extra = array() ) {
		$body = array(
			'summa'    => self::euros( $cents ),
			'viide'    => $ref,
			'koht'     => self::PLACE,
			'saaja'    => (string) ( $extra['recipient'] ?? '' ),
			'kellelt'  => (string) ( $extra['sender'] ?? '' ),
			'tervitus' => (string) ( $extra['greeting'] ?? '' ),
			'markus'   => (string) ( $extra['note'] ?? '' ),
		);
		if ( ! empty( $extra['email'] ) ) {
			$body['email'] = (string) $extra['email'];
		}
		return self::send( 'müük', 'POST', 'kaart', $body );
	}

	/** @return array|\WP_Error */
	public static function cancel( string $code, string $ref ) {
		return self::send( 'tühista', 'POST', self::path( $code, '/tyhista' ), array( 'viide' => $ref ) );
	}
}
