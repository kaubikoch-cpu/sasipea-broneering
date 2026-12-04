<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

/**
 * Kinkekaardid. Kaart müüakse kassas arve reana (müügirida kind = giftcard, vaba summa); kood tekib arve
 * maksmisel ja kehtib 12 kuud. Kaardiga makstakse makseviisiga "Kinkekaart": jääk väheneb, ülejäänu jääb
 * kaardile. Kinkekaardi müük on ettemaks, käive tekib siis, kui kaardiga makstakse.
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

	/** Lisab avatud arvele kinkekaardi rea. Kood tekib alles arve maksmisel. */
	public static function add_to_ticket( array $ticket, int $cents ) {
		global $wpdb;
		if ( $cents < 100 || $cents > 200000 ) {
			return new \WP_Error( 'sb_invalid', __( 'Kinkekaardi summa peab olema 1 kuni 2000 €.', 'sasipea-broneering' ) );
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
		return (int) $wpdb->insert_id;
	}

	/**
	 * Arve maksmisel: igale kinkekaardi reale, millel veel kaarti pole, tehakse kaart (kood, jääk, kehtivus).
	 *
	 * @return list<string> uute kaartide koodid
	 */
	public static function issue_for_payment( int $payment_id, ?int $client_id, string $day ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT s.id, s.total_cents FROM ' . self::t( 'sales' ) . ' s LEFT JOIN ' . self::t( 'giftcards' ) . ' g ON g.sale_id = s.id WHERE s.payment_id = %d AND s.kind = %s AND g.id IS NULL ORDER BY s.id', $payment_id, self::KIND ), ARRAY_A );
		$out  = array();
		foreach ( $rows ?: array() as $r ) {
			$expires = self::expires( $day );
			$code    = '';
			for ( $try = 0; $try < 20; $try++ ) {
				$code = self::make_code();
				if ( ! self::find( $code ) ) {
					break;
				}
			}
			$ok = $wpdb->insert(
				self::t( 'giftcards' ),
				array(
					'code'          => $code,
					'amount_cents'  => (int) $r['total_cents'],
					'balance_cents' => (int) $r['total_cents'],
					'sale_id'       => (int) $r['id'],
					'payment_id'    => $payment_id,
					'client_id'     => $client_id ?: null,
					'sold_at'       => Repo::utc( time() ),
					'expires_on'    => $expires,
					'created_by'    => get_current_user_id() ?: null,
				)
			);
			if ( $ok ) {
				$wpdb->update( self::t( 'sales' ), array( 'label' => self::sale_label( $code, $expires ) ), array( 'id' => (int) $r['id'] ) );
				$out[] = $code;
			}
		}
		return $out;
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

	/** Makse tühistamisel või arve kustutamisel: selle arvega kasutatud summad lähevad kaartidele tagasi. */
	public static function refund_payment( int $payment_id ): void {
		global $wpdb;
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, card_id, amount_cents FROM ' . self::t( 'giftcard_uses' ) . ' WHERE payment_id = %d', $payment_id ), ARRAY_A ) as $u ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'giftcards' ) . ' SET balance_cents = balance_cents + %d WHERE id = %d', (int) $u['amount_cents'], (int) $u['card_id'] ) );
			$wpdb->delete( self::t( 'giftcard_uses' ), array( 'id' => (int) $u['id'] ) );
		}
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
			return true;
		}
		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'giftcard_uses' ) . ' WHERE card_id = %d', (int) $card['id'] ) ) ) {
			/* translators: %s: gift card code */
			return new \WP_Error( 'sb_invalid', sprintf( __( 'Kinkekaardiga %s on juba makstud, seda rida ei saa eemaldada.', 'sasipea-broneering' ), $card['code'] ) );
		}
		$wpdb->delete( self::t( 'giftcards' ), array( 'id' => (int) $card['id'] ) );
		return true;
	}

	/**
	 * Arvega kasutatud kinkekaardid koos jäägiga (kviitungile).
	 *
	 * @return list<array{code:string,amount_cents:int,balance_cents:int,expires_on:string}>
	 */
	public static function uses_for_payment( int $payment_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT g.code, u.amount_cents, g.balance_cents, g.expires_on FROM ' . self::t( 'giftcard_uses' ) . ' u JOIN ' . self::t( 'giftcards' ) . ' g ON g.id = u.card_id WHERE u.payment_id = %d ORDER BY u.id', $payment_id ), ARRAY_A );
		return array_map(
			static fn( $r ) => array( 'code' => (string) $r['code'], 'amount_cents' => (int) $r['amount_cents'], 'balance_cents' => (int) $r['balance_cents'], 'expires_on' => (string) $r['expires_on'] ),
			$rows ?: array()
		);
	}

	/** Kviitungi rida kasutatud kaardi kohta: "Kinkekaart SK-…: kasutatud 20 €, jääk 30 € (kehtib kuni …)". */
	public static function use_line( array $u ): string {
		/* translators: 1: code, 2: used amount, 3: balance, 4: date */
		return sprintf( __( 'Kinkekaart %1$s: kasutatud %2$s, jääk %3$s (kehtib kuni %4$s)', 'sasipea-broneering' ), $u['code'], Settings::money( (int) $u['amount_cents'] ), Settings::money( (int) $u['balance_cents'] ), ( new \DateTimeImmutable( $u['expires_on'] ) )->format( 'd.m.Y' ) );
	}

	/** Koodi kontroll kassas (REST): jääk ja kehtivus. */
	public static function lookup( string $code ): array {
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
		echo '<p class="sb-k-meta">' . esc_html( sprintf( /* translators: %s: amount */ __( 'Kehtivatel kaartidel on kasutamata jääki kokku %s.', 'sasipea-broneering' ), Settings::money( $open ) ) ) . '</p>';
		if ( ! $rows ) {
			echo '<p>' . esc_html( '' !== $q ? __( 'Sellise koodiga kinkekaarti ei leitud.', 'sasipea-broneering' ) : __( 'Kinkekaarte ei ole veel müüdud. Kinkekaardi saad müüa arvel nupust "Kinkekaart".', 'sasipea-broneering' ) ) . '</p>';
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
		echo '<p class="description">' . esc_html__( 'Kinkekaart kehtib 12 kuud müügi päevast. Kaardiga makstes jääb kasutamata osa kaardile. Kinkekaardi müük on ettemaks: käive tekib siis, kui kaardiga makstakse.', 'sasipea-broneering' ) . '</p>';
	}
}
