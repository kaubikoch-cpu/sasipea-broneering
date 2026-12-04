<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

/**
 * Salongi tooted: veebipoe müügitooted (šampoon, mask, viimistlus), mis võetakse salongis kasutusele.
 *
 * - Kasutusele võtmisel läheb poe laost 1 tk maha 0 € sisekasutuse tellimusega (nagu värvituub).
 *   Müügitulu ei teki, kassasse ega kliendi arvele midagi ei lähe.
 * - Iga kasutuses olev pakend on üks rida tabelis sb_salon_items. Kui pakend saab otsa, kantakse see maha
 *   (ended_at) ja samast tootest saab kohe uue kasutusele võtta.
 * - Ekslikult võetud pakendi saab tagasi võtta: poe tellimus tühistatakse ja pood taastab laoseisu.
 * - Kuu kokkuvõte (tooted, tükid, poe hinnas summa) on aluseks arvele Sasipea Stock OÜ -> Akadeemia.
 */
final class SalonItems {

	public static function init(): void {
		foreach ( array( 'take', 'end', 'undo', 'reopen' ) as $a ) {
			add_action( 'admin_post_sb_salon_' . $a, array( self::class, 'handle_' . $a ) );
		}
	}

	private static function t(): string {
		return Install::table( 'salon_items' );
	}

	/* ================= Puhtad abifunktsioonid (testitavad) ================= */

	/** "woo:12:0" -> [12, 0]; vigane võti -> null. */
	public static function parse_key( string $key ): ?array {
		return preg_match( '/^woo:(\d+):(\d+)$/', $key, $m ) && (int) $m[1] > 0 ? array( (int) $m[1], (int) $m[2] ) : null;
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

	/**
	 * Võtab poe laost ühe pakendi salongi kasutusse: 0 € sisekasutuse tellimus ja rida tabelisse.
	 *
	 * @return int|\WP_Error uue rea id
	 */
	public static function take( int $pid, int $vid ) {
		global $wpdb;
		if ( ! Integrations\Woo::enabled() ) {
			return new \WP_Error( 'sb_salon_shop', __( 'Veebipood ei ole ühendatud.', 'sasipea-broneering' ) );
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
			return new \WP_Error( 'sb_salon_db', __( 'Salvestamine ebaõnnestus. Poe laoseisu ei muudetud.', 'sasipea-broneering' ) );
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
			.sb-salon .sb-s-card input[type=search]{width:100%;max-width:100%;box-sizing:border-box;min-height:38px}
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
		echo '<div class="wrap sb-salon">';
		self::styles();
		echo '<h1>' . esc_html__( 'Salongi tooted', 'sasipea-broneering' ) . '</h1>';
		Admin::notice();
		// phpcs:disable WordPress.Security.NonceVerification
		if ( isset( $_GET['sb_taken'] ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( /* translators: %s: product name */ __( 'Kasutusele võetud: %s. Poe laost läks 1 tk maha.', 'sasipea-broneering' ), sanitize_text_field( wp_unslash( $_GET['sb_taken'] ) ) ) ) . '</p></div>';
		}
		if ( isset( $_GET['sb_ended'] ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( /* translators: %s: product name */ __( 'Maha kantud: %s.', 'sasipea-broneering' ), sanitize_text_field( wp_unslash( $_GET['sb_ended'] ) ) ) ) . '</p></div>';
		}
		if ( isset( $_GET['sb_undone'] ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( /* translators: %s: product name */ __( 'Tagasi võetud: %s. Toode on poe laos tagasi.', 'sasipea-broneering' ), sanitize_text_field( wp_unslash( $_GET['sb_undone'] ) ) ) ) . '</p></div>';
		}
		// phpcs:enable
		echo '<p class="description" style="max-width:760px">' . esc_html__( 'Siin on müügitooted, mis on võetud salongis kasutusele (nt šampoon pesukohal). Kasutusele võtmisel läheb toode veebipoe laost maha, müügitulu ei teki. Kui toode saab otsa, kanna see maha ja võta poe laost uus.', 'sasipea-broneering' ) . '</p>';

		// --- Võta kasutusele ---
		echo '<div class="sb-s-card"><h2>' . esc_html__( 'Võta toode kasutusele', 'sasipea-broneering' ) . '</h2>';
		if ( $shop ) {
			self::form_open( 'take', 'sb-s-form' );
			echo '<label for="sb-s-q">' . esc_html__( 'Nimi, triipkood või tootekood', 'sasipea-broneering' ) . '</label><input type="search" id="sb-s-q" autocomplete="off" placeholder="' . esc_attr__( 'nt fuente šampoon', 'sasipea-broneering' ) . '" data-rest="' . esc_url( rest_url( 'sasipea/v1/admin/shop-search' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '"><input type="hidden" name="shop_key" id="sb-s-key"><div id="sb-s-list" class="sb-s-hits" aria-live="polite"></div></form>';
			echo '<p class="description">' . esc_html__( 'Vali toode otsingu tulemustest. Küsime enne kinnitust.', 'sasipea-broneering' ) . '</p>';
			$txt = array(
				'search' => __( 'Otsin…', 'sasipea-broneering' ),
				'none'   => __( 'Poest ei leitud midagi.', 'sasipea-broneering' ),
				'fail'   => __( 'Otsing ebaõnnestus. Proovi uuesti.', 'sasipea-broneering' ),
				/* translators: %s: product name */
				'ask'    => __( 'Võtan kasutusele: %s. Poe laost läheb 1 tk maha. Kas jätkan?', 'sasipea-broneering' ),
				'wait'   => __( 'Võtan poe laost…', 'sasipea-broneering' ),
			);
			echo '<script>(function(){var T=' . wp_json_encode( $txt ) . ",q=document.getElementById('sb-s-q'),key=document.getElementById('sb-s-key'),list=document.getElementById('sb-s-list'),seq=0,timer,busy=false;function msg(t){list.textContent='';var e=document.createElement('em');e.textContent=t;list.appendChild(e);}function run(){var v=q.value.trim();if(v.length<2){list.textContent='';return;}var my=++seq;msg(T.search);var u=q.getAttribute('data-rest');fetch(u+(u.indexOf('?')<0?'?':'&')+'q='+encodeURIComponent(v),{credentials:'same-origin',headers:{'X-WP-Nonce':q.getAttribute('data-nonce')}}).then(function(r){if(!r.ok)throw 0;return r.json();}).then(function(j){if(my!==seq)return;list.textContent='';if(!j.length){msg(T.none);return;}j.forEach(function(it){var b=document.createElement('button');b.type='button';var a=document.createElement('span');a.textContent=it.name;var m=document.createElement('small');m.textContent=[it.gtin||it.sku,it.price_label,it.stock_label].filter(Boolean).join(' · ');b.appendChild(a);b.appendChild(m);if(!it.in_stock){b.disabled=true;}b.addEventListener('click',function(){if(busy||!window.confirm(T.ask.replace('%s',it.name)))return;busy=true;key.value=it.key;msg(T.wait);q.form.submit();});list.appendChild(b);});}).catch(function(){if(my===seq)msg(T.fail);});}q.addEventListener('input',function(){clearTimeout(timer);timer=setTimeout(run,300);});q.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();clearTimeout(timer);run();}});})();</script>";
		} else {
			echo '<p>' . esc_html__( 'Veebipood ei ole ühendatud, seega tooteid kasutusele võtta ei saa. Ühenduse saab seadistada Seadete all.', 'sasipea-broneering' ) . '</p>';
		}
		echo '</div>';

		// --- Praegu kasutuses ---
		$open = self::open();
		$now  = time();
		echo '<h2 class="sb-s-h">' . esc_html( sprintf( /* translators: %d: count */ __( 'Praegu kasutuses (%d)', 'sasipea-broneering' ), count( $open ) ) ) . '</h2>';
		echo '<table class="widefat striped sb-s-stack"><thead><tr><th>' . esc_html__( 'Toode', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Kasutusele võetud', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Kasutuses', 'sasipea-broneering' ) . '</th><th></th></tr></thead><tbody>';
		if ( ! $open ) {
			echo '<tr><td colspan="4">' . esc_html__( 'Ühtegi toodet pole praegu kasutuses.', 'sasipea-broneering' ) . '</td></tr>';
		}
		foreach ( $open as $r ) {
			$at = Format::local( $r['taken_at'] );
			echo '<tr><td><strong>' . esc_html( $r['name'] ) . '</strong><span class="sb-s-sub">' . esc_html( implode( ' · ', array_filter( array( $r['gtin'] ?: $r['sku'], Settings::money( (int) $r['price_cents'] ) ) ) ) ) . '</span></td>';
			echo '<td data-l="' . esc_attr__( 'Võetud', 'sasipea-broneering' ) . '">' . esc_html( $at->format( 'd.m.Y' ) ) . '<span class="sb-s-sub">' . esc_html( (string) $r['taken_name'] ) . '</span></td>';
			echo '<td class="sb-s-days">' . esc_html( self::days_label( self::days( $at->getTimestamp(), $now ) ) ) . '</td><td class="sb-s-acts">';
			$ask = sprintf( /* translators: %s: product name */ __( '%s sai otsa. Kannan maha ja võtan poe laost uue (1 tk). Kas jätkan?', 'sasipea-broneering' ), $r['name'] );
			self::form_open( 'end' );
			echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><input type="hidden" name="again" value="1"><button type="submit" class="button button-primary" onclick="return confirm(' . esc_attr( wp_json_encode( $ask ) ) . ')">' . esc_html__( 'Sai otsa, võta uus', 'sasipea-broneering' ) . '</button></form>';
			$ask = sprintf( /* translators: %s: product name */ __( '%s sai otsa. Kannan maha, uut ei võta. Kas jätkan?', 'sasipea-broneering' ), $r['name'] );
			self::form_open( 'end' );
			echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><button type="submit" class="button" onclick="return confirm(' . esc_attr( wp_json_encode( $ask ) ) . ')">' . esc_html__( 'Sai otsa', 'sasipea-broneering' ) . '</button></form>';
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		// --- Kuu kokkuvõte ---
		$ym = isset( $_GET['kuu'] ) ? sanitize_text_field( wp_unslash( $_GET['kuu'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! self::month_range( $ym ) ) {
			$ym = wp_date( 'Y-m' );
		}
		$rows = self::taken_in( $ym );
		$sum  = self::summary( $rows );
		echo '<h2 class="sb-s-h">' . esc_html__( 'Kuu kokkuvõte', 'sasipea-broneering' ) . '</h2>';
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
		echo '<p class="description">' . esc_html__( 'Summa on veebipoe müügihinnas kasutusele võtmise päeval. Selle järgi saab pood salongile arve teha.', 'sasipea-broneering' ) . '</p>';

		// --- Kuu liikumised ---
		if ( $rows ) {
			echo '<h2 class="sb-s-h">' . esc_html__( 'Selle kuu pakendid', 'sasipea-broneering' ) . '</h2>';
			echo '<table class="widefat striped sb-s-stack"><thead><tr><th>' . esc_html__( 'Toode', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Kasutusele võetud', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Seis', 'sasipea-broneering' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$at = Format::local( $r['taken_at'] );
				echo '<tr><td>' . esc_html( $r['name'] ) . '<span class="sb-s-sub">' . esc_html( sprintf( /* translators: %d: shop order number */ __( 'poe tellimus nr %d', 'sasipea-broneering' ), (int) $r['woo_order_id'] ) ) . '</span></td>';
				echo '<td data-l="' . esc_attr__( 'Võetud', 'sasipea-broneering' ) . '">' . esc_html( $at->format( 'd.m.Y H:i' ) ) . '<span class="sb-s-sub">' . esc_html( (string) $r['taken_name'] ) . '</span></td><td>';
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
					$ask = sprintf( /* translators: %s: product name */ __( 'Võtan tagasi: %s. Poe tellimus tühistatakse ja toode läheb poe lattu tagasi. Kas jätkan?', 'sasipea-broneering' ), $r['name'] );
					self::form_open( 'undo' );
					echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><button type="submit" class="sb-s-linkbtn" onclick="return confirm(' . esc_attr( wp_json_encode( $ask ) ) . ')">' . esc_html__( 'võeti ekslikult, võta tagasi', 'sasipea-broneering' ) . '</button></form>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	/* ================= Vormide käsitlejad ================= */

	private static function fail( string $msg ): void {
		Admin::back( 'sb-salon-items', array( 'sb_saved' => null, 'sb_error' => $msg ) );
	}

	public static function handle_take(): void {
		Admin::guard( 'sb_manage_bookings', 'sb_salon_take' );
		$k = self::parse_key( Admin::post( 'shop_key' ) );
		if ( ! $k ) {
			self::fail( __( 'Vali toode otsingu tulemustest.', 'sasipea-broneering' ) );
		}
		$id = self::take( $k[0], $k[1] );
		if ( is_wp_error( $id ) ) {
			self::fail( $id->get_error_message() );
		}
		$r = self::row( $id );
		Admin::back( 'sb-salon-items', array( 'sb_saved' => null, 'sb_taken' => rawurlencode( (string) $r['name'] ) ) );
	}

	/** Kannab pakendi maha; again=1 võtab samast tootest kohe uue. Kui poest uut ei saa, jääb vana kasutusse. */
	public static function handle_end(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_salon_end' );
		$r = self::row( (int) Admin::post( 'id' ) );
		if ( ! $r || $r['ended_at'] ) {
			self::fail( __( 'Toodet ei leitud või see on juba maha kantud.', 'sasipea-broneering' ) );
		}
		$args = array( 'sb_saved' => null, 'sb_ended' => rawurlencode( (string) $r['name'] ) );
		if ( Admin::post( 'again' ) ) {
			$new = self::take( (int) $r['woo_product_id'], (int) $r['woo_variation_id'] );
			if ( is_wp_error( $new ) ) {
				/* translators: %s: error message */
				self::fail( sprintf( __( 'Uut ei saanud poe laost võtta (%s). Midagi ei muudetud. Kui toode sai tõesti otsa, vajuta "Sai otsa".', 'sasipea-broneering' ), $new->get_error_message() ) );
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

	/** Ekslikult kasutusele võetud pakend: poe tellimus tühistatakse (ladu taastub) ja rida kustutatakse. */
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
		$wpdb->delete( self::t(), array( 'id' => (int) $r['id'] ) );
		Admin::back( 'sb-salon-items', array( 'sb_saved' => null, 'sb_undone' => rawurlencode( (string) $r['name'] ) ) );
	}

	/** Ekslik mahakandmine: pakend läheb tagasi kasutuses olevate hulka. Poe ladu see ei puuduta. */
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
