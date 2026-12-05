<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

/**
 * Kinkekaardid. Kaart müüakse kassas arve reana (müügirida kind = giftcard, vaba summa); kood tekib arve
 * kinnitamisel. Kaardiga makstakse makseviisiga "Kinkekaart": jääk väheneb, ülejäänu jääb kaardile.
 * Kinkekaardi müük on ettemaks, käive tekib siis, kui kaardiga makstakse.
 *
 * Alates 0.67.0 on kaks liiki kaarte, eristatakse koodi eesliite järgi:
 * - SASI-XXXX-XXXX: sasipea.ee kinkekaart (kehtib salongis, Akadeemias ja e-poes). Jääk, kehtivus ja ajalugu on
 *   AINULT sasipea.ee-s; kassa küsib ja muudab neid liidese kaudu (Integrations\GiftApi). Kõik uued kaardid on sellised.
 *   Tabelis giftcard_remote on ainult see, mida kassa ise tegi (müük ja kasutamine koos viitega), mitte jääk.
 * - SK-XXXX-XXXX: varem siit kassast müüdud kaardid (tabel giftcards). Kehtivad edasi, uusi ei tehta.
 */
final class Giftcards {

	public const KIND   = 'giftcard';
	public const MONTHS = 12;
	/** Koodi tähestik ilma segi minevate märkideta (0/O, 1/I/L). */
	private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

	private static function t( string $n ): string {
		return Install::table( $n );
	}

	/* ================= Puhas arvutus (testitav) ================= */

	/**
	 * Uus kood kujul SK-XXXX-XXXX.
	 *
	 * @param callable|null $rand fn(int $max): int vahemikus 0..$max (testis asendatav)
	 */
	public static function make_code( ?callable $rand = null ): string {
		$rand = $rand ?? static fn( int $max ): int => random_int( 0, $max );
		$out  = '';
		for ( $i = 0; $i < 8; $i++ ) {
			$out .= self::ALPHABET[ $rand( strlen( self::ALPHABET ) - 1 ) ];
		}
		return 'SK-' . substr( $out, 0, 4 ) . '-' . substr( $out, 4 );
	}

	/** Sisestatud kood ühtsele kujule: suurtähed, ilma tühikuteta; "skabcd2345" -> "SK-ABCD-2345". */
	public static function normalize( string $code ): string {
		$c = preg_replace( '/[^A-Z0-9]/', '', strtoupper( $code ) );
		if ( preg_match( '/^SK([A-Z0-9]{4})([A-Z0-9]{4})$/', (string) $c, $m ) ) {
			return 'SK-' . $m[1] . '-' . $m[2];
		}
		return trim( strtoupper( $code ) );
	}

	/** Kehtivuse lõpp: müügi päev + 12 kuud (kaasa arvatud). */
	public static function expires( string $day ): string {
		return ( new \DateTimeImmutable( $day ) )->modify( '+' . self::MONTHS . ' months' )->format( 'Y-m-d' );
	}

	/** Kaardi seis: active, used (jääk 0) või expired. */
	public static function state( array $card, string $today ): string {
		if ( (int) $card['balance_cents'] <= 0 ) {
			return 'used';
		}
		return (string) $card['expires_on'] < $today ? 'expired' : 'active';
	}

	/**
	 * Kas kaardiga saab selle summa maksta. Tagastab vea tekstina või null, kui kõik sobib.
	 *
	 * @param array|null $card    kaart andmebaasist (või null, kui koodi ei leitud)
	 * @param int        $amount  kinkekaardiga makstav summa sentides
	 * @param int        $payable arve osa, mida tohib kinkekaardiga maksta (arve summa ilma müüdavate kinkekaartideta)
	 */
	public static function check_use( ?array $card, int $amount, int $payable, string $today ): ?string {
		if ( ! $card ) {
			return __( 'Sellise koodiga kinkekaarti ei leitud. Kontrolli koodi.', 'sasipea-broneering' );
		}
		$state = self::state( $card, $today );
		if ( 'expired' === $state ) {
			/* translators: %s: date */
			return sprintf( __( 'Kinkekaart aegus %s.', 'sasipea-broneering' ), ( new \DateTimeImmutable( (string) $card['expires_on'] ) )->format( 'd.m.Y' ) );
		}
		if ( 'used' === $state ) {
			return __( 'Kinkekaart on juba ära kasutatud, jääk on 0 €.', 'sasipea-broneering' );
		}
		if ( $amount > (int) $card['balance_cents'] ) {
			/* translators: %s: amount */
			return sprintf( __( 'Kinkekaardil on jääki %s. Ülejäänud osa maksa muu makseviisiga.', 'sasipea-broneering' ), Settings::money( (int) $card['balance_cents'] ) );
		}
		if ( $amount > $payable ) {
			return $payable > 0
				/* translators: %s: amount */
				? sprintf( __( 'Kinkekaardiga saab sellel arvel maksta kuni %s. Uut kinkekaarti kinkekaardiga osta ei saa.', 'sasipea-broneering' ), Settings::money( $payable ) )
				: __( 'Uut kinkekaarti kinkekaardiga osta ei saa.', 'sasipea-broneering' );
		}
		return null;
	}

	/** Müügirea nimi pärast koodi tekkimist: näidatakse arvel, kviitungil ja kliendi ajaloos. */
	public static function sale_label( string $code, string $expires_on ): string {
		if ( '' === $expires_on ) {
			/* translators: %s: gift card code */
			return sprintf( __( 'Kinkekaart %s', 'sasipea-broneering' ), $code );
		}
		/* translators: 1: gift card code, 2: date */
		return sprintf( __( 'Kinkekaart %1$s (kehtib kuni %2$s)', 'sasipea-broneering' ), $code, ( new \DateTimeImmutable( $expires_on ) )->format( 'd.m.Y' ) );
	}

	/** Müügiridade hulgast kinkekaartide summa. */
	public static function sold_cents( array $sales ): int {
		$sum = 0;
		foreach ( $sales as $s ) {
			if ( self::KIND === ( $s['kind'] ?? '' ) ) {
				$sum += (int) $s['total_cents'];
			}
		}
		return $sum;
	}

	/* ================= Andmed ================= */

	private static function today(): string {
		return ( new \DateTimeImmutable( 'now', Settings::tz() ) )->format( 'Y-m-d' );
	}

	public static function find( string $code ): ?array {
		global $wpdb;
		$code = self::normalize( $code );
		if ( '' === $code ) {
			return null;
		}
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'giftcards' ) . ' WHERE code = %s', $code ), ARRAY_A );
		return $r ?: null;
	}

	/**
	 * Lisab avatud arvele kinkekaardi rea. Kood (SASI-…) tekib alles arve kinnitamisel sasipea.ee-s.
	 *
	 * @param array{recipient?:string,sender?:string,greeting?:string} $who kaardile trükitav saaja, kinkija ja tervitus
	 */
	public static function add_to_ticket( array $ticket, int $cents, array $who = array() ) {
		global $wpdb;
		if ( $cents < Integrations\GiftApi::MIN || $cents > Integrations\GiftApi::MAX ) {
			return new \WP_Error( 'sb_invalid', __( 'Kinkekaardi summa peab olema 1 kuni 1000 €.', 'sasipea-broneering' ) );
		}
		if ( ! Integrations\Woo::enabled() ) {
			return new \WP_Error( 'sb_invalid', __( 'Kinkekaarti ei saa müüa, sest veebipoe ühendus pole seadistatud. Kinkekaardid tehakse sasipea.ee-s.', 'sasipea-broneering' ) );
		}
		$wpdb->insert(
			self::t( 'sales' ),
			array(
				'staff_id'    => (int) $ticket['staff_id'],
				'kind'        => self::KIND,
				'label'       => __( 'Kinkekaart', 'sasipea-broneering' ),
				'qty'         => 1,
				'unit_cents'  => $cents,
				'total_cents' => $cents,
				'payment_id'  => (int) $ticket['id'],
				'sold_at'     => Repo::utc( time() ),
				'created_by'  => get_current_user_id() ?: null,
			)
		);
		$sale_id = (int) $wpdb->insert_id;
		if ( $sale_id ) {
			self::remote_sale_row( (int) $ticket['id'], $sale_id, $cents, $who );
		}
		return $sale_id;
	}

	/* ================= sasipea.ee kaardid (SASI-…) ================= */

	/** @return list<array<string,mixed>> */
	private static function remote_rows( string $where, array $args ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'giftcard_remote' ) . ' WHERE ' . $where . ' ORDER BY id', $args ), ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	private static function remote_set( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update( self::t( 'giftcard_remote' ), $data, array( 'id' => $id ) );
	}

	/** Müügirea juurde käiv rida (saaja, kinkija, tervitus; hiljem kood ja PDF). Tehakse, kui seda veel pole. */
	private static function remote_sale_row( int $payment_id, int $sale_id, int $cents, array $who = array() ): array {
		global $wpdb;
		$rows = self::remote_rows( "kind = 'sale' AND sale_id = %d", array( $sale_id ) );
		if ( $rows ) {
			return $rows[0];
		}
		$wpdb->insert(
			self::t( 'giftcard_remote' ),
			array(
				'kind'         => 'sale',
				'payment_id'   => $payment_id,
				'sale_id'      => $sale_id,
				'amount_cents' => $cents,
				'ref'          => Integrations\GiftApi::sale_ref( $payment_id, $sale_id ),
				'status'       => 'new',
				'recipient'    => mb_substr( trim( (string) ( $who['recipient'] ?? '' ) ), 0, 190 ),
				'sender'       => mb_substr( trim( (string) ( $who['sender'] ?? '' ) ), 0, 190 ),
				'greeting'     => mb_substr( trim( (string) ( $who['greeting'] ?? '' ) ), 0, 500 ),
				'created_at'   => Repo::utc( time() ),
				'created_by'   => get_current_user_id() ?: null,
			)
		);
		return self::remote_rows( 'id = %d', array( (int) $wpdb->insert_id ) )[0];
	}

	/** Müügipäring sasipea.ee-sse rea andmetega. Sama viitega korduv päring ei tee uut kaarti. */
	private static function remote_sell( array $row, string $email, int $payment_id ) {
		return Integrations\GiftApi::sell(
			(int) $row['amount_cents'],
			(string) $row['ref'],
			array(
				'recipient' => (string) $row['recipient'],
				'sender'    => (string) $row['sender'],
				'greeting'  => (string) $row['greeting'],
				'email'     => $email,
				/* translators: %d: invoice number */
				'note'      => sprintf( __( 'Sasipea Akadeemia kassa, arve nr %d', 'sasipea-broneering' ), $payment_id ),
			)
		);
	}

	/**
	 * Arve kinnitamisel: iga kinkekaardi rida, millel veel koodi pole, müüakse sasipea.ee-s (kood SASI-…, kehtivus, PDF).
	 * Kui mõni müük ei õnnestu, arvet ei kinnitata; juba tehtud kaardid jäävad rea külge ja uuel katsel neid ei korrata.
	 *
	 * @param string $email kliendi e-post: kui on, saadab sasipea.ee kaardi PDF-i kohe sinna
	 * @return true|\WP_Error
	 */
	public static function issue_for_payment( int $payment_id, string $email = '' ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT s.id, s.total_cents FROM ' . self::t( 'sales' ) . ' s LEFT JOIN ' . self::t( 'giftcards' ) . ' g ON g.sale_id = s.id WHERE s.payment_id = %d AND s.kind = %s AND g.id IS NULL ORDER BY s.id', $payment_id, self::KIND ), ARRAY_A );
		foreach ( $rows ?: array() as $r ) {
			$row = self::remote_sale_row( $payment_id, (int) $r['id'], (int) $r['total_cents'] );
			if ( 'done' === $row['status'] ) {
				continue;
			}
			self::remote_set( (int) $row['id'], array( 'status' => 'pending', 'amount_cents' => (int) $r['total_cents'] ) );
			$row['amount_cents'] = (int) $r['total_cents'];
			$card                = self::remote_sell( $row, $email, $payment_id );
			if ( ! is_wp_error( $card ) && '' === $card['code'] ) {
				$card = new \WP_Error( 'sb_gift_down', __( 'Kinkekaardi kontroll ei õnnestunud, proovi uuesti.', 'sasipea-broneering' ) );
			}
			if ( is_wp_error( $card ) ) {
				if ( ! Integrations\GiftApi::unknown( $card ) ) {
					self::remote_set( (int) $row['id'], array( 'status' => 'new' ) ); // liides keeldus: kaarti ei tehtud
				}
				return $card;
			}
			self::remote_done_sale( $row, $card );
		}
		return true;
	}

	private static function remote_done_sale( array $row, array $card ): void {
		global $wpdb;
		self::remote_set(
			(int) $row['id'],
			array(
				'status'     => 'done',
				'code'       => $card['code'],
				'expires_on' => $card['expires_on'] ?: null,
				'pdf_url'    => $card['pdf'] ?: null,
				'pdf_at'     => $card['pdf'] ? Repo::utc( time() ) : null,
				'emailed'    => $card['sent'] ? 1 : 0,
			)
		);
		$wpdb->update( self::t( 'sales' ), array( 'label' => self::sale_label( $card['code'], $card['expires_on'] ) ), array( 'id' => (int) $row['sale_id'] ) );
	}

	/**
	 * Kontroll enne arve kinnitamist: kas SASI-kaart kehtib ja jääki jätkub. Tagastab vea teksti või null.
	 */
	public static function remote_check( string $code, int $amount, int $payable ): ?string {
		$card = Integrations\GiftApi::get( $code );
		if ( is_wp_error( $card ) ) {
			return $card->get_error_message();
		}
		return Integrations\GiftApi::check_use( $card, $amount, $payable );
	}

	/**
	 * Tagastab kaardile ühe kasutuse (sama viide ja summa). true = korras (või polnud midagi tagastada).
	 * WP_Error = tagastus ei ole kinnitatud; rida jääb ootele ja on näha lehel Kinkekaardid.
	 *
	 * @return true|\WP_Error
	 */
	private static function remote_refund_row( array $row ) {
		$was = (string) $row['status'];
		$res = Integrations\GiftApi::refund( (string) $row['code'], (int) $row['amount_cents'], (string) $row['ref'] );
		if ( ! is_wp_error( $res ) ) {
			self::remote_set( (int) $row['id'], array( 'status' => 'refunded', 'left_cents' => null ) );
			return true;
		}
		if ( Integrations\GiftApi::unknown( $res ) ) {
			if ( 'done' === $was ) {
				self::remote_set( (int) $row['id'], array( 'status' => 'refund' ) );
			}
			return $res;
		}
		if ( 'pending' === $was ) {
			// Kasutamise päringu vastus jäi tulemata ja liides ütleb, et tagastada pole midagi: raha kaardilt ei võetud.
			self::remote_set( (int) $row['id'], array( 'status' => 'failed' ) );
			return true;
		}
		self::remote_set( (int) $row['id'], array( 'status' => 'refund' ) );
		return $res;
	}

	/**
	 * Arve varasemad SASI-kaardi kasutused, mis praeguse maksega ei klapi (teine kood või summa või kinkekaarti enam
	 * ei kasutata), tagastatakse kaardile. $keep = sama koodi ja summaga pooleli katse, mida saab sama viitega korrata.
	 *
	 * @return true|\WP_Error esimene tagastus, mis ei õnnestunud
	 */
	public static function settle_stale( int $payment_id, string $code = '', int $cents = 0, ?array &$keep = null ) {
		$keep = null;
		$fail = true;
		$code = '' !== $code ? Integrations\GiftApi::normalize( $code ) : '';
		foreach ( self::remote_rows( "kind = 'use' AND payment_id = %d AND status IN ('pending','done','refund')", array( $payment_id ) ) as $row ) {
			if ( ! $keep && '' !== $code && $row['code'] === $code && (int) $row['amount_cents'] === $cents && 'refund' !== $row['status'] ) {
				$keep = $row;
				continue;
			}
			$res = self::remote_refund_row( $row );
			if ( is_wp_error( $res ) && true === $fail ) {
				$fail = $res;
			}
		}
		return $fail;
	}

	/**
	 * Võtab SASI-kaardilt summa maha (POST …/kasuta). Viide on arve kohta kindel, nii et võrgukatkestuse järel uuesti
	 * saatmine raha kaks korda ei võta. Õnnestumisel jääb arve juurde kood, summa ja jääk pärast makset (kviitungile).
	 *
	 * @return true|\WP_Error
	 */
	public static function remote_use( int $payment_id, string $code, int $cents ) {
		global $wpdb;
		$code  = Integrations\GiftApi::normalize( $code );
		$keep  = null;
		$stale = self::settle_stale( $payment_id, $code, $cents, $keep );
		if ( is_wp_error( $stale ) ) {
			return $stale;
		}
		if ( $keep && 'done' === $keep['status'] ) {
			return true;
		}
		if ( ! $keep ) {
			$earlier = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'giftcard_remote' ) . " WHERE kind = 'use' AND payment_id = %d", $payment_id ) );
			$wpdb->insert(
				self::t( 'giftcard_remote' ),
				array(
					'kind'         => 'use',
					'payment_id'   => $payment_id,
					'code'         => $code,
					'amount_cents' => $cents,
					'ref'          => Integrations\GiftApi::use_ref( $payment_id, $earlier ),
					'status'       => 'pending',
					'created_at'   => Repo::utc( time() ),
					'created_by'   => get_current_user_id() ?: null,
				)
			);
			$keep = self::remote_rows( 'id = %d', array( (int) $wpdb->insert_id ) )[0];
		}
		/* translators: %d: invoice number */
		$card = Integrations\GiftApi::use( $code, $cents, (string) $keep['ref'], sprintf( __( 'Sasipea Akadeemia kassa, arve nr %d', 'sasipea-broneering' ), $payment_id ) );
		if ( is_wp_error( $card ) ) {
			if ( ! Integrations\GiftApi::unknown( $card ) ) {
				self::remote_set( (int) $keep['id'], array( 'status' => 'failed' ) ); // liides keeldus: raha ei võetud
			}
			return $card;
		}
		self::remote_set( (int) $keep['id'], array( 'status' => 'done', 'left_cents' => $card['balance_cents'], 'expires_on' => $card['expires_on'] ?: null ) );
		return true;
	}

	/**
	 * Enne makstud arve tühistamist: sellel arvel müüdud SASI-kaarte ei tohi olla kasutatud.
	 *
	 * @return true|\WP_Error
	 */
	public static function can_cancel_sold( int $payment_id ) {
		foreach ( self::remote_rows( "kind = 'sale' AND payment_id = %d AND status = 'done'", array( $payment_id ) ) as $row ) {
			$card = Integrations\GiftApi::get( (string) $row['code'] );
			if ( is_wp_error( $card ) ) {
				return 404 === (int) ( $card->get_error_data()['status'] ?? 0 ) ? true : $card;
			}
			if ( $card['balance_cents'] < $card['amount_cents'] && 'Tühistatud' !== $card['status'] ) {
				/* translators: 1: gift card code, 2: balance */
				return new \WP_Error( 'sb_invalid', sprintf( __( 'Kinkekaarti %1$s on juba kasutatud (jääk %2$s). Seda müüki ei saa tühistada.', 'sasipea-broneering' ), $row['code'], Settings::money( $card['balance_cents'] ) ) );
			}
		}
		return true;
	}

	/** Arvel müüdud SASI-kaardid (kviitungi nupp "Prindi kinkekaart"). */
	public static function sold_remote( int $payment_id ): array {
		return self::remote_rows( "kind = 'sale' AND payment_id = %d AND status = 'done'", array( $payment_id ) );
	}

	/**
	 * Kaardi PDF-i link. sasipea.ee link kehtib 30 päeva; vanema lingi asemele küsitakse uus sama müügiviitega
	 * (korduv päring uut kaarti ei tee).
	 */
	public static function pdf_link( int $row_id ): string {
		$row = self::remote_rows( "id = %d AND kind = 'sale' AND status = 'done'", array( $row_id ) )[0] ?? null;
		if ( ! $row ) {
			return '';
		}
		$url = (string) $row['pdf_url'];
		if ( '' === $url || ! $row['pdf_at'] || Repo::ts( $row['pdf_at'] ) < time() - 28 * DAY_IN_SECONDS ) {
			$card = self::remote_sell( $row, '', (int) $row['payment_id'] );
			if ( ! is_wp_error( $card ) && $card['code'] === $row['code'] && '' !== $card['pdf'] ) {
				$url = $card['pdf'];
				self::remote_set( (int) $row['id'], array( 'pdf_url' => $url, 'pdf_at' => Repo::utc( time() ) ) );
			}
		}
		// Link peab viima samasse poodi, kuhu ühendus on seadistatud.
		$shop = wp_parse_url( (string) Settings::get()['woo_url'], PHP_URL_HOST );
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return $shop && $host && strtolower( (string) $shop ) === strtolower( (string) $host ) && Integrations\Woo::valid_url( $url ) ? $url : '';
	}

	/** Kinnitamata toimingud (vastus jäi tulemata või tagastus ootel): näidatakse lehel Kinkekaardid. */
	public static function unsettled(): array {
		return self::remote_rows( "kind = 'use' AND status IN ('pending','refund') AND 1 = %d", array( 1 ) );
	}

	/** Lehe Kinkekaardid nupp "Proovi uuesti": tagastab kinnitamata kasutuse kaardile, kui arve pole sellega makstud. */
	public static function retry_unsettled( int $row_id ) {
		global $wpdb;
		$row = self::remote_rows( "id = %d AND kind = 'use' AND status IN ('pending','refund')", array( $row_id ) )[0] ?? null;
		if ( ! $row ) {
			return true;
		}
		return self::remote_refund_row( $row );
	}

	/** Võtab kaardilt summa maha (ainult siis, kui jääki on piisavalt) ja jätab kasutuse meelde. */
	public static function redeem( int $card_id, int $payment_id, int $cents ): bool {
		global $wpdb;
		if ( $cents <= 0 ) {
			return true;
		}
		$n = $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'giftcards' ) . ' SET balance_cents = balance_cents - %d WHERE id = %d AND balance_cents >= %d', $cents, $card_id, $cents ) );
		if ( ! $n ) {
			return false;
		}
		$wpdb->insert(
			self::t( 'giftcard_uses' ),
			array(
				'card_id'      => $card_id,
				'payment_id'   => $payment_id,
				'amount_cents' => $cents,
				'created_at'   => Repo::utc( time() ),
				'created_by'   => get_current_user_id() ?: null,
			)
		);
		return true;
	}

	/**
	 * Makse tühistamisel või arve kustutamisel: selle arvega kasutatud summad lähevad kaartidele tagasi.
	 * SASI-kaardi tagastus tehakse enne (POST …/tagasta sama viite ja summaga); kui see ei õnnestu, ei muudeta midagi.
	 *
	 * @return true|\WP_Error
	 */
	public static function refund_payment( int $payment_id ) {
		global $wpdb;
		foreach ( self::remote_rows( "kind = 'use' AND payment_id = %d AND status IN ('pending','done','refund')", array( $payment_id ) ) as $row ) {
			$res = self::remote_refund_row( $row );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, card_id, amount_cents FROM ' . self::t( 'giftcard_uses' ) . ' WHERE payment_id = %d', $payment_id ), ARRAY_A ) as $u ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'giftcards' ) . ' SET balance_cents = balance_cents + %d WHERE id = %d', (int) $u['amount_cents'], (int) $u['card_id'] ) );
			$wpdb->delete( self::t( 'giftcard_uses' ), array( 'id' => (int) $u['id'] ) );
		}
		return true;
	}

	/**
	 * Kinkekaardi müügirea eemaldamine: kaart kustutatakse, kui sellega pole veel makstud.
	 *
	 * @return true|\WP_Error
	 */
	public static function drop_for_sale( int $sale_id ) {
		global $wpdb;
		$card = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'giftcards' ) . ' WHERE sale_id = %d', $sale_id ), ARRAY_A );
		if ( ! $card ) {
			return self::drop_remote_sale( $sale_id );
		}
		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'giftcard_uses' ) . ' WHERE card_id = %d', (int) $card['id'] ) ) ) {
			/* translators: %s: gift card code */
			return new \WP_Error( 'sb_invalid', sprintf( __( 'Kinkekaardiga %s on juba makstud, seda rida ei saa eemaldada.', 'sasipea-broneering' ), $card['code'] ) );
		}
		$wpdb->delete( self::t( 'giftcards' ), array( 'id' => (int) $card['id'] ) );
		return true;
	}

	/**
	 * SASI-kaardi müügirea eemaldamine: müük tühistatakse sasipea.ee-s (POST …/tyhista). Kui kaarti on juba kasutatud
	 * või sasipea.ee ei vasta, rida ei eemaldata ja näidatakse põhjust.
	 *
	 * @return true|\WP_Error
	 */
	private static function drop_remote_sale( int $sale_id ) {
		global $wpdb;
		$row = self::remote_rows( "kind = 'sale' AND sale_id = %d", array( $sale_id ) )[0] ?? null;
		if ( ! $row ) {
			return true;
		}
		if ( 'pending' === $row['status'] ) {
			// Müügipäringu vastus jäi tulemata: sama viitega korduv päring ütleb, mis koodiga kaart tehti.
			$card = self::remote_sell( $row, '', (int) $row['payment_id'] );
			if ( is_wp_error( $card ) && Integrations\GiftApi::unknown( $card ) ) {
				return $card;
			}
			if ( ! is_wp_error( $card ) && '' !== $card['code'] ) {
				self::remote_done_sale( $row, $card );
				$row = array( 'status' => 'done', 'code' => $card['code'] ) + $row;
			}
		}
		if ( 'done' === $row['status'] ) {
			$res = Integrations\GiftApi::cancel( (string) $row['code'], (string) $row['ref'] );
			if ( is_wp_error( $res ) ) {
				/* translators: 1: gift card code, 2: reason */
				return new \WP_Error( 'sb_invalid', sprintf( __( 'Kinkekaardi %1$s müüki ei tühistatud: %2$s', 'sasipea-broneering' ), $row['code'], $res->get_error_message() ) );
			}
		}
		$wpdb->delete( self::t( 'giftcard_remote' ), array( 'id' => (int) $row['id'] ) );
		return true;
	}

	/**
	 * Arvega kasutatud kinkekaardid (kviitungile). SK-kaardil on jääk praegune, SASI-kaardil jääk pärast seda makset.
	 *
	 * @return list<array{code:string,amount_cents:int,balance_cents:int,expires_on:string}>
	 */
	public static function uses_for_payment( int $payment_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT g.code, u.amount_cents, g.balance_cents, g.expires_on FROM ' . self::t( 'giftcard_uses' ) . ' u JOIN ' . self::t( 'giftcards' ) . ' g ON g.id = u.card_id WHERE u.payment_id = %d ORDER BY u.id', $payment_id ), ARRAY_A );
		$out  = array_map(
			static fn( $r ) => array( 'code' => (string) $r['code'], 'amount_cents' => (int) $r['amount_cents'], 'balance_cents' => (int) $r['balance_cents'], 'expires_on' => (string) $r['expires_on'] ),
			$rows ?: array()
		);
		foreach ( self::remote_rows( "kind = 'use' AND payment_id = %d AND status = 'done'", array( $payment_id ) ) as $r ) {
			$out[] = array( 'code' => (string) $r['code'], 'amount_cents' => (int) $r['amount_cents'], 'balance_cents' => (int) $r['left_cents'], 'expires_on' => (string) $r['expires_on'], 'remote' => true );
		}
		return $out;
	}

	/** Kviitungi rida kasutatud kaardi kohta: "Kinkekaart SK-…: kasutatud 20 €, jääk 30 € (kehtib kuni …)". */
	public static function use_line( array $u ): string {
		$exp = '' !== (string) $u['expires_on'] ? ( new \DateTimeImmutable( $u['expires_on'] ) )->format( 'd.m.Y' ) : '';
		if ( ! empty( $u['remote'] ) ) {
			/* translators: 1: code, 2: used amount, 3: balance */
			$line = sprintf( __( 'Kinkekaart %1$s: kasutatud %2$s, jääk pärast makset %3$s', 'sasipea-broneering' ), $u['code'], Settings::money( (int) $u['amount_cents'] ), Settings::money( (int) $u['balance_cents'] ) );
			/* translators: %s: date */
			return $line . ( $exp ? ' ' . sprintf( __( '(kehtib kuni %s)', 'sasipea-broneering' ), $exp ) : '' );
		}
		/* translators: 1: code, 2: used amount, 3: balance, 4: date */
		return sprintf( __( 'Kinkekaart %1$s: kasutatud %2$s, jääk %3$s (kehtib kuni %4$s)', 'sasipea-broneering' ), $u['code'], Settings::money( (int) $u['amount_cents'] ), Settings::money( (int) $u['balance_cents'] ), $exp );
	}

	/** Koodi kontroll kassas (REST): jääk ja kehtivus. */
	public static function lookup( string $code ): array {
		if ( Integrations\GiftApi::is_code( $code ) ) {
			$card = Integrations\GiftApi::get( $code );
			if ( is_wp_error( $card ) ) {
				return array( 'ok' => false, 'message' => $card->get_error_message() );
			}
			$err = Integrations\GiftApi::check_use( $card, 0, 0 );
			return array(
				'ok'            => null === $err,
				'code'          => $card['code'],
				'balance_cents' => null === $err ? $card['balance_cents'] : 0,
				'message'       => $err ?? Integrations\GiftApi::summary( $card ),
			);
		}
		$card = self::find( $code );
		if ( ! $card ) {
			return array( 'ok' => false, 'message' => __( 'Sellise koodiga kinkekaarti ei leitud.', 'sasipea-broneering' ) );
		}
		$err = self::check_use( $card, 0, 0, self::today() );
		$exp = ( new \DateTimeImmutable( (string) $card['expires_on'] ) )->format( 'd.m.Y' );
		return array(
			'ok'            => null === $err,
			'code'          => (string) $card['code'],
			'balance_cents' => null === $err ? (int) $card['balance_cents'] : 0,
			/* translators: 1: balance, 2: date */
			'message'       => $err ?? sprintf( __( 'Jääk %1$s, kehtib kuni %2$s', 'sasipea-broneering' ), Settings::money( (int) $card['balance_cents'] ), $exp ),
		);
	}

	/* ================= Leht ================= */

	/** Kinkekaartide nimekiri: kood, summa, jääk, kehtivus. Otsing koodi järgi. */
	public static function page(): void {
		global $wpdb;
		$q     = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$today = self::today();
		$sql   = 'SELECT g.*, TRIM(CONCAT(c.first_name, \' \', c.last_name)) AS client_name FROM ' . self::t( 'giftcards' ) . ' g LEFT JOIN ' . self::t( 'clients' ) . ' c ON c.id = g.client_id';
		if ( '' !== $q ) {
			$like = '%' . $wpdb->esc_like( preg_replace( '/\s+/', '', strtoupper( $q ) ) ) . '%';
			$rows = $wpdb->get_results( $wpdb->prepare( $sql . " WHERE REPLACE(g.code, '-', '') LIKE %s OR g.code LIKE %s ORDER BY g.id DESC LIMIT 200", str_replace( '-', '', $like ), $like ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		} else {
			$rows = $wpdb->get_results( $sql . ' ORDER BY g.id DESC LIMIT 200', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		$open = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(balance_cents),0) FROM ' . self::t( 'giftcards' ) . ' WHERE balance_cents > 0 AND expires_on >= %s', $today ) );
		$m    = static fn( int $c ): string => esc_html( Settings::money( $c ) );

		echo '<p class="sb-noprint"><a href="' . esc_url( Admin::url( 'sb-kassa' ) ) . '">‹ ' . esc_html__( 'Tagasi kassasse', 'sasipea-broneering' ) . '</a></p>';
		echo '<h1>' . esc_html__( 'Kinkekaardid', 'sasipea-broneering' ) . '</h1>';
		Admin::notice();
		echo '<form method="get" class="sb-k-nav sb-noprint"><input type="hidden" name="' . ( Admin::$front ? 'vaade' : 'page' ) . '" value="' . ( Admin::$front ? 'kassa' : 'sb-kassa' ) . '"><input type="hidden" name="kinkekaardid" value="1"><label class="screen-reader-text" for="sb-g-q">' . esc_html__( 'Otsi koodi järgi', 'sasipea-broneering' ) . '</label><input id="sb-g-q" type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Otsi koodi järgi', 'sasipea-broneering' ) . '" autocomplete="off"> <button class="button" type="submit">' . esc_html__( 'Otsi', 'sasipea-broneering' ) . '</button></form>';
		echo '<p class="description sb-noprint">' . esc_html__( 'Kirjuta kogu kood (SASI-XXXX-XXXX), et näha sasipea.ee kinkekaardi jääki ja kehtivust.', 'sasipea-broneering' ) . '</p>';
		self::page_remote( $q );
		if ( Integrations\GiftApi::is_code( $q ) ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Varasemad kassa kinkekaardid (SK-…)', 'sasipea-broneering' ) . '</h2>';
		echo '<p class="sb-k-meta">' . esc_html( sprintf( /* translators: %s: amount */ __( 'Kehtivatel SK-kaartidel on kasutamata jääki kokku %s. Uusi SK-koode enam ei tehta.', 'sasipea-broneering' ), Settings::money( $open ) ) ) . '</p>';
		if ( ! $rows ) {
			echo '<p>' . esc_html( '' !== $q ? __( 'Sellise koodiga SK-kinkekaarti ei leitud.', 'sasipea-broneering' ) : __( 'SK-kinkekaarte ei ole müüdud.', 'sasipea-broneering' ) ) . '</p>';
			return;
		}
		$labels = array(
			'active'  => __( 'kehtib', 'sasipea-broneering' ),
			'used'    => __( 'kasutatud', 'sasipea-broneering' ),
			'expired' => __( 'aegunud', 'sasipea-broneering' ),
		);
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Kood', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Müüdud', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Klient', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Summa', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Jääk', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Kehtib kuni', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Seis', 'sasipea-broneering' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $g ) {
			$state = self::state( $g, $today );
			echo '<tr><td><strong>' . esc_html( $g['code'] ) . '</strong></td><td>' . esc_html( Format::local( $g['sold_at'] )->format( 'd.m.Y' ) ) . '</td><td>' . esc_html( (string) $g['client_name'] ) . '</td><td class="num">' . $m( (int) $g['amount_cents'] ) . '</td><td class="num"><strong>' . $m( (int) $g['balance_cents'] ) . '</strong></td><td>' . esc_html( ( new \DateTimeImmutable( $g['expires_on'] ) )->format( 'd.m.Y' ) ) . '</td><td>' . esc_html( $labels[ $state ] ) . '</td><td class="num"><a href="' . esc_url( Admin::url( 'sb-kassa&arve=' . (int) $g['payment_id'] ) ) . '">' . esc_html__( 'Kviitung', 'sasipea-broneering' ) . '</a></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $m() teeb esc_html.
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'SK-kinkekaart kehtib 12 kuud müügi päevast. Kaardiga makstes jääb kasutamata osa kaardile. Kinkekaardi müük on ettemaks: käive tekib siis, kui kaardiga makstakse.', 'sasipea-broneering' ) . '</p>';
	}

	/** Lehe Kinkekaardid sasipea.ee osa: koodi otsing (GET kaart/{kood}), kinnitamata toimingud ja siit kassast müüdud kaardid. */
	private static function page_remote( string $q ): void {
		$m = static fn( int $c ): string => esc_html( Settings::money( $c ) );
		$d = static fn( string $day ): string => '' !== $day ? esc_html( ( new \DateTimeImmutable( $day ) )->format( 'd.m.Y' ) ) : '';
		if ( Integrations\GiftApi::is_code( $q ) ) {
			$card = Integrations\GiftApi::get( $q );
			if ( is_wp_error( $card ) ) {
				echo '<div class="notice notice-error inline"><p>' . esc_html( $card->get_error_message() ) . '</p></div>';
			} else {
				echo '<table class="widefat" style="max-width:520px"><tbody>';
				foreach ( array(
					__( 'Kood', 'sasipea-broneering' )        => '<strong>' . esc_html( $card['code'] ) . '</strong>',
					__( 'Seis', 'sasipea-broneering' )        => esc_html( $card['status'] . ( ! $card['valid'] && '' !== $card['message'] ? ': ' . $card['message'] : '' ) ),
					__( 'Jääk', 'sasipea-broneering' )        => '<strong>' . $m( $card['balance_cents'] ) . '</strong>',
					__( 'Algne summa', 'sasipea-broneering' ) => $m( $card['amount_cents'] ),
					__( 'Kehtib kuni', 'sasipea-broneering' ) => $d( $card['expires_on'] ),
					__( 'Saaja', 'sasipea-broneering' )       => esc_html( $card['recipient'] ),
					__( 'Müügikoht', 'sasipea-broneering' )   => esc_html( $card['place'] ),
				) as $label => $value ) {
					echo '<tr><th scope="row" style="width:160px">' . esc_html( $label ) . '</th><td>' . $value . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- väärtused on ülal esc_html-iga tehtud.
				}
				echo '</tbody></table>';
			}
			echo '<p class="sb-noprint"><a href="' . esc_url( Admin::url( 'sb-kassa&kinkekaardid=1' ) ) . '">' . esc_html__( 'Näita kõiki', 'sasipea-broneering' ) . '</a></p>';
			return;
		}
		$wait = self::unsettled();
		if ( $wait ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Kinnitamata kinkekaardi toimingud', 'sasipea-broneering' ) . '</strong><br>' . esc_html__( 'Nende puhul sasipea.ee ei vastanud. Vajuta "Proovi uuesti": kui kaardilt võeti raha arve eest, mida sellega ei makstud, pannakse see kaardile tagasi.', 'sasipea-broneering' ) . '</p>';
			foreach ( $wait as $w ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0 0 8px">';
				wp_nonce_field( 'sb_kassa_gift_retry' );
				/* translators: 1: code, 2: amount, 3: invoice number */
				echo '<input type="hidden" name="action" value="sb_kassa_gift_retry"><input type="hidden" name="id" value="' . (int) $w['id'] . '">' . esc_html( sprintf( __( '%1$s, %2$s, arve nr %3$d', 'sasipea-broneering' ), $w['code'], Settings::money( (int) $w['amount_cents'] ), (int) $w['payment_id'] ) ) . ' <button class="button button-small" type="submit">' . esc_html__( 'Proovi uuesti', 'sasipea-broneering' ) . '</button></form>';
			}
			echo '</div>';
		}
		echo '<h2>' . esc_html__( 'sasipea.ee kinkekaardid (SASI-…), müüdud sellest kassast', 'sasipea-broneering' ) . '</h2>';
		$sold = array_reverse( array_slice( self::remote_rows( "kind = 'sale' AND status = 'done' AND 1 = %d", array( 1 ) ), -200 ) );
		if ( ! $sold ) {
			echo '<p>' . esc_html__( 'Siit kassast pole veel sasipea.ee kinkekaarte müüdud. Kinkekaardi saad müüa arvel nupust "Kinkekaart".', 'sasipea-broneering' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Kood', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Müüdud', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Saaja', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Summa', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Kehtib kuni', 'sasipea-broneering' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $sold as $g ) {
				echo '<tr><td><strong>' . esc_html( $g['code'] ) . '</strong></td><td>' . esc_html( Format::local( $g['created_at'] )->format( 'd.m.Y' ) ) . '</td><td>' . esc_html( (string) $g['recipient'] ) . '</td><td class="num">' . $m( (int) $g['amount_cents'] ) . '</td><td>' . $d( (string) $g['expires_on'] ) . '</td><td class="num"><a href="' . esc_url( Admin::url( 'sb-kassa&kinkekaardid=1&q=' . rawurlencode( $g['code'] ) ) ) . '">' . esc_html__( 'Vaata jääki', 'sasipea-broneering' ) . '</a> · <a href="' . esc_url( self::pdf_action_url( (int) $g['id'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Prindi kinkekaart', 'sasipea-broneering' ) . '</a> · <a href="' . esc_url( Admin::url( 'sb-kassa&arve=' . (int) $g['payment_id'] ) ) . '">' . esc_html__( 'Kviitung', 'sasipea-broneering' ) . '</a></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $m() ja $d() teevad esc_html.
			}
			echo '</tbody></table>';
		}
		echo '<p class="description">' . esc_html__( 'Kaardi jääk ja ajalugu on sasipea.ee-s, siin on ainult selle kassa müügid. Kõik kaardid ja kuuaruanne (kus müüdi, kus kasutati): sasipea.ee → WooCommerce → Kinkekaardid → Aruanne.', 'sasipea-broneering' ) . '</p>';
	}

	/** Nupu "Prindi kinkekaart" aadress: avab kaardi PDF-i sasipea.ee-st. */
	public static function pdf_action_url( int $row_id ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=sb_kassa_gift_pdf&id=' . $row_id ), 'sb_kassa_gift_pdf' );
	}
}
