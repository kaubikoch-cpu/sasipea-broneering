<?php
/**
 * Ladu: üks koht kõigile ladudele. Valikus on Kasutusladu (värvid grammides ning tooted ja tarvikud tükkides)
 * ja Müügiladu (müügitooted, mille laoseis on veebipoes; kassamüük võtab sealt maha).
 *
 * See klass joonistab lao valiku ja Müügilao vaate. Värvide ja toodete lehed on endiselt Colors ja SalonItems.
 */

namespace SB;

defined( 'ABSPATH' ) || exit;

final class Stock {

	/** Lao valiku vahelehed: võti => [admini lehe slug, ladu, silt]. */
	public static function tabs_def(): array {
		return array(
			'varvid' => array( 'sb-colors', 'kasutus', __( 'Värvid', 'sasipea-broneering' ) ),
			'tooted' => array( 'sb-salon-items', 'kasutus', __( 'Tooted ja tarvikud', 'sasipea-broneering' ) ),
			'muuk'   => array( 'sb-stock-sales', 'muuk', '' ),
			'inventuur' => array( 'sb-inventory', 'inventuur', '' ),
		);
	}

	/** Lao valik lehe ülaosas. $active: varvid, tooted või muuk. */
	public static function tabs( string $active ): void {
		if ( ! current_user_can( 'sb_manage_bookings' ) ) {
			return;
		}
		$def = self::tabs_def();
		if ( ! isset( $def[ $active ] ) ) {
			$active = 'varvid';
		}
		$group = $def[ $active ][1];
		$use   = 'kasutus' === $group;
		echo '<style>
			.sb-stock-nav{margin:4px 0 14px}
			.sb-stock-nav .sb-stock-main{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 10px}
			.sb-stock-nav .sb-stock-main a{display:inline-flex;align-items:center;min-height:42px;padding:0 20px;border:1px solid #c3c4c7;border-radius:999px;background:#fff;color:#1d2327;text-decoration:none;font-weight:600;font-size:15px}
			.sb-stock-nav .sb-stock-main a.is-on{background:#1d2327;border-color:#1d2327;color:#fff}
			.sb-stock-nav .sb-stock-sub{display:flex;flex-wrap:wrap;gap:18px;border-bottom:1px solid #dcdcde}
			.sb-stock-nav .sb-stock-sub a{padding:8px 2px;color:#50575e;text-decoration:none;border-bottom:2px solid transparent;margin-bottom:-1px}
			.sb-stock-nav .sb-stock-sub a.is-on{color:#1d2327;border-bottom-color:#1d2327;font-weight:600}
			.sb-stock-nav a:focus-visible{outline:2px solid #2271b1;outline-offset:2px}
		</style>';
		echo '<nav class="sb-stock-nav sb-noprint" aria-label="' . esc_attr__( 'Lao valik', 'sasipea-broneering' ) . '"><div class="sb-stock-main">';
		$main = array(
			array( 'sb-colors', $use, __( 'Kasutusladu', 'sasipea-broneering' ) ),
			array( 'sb-stock-sales', 'muuk' === $group, __( 'Müügiladu', 'sasipea-broneering' ) ),
			array( 'sb-inventory', 'inventuur' === $group, __( 'Inventuur', 'sasipea-broneering' ) ),
		);
		foreach ( $main as [ $slug, $on, $label ] ) {
			echo '<a href="' . esc_url( Admin::url( $slug ) ) . '"' . ( $on ? ' class="is-on" aria-current="true"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</div>';
		if ( $use ) {
			echo '<div class="sb-stock-sub">';
			foreach ( $def as $key => [ $slug, $g, $label ] ) {
				if ( 'kasutus' === $g ) {
					echo '<a href="' . esc_url( Admin::url( $slug ) ) . '"' . ( $key === $active ? ' class="is-on" aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
				}
			}
			echo '</div>';
		}
		echo '</nav>';
	}

	/**
	 * Kuu müük toodete kaupa.
	 *
	 * @param list<array> $rows müügiread (label, qty, total_cents, sku, woo_product_id, woo_variation_id)
	 * @return array{rows:list<array{name:string,sku:string,shop:bool,qty:float,total_cents:int}>,qty:float,total_cents:int}
	 */
	public static function sold( array $rows ): array {
		$by = array();
		foreach ( $rows as $r ) {
			$pid  = (int) ( $r['woo_product_id'] ?? 0 );
			$name = trim( (string) ( $r['label'] ?? '' ) );
			$key  = $pid ? 'w' . $pid . ':' . (int) ( $r['woo_variation_id'] ?? 0 ) : 'n' . mb_strtolower( $name );
			if ( ! isset( $by[ $key ] ) ) {
				$by[ $key ] = array( 'name' => $name, 'sku' => (string) ( $r['sku'] ?? '' ), 'shop' => $pid > 0, 'qty' => 0.0, 'total_cents' => 0 );
			}
			$by[ $key ]['qty']         += (float) ( $r['qty'] ?? 0 );
			$by[ $key ]['total_cents'] += (int) ( $r['total_cents'] ?? 0 );
		}
		$out = array_values( $by );
		usort( $out, static fn( $a, $b ) => strcasecmp( $a['name'], $b['name'] ) );
		return array(
			'rows'        => $out,
			'qty'         => array_sum( array_column( $out, 'qty' ) ),
			'total_cents' => array_sum( array_column( $out, 'total_cents' ) ),
		);
	}

	private static function qty_label( float $q ): string {
		return rtrim( rtrim( number_format( $q, 2, ',', '' ), '0' ), ',' );
	}

	/** Müügiladu: müügitoodete laoseis veebipoest (ainult vaatamine) ja kuu müük kassast. */
	public static function page_sales(): void {
		global $wpdb;
		$shop = Integrations\Woo::enabled();
		echo '<div class="wrap sb-stock-sales">';
		self::tabs( 'muuk' );
		echo '<style>
			.sb-stock-sales .sb-s-card{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:14px 16px;max-width:640px;margin:14px 0}
			.sb-stock-sales .sb-s-card h2{margin:0 0 8px;font-size:16px}
			.sb-stock-sales .sb-s-card label{display:block;margin:6px 0 2px;font-weight:600}
			.sb-stock-sales .sb-s-card input[type=search]{width:100%;box-sizing:border-box;min-height:38px}
			.sb-stock-sales .sb-m-hits div{display:flex;justify-content:space-between;gap:10px;margin-top:4px;padding:9px 10px;border:1px solid #dcdcde;border-radius:6px;background:#fff}
			.sb-stock-sales .sb-m-hits small{color:#50575e;white-space:nowrap}
			.sb-stock-sales .sb-m-hits .is-out strong{color:#b32d2e}
			.sb-stock-sales .sb-s-num{text-align:right;white-space:nowrap}
			.sb-stock-sales .sb-s-sub{display:block;color:#50575e;font-size:12px}
			.sb-stock-sales table.widefat{max-width:760px}
		</style>';
		echo '<h1>' . esc_html__( 'Müügiladu', 'sasipea-broneering' ) . '</h1>';
		Admin::notice();
		echo '<p class="description" style="max-width:760px">' . esc_html__( 'Müügitoodete laoseis on veebipoes (Fuente müügiladu). Kassas müüdud toode läheb sealt automaatselt maha, seega siin laoseisu käsitsi ei muudeta. Siit näed, palju toodet laos on ja mida on sel kuul müüdud.', 'sasipea-broneering' ) . '</p>';

		echo '<div class="sb-s-card"><h2>' . esc_html__( 'Vaata toote laoseisu', 'sasipea-broneering' ) . '</h2>';
		if ( $shop ) {
			echo '<label for="sb-m-q">' . esc_html__( 'Toote nimi, triipkood või tootekood', 'sasipea-broneering' ) . '</label><input type="search" id="sb-m-q" autocomplete="off" placeholder="' . esc_attr__( 'nt fuente šampoon', 'sasipea-broneering' ) . '" data-rest="' . esc_url( rest_url( 'sasipea/v1/admin/shop-search' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '"><div id="sb-m-list" class="sb-m-hits" aria-live="polite"></div>';
			echo '<p class="description">' . esc_html__( 'Otsing ainult loeb veebipoest, midagi ei muudeta.', 'sasipea-broneering' ) . '</p>';
			$txt = array(
				'search' => __( 'Otsin…', 'sasipea-broneering' ),
				'none'   => __( 'Poest ei leitud midagi.', 'sasipea-broneering' ),
				'fail'   => __( 'Otsing ebaõnnestus. Proovi uuesti.', 'sasipea-broneering' ),
			);
			echo '<script>(function(){var T=' . wp_json_encode( $txt ) . ",q=document.getElementById('sb-m-q'),list=document.getElementById('sb-m-list'),seq=0,timer;function msg(t){list.textContent='';var e=document.createElement('em');e.textContent=t;list.appendChild(e);}function run(){var v=q.value.trim();if(v.length<2){list.textContent='';return;}var my=++seq;msg(T.search);var u=q.getAttribute('data-rest');fetch(u+(u.indexOf('?')<0?'?':'&')+'q='+encodeURIComponent(v),{credentials:'same-origin',headers:{'X-WP-Nonce':q.getAttribute('data-nonce')}}).then(function(r){if(!r.ok)throw 0;return r.json();}).then(function(j){if(my!==seq)return;list.textContent='';if(!j.length){msg(T.none);return;}j.forEach(function(it){var d=document.createElement('div');if(!it.in_stock){d.className='is-out';}var a=document.createElement('span');a.textContent=it.name;var m=document.createElement('small');var s=document.createElement('strong');s.textContent=it.stock_label;m.textContent=[it.gtin||it.sku,it.price_label,''].filter(Boolean).join(' · ')+' · ';m.appendChild(s);d.appendChild(a);d.appendChild(m);list.appendChild(d);});}).catch(function(){if(my===seq)msg(T.fail);});}q.addEventListener('input',function(){clearTimeout(timer);timer=setTimeout(run,300);});q.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();clearTimeout(timer);run();}});})();</script>";
		} else {
			echo '<p>' . esc_html__( 'Veebipood ei ole ühendatud, seega laoseisu siit ei näe. Ühenduse saab seadistada Seadete all.', 'sasipea-broneering' ) . '</p>';
		}
		echo '</div>';

		// --- Kuu müük ---
		$ym    = isset( $_GET['kuu'] ) ? sanitize_text_field( wp_unslash( $_GET['kuu'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$range = SalonItems::month_range( $ym );
		if ( ! $range ) {
			$ym    = wp_date( 'Y-m' );
			$range = SalonItems::month_range( $ym );
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT label, qty, total_cents, sku, woo_product_id, woo_variation_id FROM ' . $wpdb->prefix . "sb_sales WHERE kind = 'product' AND sold_at >= %s AND sold_at < %s", $range[0], $range[1] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$sum  = self::sold( $rows ?: array() );
		echo '<h2>' . esc_html__( 'Kuu müük kassast', 'sasipea-broneering' ) . '</h2>';
		echo '<form method="get" class="sb-s-month"><input type="hidden" name="' . ( Admin::$front ? 'vaade' : 'page' ) . '" value="' . ( Admin::$front ? 'muugiladu' : 'sb-stock-sales' ) . '"><label for="sb-m-kuu">' . esc_html__( 'Kuu', 'sasipea-broneering' ) . '</label> <input type="month" id="sb-m-kuu" name="kuu" value="' . esc_attr( $ym ) . '"> <button class="button" type="submit">' . esc_html__( 'Näita', 'sasipea-broneering' ) . '</button></form>';
		echo '<table class="widefat striped" style="margin-top:8px"><thead><tr><th>' . esc_html__( 'Toode', 'sasipea-broneering' ) . '</th><th class="sb-s-num">' . esc_html__( 'Müüdud', 'sasipea-broneering' ) . '</th><th class="sb-s-num">' . esc_html__( 'Summa', 'sasipea-broneering' ) . '</th></tr></thead><tbody>';
		if ( ! $sum['rows'] ) {
			echo '<tr><td colspan="3">' . esc_html__( 'Sel kuul ei ole kassas tooteid müüdud.', 'sasipea-broneering' ) . '</td></tr>';
		}
		foreach ( $sum['rows'] as $r ) {
			$sub = array_filter( array( $r['sku'], $r['shop'] ? __( 'veebipoe laost', 'sasipea-broneering' ) : __( 'ilma poe tooteta', 'sasipea-broneering' ) ) );
			echo '<tr><td>' . esc_html( $r['name'] ) . '<span class="sb-s-sub">' . esc_html( implode( ' · ', $sub ) ) . '</span></td><td class="sb-s-num">' . esc_html( self::qty_label( $r['qty'] ) ) . ' ' . esc_html__( 'tk', 'sasipea-broneering' ) . '</td><td class="sb-s-num">' . esc_html( Settings::money( $r['total_cents'] ) ) . '</td></tr>';
		}
		echo '</tbody>';
		if ( $sum['rows'] ) {
			echo '<tfoot><tr><th>' . esc_html__( 'Kokku', 'sasipea-broneering' ) . '</th><th class="sb-s-num">' . esc_html( self::qty_label( $sum['qty'] ) ) . ' ' . esc_html__( 'tk', 'sasipea-broneering' ) . '</th><th class="sb-s-num">' . esc_html( Settings::money( $sum['total_cents'] ) ) . '</th></tr></tfoot>';
		}
		echo '</table></div>';
	}
}
