<?php
/**
 * Inventuur triipkoodiga: iga skaneerimine lisab toote ühte tabelisse, sama kood liidetakse kokku,
 * kogust saab real muuta või kohe skaneerimisel ette anda. Tabel võrdleb loetut Akadeemia kasutuslaoga
 * ja loetud kogused saab kanda kasutuslao seisuks. Veebipoest ainult loetakse (toote nimi koodi järgi).
 */

namespace SB;

defined( 'ABSPATH' ) || exit;

final class Inventory {

	public const MAX_QTY = 9999;

	public static function init(): void {
		foreach ( array( 'clear', 'apply', 'csv' ) as $a ) {
			add_action( 'admin_post_sb_inv_' . $a, array( self::class, 'handle_' . $a ) );
		}
	}

	public static function rest_init(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	public static function routes(): void {
		$ns   = 'sasipea/v1';
		$perm = static fn() => current_user_can( 'sb_manage_bookings' );
		register_rest_route( $ns, '/admin/inventory', array( 'methods' => 'GET', 'callback' => array( self::class, 'rest_list' ), 'permission_callback' => $perm ) );
		register_rest_route( $ns, '/admin/inventory/scan', array( 'methods' => 'POST', 'callback' => array( self::class, 'rest_scan' ), 'permission_callback' => $perm ) );
		register_rest_route(
			$ns,
			'/admin/inventory/(?P<id>\d+)',
			array(
				array( 'methods' => 'PATCH', 'callback' => array( self::class, 'rest_update' ), 'permission_callback' => $perm ),
				array( 'methods' => 'DELETE', 'callback' => array( self::class, 'rest_delete' ), 'permission_callback' => $perm ),
			)
		);
	}

	private static function t( string $n = 'inventory_lines' ): string {
		return Install::table( $n );
	}

	/* ================= Puhtad abifunktsioonid (testitavad) ================= */

	/** Skaneeritud kood puhtaks: tühikud ja reavahetused ära, pikkus piiratud. Tühi või liiga lühike -> ''. */
	public static function norm_code( string $s ): string {
		$s = preg_replace( '/[\x00-\x1F\x7F]+/u', '', $s ) ?? '';
		$s = trim( preg_replace( '/\s+/u', ' ', $s ) ?? '' );
		return mb_strlen( $s ) < 2 ? '' : mb_substr( $s, 0, 100 );
	}

	/** Kogus 0 kuni MAX_QTY täisarvuna; muu -> null. */
	public static function parse_qty( $v, int $min = 0 ): ?int {
		$v = is_string( $v ) ? trim( $v ) : $v;
		if ( is_int( $v ) || ( is_string( $v ) && preg_match( '/^\d{1,5}$/', $v ) ) ) {
			$n = (int) $v;
			return $n >= $min && $n <= self::MAX_QTY ? $n : null;
		}
		return null;
	}

	/** Kas kaks koodi on sama (suurtähtedest ja eesolevatest nullidest sõltumata; EAN-13 ja UPC-A). */
	public static function same_code( string $a, string $b ): bool {
		$n = static function ( string $s ): string {
			$s = mb_strtolower( trim( $s ) );
			return ctype_digit( $s ) ? ( ltrim( $s, '0' ) ?: '0' ) : $s;
		};
		return '' !== trim( $a ) && $n( $a ) === $n( $b );
	}

	/**
	 * Mida loetud kogused kasutuslaos muudaksid.
	 *
	 * @param list<array> $lines loetud read (name, qty, stock_id, kind)
	 * @param array<int,int> $stock kasutuslao seis: stock_id => tk
	 * @param bool $zero_missing kas lugemata kasutuslao tooted lähevad nulli
	 * @return array{set:array<int,int>,add:list<array>,skip:int,zero:list<int>}
	 */
	public static function plan( array $lines, array $stock, bool $zero_missing ): array {
		$set  = array();
		$add  = array();
		$skip = 0;
		$seen = array();
		foreach ( $lines as $l ) {
			$sid = (int) ( $l['stock_id'] ?? 0 );
			if ( 'color' === ( $l['kind'] ?? '' ) || '' === trim( (string) ( $l['name'] ?? '' ) ) ) {
				++$skip; // värvid on grammides värvilaos; nimeta rida ei saa lattu kanda
				continue;
			}
			if ( $sid && isset( $stock[ $sid ] ) ) {
				$seen[ $sid ] = true;
				$total        = ( $set[ $sid ] ?? 0 ) + (int) $l['qty'];
				$set[ $sid ]  = $total;
			} else {
				$add[] = $l;
			}
		}
		foreach ( $set as $sid => $q ) {
			if ( $q === $stock[ $sid ] ) {
				unset( $set[ $sid ] );
			}
		}
		$zero = array();
		if ( $zero_missing ) {
			foreach ( $stock as $sid => $q ) {
				if ( ! isset( $seen[ $sid ] ) && $q > 0 ) {
					$zero[] = (int) $sid;
				}
			}
		}
		return compact( 'set', 'add', 'skip', 'zero' );
	}

	/* ================= Andmed ================= */

	/** @return list<array> loetud read koos kasutuslao seisu ja vahega */
	public static function lines(): array {
		global $wpdb;
		$rows  = $wpdb->get_results( 'SELECT * FROM ' . self::t() . ' ORDER BY updated_at DESC, id DESC', ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL
		$stock = array_column( SalonItems::stock(), 'qty', 'id' );
		$out   = array();
		foreach ( $rows as $r ) {
			$sid   = (int) $r['stock_id'];
			$have  = $sid && isset( $stock[ $sid ] ) ? (int) $stock[ $sid ] : null;
			$out[] = array(
				'id'       => (int) $r['id'],
				'code'     => (string) $r['code'],
				'name'     => (string) $r['name'],
				'sku'      => (string) $r['sku'],
				'gtin'     => (string) $r['gtin'],
				'kind'     => (string) $r['kind'],
				'qty'      => (int) $r['qty'],
				'stock_id' => $sid,
				'woo_pid'  => (int) $r['woo_product_id'],
				'woo_vid'  => (int) $r['woo_variation_id'],
				'in_stock' => $have,
				'diff'     => null === $have ? null : (int) $r['qty'] - $have,
			);
		}
		return $out;
	}

	private static function payload( ?int $hit = null, string $note = '' ): array {
		$lines = self::lines();
		return array(
			'lines' => $lines,
			'rows'  => count( $lines ),
			'total' => array_sum( array_column( $lines, 'qty' ) ),
			'hit'   => $hit,
			'note'  => $note,
		);
	}

	/** Leiab koodile toote: enne Akadeemia kasutuslaost, siis värvilaost, siis veebipoest. */
	private static function resolve( string $code ): array {
		global $wpdb;
		$found = array( 'name' => '', 'sku' => '', 'gtin' => '', 'kind' => 'unknown', 'stock_id' => 0, 'woo_product_id' => 0, 'woo_variation_id' => 0 );
		foreach ( SalonItems::stock() as $s ) {
			if ( self::same_code( (string) $s['gtin'], $code ) || self::same_code( (string) $s['sku'], $code ) ) {
				return array( 'name' => (string) $s['name'], 'sku' => (string) $s['sku'], 'gtin' => (string) $s['gtin'], 'kind' => 'stock', 'stock_id' => (int) $s['id'], 'woo_product_id' => (int) $s['woo_product_id'], 'woo_variation_id' => (int) $s['woo_variation_id'] );
			}
		}
		$colors = $wpdb->get_results( 'SELECT id, code, name, sku, gtin, woo_product_id, woo_variation_id FROM ' . self::t( 'colors' ) . " WHERE gtin <> '' OR sku <> ''", ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL
		foreach ( $colors as $c ) {
			if ( self::same_code( (string) $c['gtin'], $code ) || self::same_code( (string) $c['sku'], $code ) ) {
				return array( 'name' => (string) $c['name'], 'sku' => (string) $c['sku'], 'gtin' => (string) $c['gtin'], 'kind' => 'color', 'stock_id' => 0, 'woo_product_id' => (int) $c['woo_product_id'], 'woo_variation_id' => (int) $c['woo_variation_id'] );
			}
		}
		if ( Integrations\Woo::enabled() ) {
			$hits = Integrations\Woo::search( $code );
			foreach ( is_wp_error( $hits ) ? array() : $hits as $h ) {
				if ( empty( $h['exact'] ) && ! self::same_code( (string) $h['gtin'], $code ) && ! self::same_code( (string) $h['sku'], $code ) ) {
					continue;
				}
				$k = SalonItems::parse_key( (string) $h['key'] );
				if ( ! $k ) {
					continue;
				}
				$found = array( 'name' => (string) $h['name'], 'sku' => (string) $h['sku'], 'gtin' => (string) $h['gtin'], 'kind' => 'shop', 'stock_id' => 0, 'woo_product_id' => $k[0], 'woo_variation_id' => $k[1] );
				// Sama poe toode võib kasutuslaos juba olemas olla (lisatud poe otsingust).
				foreach ( SalonItems::stock() as $s ) {
					if ( (int) $s['woo_product_id'] === $k[0] && (int) $s['woo_variation_id'] === $k[1] ) {
						$found['stock_id'] = (int) $s['id'];
						$found['kind']     = 'stock';
					}
				}
				break;
			}
		}
		return $found;
	}

	/* ================= REST ================= */

	public static function rest_list() {
		return self::payload();
	}

	public static function rest_scan( \WP_REST_Request $req ) {
		global $wpdb;
		$code = self::norm_code( (string) $req['code'] );
		$qty  = self::parse_qty( null === $req['qty'] || '' === $req['qty'] ? '1' : (string) $req['qty'], 1 );
		if ( '' === $code ) {
			return new \WP_Error( 'sb_inv_code', __( 'Skaneeri või kirjuta kood.', 'sasipea-broneering' ), array( 'status' => 400 ) );
		}
		if ( null === $qty ) {
			return new \WP_Error( 'sb_inv_qty', __( 'Kogus peab olema 1 kuni 9999.', 'sasipea-broneering' ), array( 'status' => 400 ) );
		}
		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::t(), ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL
		$line = null;
		foreach ( $rows as $r ) {
			if ( self::same_code( (string) $r['code'], $code ) || self::same_code( (string) $r['gtin'], $code ) || self::same_code( (string) $r['sku'], $code ) ) {
				$line = $r;
				break;
			}
		}
		if ( ! $line ) {
			$p = self::resolve( $code );
			// Sama toode võis enne tulla teise koodiga (triipkood ja tootekood): liidame samale reale.
			foreach ( $rows as $r ) {
				$same_stock = $p['stock_id'] && (int) $r['stock_id'] === $p['stock_id'];
				$same_shop  = $p['woo_product_id'] && (int) $r['woo_product_id'] === $p['woo_product_id'] && (int) $r['woo_variation_id'] === $p['woo_variation_id'];
				if ( $same_stock || $same_shop ) {
					$line = $r;
					break;
				}
			}
		}
		$now = Repo::utc( time() );
		if ( $line ) {
			$new = min( self::MAX_QTY, (int) $line['qty'] + $qty );
			$wpdb->update( self::t(), array( 'qty' => $new, 'updated_at' => $now ), array( 'id' => (int) $line['id'] ) );
			return self::payload( (int) $line['id'], 'added' );
		}
		$wpdb->insert(
			self::t(),
			array(
				'code'             => $code,
				'name'             => mb_substr( $p['name'], 0, 190 ),
				'sku'              => mb_substr( $p['sku'], 0, 100 ),
				'gtin'             => mb_substr( $p['gtin'], 0, 50 ),
				'kind'             => $p['kind'],
				'stock_id'         => $p['stock_id'],
				'woo_product_id'   => $p['woo_product_id'],
				'woo_variation_id' => $p['woo_variation_id'],
				'qty'              => $qty,
				'created_at'       => $now,
				'updated_at'       => $now,
				'created_by'       => get_current_user_id() ?: null,
			)
		);
		return self::payload( (int) $wpdb->insert_id, 'unknown' === $p['kind'] ? 'unknown' : 'new' );
	}

	public static function rest_update( \WP_REST_Request $req ) {
		global $wpdb;
		$id  = (int) $req['id'];
		$set = array();
		if ( null !== $req['qty'] ) {
			$qty = self::parse_qty( (string) $req['qty'] );
			if ( null === $qty ) {
				return new \WP_Error( 'sb_inv_qty', __( 'Kogus peab olema 0 kuni 9999.', 'sasipea-broneering' ), array( 'status' => 400 ) );
			}
			$set['qty'] = $qty;
		}
		if ( null !== $req['name'] ) {
			$set['name'] = mb_substr( trim( sanitize_text_field( (string) $req['name'] ) ), 0, 190 );
		}
		if ( $set ) {
			// updated_at jääb samaks: rea muutmine ei tohi tabelit ümber järjestada.
			$wpdb->update( self::t(), $set, array( 'id' => $id ) );
		}
		return self::payload( $id );
	}

	public static function rest_delete( \WP_REST_Request $req ) {
		global $wpdb;
		$wpdb->delete( self::t(), array( 'id' => (int) $req['id'] ) );
		return self::payload();
	}

	/* ================= Vormid ================= */

	public static function handle_clear(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_inv_clear' );
		$wpdb->query( 'DELETE FROM ' . self::t() ); // phpcs:ignore WordPress.DB.PreparedSQL
		Admin::back( 'sb-inventory', array( 'sb_saved' => null, 'sb_inv' => 'cleared' ) );
	}

	/** Loetud kogused Akadeemia kasutuslao seisuks. Veebipoodi ei muudeta. */
	public static function handle_apply(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_inv_apply' );
		$lines = self::lines();
		if ( ! $lines ) {
			Admin::back( 'sb-inventory', array( 'sb_saved' => null, 'sb_error' => __( 'Tabel on tühi, midagi ei ole lattu kanda.', 'sasipea-broneering' ) ) );
		}
		$stock = array_map( 'intval', array_column( SalonItems::stock(), 'qty', 'id' ) );
		$plan  = self::plan( $lines, $stock, '1' === Admin::post( 'zero_missing' ) );
		$note  = sprintf( /* translators: %s: date */ __( 'Inventuur %s', 'sasipea-broneering' ), wp_date( 'd.m.Y' ) );
		$n     = 0;
		foreach ( $plan['set'] as $sid => $qty ) {
			SalonItems::adjust_to( (int) $sid, (int) $qty, $note );
			++$n;
		}
		foreach ( $plan['zero'] as $sid ) {
			SalonItems::adjust_to( (int) $sid, 0, $note );
			++$n;
		}
		foreach ( $plan['add'] as $l ) {
			// Poe toote hind kuu kokkuvõtte jaoks (ainult lugemine).
			$it    = $l['woo_pid'] && Integrations\Woo::enabled() ? Integrations\Woo::get( $l['woo_pid'], $l['woo_vid'] ) : null;
			$price = is_array( $it ) ? (int) $it['price_cents'] : 0;
			$sid = SalonItems::add_stock( array( 'name' => $l['name'], 'sku' => $l['sku'], 'gtin' => '' !== $l['gtin'] ? $l['gtin'] : ( ctype_digit( $l['code'] ) && strlen( $l['code'] ) >= 8 ? $l['code'] : '' ), 'woo_product_id' => $l['woo_pid'], 'woo_variation_id' => $l['woo_vid'], 'price_cents' => $price ), (int) $l['qty'], $note );
			if ( $sid ) {
				$wpdb->update( self::t(), array( 'stock_id' => $sid, 'kind' => 'stock' ), array( 'id' => (int) $l['id'] ) );
				++$n;
			}
		}
		Admin::back( 'sb-inventory', array( 'sb_saved' => null, 'sb_inv' => 'applied', 'n' => $n, 'skip' => $plan['skip'] ) );
	}

	public static function handle_csv(): void {
		Admin::guard( 'sb_manage_bookings', 'sb_inv_csv' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="inventuur-' . wp_date( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( __( 'Toode', 'sasipea-broneering' ), __( 'Skaneeritud kood', 'sasipea-broneering' ), __( 'Tootekood', 'sasipea-broneering' ), __( 'Triipkood', 'sasipea-broneering' ), __( 'Loetud (tk)', 'sasipea-broneering' ), __( 'Kasutuslaos (tk)', 'sasipea-broneering' ), __( 'Vahe', 'sasipea-broneering' ) ), ';' );
		$lines = self::lines();
		usort( $lines, static fn( $a, $b ) => strcasecmp( $a['name'], $b['name'] ) );
		foreach ( $lines as $l ) {
			$cell = static fn( string $s ): string => preg_match( '/^[=+\-@\t\r]/', $s ) ? "'" . $s : $s; // valemite süstimise vastu
			fputcsv( $out, array( $cell( '' !== $l['name'] ? $l['name'] : __( 'Tundmatu kood', 'sasipea-broneering' ) ), $cell( $l['code'] ), $cell( $l['sku'] ), $cell( $l['gtin'] ), $l['qty'], null === $l['in_stock'] ? '' : $l['in_stock'], null === $l['diff'] ? '' : $l['diff'] ), ';' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/* ================= Leht ================= */

	public static function page(): void {
		echo '<div class="wrap sb-inv">';
		Stock::tabs( 'inventuur' );
		echo '<style>
			.sb-inv .sb-i-card{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:14px 16px;max-width:760px;margin:14px 0}
			.sb-inv .sb-i-scan{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end}
			.sb-inv .sb-i-scan label{display:block;font-weight:600;margin-bottom:2px}
			.sb-inv .sb-i-scan .sb-i-code{flex:1 1 260px}
			.sb-inv .sb-i-scan input{min-height:44px;font-size:17px;box-sizing:border-box}
			.sb-inv #sb-i-code{width:100%}
			.sb-inv #sb-i-n{width:96px}
			.sb-inv .sb-i-scan button{min-height:44px}
			.sb-inv .sb-i-msg{min-height:22px;margin:8px 0 0;font-weight:600}
			.sb-inv .sb-i-msg.is-warn{color:#996800}.sb-inv .sb-i-msg.is-err{color:#b32d2e}.sb-inv .sb-i-msg.is-ok{color:#1a7f37}
			.sb-inv .sb-i-sum{margin:14px 0 6px;font-size:15px}
			.sb-inv table.widefat{max-width:980px}
			.sb-inv .sb-i-num{text-align:right;white-space:nowrap}
			.sb-inv .sb-i-sub{display:block;color:#50575e;font-size:12px}
			.sb-inv td input.sb-i-q{width:84px;min-height:36px;text-align:right}
			.sb-inv td input.sb-i-name{width:100%;min-width:160px;min-height:36px;box-sizing:border-box}
			.sb-inv tr.is-hit td{background:#fff8e1;transition:background .6s}
			.sb-inv .sb-i-plus{color:#1a7f37}.sb-inv .sb-i-minus{color:#b32d2e}
			.sb-inv .sb-i-x{border:0;background:none;color:#b32d2e;cursor:pointer;min-width:36px;min-height:36px;font-size:18px}
			.sb-inv .sb-i-actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:14px 0}
			.sb-inv .sb-i-actions form{display:inline-flex;gap:10px;align-items:center;flex-wrap:wrap}
			@media(max-width:700px){.sb-inv .sb-i-hide{display:none}}
		</style>';
		echo '<h1>' . esc_html__( 'Inventuur', 'sasipea-broneering' ) . '</h1>';
		Admin::notice();
		// phpcs:disable WordPress.Security.NonceVerification
		$inv = isset( $_GET['sb_inv'] ) ? sanitize_key( wp_unslash( $_GET['sb_inv'] ) ) : '';
		if ( 'cleared' === $inv ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Tabel on tühjendatud. Võid alustada uut inventuuri.', 'sasipea-broneering' ) . '</p></div>';
		} elseif ( 'applied' === $inv ) {
			$n    = isset( $_GET['n'] ) ? (int) $_GET['n'] : 0;
			$skip = isset( $_GET['skip'] ) ? (int) $_GET['skip'] : 0;
			/* translators: %d: number of products */
			$msg = sprintf( __( 'Akadeemia kasutuslao seis on uuendatud: muutus %d toodet.', 'sasipea-broneering' ), $n );
			if ( $skip ) {
				/* translators: %d: number of rows */
				$msg .= ' ' . sprintf( __( 'Vahele jäi %d rida (värvid ja nimeta koodid).', 'sasipea-broneering' ), $skip );
			}
			echo '<div class="notice notice-success"><p>' . esc_html( $msg ) . '</p></div>';
		}
		// phpcs:enable
		echo '<p class="description" style="max-width:760px">' . esc_html__( 'Skaneeri tooted triipkoodilugejaga läbi. Iga skaneerimine lisab toote tabelisse, sama toode liidetakse kokku. Kui sama toodet on mitu, kirjuta enne skaneerimist kogus või muuda seda pärast tabelis. Veebipoe laoseisu inventuur ei muuda.', 'sasipea-broneering' ) . '</p>';

		echo '<div class="sb-i-card"><div class="sb-i-scan">';
		echo '<div><label for="sb-i-n">' . esc_html__( 'Mitu tk', 'sasipea-broneering' ) . '</label><input type="number" id="sb-i-n" min="1" max="9999" value="1" inputmode="numeric"></div>';
		echo '<div class="sb-i-code"><label for="sb-i-code">' . esc_html__( 'Triipkood või tootekood', 'sasipea-broneering' ) . '</label><input type="text" id="sb-i-code" autocomplete="off" autocapitalize="off" spellcheck="false" autofocus placeholder="' . esc_attr__( 'skaneeri siia', 'sasipea-broneering' ) . '"></div>';
		echo '<button type="button" class="button button-primary" id="sb-i-add">' . esc_html__( 'Lisa', 'sasipea-broneering' ) . '</button>';
		echo '</div><p class="sb-i-msg" id="sb-i-msg" role="status" aria-live="polite"></p></div>';

		echo '<p class="sb-i-sum" id="sb-i-sum"></p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Toode', 'sasipea-broneering' ) . '</th><th class="sb-i-num">' . esc_html__( 'Loetud (tk)', 'sasipea-broneering' ) . '</th><th class="sb-i-num sb-i-hide">' . esc_html__( 'Kasutuslaos', 'sasipea-broneering' ) . '</th><th class="sb-i-num">' . esc_html__( 'Vahe', 'sasipea-broneering' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Tegevused', 'sasipea-broneering' ) . '</span></th></tr></thead><tbody id="sb-i-rows"><tr><td colspan="5">' . esc_html__( 'Laen…', 'sasipea-broneering' ) . '</td></tr></tbody></table>';

		echo '<div class="sb-i-actions sb-noprint">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="sb-i-apply">';
		wp_nonce_field( 'sb_inv_apply' );
		echo '<input type="hidden" name="action" value="sb_inv_apply"><button class="button button-primary" type="submit">' . esc_html__( 'Kanna Akadeemia kasutuslao seisuks', 'sasipea-broneering' ) . '</button>';
		echo '<label><input type="checkbox" name="zero_missing" value="1"> ' . esc_html__( 'Lugemata kasutuslao tooted pane nulli', 'sasipea-broneering' ) . '</label></form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'sb_inv_csv' );
		echo '<input type="hidden" name="action" value="sb_inv_csv"><button class="button" type="submit">' . esc_html__( 'Laadi tabel alla (Excel)', 'sasipea-broneering' ) . '</button></form>';
		echo '<button class="button" type="button" onclick="window.print()">' . esc_html__( 'Prindi', 'sasipea-broneering' ) . '</button>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="sb-i-clear">';
		wp_nonce_field( 'sb_inv_clear' );
		echo '<input type="hidden" name="action" value="sb_inv_clear"><button class="button button-link-delete" type="submit">' . esc_html__( 'Tühjenda tabel ja alusta uut', 'sasipea-broneering' ) . '</button></form>';
		echo '</div>';
		echo '<p class="description" style="max-width:760px">' . esc_html__( 'Lattu kandmine paneb loetud tooted Akadeemia kasutuslattu loetud kogusega. Uued tooted lisatakse, värvid (grammides) ja nimeta koodid jäävad vahele.', 'sasipea-broneering' ) . '</p>';

		$cfg = array(
			'rest'  => esc_url_raw( rest_url( 'sasipea/v1/admin/inventory' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
			't'     => array(
				'empty'    => __( 'Tabel on tühi. Skaneeri esimene toode.', 'sasipea-broneering' ),
				'unknown'  => __( 'Tundmatu kood', 'sasipea-broneering' ),
				'nameit'   => __( 'kirjuta toote nimi', 'sasipea-broneering' ),
				'added'    => __( 'Liidetud: %1$s, kokku %2$s tk', 'sasipea-broneering' ),
				'new'      => __( 'Lisatud: %1$s, %2$s tk', 'sasipea-broneering' ),
				'unk'      => __( 'Koodi %s ei leitud laost ega poest. Rida on lisatud, kirjuta sellele nimi.', 'sasipea-broneering' ),
				'fail'     => __( 'Salvestamine ebaõnnestus. Proovi uuesti.', 'sasipea-broneering' ),
				'qty'      => __( 'Kogus peab olema 1 kuni 9999.', 'sasipea-broneering' ),
				'sum'      => __( 'Tabelis on %1$s toodet, kokku %2$s tk.', 'sasipea-broneering' ),
				'del'      => __( 'Eemalda rida', 'sasipea-broneering' ),
				'delask'   => __( 'Eemaldan tabelist: %s. Kas jätkan?', 'sasipea-broneering' ),
				'color'    => __( 'värv, värvilaos grammides', 'sasipea-broneering' ),
				'notin'    => __( 'pole kasutuslaos', 'sasipea-broneering' ),
				'applyask' => __( 'Kannan loetud kogused Akadeemia kasutuslao seisuks. Veebipoe laoseis ei muutu. Kas jätkan?', 'sasipea-broneering' ),
				'zeroask'  => __( 'NB! Kõik kasutuslao tooted, mida tabelis ei ole, lähevad nulli.', 'sasipea-broneering' ),
				'clearask' => __( 'Tühjendan kogu tabeli. Loetud kogused kaovad. Kas jätkan?', 'sasipea-broneering' ),
				'qlabel'   => __( 'Loetud kogus', 'sasipea-broneering' ),
			),
		);
		echo '<script>(function(){var C=' . wp_json_encode( $cfg ) . ';' . <<<'JS'
var T=C.t,code=document.getElementById('sb-i-code'),n=document.getElementById('sb-i-n'),btn=document.getElementById('sb-i-add'),msg=document.getElementById('sb-i-msg'),rows=document.getElementById('sb-i-rows'),sum=document.getElementById('sb-i-sum'),busy=false,queue=[];
function fmt(s,a,b){return s.replace('%1$s',a).replace('%2$s',b).replace('%s',a);}
function say(t,cls){msg.textContent=t;msg.className='sb-i-msg'+(cls?' is-'+cls:'');}
function api(method,path,body){return fetch(C.rest+path,{method:method,credentials:'same-origin',headers:{'X-WP-Nonce':C.nonce,'Content-Type':'application/json'},body:body?JSON.stringify(body):undefined}).then(function(r){return r.json().then(function(j){if(!r.ok)throw j;return j;});});}
function el(tag,cls,text){var e=document.createElement(tag);if(cls)e.className=cls;if(text!==undefined)e.textContent=text;return e;}
function draw(d){rows.textContent='';sum.textContent=d.rows?fmt(T.sum,d.rows,d.total):'';
if(!d.lines.length){var tr=el('tr'),td=el('td','',T.empty);td.colSpan=5;tr.appendChild(td);rows.appendChild(tr);return;}
d.lines.forEach(function(l){var tr=el('tr',l.id===d.hit?'is-hit':''),td=el('td');
if(l.name){td.appendChild(el('strong','',l.name));}else{var ni=el('input','sb-i-name');ni.type='text';ni.placeholder=T.unknown+': '+T.nameit;ni.setAttribute('aria-label',T.nameit);ni.addEventListener('change',function(){if(ni.value.trim())api('PATCH','/'+l.id,{name:ni.value.trim()}).then(draw).catch(function(){say(T.fail,'err');});});td.appendChild(ni);}
var sub=[l.code];if(l.sku&&l.sku!==l.code)sub.push(l.sku);if(l.gtin&&l.gtin!==l.code)sub.push(l.gtin);if(l.kind==='color')sub.push(T.color);td.appendChild(el('span','sb-i-sub',sub.join(' · ')));tr.appendChild(td);
var tq=el('td','sb-i-num'),q=el('input','sb-i-q');q.type='number';q.min=0;q.max=9999;q.value=l.qty;q.inputMode='numeric';q.setAttribute('aria-label',T.qlabel+': '+(l.name||l.code));q.addEventListener('change',function(){var v=parseInt(q.value,10);if(!(v>=0&&v<=9999)){q.value=l.qty;return;}api('PATCH','/'+l.id,{qty:v}).then(function(j){j.hit=null;draw(j);}).catch(function(){say(T.fail,'err');q.value=l.qty;});});q.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();q.blur();code.focus();}});tq.appendChild(q);tr.appendChild(tq);
tr.appendChild(el('td','sb-i-num sb-i-hide',l.in_stock===null?(l.kind==='color'?'':T.notin):l.in_stock+' tk'));
var dv=el('td','sb-i-num',l.diff===null?'':(l.diff>0?'+'+l.diff:String(l.diff)));if(l.diff>0)dv.className+=' sb-i-plus';if(l.diff<0)dv.className+=' sb-i-minus';tr.appendChild(dv);
var tx=el('td','sb-i-num'),x=el('button','sb-i-x','×');x.type='button';x.title=T.del;x.setAttribute('aria-label',T.del+': '+(l.name||l.code));x.addEventListener('click',function(){if(!window.confirm(fmt(T.delask,l.name||l.code)))return;api('DELETE','/'+l.id).then(draw).catch(function(){say(T.fail,'err');});});tx.appendChild(x);tr.appendChild(tx);
rows.appendChild(tr);});}
function next(){if(busy||!queue.length)return;busy=true;var job=queue.shift();api('POST','/scan',job).then(function(d){var l=d.lines.filter(function(x){return x.id===d.hit;})[0];if(d.note==='unknown'){say(fmt(T.unk,job.code),'warn');}else if(l){say(fmt(d.note==='added'?T.added:T.new,l.name||l.code,l.qty),'ok');}draw(d);}).catch(function(e){say((e&&e.message)||T.fail,'err');}).then(function(){busy=false;next();});}
function add(){var c=code.value.trim(),k=parseInt(n.value,10);if(c.length<2){code.focus();return;}if(!(k>=1&&k<=9999)){say(T.qty,'err');n.focus();return;}queue.push({code:c,qty:k});code.value='';n.value=1;code.focus();next();}
code.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();add();}});
n.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();code.focus();}});
btn.addEventListener('click',add);
document.getElementById('sb-i-apply').addEventListener('submit',function(e){var z=this.querySelector('[name=zero_missing]').checked;if(!window.confirm(T.applyask+(z?'\n\n'+T.zeroask:'')))e.preventDefault();});
document.getElementById('sb-i-clear').addEventListener('submit',function(e){if(!window.confirm(T.clearask))e.preventDefault();});
api('GET','').then(draw).catch(function(){say(T.fail,'err');});
JS
			. '})();</script>';
		echo '</div>';
	}
}
