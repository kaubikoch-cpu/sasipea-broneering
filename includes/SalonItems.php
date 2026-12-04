<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

/**
 * Salongi tooted: müügitooted (šampoon, mask, viimistlus), mis võetakse salongis kasutusele.
 *
 * Kaks töökorda (seade salon_source, valik lehe allosas):
 * - 'shop' (vaikimisi, Kaubi otsus 04.12.2026 õhtul): toode võetakse veebipoe laost nagu värvituub, ehk poodi
 *   tehakse 0 € tellimus märkega "Akadeemia sisekasutus (salongi tooted)" ja poe laoseis väheneb 1 võrra.
 *   Tagasivõtmine tühistab tellimuse.
 * - 'own': toode võetakse Akadeemia kasutuslaost (tükid salongi riiulil), veebipoe laoseisu ei muudeta.
 *
 * - Akadeemia kasutusladu (tabelid sb_salon_stock ja sb_salon_stock_moves) on salongi riiulil olev müügikaup
 *   tükkides. Laoseis on liikumiste summa: lattu (+), kasutusele (−), inventuuri parandus.
 *   Toote nimi, koodid ja hind loetakse veebipoest, aga veebipoe laoseisu siit EI muudeta
 *   (Kaubi otsus 04.12.2026: kasutusele võetakse Akadeemia kasutuslaost, mitte Fuente laost).
 * - Iga kasutuses olev pakend on üks rida tabelis sb_salon_items. Kui pakend saab otsa, kantakse see maha
 *   (ended_at) ja Akadeemia kasutuslaost saab kohe uue kasutusele võtta.
 * - Ekslikult võetud pakendi saab tagasi võtta: see läheb Akadeemia kasutuslattu tagasi.
 * - Kuu kokkuvõte näitab, mis tooted ja mis väärtuses (poe hinnas) kuus kasutusele võeti.
 */
final class SalonItems {

	public static function init(): void {
		foreach ( array( 'take', 'end', 'undo', 'reopen', 'intake', 'adjust', 'source' ) as $a ) {
			add_action( 'admin_post_sb_salon_' . $a, array( self::class, 'handle_' . $a ) );
		}
	}

	private static function t( string $n = 'salon_items' ): string {
		return Install::table( $n );
	}

	/* ================= Puhtad abifunktsioonid (testitavad) ================= */

	/** "woo:12:0" -> [12, 0]; vigane võti -> null. */
	public static function parse_key( string $key ): ?array {
		return preg_match( '/^woo:(\d+):(\d+)$/', $key, $m ) && (int) $m[1] > 0 ? array( (int) $m[1], (int) $m[2] ) : null;
	}

	/** Tükkide arv vormist: "3" -> 3; lubatud $min kuni $max, muu -> null. */
	public static function parse_qty( string $s, int $min = 1, int $max = 200 ): ?int {
		$s = trim( $s );
		if ( ! preg_match( '/^\d{1,4}$/', $s ) ) {
			return null;
		}
		$n = (int) $s;
		return $n >= $min && $n <= $max ? $n : null;
	}

	/** "2026-12" -> [kuu algus, järgmise kuu algus] kohalikus ajas (Y-m-d H:i:s); vigane -> null. */
	public static function month_range( string $ym ): ?array {
		if ( ! preg_match( '/^(\d{4})-(0[1-9]|1[0-2])$/', $ym, $m ) ) {
			return null;
		}
		$y    = (int) $m[1];
		$mo   = (int) $m[2];
		$next = 12 === $mo ? sprintf( '%04d-01', $y + 1 ) : sprintf( '%04d-%02d', $y, $mo + 1 );
		return array( $ym . '-01 00:00:00', $next . '-01 00:00:00' );
	}

	/**
	 * Kuu kokkuvõte toodete kaupa: mitu tükki võeti ja mis on nende väärtus poe hinnas.
	 *
	 * @param list<array{name:string,sku:string,price_cents:int}> $rows
	 * @return array{lines:list<array{name:string,sku:string,qty:int,total_cents:int}>,qty:int,total_cents:int}
	 */
	public static function summary( array $rows ): array {
		$lines = array();
		$qty   = 0;
		$total = 0;
		foreach ( $rows as $r ) {
			$k = mb_strtolower( $r['sku'] . '|' . $r['name'] );
			if ( ! isset( $lines[ $k ] ) ) {
				$lines[ $k ] = array( 'name' => (string) $r['name'], 'sku' => (string) $r['sku'], 'qty' => 0, 'total_cents' => 0 );
			}
			++$lines[ $k ]['qty'];
			$lines[ $k ]['total_cents'] += (int) $r['price_cents'];
			++$qty;
			$total += (int) $r['price_cents'];
		}
		$lines = array_values( $lines );
		usort( $lines, static fn( $a, $b ) => strnatcasecmp( $a['name'], $b['name'] ) );
		return array( 'lines' => $lines, 'qty' => $qty, 'total_cents' => $total );
	}

	/** Mitu päeva pakend kasutuses oli (või on olnud). Sama päev = 0. */
	public static function days( int $from_ts, int $to_ts ): int {
		return (int) max( 0, floor( ( $to_ts - $from_ts ) / 86400 ) );
	}

	/** "täna", "1 päev", "12 päeva". */
	public static function days_label( int $days ): string {
		if ( $days <= 0 ) {
			return 'täna';
		}
		return 1 === $days ? '1 päev' : $days . ' päeva';
	}

	/* ================= Andmed ================= */

	/** @return list<array> kasutuses olevad pakendid, vanim ees */
	public static function open(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT i.*, u.display_name AS taken_name FROM ' . self::t() . " i LEFT JOIN {$wpdb->users} u ON u.ID = i.taken_by WHERE i.ended_at IS NULL ORDER BY i.name, i.id", ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/** @return list<array> kuus kasutusele võetud pakendid (ka juba maha kantud) */
	public static function taken_in( string $ym ): array {
		global $wpdb;
		$r = self::month_range( $ym );
		if ( ! $r ) {
			return array();
		}
		$tz   = wp_timezone();
		$from = ( new \DateTimeImmutable( $r[0], $tz ) )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$to   = ( new \DateTimeImmutable( $r[1], $tz ) )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		return $wpdb->get_results( $wpdb->prepare( 'SELECT i.*, u.display_name AS taken_name, e.display_name AS ended_name FROM ' . self::t() . " i LEFT JOIN {$wpdb->users} u ON u.ID = i.taken_by LEFT JOIN {$wpdb->users} e ON e.ID = i.ended_by WHERE i.taken_at >= %s AND i.taken_at < %s ORDER BY i.taken_at DESC, i.id DESC", $from, $to ), ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	private static function row( int $id ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $r ?: null;
	}

	/** @return list<array> Akadeemia kasutuslao tooted koos laoseisuga (tk), nime järgi */
	public static function stock(): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT s.*, COALESCE(SUM(m.qty), 0) AS qty FROM ' . self::t( 'salon_stock' ) . ' s LEFT JOIN ' . self::t( 'salon_stock_moves' ) . ' m ON m.stock_id = s.id GROUP BY s.id ORDER BY s.name', ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL
		foreach ( $rows as &$r ) {
			$r['qty'] = (int) $r['qty'];
		}
		return $rows;
	}

	public static function stock_row( int $id ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT s.*, (SELECT COALESCE(SUM(m.qty), 0) FROM ' . self::t( 'salon_stock_moves' ) . ' m WHERE m.stock_id = s.id) AS qty FROM ' . self::t( 'salon_stock' ) . ' s WHERE s.id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $r ) {
			return null;
		}
		$r['qty'] = (int) $r['qty'];
		return $r;
	}

	private static function move( int $stock_id, int $qty, string $kind, string $note = '' ): int {
		global $wpdb;
		$wpdb->insert(
			self::t( 'salon_stock_moves' ),
			array(
				'stock_id'   => $stock_id,
				'qty'        => $qty,
				'kind'       => $kind,
				'note'       => '' !== $note ? mb_substr( $note, 0, 150 ) : null,
				'created_at' => Repo::utc( time() ),
				'created_by' => get_current_user_id() ?: null,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/** Kust tooted kasutusele võetakse: 'shop' = veebipoe laost, 'own' = Akadeemia kasutuslaost. */
	public static function source(): string {
		return 'own' === ( Settings::get()['salon_source'] ?? 'shop' ) ? 'own' : 'shop';
	}

	/**
	 * Võtab veebipoe laost ühe pakendi salongi kasutusse: 0 € sisekasutuse tellimus ja rida tabelisse.
	 *
	 * @return int|\WP_Error uue rea id
	 */
	public static function take_shop( int $pid, int $vid ) {
		global $wpdb;
		if ( ! Integrations\Woo::enabled() ) {
			return new \WP_Error( 'sb_salon_shop', __( 'veebipood ei ole ühendatud', 'sasipea-broneering' ) );
		}
		$it = Integrations\Woo::get( $pid, $vid );
		if ( is_wp_error( $it ) ) {
			return $it;
		}
		$sold = Integrations\Woo::sell( $pid, $vid, 1, __( 'Akadeemia sisekasutus (salongi tooted)', 'sasipea-broneering' ), true );
		if ( is_wp_error( $sold ) ) {
			return $sold;
		}
		$wpdb->insert(
			self::t(),
			array(
				'name'             => mb_substr( (string) $it['name'], 0, 190 ),
				'sku'              => mb_substr( (string) $it['sku'], 0, 100 ),
				'gtin'             => mb_substr( (string) $it['gtin'], 0, 50 ),
				'woo_product_id'   => $pid,
				'woo_variation_id' => $vid,
				'price_cents'      => (int) $it['price_cents'],
				'woo_order_id'     => (int) $sold['order_id'],
				'taken_at'         => Repo::utc( time() ),
				'taken_by'         => get_current_user_id() ?: null,
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( ! $id ) {
			// Rida ei salvestunud: tellimus võetakse tagasi, et poe ladu ei jääks valeks.
			Integrations\Woo::cancel( (int) $sold['order_id'] );
			return new \WP_Error( 'sb_salon_db', __( 'salvestamine ebaõnnestus, poe laoseisu ei muudetud', 'sasipea-broneering' ) );
		}
		return $id;
	}

	/**
	 * Võtab Akadeemia kasutuslaost ühe pakendi kasutusse. Veebipoe laoseisu ei muudeta.
	 *
	 * @return int|\WP_Error uue rea id
	 */
	public static function take( int $stock_id ) {
		global $wpdb;
		$st = self::stock_row( $stock_id );
		if ( ! $st ) {
			return new \WP_Error( 'sb_salon_none', __( 'Toodet ei leitud Akadeemia kasutuslaost.', 'sasipea-broneering' ) );
		}
		if ( $st['qty'] < 1 ) {
			/* translators: %s: product name */
			return new \WP_Error( 'sb_salon_empty', sprintf( __( '%s: Akadeemia kasutuslaos on 0 tk', 'sasipea-broneering' ), $st['name'] ) );
		}
		$move = self::move( $stock_id, -1, 'use' );
		$wpdb->insert(
			self::t(),
			array(
				'name'             => $st['name'],
				'sku'              => $st['sku'],
				'gtin'             => $st['gtin'],
				'woo_product_id'   => (int) $st['woo_product_id'],
				'woo_variation_id' => (int) $st['woo_variation_id'],
				'price_cents'      => (int) $st['price_cents'],
				'stock_id'         => $stock_id,
				'move_id'          => $move,
				'taken_at'         => Repo::utc( time() ),
				'taken_by'         => get_current_user_id() ?: null,
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( ! $id ) {
			$wpdb->delete( self::t( 'salon_stock_moves' ), array( 'id' => $move ) );
			return new \WP_Error( 'sb_salon_db', __( 'Salvestamine ebaõnnestus. Laoseisu ei muudetud.', 'sasipea-broneering' ) );
		}
		return $id;
	}

	/* ================= Leht ================= */

	private static function form_open( string $action, string $class = 'sb-s-inline' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $class ) . '">';
		wp_nonce_field( 'sb_salon_' . $action );
		echo '<input type="hidden" name="action" value="sb_salon_' . esc_attr( $action ) . '">';
	}

	private static function styles(): void {
		echo '<style>
			.sb-salon .sb-s-card{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:14px 16px;max-width:640px;margin:14px 0}
			.sb-salon .sb-s-card h2{margin:0 0 8px;font-size:16px}
			.sb-salon .sb-s-card label{display:block;margin:6px 0 2px;font-weight:600}
			.sb-salon .sb-s-card input[type=search],.sb-salon .sb-s-card input[type=text]{width:100%;max-width:100%;box-sizing:border-box;min-height:38px}
			.sb-salon .sb-s-hits button{display:flex;justify-content:space-between;gap:10px;width:100%;margin-top:4px;padding:9px 10px;border:1px solid #c3c4c7;border-radius:6px;background:#fff;text-align:left;font:inherit;cursor:pointer}
			.sb-salon .sb-s-hits button:hover,.sb-salon .sb-s-hits button:focus{border-color:#0f1114;background:#f3f4f6}
			.sb-salon .sb-s-hits button[disabled]{opacity:.55;cursor:not-allowed}
			.sb-salon .sb-s-hits small{color:#50575e;white-space:nowrap}
			.sb-salon .sb-s-num{text-align:right;white-space:nowrap}
			.sb-salon .sb-s-sub{display:block;color:#50575e;font-size:12px}
			.sb-salon .sb-s-inline{display:inline}
			.sb-salon .sb-s-acts{white-space:nowrap;text-align:right}
			.sb-salon .sb-s-acts .button{margin-left:6px}
			.sb-salon .sb-s-linkbtn{background:none;border:0;padding:0;color:#b32d2e;text-decoration:underline;cursor:pointer;font:inherit}
			.sb-salon .sb-s-tag{display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;font-weight:600;background:#e3f3e8;color:#17663a}
			.sb-salon .sb-s-tag.is-off{background:#ececee;color:#50575e}
			.sb-salon .sb-s-tag.is-out{background:#fde2e1;color:#8a1f1b}
			.sb-salon .sb-s-adjust{display:flex;gap:6px;align-items:center}
			.sb-salon .sb-s-adjust input{width:76px}
			.sb-salon .sb-s-card label.sb-s-radio{font-weight:400;margin:8px 0}
			.sb-salon .sb-s-card .button{margin-top:10px}
			.sb-salon .sb-s-card input[type=number]{width:110px;min-height:38px}
			.sb-salon .sb-s-month{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:8px 0 10px}
			.sb-salon tfoot td{font-weight:700}
			.sb-salon h2.sb-s-h{margin-top:28px}
			@media (max-width:700px){
				.sb-salon table.sb-s-stack,.sb-salon table.sb-s-stack tbody{display:block}
				.sb-salon table.sb-s-stack thead{display:none}
				.sb-salon table.sb-s-stack tr{display:block;padding:10px 0;border-bottom:1px solid #e3e3e6}
				.sb-salon table.sb-s-stack tr:last-child{border-bottom:0}
				.sb-salon table.sb-s-stack td{display:block;border:0;padding:2px 14px}
				.sb-salon table.sb-s-stack td:nth-child(2)::before{content:attr(data-l) " "}
				.sb-salon table.sb-s-stack td:nth-child(2) .sb-s-sub{display:inline;margin-left:6px}
				.sb-salon .sb-s-acts{white-space:normal;text-align:left;padding-top:8px!important}
				.sb-salon .sb-s-acts .button{margin:6px 0 0 0;display:block;width:100%;min-height:44px}
				.sb-salon .sb-s-acts form{display:block}
			}
		</style>';
	}

	public static function page(): void {
		$shop = Integrations\Woo::enabled();
		$own  = 'own' === self::source();
		echo '<div class="wrap sb-salon">';
		Stock::tabs( 'tooted' );
		self::styles();
		echo '<h1>' . esc_html__( 'Tooted ja tarvikud', 'sasipea-broneering' ) . '</h1>';
		Admin::notice();
		// phpcs:disable WordPress.Security.NonceVerification
		$says = array(
			/* translators: %s: product name */
			'sb_taken'  => __( 'Kasutusele võetud: %s. Laost läks 1 tk maha.', 'sasipea-broneering' ),
			/* translators: %s: product name */
			'sb_ended'  => __( 'Maha kantud: %s.', 'sasipea-broneering' ),
			/* translators: %s: product name */
			'sb_undone' => __( 'Tagasi võetud: %s. Toode on laos tagasi.', 'sasipea-broneering' ),
			/* translators: %s: product name and pieces */
			'sb_in'     => __( 'Lattu võetud: %s.', 'sasipea-broneering' ),
		);
		foreach ( $says as $k => $t ) {
			if ( isset( $_GET[ $k ] ) ) {
				echo '<div class="notice notice-success"><p>' . esc_html( sprintf( $t, sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) ) ) . '</p></div>';
			}
		}
		// phpcs:enable
		echo '<p class="description" style="max-width:760px">' . esc_html( $own ? __( 'Siin on Akadeemia kasutusladu (müügitooted salongi riiulil) ja tooted, mis on sealt salongis kasutusele võetud (nt šampoon pesukohal). Kui kasutuses toode saab otsa, kanna see maha ja võta kasutuslaost uus. Veebipoe laoseisu see leht ei muuda.', 'sasipea-broneering' ) : __( 'Siin on müügitooted, mis on võetud salongis kasutusele (nt šampoon pesukohal). Kasutusele võtmisel läheb toode veebipoe laost maha nagu värvituub (0 € tellimus "Akadeemia sisekasutus"), müügitulu ei teki. Kui toode saab otsa, kanna see maha ja võta laost uus. Akadeemia kasutuslaos on tooted, mis on salongis juba olemas: need võetakse kasutusele ilma veebipoodi muutmata ja uus võetakse veebipoest alles siis, kui kasutusladu on tühi.', 'sasipea-broneering' ) ) . '</p>';

		// --- Praegu kasutuses ---
		$open  = self::open();
		$stock = self::stock();
		$left  = array_column( $stock, 'qty', 'id' );
		$now   = time();
		echo '<h2 class="sb-s-h">' . esc_html( sprintf( /* translators: %d: count */ __( 'Praegu kasutuses (%d)', 'sasipea-broneering' ), count( $open ) ) ) . '</h2>';
		echo '<table class="widefat striped sb-s-stack"><thead><tr><th>' . esc_html__( 'Toode', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Kasutusele võetud', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Kasutuses', 'sasipea-broneering' ) . '</th><th></th></tr></thead><tbody>';
		if ( ! $open ) {
			echo '<tr><td colspan="4">' . esc_html__( 'Ühtegi toodet pole praegu kasutuses. Võta toode kasutusele allpool.', 'sasipea-broneering' ) . '</td></tr>';
		}
		foreach ( $open as $r ) {
			$at   = Format::local( $r['taken_at'] );
			$mine = (int) $r['stock_id'] > 0; // võetud Akadeemia kasutuslaost; muidu veebipoe laost
			$have = $mine ? (int) ( $left[ (int) $r['stock_id'] ] ?? 0 ) : 0;
			$web  = ! $own && $shop && (int) $r['woo_product_id'] > 0; // uue saab võtta veebipoe laost
			$mine = $mine && ( $have > 0 || ! $web );
			$more = $mine ? $have : ( $web ? 1 : 0 );
			$sub  = $mine ? sprintf( /* translators: %d: pieces */ __( 'kasutuslaos veel %d tk', 'sasipea-broneering' ), (int) ( $left[ (int) $r['stock_id'] ] ?? 0 ) ) : Settings::money( (int) $r['price_cents'] );
			echo '<tr><td><strong>' . esc_html( $r['name'] ) . '</strong><span class="sb-s-sub">' . esc_html( implode( ' · ', array_filter( array( $r['gtin'] ?: $r['sku'], $sub ) ) ) ) . '</span></td>';
			echo '<td data-l="' . esc_attr__( 'Võetud', 'sasipea-broneering' ) . '">' . esc_html( $at->format( 'd.m.Y' ) ) . '<span class="sb-s-sub">' . esc_html( (string) $r['taken_name'] ) . '</span></td>';
			echo '<td class="sb-s-days">' . esc_html( self::days_label( self::days( $at->getTimestamp(), $now ) ) ) . '</td><td class="sb-s-acts">';
			if ( $more > 0 ) {
				$ask = $mine
					/* translators: %s: product name */
					? sprintf( __( '%s sai otsa. Kannan maha ja võtan Akadeemia kasutuslaost uue (1 tk). Kas jätkan?', 'sasipea-broneering' ), $r['name'] )
					/* translators: %s: product name */
					: sprintf( __( '%s sai otsa. Kannan maha ja võtan veebipoe laost uue (1 tk). Kas jätkan?', 'sasipea-broneering' ), $r['name'] );
				self::form_open( 'end' );
				echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><input type="hidden" name="again" value="1"><button type="submit" class="button button-primary" onclick="return confirm(' . esc_attr( wp_json_encode( $ask ) ) . ')">' . esc_html__( 'Sai otsa, võta uus', 'sasipea-broneering' ) . '</button></form>';
			}
			$ask = sprintf( /* translators: %s: product name */ __( '%s sai otsa. Kannan maha, uut ei võta. Kas jätkan?', 'sasipea-broneering' ), $r['name'] );
			self::form_open( 'end' );
			echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><button type="submit" class="button' . ( $more > 0 ? '' : ' button-primary' ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( $ask ) ) . ')">' . esc_html__( 'Sai otsa', 'sasipea-broneering' ) . '</button></form>';
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		// --- Võta kasutusele veebipoe laost ---
		if ( ! $own ) {
			echo '<div class="sb-s-card"><h2>' . esc_html__( 'Võta toode kasutusele', 'sasipea-broneering' ) . '</h2>';
			if ( $shop ) {
				self::form_open( 'take', 'sb-s-form' );
				echo '<label for="sb-t-q">' . esc_html__( 'Toote nimi, triipkood või tootekood', 'sasipea-broneering' ) . '</label><input type="search" id="sb-t-q" autocomplete="off" placeholder="' . esc_attr__( 'nt fuente šampoon', 'sasipea-broneering' ) . '" data-rest="' . esc_url( rest_url( 'sasipea/v1/admin/shop-search' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '"><input type="hidden" name="shop_key" id="sb-t-key"><div id="sb-t-list" class="sb-s-hits" aria-live="polite"></div></form>';
				echo '<p class="description">' . esc_html__( 'Vali toode otsingu tulemustest. Enne küsitakse kinnitust, siis läheb veebipoe laost 1 tk maha.', 'sasipea-broneering' ) . '</p>';
				self::search_script( false, 'sb-t-' );
			} else {
				echo '<p>' . esc_html__( 'Veebipood ei ole ühendatud, seega tooteid kasutusele võtta ei saa. Ühenduse saab seadistada Seadete all.', 'sasipea-broneering' ) . '</p>';
			}
			echo '</div>';
		}

		if ( true ) { // kasutusladu on näha mõlemas töökorras
		// --- Akadeemia kasutusladu ---
		echo '<h2 class="sb-s-h">' . esc_html__( 'Akadeemia kasutusladu', 'sasipea-broneering' ) . '</h2>';
		echo '<table class="widefat striped sb-s-stack"><thead><tr><th>' . esc_html__( 'Toode', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Laos', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Inventuur', 'sasipea-broneering' ) . '</th><th></th></tr></thead><tbody>';
		if ( ! $stock ) {
			echo '<tr><td colspan="4">' . esc_html__( 'Akadeemia kasutusladu on tühi. Võta tooted lattu allpool.', 'sasipea-broneering' ) . '</td></tr>';
		}
		foreach ( $stock as $st ) {
			echo '<tr><td><strong>' . esc_html( $st['name'] ) . '</strong><span class="sb-s-sub">' . esc_html( implode( ' · ', array_filter( array( $st['gtin'] ?: $st['sku'], Settings::money( (int) $st['price_cents'] ) ) ) ) ) . '</span></td>';
			echo '<td data-l="' . esc_attr__( 'Laos', 'sasipea-broneering' ) . '"><strong>' . esc_html( sprintf( /* translators: %d: pieces */ __( '%d tk', 'sasipea-broneering' ), $st['qty'] ) ) . '</strong>' . ( $st['qty'] < 1 ? ' <span class="sb-s-tag is-out">' . esc_html__( 'otsas', 'sasipea-broneering' ) . '</span>' : '' ) . '</td><td>';
			self::form_open( 'adjust', 'sb-s-adjust' );
			echo '<input type="hidden" name="id" value="' . (int) $st['id'] . '"><label class="screen-reader-text" for="sb-s-a' . (int) $st['id'] . '">' . esc_html__( 'Tegelikult on riiulil (tk)', 'sasipea-broneering' ) . '</label><input type="number" id="sb-s-a' . (int) $st['id'] . '" name="actual" min="0" max="999" step="1" inputmode="numeric" required placeholder="' . esc_attr( (string) max( 0, $st['qty'] ) ) . '"> <button type="submit" class="button">' . esc_html__( 'Paranda', 'sasipea-broneering' ) . '</button></form>';
			echo '</td><td class="sb-s-acts">';
			if ( $st['qty'] > 0 ) {
				$ask = sprintf( /* translators: %s: product name */ __( 'Võtan kasutusele: %s. Akadeemia kasutuslaost läheb 1 tk maha. Kas jätkan?', 'sasipea-broneering' ), $st['name'] );
				self::form_open( 'take' );
				echo '<input type="hidden" name="id" value="' . (int) $st['id'] . '"><button type="submit" class="button button-primary" onclick="return confirm(' . esc_attr( wp_json_encode( $ask ) ) . ')">' . esc_html__( 'Võta kasutusele', 'sasipea-broneering' ) . '</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Inventuur: kirjuta, mitu tükki tegelikult riiulil on, ja vajuta "Paranda".', 'sasipea-broneering' ) . '</p>';

		}
		if ( true ) {
		// --- Võta lattu ---
		echo '<div class="sb-s-card"><h2>' . esc_html__( 'Võta tooteid Akadeemia kasutuslattu', 'sasipea-broneering' ) . '</h2>';
		if ( $shop ) {
			self::form_open( 'intake', 'sb-s-form' );
			echo '<label for="sb-s-n">' . esc_html__( 'Mitu tükki', 'sasipea-broneering' ) . '</label><input type="number" id="sb-s-n" name="qty" min="1" max="200" step="1" value="1" inputmode="numeric" required>';
			echo '<label for="sb-s-q">' . esc_html__( 'Toote nimi, triipkood või tootekood', 'sasipea-broneering' ) . '</label><input type="search" id="sb-s-q" autocomplete="off" placeholder="' . esc_attr__( 'nt fuente šampoon', 'sasipea-broneering' ) . '" data-rest="' . esc_url( rest_url( 'sasipea/v1/admin/shop-search' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '"><input type="hidden" name="shop_key" id="sb-s-key"><div id="sb-s-list" class="sb-s-hits" aria-live="polite"></div>';
			echo '<label for="sb-s-m">' . esc_html__( 'Või toode, mida veebipoes ei ole (nimi käsitsi)', 'sasipea-broneering' ) . '</label><input type="text" id="sb-s-m" name="manual" maxlength="150" autocomplete="off" placeholder="' . esc_attr__( 'nt värvikauss', 'sasipea-broneering' ) . '"> <button class="button" type="submit">' . esc_html__( 'Lisa nimega', 'sasipea-broneering' ) . '</button></form>';
			echo '<p class="description">' . esc_html__( 'Siia lisad tooted, mis on juba salongis olemas. Toote nimi ja hind loetakse veebipoest, aga veebipoe laoseis ei muutu.', 'sasipea-broneering' ) . '</p>';
			self::search_script( true );
		} else {
			echo '<p>' . esc_html__( 'Veebipood ei ole ühendatud, seega tooteid otsida ei saa. Ühenduse saab seadistada Seadete all.', 'sasipea-broneering' ) . '</p>';
		}
		echo '</div>';

		}

		// --- Kuu kokkuvõte ---
		$ym = isset( $_GET['kuu'] ) ? sanitize_text_field( wp_unslash( $_GET['kuu'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! self::month_range( $ym ) ) {
			$ym = wp_date( 'Y-m' );
		}
		$rows = self::taken_in( $ym );
		$sum  = self::summary( $rows );
		echo '<h2 class="sb-s-h">' . esc_html__( 'Kuu kokkuvõte: kasutusele võetud', 'sasipea-broneering' ) . '</h2>';
		echo '<form method="get" class="sb-s-month"><input type="hidden" name="' . ( Admin::$front ? 'vaade' : 'page' ) . '" value="' . ( Admin::$front ? 'salongi-tooted' : 'sb-salon-items' ) . '"><label for="sb-s-kuu">' . esc_html__( 'Kuu', 'sasipea-broneering' ) . '</label> <input type="month" id="sb-s-kuu" name="kuu" value="' . esc_attr( $ym ) . '"> <button class="button" type="submit">' . esc_html__( 'Näita', 'sasipea-broneering' ) . '</button></form>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Toode', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Tootekood', 'sasipea-broneering' ) . '</th><th class="sb-s-num">' . esc_html__( 'Kogus', 'sasipea-broneering' ) . '</th><th class="sb-s-num">' . esc_html__( 'Poe hinnas', 'sasipea-broneering' ) . '</th></tr></thead><tbody>';
		if ( ! $sum['lines'] ) {
			echo '<tr><td colspan="4">' . esc_html__( 'Sel kuul pole tooteid kasutusele võetud.', 'sasipea-broneering' ) . '</td></tr>';
		}
		foreach ( $sum['lines'] as $l ) {
			echo '<tr><td>' . esc_html( $l['name'] ) . '</td><td>' . esc_html( $l['sku'] ) . '</td><td class="sb-s-num">' . esc_html( sprintf( /* translators: %d: pieces */ __( '%d tk', 'sasipea-broneering' ), $l['qty'] ) ) . '</td><td class="sb-s-num">' . esc_html( Settings::money( $l['total_cents'] ) ) . '</td></tr>';
		}
		echo '</tbody>';
		if ( $sum['lines'] ) {
			echo '<tfoot><tr><td colspan="2">' . esc_html__( 'Kokku', 'sasipea-broneering' ) . '</td><td class="sb-s-num">' . esc_html( sprintf( /* translators: %d: pieces */ __( '%d tk', 'sasipea-broneering' ), $sum['qty'] ) ) . '</td><td class="sb-s-num">' . esc_html( Settings::money( $sum['total_cents'] ) ) . '</td></tr></tfoot>';
		}
		echo '</table>';
		echo '<p class="description">' . esc_html__( 'Summa on veebipoe müügihinnas võtmise päeval.', 'sasipea-broneering' ) . '</p>';

		// --- Kuu pakendid ---
		if ( $rows ) {
			echo '<h2 class="sb-s-h">' . esc_html__( 'Selle kuu pakendid', 'sasipea-broneering' ) . '</h2>';
			echo '<table class="widefat striped sb-s-stack"><thead><tr><th>' . esc_html__( 'Toode', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Kasutusele võetud', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Seis', 'sasipea-broneering' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$at = Format::local( $r['taken_at'] );
				echo '<tr><td>' . esc_html( $r['name'] ) . ( $r['woo_order_id'] ? '<span class="sb-s-sub">' . esc_html( sprintf( /* translators: %d: shop order number */ __( 'poe tellimus nr %d', 'sasipea-broneering' ), (int) $r['woo_order_id'] ) ) . '</span>' : '' ) . '</td>';
				echo '<td data-l=""' . esc_attr__( 'Võetud', 'sasipea-broneering' ) . '">' . esc_html( $at->format( 'd.m.Y H:i' ) ) . '<span class="sb-s-sub">' . esc_html( (string) $r['taken_name'] ) . '</span></td><td>';
				if ( $r['ended_at'] ) {
					$end = Format::local( $r['ended_at'] );
					echo '<span class="sb-s-tag is-off">' . esc_html__( 'maha kantud', 'sasipea-broneering' ) . '</span><span class="sb-s-sub">' . esc_html( $end->format( 'd.m.Y' ) . ( $r['ended_name'] ? ' · ' . $r['ended_name'] : '' ) . ' · ' . self::days_label( self::days( $at->getTimestamp(), $end->getTimestamp() ) ) ) . '</span>';
				} else {
					echo '<span class="sb-s-tag">' . esc_html__( 'kasutuses', 'sasipea-broneering' ) . '</span>';
				}
				echo '</td><td class="sb-s-acts">';
				if ( $r['ended_at'] ) {
					self::form_open( 'reopen' );
					echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><button type="submit" class="sb-s-linkbtn">' . esc_html__( 'ei saanudki otsa', 'sasipea-broneering' ) . '</button></form>';
				} else {
					$ask = $r['woo_order_id']
						/* translators: %s: product name */
						? sprintf( __( 'Võtan tagasi: %s. Poe tellimus tühistatakse ja toode läheb veebipoe lattu tagasi. Kas jätkan?', 'sasipea-broneering' ), $r['name'] )
						/* translators: %s: product name */
						: sprintf( __( 'Võtan tagasi: %s. Toode läheb Akadeemia kasutuslattu tagasi. Kas jätkan?', 'sasipea-broneering' ), $r['name'] );
					self::form_open( 'undo' );
					echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><button type="submit" class="sb-s-linkbtn" onclick="return confirm(' . esc_attr( wp_json_encode( $ask ) ) . ')">' . esc_html__( 'võeti ekslikult, võta tagasi', 'sasipea-broneering' ) . '</button></form>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}

		// --- Kust tooted võetakse ---
		if ( current_user_can( 'sb_manage_settings' ) ) {
			echo '<div class="sb-s-card"><h2>' . esc_html__( 'Kust tooted kasutusele võetakse', 'sasipea-broneering' ) . '</h2>';
			self::form_open( 'source', 'sb-s-form' );
			echo '<label class="sb-s-radio"><input type="radio" name="source" value="shop"' . checked( $own, false, false ) . '> ' . esc_html__( 'Veebipoe laost (laoseis väheneb poes, nagu värvidel)', 'sasipea-broneering' ) . '</label>';
			echo '<label class="sb-s-radio"><input type="radio" name="source" value="own"' . checked( $own, true, false ) . '> ' . esc_html__( 'Akadeemia kasutuslaost (tükid loetakse siin, poodi ei muudeta)', 'sasipea-broneering' ) . '</label>';
			echo '<button class="button" type="submit">' . esc_html__( 'Salvesta', 'sasipea-broneering' ) . '</button></form></div>';
		}
		echo '</div>';
	}

	/** Poe otsingu skript. $qty = true: lattu võtmine tükkide arvuga; false: kohe kasutusele (1 tk poe laost). */
	private static function search_script( bool $qty, string $p = 'sb-s-' ): void {
		$txt = array(
			'search' => __( 'Otsin…', 'sasipea-broneering' ),
			'none'   => __( 'Poest ei leitud midagi.', 'sasipea-broneering' ),
			'fail'   => __( 'Otsing ebaõnnestus. Proovi uuesti.', 'sasipea-broneering' ),
			'ask'    => $qty
				/* translators: 1: pieces, 2: product name */
				? __( 'Võtan Akadeemia kasutuslattu %1$s tk: %2$s. Kas jätkan?', 'sasipea-broneering' )
				/* translators: 2: product name */
				: __( 'Võtan kasutusele: %2$s. Veebipoe laost läheb 1 tk maha. Kas jätkan?', 'sasipea-broneering' ),
			'qty'    => __( 'Sisesta tükkide arv (1 kuni 200).', 'sasipea-broneering' ),
			'wait'   => $qty ? __( 'Salvestan…', 'sasipea-broneering' ) : __( 'Võtan poe laost…', 'sasipea-broneering' ),
			'stock'  => ! $qty,
		);
		echo '<script>(function(){var T=' . wp_json_encode( $txt ) . ',P=' . wp_json_encode( $p ) . ",q=document.getElementById(P+'q'),n=document.getElementById(P+'n'),key=document.getElementById(P+'key'),list=document.getElementById(P+'list'),seq=0,timer,busy=false;function msg(t){list.textContent='';var e=document.createElement('em');e.textContent=t;list.appendChild(e);}function run(){var v=q.value.trim();if(v.length<2){list.textContent='';return;}var my=++seq;msg(T.search);var u=q.getAttribute('data-rest');fetch(u+(u.indexOf('?')<0?'?':'&')+'q='+encodeURIComponent(v),{credentials:'same-origin',headers:{'X-WP-Nonce':q.getAttribute('data-nonce')}}).then(function(r){if(!r.ok)throw 0;return r.json();}).then(function(j){if(my!==seq)return;list.textContent='';if(!j.length){msg(T.none);return;}j.forEach(function(it){var b=document.createElement('button');b.type='button';var a=document.createElement('span');a.textContent=it.name;var m=document.createElement('small');m.textContent=[it.gtin||it.sku,it.price_label,T.stock?it.stock_label:''].filter(Boolean).join(' · ');b.appendChild(a);b.appendChild(m);if(T.stock&&!it.in_stock){b.disabled=true;}b.addEventListener('click',function(){var c=1;if(n){c=parseInt(n.value,10);if(!(c>=1&&c<=200)){window.alert(T.qty);n.focus();return;}}if(busy||!window.confirm(T.ask.replace('%1\$s',c).replace('%2\$s',it.name)))return;busy=true;key.value=it.key;msg(T.wait);q.form.submit();});list.appendChild(b);});}).catch(function(){if(my===seq)msg(T.fail);});}q.addEventListener('input',function(){clearTimeout(timer);timer=setTimeout(run,300);});q.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();clearTimeout(timer);run();}});})();</script>";
	}

	/* ================= Vormide käsitlejad ================= */

	private static function fail( string $msg ): void {
		Admin::back( 'sb-salon-items', array( 'sb_saved' => null, 'sb_error' => $msg ) );
	}

	/** Lattu võtmine: toode otsitakse veebipoest (nimi, koodid, hind), tükid lisatakse Akadeemia kasutuslattu. */
	public static function handle_intake(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_salon_intake' );
		$k      = self::parse_key( Admin::post( 'shop_key' ) );
		$qty    = self::parse_qty( Admin::post( 'qty' ) );
		$manual = mb_substr( Admin::post( 'manual' ), 0, 150 );
		if ( ! $k && '' === $manual ) {
			self::fail( __( 'Vali toode otsingu tulemustest või kirjuta nimi.', 'sasipea-broneering' ) );
		}
		if ( null === $qty ) {
			self::fail( __( 'Sisesta tükkide arv (1 kuni 200).', 'sasipea-broneering' ) );
		}
		if ( $k ) {
			$it = Integrations\Woo::get( $k[0], $k[1] );
			if ( is_wp_error( $it ) ) {
				self::fail( $it->get_error_message() );
			}
			$data = array(
				'name'        => mb_substr( (string) $it['name'], 0, 190 ),
				'sku'         => mb_substr( (string) $it['sku'], 0, 100 ),
				'gtin'        => mb_substr( (string) $it['gtin'], 0, 50 ),
				'price_cents' => (int) $it['price_cents'],
			);
			$id   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'salon_stock' ) . ' WHERE woo_product_id = %d AND woo_variation_id = %d', $k[0], $k[1] ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		} else {
			// Toode, mida veebipoes pole (nt tarvik): ainult nimi, poe seost ei ole.
			$k    = array( 0, 0 );
			$data = array( 'name' => $manual );
			$id   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'salon_stock' ) . ' WHERE woo_product_id = 0 AND name = %s', $manual ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		if ( $id ) {
			$wpdb->update( self::t( 'salon_stock' ), $data, array( 'id' => $id ) );
		} else {
			$wpdb->insert( self::t( 'salon_stock' ), $data + array( 'woo_product_id' => $k[0], 'woo_variation_id' => $k[1] ) );
			$id = (int) $wpdb->insert_id;
		}
		if ( ! $id ) {
			self::fail( __( 'Salvestamine ebaõnnestus.', 'sasipea-broneering' ) );
		}
		self::move( $id, $qty, 'in' );
		/* translators: 1: product name, 2: pieces */
		Admin::back( 'sb-salon-items', array( 'sb_saved' => null, 'sb_in' => rawurlencode( sprintf( __( '%1$s, %2$d tk', 'sasipea-broneering' ), $data['name'], $qty ) ) ) );
	}

	/** Inventuur: tegelik tükkide arv riiulil; vahe läheb parandusena kirja. */
	public static function handle_adjust(): void {
		Admin::guard( 'sb_manage_bookings', 'sb_salon_adjust' );
		$st  = self::stock_row( (int) Admin::post( 'id' ) );
		$qty = self::parse_qty( Admin::post( 'actual' ), 0, 999 );
		if ( ! $st || null === $qty ) {
			self::fail( __( 'Sisesta, mitu tükki tegelikult riiulil on.', 'sasipea-broneering' ) );
		}
		if ( $qty !== $st['qty'] ) {
			self::move( (int) $st['id'], $qty - $st['qty'], 'adjust' );
		}
		Admin::back( 'sb-salon-items' );
	}

	/** Inventuur: paneb kasutuslao toote seisu täpselt loetud koguseks. */
	public static function adjust_to( int $stock_id, int $qty, string $note = '' ): void {
		$st = self::stock_row( $stock_id );
		if ( $st && $qty >= 0 && $qty !== $st['qty'] ) {
			self::move( $stock_id, $qty - $st['qty'], 'adjust', $note );
		}
	}

	/**
	 * Inventuur: lisab kasutuslattu toote, mida seal veel pole (või liidab olemasolevale sama poe tootele või nimele).
	 *
	 * @param array{name:string,sku?:string,gtin?:string,woo_product_id?:int,woo_variation_id?:int} $data
	 */
	public static function add_stock( array $data, int $qty, string $note = '' ): int {
		global $wpdb;
		$name = mb_substr( trim( (string) ( $data['name'] ?? '' ) ), 0, 190 );
		$pid  = (int) ( $data['woo_product_id'] ?? 0 );
		$vid  = (int) ( $data['woo_variation_id'] ?? 0 );
		if ( '' === $name || $qty < 0 ) {
			return 0;
		}
		$id = $pid
			? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'salon_stock' ) . ' WHERE woo_product_id = %d AND woo_variation_id = %d', $pid, $vid ) ) // phpcs:ignore WordPress.DB.PreparedSQL
			: (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'salon_stock' ) . ' WHERE woo_product_id = 0 AND name = %s', $name ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $id ) {
			self::adjust_to( $id, $qty, $note );
			return $id;
		}
		$wpdb->insert(
			self::t( 'salon_stock' ),
			array(
				'name'             => $name,
				'sku'              => mb_substr( (string) ( $data['sku'] ?? '' ), 0, 100 ),
				'gtin'             => mb_substr( (string) ( $data['gtin'] ?? '' ), 0, 50 ),
				'woo_product_id'   => $pid,
				'woo_variation_id' => $vid,
				'price_cents'      => max( 0, (int) ( $data['price_cents'] ?? 0 ) ),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( $id && $qty > 0 ) {
			self::move( $id, $qty, 'in', $note );
		}
		return $id;
	}

	public static function handle_take(): void {
		Admin::guard( 'sb_manage_bookings', 'sb_salon_take' );
		$k  = self::parse_key( Admin::post( 'shop_key' ) );
		$id = $k ? self::take_shop( $k[0], $k[1] ) : self::take( (int) Admin::post( 'id' ) );
		if ( is_wp_error( $id ) ) {
			self::fail( $id->get_error_message() );
		}
		$r = self::row( $id );
		Admin::back( 'sb-salon-items', array( 'sb_saved' => null, 'sb_taken' => rawurlencode( (string) $r['name'] ) ) );
	}

	/** Kannab pakendi maha; again=1 võtab Akadeemia kasutuslaost kohe uue. Kui laos uut pole, jääb vana kasutusse. */
	public static function handle_end(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_salon_end' );
		$r = self::row( (int) Admin::post( 'id' ) );
		if ( ! $r || $r['ended_at'] ) {
			self::fail( __( 'Toodet ei leitud või see on juba maha kantud.', 'sasipea-broneering' ) );
		}
		$args = array( 'sb_saved' => null, 'sb_ended' => rawurlencode( (string) $r['name'] ) );
		if ( Admin::post( 'again' ) ) {
			$st  = (int) $r['stock_id'] ? self::stock_row( (int) $r['stock_id'] ) : null;
			$web = 'shop' === self::source() && (int) $r['woo_product_id'] > 0;
			// Enne Akadeemia kasutuslaost; kui seal pole, siis veebipoe laost.
			$new = $st && ( $st['qty'] > 0 || ! $web ) ? self::take( (int) $st['id'] ) : ( $web ? self::take_shop( (int) $r['woo_product_id'], (int) $r['woo_variation_id'] ) : new \WP_Error( 'sb_salon_none', __( 'laos pole', 'sasipea-broneering' ) ) );
			if ( is_wp_error( $new ) ) {
				/* translators: %s: error message */
				self::fail( sprintf( __( 'Uut ei saanud võtta (%s). Midagi ei muudetud. Kui toode sai tõesti otsa, vajuta "Sai otsa".', 'sasipea-broneering' ), $new->get_error_message() ) );
			}
			$args['sb_taken'] = rawurlencode( (string) $r['name'] );
		}
		$wpdb->update(
			self::t(),
			array(
				'ended_at' => Repo::utc( time() ),
				'ended_by' => get_current_user_id() ?: null,
			),
			array( 'id' => (int) $r['id'] )
		);
		Admin::back( 'sb-salon-items', $args );
	}

	/** Ekslikult kasutusele võetud pakend läheb Akadeemia kasutuslattu tagasi: liikumine ja rida kustutatakse. */
	public static function handle_undo(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_salon_undo' );
		$r = self::row( (int) Admin::post( 'id' ) );
		if ( ! $r || $r['ended_at'] ) {
			self::fail( __( 'Tagasi saab võtta ainult kasutuses oleva toote.', 'sasipea-broneering' ) );
		}
		if ( $r['woo_order_id'] ) {
			$res = Integrations\Woo::cancel( (int) $r['woo_order_id'] );
			if ( is_wp_error( $res ) ) {
				self::fail( $res->get_error_message() );
			}
		}
		if ( $r['move_id'] ) {
			$wpdb->delete( self::t( 'salon_stock_moves' ), array( 'id' => (int) $r['move_id'] ) );
		}
		$wpdb->delete( self::t(), array( 'id' => (int) $r['id'] ) );
		Admin::back( 'sb-salon-items', array( 'sb_saved' => null, 'sb_undone' => rawurlencode( (string) $r['name'] ) ) );
	}

	public static function handle_source(): void {
		Admin::guard( 'sb_manage_settings', 'sb_salon_source' );
		Settings::update( array( 'salon_source' => 'own' === Admin::post( 'source' ) ? 'own' : 'shop' ) );
		Admin::back( 'sb-salon-items' );
	}

	/** Ekslik mahakandmine: pakend läheb tagasi kasutuses olevate hulka. Laoseisu see ei puuduta. */
	public static function handle_reopen(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_salon_reopen' );
		$r = self::row( (int) Admin::post( 'id' ) );
		if ( ! $r ) {
			self::fail( __( 'Toodet ei leitud.', 'sasipea-broneering' ) );
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t() . ' SET ended_at = NULL, ended_by = NULL WHERE id = %d', (int) $r['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		Admin::back( 'sb-salon-items' );
	}
}
