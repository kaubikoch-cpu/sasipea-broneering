<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

/**
 * Kassa: broneering (või müük ilma broneeringuta) viiakse arvele, lisatakse materjal ja tooted
 * ning makse lõpetatakse valitud makseviisiga. Arve = rida tabelis sb_payments (status open|paid).
 */
final class Kassa {

	public const METHODS = array(
		'cash'     => 'Sularaha',
		'card'     => 'Kaart',
		'transfer' => 'Ülekanne',
		'gift'     => 'Kinkekaart',
	);

	public static function init(): void {
		foreach ( array( 'new', 'add', 'remove', 'service', 'pay', 'reopen', 'delete', 'mail', 'client', 'meta', 'staff', 'row_staff', 'gift', 'gift_retry', 'gift_pdf', 'open_day', 'close_day', 'reopen_day', 'move', 'move_delete', 'month_csv' ) as $a ) {
			add_action( 'admin_post_sb_kassa_' . $a, array( self::class, 'handle_' . $a ) );
		}
	}

	private static function t( string $n ): string {
		return Install::table( $n );
	}

	/* ================= Puhas arvutus (testitav) ================= */

	/** Arve summa: teenuse hind + müügiread. */
	public static function total( int $service_cents, array $sales ): int {
		return max( 0, $service_cents ) + array_sum( array_map( static fn( $s ) => (int) $s['total_cents'], $sales ) );
	}

	/**
	 * Päeva kokkuvõte makseviiside kaupa.
	 *
	 * @param list<array{method:string,total_cents:int|string}> $payments
	 * @return array{methods: array<string,int>, count:int, total:int}
	 */
	public static function summarize( array $payments ): array {
		$out = array( 'methods' => array_fill_keys( array_keys( self::METHODS ), 0 ), 'count' => 0, 'total' => 0 );
		foreach ( $payments as $p ) {
			foreach ( self::split( $p ) as $m => $cents ) {
				$out['methods'][ $m ] += $cents;
			}
			$out['total'] += (int) $p['total_cents'];
			++$out['count'];
		}
		return $out;
	}

	/**
	 * Päevalõpu aruande arvud. Puhas funktsioon (testitav).
	 * Iga makseviisi kohta summa ja tehingute arv (jagatud makse läheb igasse kasutatud makseviisi),
	 * lisaks käive liigiti: teenused, tooted, materjal. Müüdud kinkekaardid (giftcard) on ettemaks, mitte käive.
	 *
	 * @param list<array> $payments makstud arved
	 * @param list<array{kind:string,total_cents:int|string}> $sales nende arvete müügiread
	 * @return array{methods: array<string,int>, counts: array<string,int>, count:int, total:int, kinds: array<string,int>}
	 */
	public static function day_report( array $payments, array $sales ): array {
		$out           = self::summarize( $payments );
		$out['counts'] = array_fill_keys( array_keys( self::METHODS ), 0 );
		$out['kinds']  = array( 'service' => 0, 'product' => 0, 'material' => 0, 'giftcard' => 0 );
		foreach ( $payments as $p ) {
			foreach ( self::split( $p ) as $m => $cents ) {
				++$out['counts'][ $m ];
			}
			$out['kinds']['service'] += (int) ( $p['service_cents'] ?? 0 );
		}
		foreach ( $sales as $s ) {
			$kind = (string) ( $s['kind'] ?? '' );
			$out['kinds'][ in_array( $kind, array( 'material', 'giftcard' ), true ) ? $kind : 'product' ] += (int) $s['total_cents'];
		}
		return $out;
	}

	/**
	 * Kassa kuuaruande arvud päevade kaupa. Puhas funktsioon (testitav).
	 * Käive jaguneb liigiti: teenused, materjal, oma tooted ja veebipoe laost müüdud tooted
	 * (need on veebipoe tellimused ehk teise ettevõtte käive, raha laekub aga siinsesse kassasse).
	 *
	 * @param list<array> $payments makstud arved, igal 'id' ja 'day' (kohalik kuupäev Y-m-d)
	 * @param list<array> $sales    nende arvete müügiread (payment_id, kind, total_cents, woo_order_id, woo_product_id)
	 * @param list<array> $moves    kassa liikumised (day, kind in|out, amount_cents)
	 * @return array{days: array<string,array<string,int>>, total: array<string,int>}
	 */
	public static function month_report( array $payments, array $sales, array $moves = array() ): array {
		$zero = array( 'count' => 0, 'service' => 0, 'material' => 0, 'product' => 0, 'shop' => 0, 'giftcard' => 0, 'cash' => 0, 'card' => 0, 'transfer' => 0, 'gift' => 0, 'total' => 0, 'in' => 0, 'out' => 0 );
		$days = array();
		$of   = array();
		foreach ( $payments as $p ) {
			$day = (string) $p['day'];
			$days[ $day ] ??= $zero;
			$of[ (int) $p['id'] ] = $day;
			++$days[ $day ]['count'];
			$days[ $day ]['service'] += (int) ( $p['service_cents'] ?? 0 );
			$days[ $day ]['total']   += (int) $p['total_cents'];
			foreach ( self::split( $p ) as $m => $cents ) {
				$days[ $day ][ $m ] += $cents;
			}
		}
		foreach ( $sales as $s ) {
			$day = $of[ (int) ( $s['payment_id'] ?? 0 ) ] ?? null;
			if ( null === $day ) {
				continue;
			}
			if ( in_array( $s['kind'] ?? '', array( 'material', 'giftcard' ), true ) ) {
				$k = (string) $s['kind'];
			} else {
				$k = ( ! empty( $s['woo_order_id'] ) || ! empty( $s['woo_product_id'] ) ) ? 'shop' : 'product';
			}
			$days[ $day ][ $k ] += (int) $s['total_cents'];
		}
		foreach ( $moves as $mv ) {
			$day = (string) $mv['day'];
			$days[ $day ] ??= $zero;
			$days[ $day ][ 'out' === ( $mv['kind'] ?? '' ) ? 'out' : 'in' ] += max( 0, (int) $mv['amount_cents'] );
		}
		ksort( $days );
		$total = $zero;
		foreach ( $days as $d ) {
			foreach ( $d as $k => $v ) {
				$total[ $k ] += $v;
			}
		}
		return array( 'days' => $days, 'total' => $total );
	}

	/**
	 * Sularaha seis kassas. Puhas funktsioon (testitav).
	 * Peab kassas olema = vahetusraha päeva algul + sularahamüük + sissemaksed − väljamaksed.
	 *
	 * @param list<array{kind:string,amount_cents:int|string}> $moves kassa liikumised (kind: in või out)
	 * @return array{float:int, sales:int, in:int, out:int, expected:int}
	 */
	public static function cash_state( int $float, int $cash_sales, array $moves ): array {
		$in  = 0;
		$out = 0;
		foreach ( $moves as $m ) {
			if ( 'out' === ( $m['kind'] ?? '' ) ) {
				$out += max( 0, (int) $m['amount_cents'] );
			} else {
				$in += max( 0, (int) $m['amount_cents'] );
			}
		}
		return array( 'float' => $float, 'sales' => $cash_sales, 'in' => $in, 'out' => $out, 'expected' => $float + $cash_sales + $in - $out );
	}

	/** Vahe märgiga: "+2,50 €", "−3,90 €" või "klapib". */
	public static function diff_label( int $cents ): string {
		if ( 0 === $cents ) {
			return __( 'klapib', 'sasipea-broneering' );
		}
		return ( $cents > 0 ? '+' : '−' ) . Settings::money( abs( $cents ) );
	}

	/* ================= Kassapäev: avamine, liikumised, sulgemine ================= */

	private static function today(): string {
		return ( new \DateTimeImmutable( 'now', Settings::tz() ) )->format( 'Y-m-d' );
	}

	/** Kassapäeva rida (avamine ja sulgemine) või null, kui kassat sel päeval avatud ega suletud ei ole. */
	public static function cash_day( string $day ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'cash_days' ) . ' WHERE day = %s', $day ), ARRAY_A );
		return $r ?: null;
	}

	/** @return list<array> */
	public static function cash_moves( string $day ): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'cash_moves' ) . ' WHERE day = %s ORDER BY id', $day ), ARRAY_A );
	}

	/** Viimati suletud kassas loetud sularaha: pakutakse järgmise päeva vahetusrahaks. */
	private static function last_counted( string $day ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT counted_cents FROM ' . self::t( 'cash_days' ) . ' WHERE day < %s AND closed_at IS NOT NULL ORDER BY day DESC LIMIT 1', $day ) );
	}

	/** Päeva sularahamüük ja kaardimüük makstud arvetelt. */
	private static function day_methods( string $day ): array {
		global $wpdb;
		[ $from, $to ] = Repo::day_bounds( $day );
		$paid = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'payments' ) . " WHERE status = 'paid' AND paid_at >= %s AND paid_at < %s", Repo::utc( $from ), Repo::utc( $to ) ), ARRAY_A );
		return self::summarize( $paid )['methods'];
	}

	/** Nimed valikusse: juuksuriõpilased ja töölaua kasutajad. Nime võib ka ise kirjutada. */
	private static function name_field( string $label, string $id ): string {
		static $names = null;
		if ( null === $names ) {
			$names = array_column( Repo::staff_list( false ), 'name' );
			foreach ( get_users( array( 'capability' => 'sb_manage_bookings' ) ) as $u ) {
				if ( ! Kiosk::is_kiosk( $u ) ) {
					$names[] = $u->display_name;
				}
			}
			$names = array_values( array_unique( array_filter( array_map( 'trim', $names ) ) ) );
		}
		$me   = wp_get_current_user();
		$mine = Kiosk::is_kiosk() ? '' : (string) $me->display_name;
		$html = '<label>' . esc_html( $label ) . '<input name="who" list="' . esc_attr( $id ) . '" value="' . esc_attr( $mine ) . '" required maxlength="100" autocomplete="off" placeholder="' . esc_attr__( 'vali või kirjuta nimi', 'sasipea-broneering' ) . '"><datalist id="' . esc_attr( $id ) . '">';
		foreach ( $names as $n ) {
			$html .= '<option value="' . esc_attr( $n ) . '">';
		}
		return $html . '</datalist></label>';
	}

	/** Kas tänane kassa on avamata (kassat ei ole täna avatud ega suletud). */
	private static function needs_opening(): bool {
		return null === self::cash_day( self::today() );
	}

	/**
	 * Pop-up "Kassa on avamata": avaneb kassa lehel ise ja seda ei saa kinni panna enne, kui
	 * vahetusraha on loetud ja kassa avatud. $arve: arve, mille juurde pärast avamist tagasi minna.
	 */
	private static function open_dialog( int $arve = 0 ): void {
		$day = self::today();
		echo '<dialog class="sb-k-dialog" id="sb-k-open" aria-labelledby="sb-k-open-title"><h2 id="sb-k-open-title">' . esc_html__( 'Kassa on avamata', 'sasipea-broneering' ) . '</h2><p>' . esc_html__( 'Loe kassas olev vahetusraha üle ja ava kassa oma nimega. Enne seda kassat kasutada ei saa.', 'sasipea-broneering' ) . '</p>';
		self::form_open( 'open_day', 'sb-k-dialog-form' );
		echo '<input type="hidden" name="day" value="' . esc_attr( $day ) . '"><input type="hidden" name="arve" value="' . (int) $arve . '">' . self::name_field( __( 'Kassa avab', 'sasipea-broneering' ), 'sb-k-names' ); // phpcs:ignore WordPress.Security.EscapeOutput -- name_field() escape'ib ise.
		echo '<label>' . esc_html__( 'Loetud vahetusraha kassas (€)', 'sasipea-broneering' ) . '<input name="float" inputmode="decimal" required autocomplete="off" value="' . esc_attr( number_format( self::last_counted( $day ) / 100, 2, ',', '' ) ) . '"></label>';
		echo '<button class="button button-primary" type="submit">' . esc_html__( 'Ava kassa', 'sasipea-broneering' ) . '</button></form>';
		echo '<p class="sb-k-dialog-foot"><a href="' . esc_url( Admin::url( 'sb-planner' ) ) . '">' . esc_html__( 'Tagasi päevaplaani', 'sasipea-broneering' ) . '</a></p></dialog>';
		// Esc ei sulge akent: kassa peab olema avatud. Brauser võib teise Esc-i peale akna siiski sulgeda, siis avatakse see kohe uuesti.
		echo "<script>(function(){var d=document.getElementById('sb-k-open');if(!d||!d.showModal)return;d.addEventListener('cancel',function(e){e.preventDefault();});d.addEventListener('close',function(){if(!d.open)d.showModal();});d.showModal();var i=d.querySelector('input[name=who]');if(i&&!i.value)i.focus();else{i=d.querySelector('input[name=float]');i.focus();i.select();}})();</script>";
	}

	/** Kassa päeva vaate kast: avamine, liikumised ja tee päeva lõppu. */
	private static function cash_box( string $day ): void {
		$cd    = self::cash_day( $day );
		$today = self::today() === $day;
		$m     = static fn( int $c ): string => esc_html( Settings::money( $c ) );
		echo '<div class="sb-k-card sb-k-cash" id="sb-k-cashbox">';
		if ( ! $cd ) {
			if ( ! $today ) {
				echo '<p style="margin:0">' . esc_html__( 'Sellel päeval kassat ei avatud.', 'sasipea-broneering' ) . '</p></div>';
				return;
			}
			echo '<h2>' . esc_html__( 'Kassa on avamata', 'sasipea-broneering' ) . '</h2><p style="margin:0">' . esc_html__( 'Enne kassa kasutamist loe vahetusraha üle ja ava kassa.', 'sasipea-broneering' ) . ' <button class="button button-primary" type="button" onclick="document.getElementById(\'sb-k-open\').showModal()">' . esc_html__( 'Ava kassa', 'sasipea-broneering' ) . '</button></p></div>';
			return;
		}
		$moves = self::cash_moves( $day );
		$st    = self::cash_state( (int) $cd['float_cents'], self::day_methods( $day )['cash'], $moves );
		$opened = $cd['opened_at'] ? sprintf( /* translators: 1: name, 2: time, 3: amount */ __( 'Kassa avas %1$s kell %2$s, vahetusraha %3$s.', 'sasipea-broneering' ), $cd['opened_name'], Format::local( $cd['opened_at'] )->format( 'H:i' ), Settings::money( (int) $cd['float_cents'] ) ) : '';
		if ( $cd['closed_at'] ) {
			echo '<h2>' . esc_html__( 'Kassa on suletud', 'sasipea-broneering' ) . '</h2><p>' . esc_html( trim( $opened . ' ' . sprintf( /* translators: 1: name, 2: time, 3: amount, 4: difference */ __( 'Kassa sulges %1$s kell %2$s, loetud sularaha %3$s (vahe: %4$s).', 'sasipea-broneering' ), $cd['closed_name'], Format::local( $cd['closed_at'] )->format( 'H:i' ), Settings::money( (int) $cd['counted_cents'] ), self::diff_label( (int) $cd['counted_cents'] - (int) $cd['expected_cents'] ) ) ) ) . '</p>';
			echo '<p class="sb-noprint"><a class="button" href="' . esc_url( Admin::url( 'sb-kassa&day=' . $day . '&aruanne=1' ) ) . '">' . esc_html__( 'Vaata päevalõpu aruannet', 'sasipea-broneering' ) . '</a></p>';
			self::form_open( 'reopen_day', 'sb-noprint' );
			echo '<input type="hidden" name="day" value="' . esc_attr( $day ) . '"><button class="button button-link-delete" type="submit" onclick="return window.confirm(this.getAttribute(\'data-confirm\'))" data-confirm="' . esc_attr__( 'Avan kassa uuesti? Sulgemise andmed (loetud sularaha ja sulgeja) kustutatakse ja päev tuleb uuesti sulgeda.', 'sasipea-broneering' ) . '">' . esc_html__( 'Ava kassa uuesti', 'sasipea-broneering' ) . '</button></form></div>';
			return;
		}
		echo '<h2>' . esc_html__( 'Kassa on avatud', 'sasipea-broneering' ) . '</h2><p>' . esc_html( $opened ) . ' ' . esc_html__( 'Sularaha peab praegu kassas olema:', 'sasipea-broneering' ) . ' <strong>' . $m( $st['expected'] ) . '</strong></p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<h3>' . esc_html__( 'Sissemakse või väljamakse', 'sasipea-broneering' ) . '</h3>';
		self::form_open( 'move', 'sb-k-add sb-noprint' );
		echo '<input type="hidden" name="day" value="' . esc_attr( $day ) . '"><label>' . esc_html__( 'Liik', 'sasipea-broneering' ) . '<select name="kind"><option value="out">' . esc_html__( 'Väljamakse (raha kassast välja)', 'sasipea-broneering' ) . '</option><option value="in">' . esc_html__( 'Sissemakse (raha kassasse)', 'sasipea-broneering' ) . '</option></select></label>';
		echo '<label>' . esc_html__( 'Summa (€)', 'sasipea-broneering' ) . '<input name="amount" inputmode="decimal" style="width:110px" required></label><label style="flex:1 1 200px">' . esc_html__( 'Selgitus', 'sasipea-broneering' ) . '<input name="reason" required maxlength="190" placeholder="' . esc_attr__( 'nt vahetusraha, kohv, raha panka', 'sasipea-broneering' ) . '"></label>' . self::name_field( __( 'Kes tegi', 'sasipea-broneering' ), 'sb-k-names2' ) . '<button class="button" type="submit">' . esc_html__( 'Lisa', 'sasipea-broneering' ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
		self::moves_table( $moves, true );
		echo '<p class="sb-noprint" style="margin-bottom:0"><a class="button button-primary" href="' . esc_url( Admin::url( 'sb-kassa&day=' . $day . '&aruanne=1' ) ) . '#sb-k-close">' . esc_html__( 'Päeva lõpp: loe raha ja sulge kassa', 'sasipea-broneering' ) . '</a></p></div>';
	}

	/** Kassa liikumiste tabel. */
	private static function moves_table( array $moves, bool $can_delete ): void {
		if ( ! $moves ) {
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Kell', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Liik', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Selgitus', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Kes tegi', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Summa', 'sasipea-broneering' ) . '</th>' . ( $can_delete ? '<th class="sb-noprint"></th>' : '' ) . '</tr></thead><tbody>';
		foreach ( $moves as $mv ) {
			$out = 'out' === $mv['kind'];
			echo '<tr><td>' . esc_html( Format::local( $mv['created_at'] )->format( 'H:i' ) ) . '</td><td>' . esc_html( $out ? __( 'väljamakse', 'sasipea-broneering' ) : __( 'sissemakse', 'sasipea-broneering' ) ) . '</td><td>' . esc_html( $mv['reason'] ) . '</td><td>' . esc_html( $mv['name'] ) . '</td><td class="num">' . esc_html( ( $out ? '−' : '+' ) . Settings::money( (int) $mv['amount_cents'] ) ) . '</td>';
			if ( $can_delete ) {
				echo '<td class="num sb-noprint">';
				self::form_open( 'move_delete', 'sb-inline' );
				echo '<input type="hidden" name="id" value="' . (int) $mv['id'] . '"><button class="button button-small button-link-delete" type="submit">' . esc_html__( 'Eemalda', 'sasipea-broneering' ) . '</button></form></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	private static function day_from_post(): string {
		$d = Admin::post( 'day' );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? $d : self::today();
	}

	public static function handle_open_day(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_open_day' );
		$day   = self::day_from_post();
		$who   = mb_substr( Admin::post( 'who' ), 0, 100 );
		$float = self::parse_money( Admin::post( 'float' ) );
		$args  = array( 'sb_saved' => null, 'day' => $day );
		if ( '' === $who || null === $float ) {
			$args['sb_error'] = __( 'Kirjuta kassa avaja nimi ja vahetusraha summa.', 'sasipea-broneering' );
		} elseif ( self::cash_day( $day ) ) {
			$args['sb_error'] = __( 'Kassa on sellel päeval juba avatud.', 'sasipea-broneering' );
		} else {
			$wpdb->insert( self::t( 'cash_days' ), array( 'day' => $day, 'float_cents' => $float, 'opened_at' => Repo::utc( time() ), 'opened_name' => $who, 'opened_by' => get_current_user_id() ?: null ) );
		}
		if ( (int) Admin::post( 'arve' ) > 0 ) {
			// Kassa avati arve lehelt: tagasi sama arve juurde.
			$args = array( 'sb_saved' => null, 'arve' => (int) Admin::post( 'arve' ) ) + ( isset( $args['sb_error'] ) ? array( 'sb_error' => $args['sb_error'] ) : array() );
		}
		Admin::back( 'sb-kassa', $args );
	}

	public static function handle_move(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_move' );
		$day    = self::day_from_post();
		$cd     = self::cash_day( $day );
		$amount = self::parse_money( Admin::post( 'amount' ) );
		$who    = mb_substr( Admin::post( 'who' ), 0, 100 );
		$reason = mb_substr( Admin::post( 'reason' ), 0, 190 );
		$args   = array( 'sb_saved' => null, 'day' => $day );
		if ( ! $cd || $cd['closed_at'] ) {
			$args['sb_error'] = __( 'Liikumisi saab lisada ainult avatud kassasse.', 'sasipea-broneering' );
		} elseif ( ! $amount || '' === $who || '' === $reason ) {
			$args['sb_error'] = __( 'Kirjuta summa, selgitus ja nimi.', 'sasipea-broneering' );
		} else {
			$wpdb->insert( self::t( 'cash_moves' ), array( 'day' => $day, 'kind' => 'in' === Admin::post( 'kind' ) ? 'in' : 'out', 'amount_cents' => $amount, 'reason' => $reason, 'name' => $who, 'created_at' => Repo::utc( time() ), 'created_by' => get_current_user_id() ?: null ) );
		}
		Admin::back( 'sb-kassa', $args );
	}

	public static function handle_move_delete(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_move_delete' );
		$mv = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'cash_moves' ) . ' WHERE id = %d', (int) Admin::post( 'id' ) ), ARRAY_A );
		if ( ! $mv ) {
			Admin::back( 'sb-kassa', array( 'sb_saved' => null ) );
		}
		$cd   = self::cash_day( (string) $mv['day'] );
		$args = array( 'sb_saved' => null, 'day' => (string) $mv['day'] );
		if ( $cd && $cd['closed_at'] ) {
			$args['sb_error'] = __( 'Kassa on suletud, liikumist eemaldada ei saa.', 'sasipea-broneering' );
		} else {
			$wpdb->delete( self::t( 'cash_moves' ), array( 'id' => (int) $mv['id'] ) );
		}
		Admin::back( 'sb-kassa', $args );
	}

	/** Päeva lõpp: loetud sularaha ja terminali summa kinnitatakse ning kassa suletakse. */
	public static function handle_close_day(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_close_day' );
		$day     = self::day_from_post();
		$cd      = self::cash_day( $day );
		$who     = mb_substr( Admin::post( 'who' ), 0, 100 );
		$counted = self::parse_money( Admin::post( 'counted' ) );
		$term    = '' === Admin::post( 'terminal' ) ? null : self::parse_money( Admin::post( 'terminal' ) );
		$args    = array( 'sb_saved' => null, 'day' => $day, 'aruanne' => 1 );
		if ( $cd && $cd['closed_at'] ) {
			$args['sb_error'] = __( 'Kassa on sellel päeval juba suletud.', 'sasipea-broneering' );
		} elseif ( '' === $who || null === $counted || ( '' !== Admin::post( 'terminal' ) && null === $term ) ) {
			$args['sb_error'] = __( 'Kirjuta loetud sularaha summa ja kassa sulgeja nimi.', 'sasipea-broneering' );
		} else {
			$methods = self::day_methods( $day );
			$st      = self::cash_state( (int) ( $cd['float_cents'] ?? 0 ), $methods['cash'], self::cash_moves( $day ) );
			$data    = array( 'closed_at' => Repo::utc( time() ), 'closed_name' => $who, 'closed_by' => get_current_user_id() ?: null, 'counted_cents' => $counted, 'expected_cents' => $st['expected'], 'terminal_cents' => $term, 'card_cents' => $methods['card'], 'note' => mb_substr( Admin::post( 'note' ), 0, 500 ) );
			if ( $cd ) {
				$wpdb->update( self::t( 'cash_days' ), $data, array( 'id' => (int) $cd['id'] ) );
			} else {
				// Kassat ei avatud (nt varasem päev): suletakse ilma avamise andmeteta.
				$wpdb->insert( self::t( 'cash_days' ), array( 'day' => $day, 'float_cents' => 0 ) + $data );
			}
		}
		Admin::back( 'sb-kassa', $args );
	}

	public static function handle_reopen_day(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_reopen_day' );
		$day = self::day_from_post();
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'cash_days' ) . ' SET closed_at = NULL, closed_name = NULL, closed_by = NULL, counted_cents = NULL, expected_cents = NULL, terminal_cents = NULL, card_cents = NULL WHERE day = %s', $day ) );
		Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'day' => $day ) );
	}

	/**
	 * Ühe makse jaotus makseviiside kaupa. Jagatud makse osad on veergudes cash_cents, card_cents ja
	 * transfer_cents; vanematel maksetel on ainult makseviis ja kogusumma.
	 *
	 * @return array<string,int> ainult nullist suuremad osad
	 */
	public static function split( array $p ): array {
		$out = array();
		foreach ( array_keys( self::METHODS ) as $m ) {
			if ( (int) ( $p[ $m . '_cents' ] ?? 0 ) > 0 ) {
				$out[ $m ] = (int) $p[ $m . '_cents' ];
			}
		}
		if ( ! $out && (int) ( $p['total_cents'] ?? 0 ) > 0 ) {
			$out[ isset( self::METHODS[ $p['method'] ?? '' ] ) ? $p['method'] : 'cash' ] = (int) $p['total_cents'];
		}
		return $out;
	}

	/** Makseviis sõnadega: "kaart" või jagatud makse korral "sularaha 10 €, kaart 10 €, ülekanne 30 €". */
	public static function method_label( array $p ): string {
		$parts = self::split( $p );
		if ( count( $parts ) <= 1 ) {
			$m = $parts ? (string) array_key_first( $parts ) : (string) ( $p['method'] ?? '' );
			return mb_strtolower( self::METHODS[ $m ] ?? '' );
		}
		$out = array();
		foreach ( $parts as $m => $cents ) {
			$out[] = mb_strtolower( self::METHODS[ $m ] ) . ' ' . Settings::money( $cents );
		}
		return implode( ', ', $out );
	}

	/**
	 * Kontrollib makse osad kogusumma vastu. Tühi väli on 0. Sularaha real on summa, mille klient
	 * tegelikult andis: kui kokku tuleb rohkem kui arve, on ülejääk tagasi antav raha ja sularahana
	 * läheb kirja ainult arve katmiseks kulunud osa.
	 *
	 * @param array<string,string> $raw makseviis => sisestatud summa eurodes
	 * @return array{parts: array<string,int>, method: string, given: ?int, change: int}|string viga tekstina
	 */
	public static function settle( int $total, array $raw ) {
		$parts = array();
		foreach ( array_keys( self::METHODS ) as $m ) {
			$v = trim( (string) ( $raw[ $m ] ?? '' ) );
			$c = '' === $v ? 0 : self::parse_money( $v );
			if ( null === $c ) {
				/* translators: %s: payment method */
				return sprintf( __( '%s: summa ei ole korrektne.', 'sasipea-broneering' ), self::METHODS[ $m ] );
			}
			$parts[ $m ] = $c;
		}
		$sum = array_sum( $parts );
		if ( $sum < $total ) {
			/* translators: %s: amount */
			return sprintf( __( 'Maksta on veel %s. Jaga kogu summa makseviiside vahel ära.', 'sasipea-broneering' ), Settings::money( $total - $sum ) );
		}
		// Ülejääk on kliendile tagasi antav raha ja seda saab anda ainult sularahast.
		$change = $sum - $total;
		if ( $change > $parts['cash'] ) {
			/* translators: %s: amount */
			return sprintf( __( 'Kaardi, ülekande ja kinkekaardiga on makstud %s rohkem kui arve summa. Tagasi saab anda ainult sularaha.', 'sasipea-broneering' ), Settings::money( $change - $parts['cash'] ) );
		}
		$given          = $parts['cash'];
		$parts['cash'] -= $change;
		$used           = array_keys( array_filter( $parts ) );
		$method         = count( $used ) > 1 ? 'mixed' : ( $used[0] ?? 'cash' );
		return array( 'parts' => $parts, 'method' => $method, 'given' => $change > 0 ? $given : null, 'change' => $change );
	}

	/** "12,5" või "12.50" eurodes -> sendid; vigane sisend annab null. */
	public static function parse_money( string $s ): ?int {
		$s = str_replace( array( ' ', '€', ',' ), array( '', '', '.' ), trim( $s ) );
		if ( '' === $s || ! is_numeric( $s ) || (float) $s < 0 || (float) $s > 100000 ) {
			return null;
		}
		return (int) round( (float) $s * 100 );
	}

	/* ================= Andmed ================= */

	public static function ticket( int $id ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'payments' ) . ' WHERE id = %d', $id ), ARRAY_A );
		return $r ?: null;
	}

	/**
	 * Broneeringud, mille arve on makstud (päevaplaanis näidatakse neid matimalt).
	 *
	 * @param list<int> $booking_ids
	 * @return list<int>
	 */
	public static function paid_booking_ids( array $booking_ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $booking_ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$in = implode( ',', $ids );
		return array_map( 'intval', $wpdb->get_col( 'SELECT DISTINCT booking_id FROM ' . self::t( 'payments' ) . " WHERE status = 'paid' AND booking_id IN ($in)" ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- ainult täisarvud.
	}

	/**
	 * Broneeringu uus lõpp pärast arve maksmist: teenus loetakse lõppenuks arve tegemise ajal.
	 * Varem makstud arve lühendab aega, hiljem makstud pikendab. Puhas funktsioon (testitav).
	 * Aeg ei muutu, kui arve tehti enne teenuse algust või rohkem kui 1 tund pärast planeeritud lõppu
	 * (siis lihtsalt ei jõutud arvet varem teha).
	 *
	 * @param int $start broneeringu algus (ajatempel)
	 * @param int $end   broneeringu planeeritud lõpp (ajatempel)
	 * @param int $paid  arve maksmise aeg (ajatempel)
	 */
	public static function end_after_payment( int $start, int $end, int $paid ): int {
		if ( $paid <= $start || $paid > $end + 3600 ) {
			return $end;
		}
		$rounded = (int) ( ceil( $paid / 300 ) * 300 ); // ümardus üles 5 minuti peale
		return max( $start + 15 * 60, $rounded );
	}

	public static function ticket_for_booking( int $booking_id ): ?array {
		global $wpdb;
		$b = Repo::booking( $booking_id );
		if ( ! $b || ! in_array( $b['status'], Repo::ACTIVE, true ) ) {
			return null;
		}
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'payments' ) . ' WHERE booking_id = %d ORDER BY id DESC LIMIT 1', $booking_id ) );
		if ( ! $id ) {
			$wpdb->insert(
				self::t( 'payments' ),
				array(
					'booking_id'    => $booking_id,
					'staff_id'      => (int) $b['staff_id'],
					'client_name'   => trim( $b['first_name'] . ' ' . $b['last_name'] ),
					'service_label' => (string) $b['service_name'],
					'service_cents' => (int) $b['price_cents'],
					'status'        => 'open',
					'created_at'    => Repo::utc( time() ),
					'created_by'    => get_current_user_id() ?: null,
				)
			);
			$id = (int) $wpdb->insert_id;
		}
		return self::ticket( $id );
	}

	/** Arve müügiread. Broneeringu juurde päevaplaanis lisatud read võetakse arvele kaasa. */
	public static function sales( array $ticket ): array {
		global $wpdb;
		if ( $ticket['booking_id'] && 'open' === $ticket['status'] ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'sales' ) . ' SET payment_id = %d WHERE booking_id = %d AND payment_id IS NULL', $ticket['id'], $ticket['booking_id'] ) );
		}
		return Colors::decorate_sales( array_map( array( Repo::class, 'sale_out' ), $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'sales' ) . ' WHERE payment_id = %d ORDER BY id', $ticket['id'] ), ARRAY_A ) ) );
	}

	/** Kas Kassa leht avati ilma täpsustuseta (menüüst): siis näidatakse kohe arvet. Puhas funktsioon (testitav). */
	public static function wants_new_ticket( array $keys ): bool {
		return ! array_intersect( array( 'day', 'paev', 'booking', 'arve', 'kuu', 'month', 'aruanne', 'kinkekaardid' ), $keys );
	}

	/** SQL tingimus (alias p): broneeringuta arvel on juba midagi peal (rida, teenus või klient). Tühi arve ei ole "ootel". */
	private static function started_sql(): string {
		return "( ( p.service_ids IS NOT NULL AND p.service_ids <> '' ) OR COALESCE( p.client_id, 0 ) > 0 OR EXISTS ( SELECT 1 FROM " . self::t( 'sales' ) . ' s WHERE s.payment_id = p.id ) )';
	}

	/**
	 * Arve, mis avaneb menüüst "Kassa": viimane tühi pooleli müük või uus. Müüjaks sisselogitud töötaja,
	 * muidu viimase arve teenindaja; arvel saab seda muuta.
	 */
	private static function default_ticket(): ?array {
		global $wpdb;
		$id = (int) $wpdb->get_var( 'SELECT p.id FROM ' . self::t( 'payments' ) . " p WHERE p.status = 'open' AND p.booking_id IS NULL AND NOT " . self::started_sql() . ' ORDER BY p.id DESC LIMIT 1' );
		if ( $id ) {
			return self::ticket( $id );
		}
		$staff = Repo::staff_list( true );
		if ( ! $staff ) {
			return null;
		}
		$ids  = array_column( $staff, 'id' );
		$uid  = get_current_user_id();
		$mine = array_values( array_filter( $staff, static fn( $s ) => $uid && (int) $s['user_id'] === $uid ) );
		$last = (int) $wpdb->get_var( 'SELECT staff_id FROM ' . self::t( 'payments' ) . ' ORDER BY id DESC LIMIT 1' );
		$pick = $mine ? (int) $mine[0]['id'] : ( in_array( $last, $ids, true ) ? $last : (int) $ids[0] );
		$wpdb->insert(
			self::t( 'payments' ),
			array(
				'staff_id'      => $pick,
				'client_name'   => '',
				'service_label' => '',
				'service_cents' => 0,
				'status'        => 'open',
				'created_at'    => Repo::utc( time() ),
				'created_by'    => $uid ?: null,
			)
		);
		return self::ticket( (int) $wpdb->insert_id );
	}

	/** Menüü "Kassa toimingud" arve lehe paremas ülanurgas: päeva vaade, sisse- ja väljamakse, päeva lõpp, aruanded. */
	private static function ops_menu( int $waiting ): void {
		$day   = self::today();
		$items = array(
			/* translators: %d: number of open tickets */
			array( 'sb-kassa&paev=1', $waiting ? sprintf( __( 'Päeva vaade: maksed ja ootel arved (%d)', 'sasipea-broneering' ), $waiting ) : __( 'Päeva vaade: maksed ja ootel arved', 'sasipea-broneering' ), '' ),
			array( 'sb-kassa&paev=1', __( 'Sissemakse või väljamakse', 'sasipea-broneering' ), '#sb-k-cashbox' ),
			array( 'sb-kassa&day=' . $day . '&aruanne=1', __( 'Päeva lõpp: loe raha ja sulge kassa', 'sasipea-broneering' ), '#sb-k-close' ),
			array( 'sb-kassa&day=' . $day . '&aruanne=1', __( 'Päevalõpu aruanne', 'sasipea-broneering' ), '' ),
			array( 'sb-kassa&kinkekaardid=1', __( 'Kinkekaardid', 'sasipea-broneering' ), '' ),
		);
		if ( current_user_can( 'sb_manage_settings' ) ) {
			$items[] = array( 'sb-kassa&kuu=' . substr( $day, 0, 7 ), __( 'Kuuaruanne', 'sasipea-broneering' ), '' );
		}
		echo '<details class="sb-k-ops"><summary class="button">' . esc_html__( 'Kassa toimingud', 'sasipea-broneering' ) . ( $waiting ? ' <span class="sb-k-badge">' . (int) $waiting . '</span>' : '' ) . '</summary><div class="sb-k-opslist">';
		foreach ( $items as $i ) {
			echo '<a href="' . esc_url( Admin::url( $i[0] ) ) . esc_attr( $i[2] ) . '">' . esc_html( $i[1] ) . '</a>';
		}
		echo '</div></details>';
	}

	private static function day_param(): string {
		$d = isset( $_GET['day'] ) ? sanitize_text_field( wp_unslash( $_GET['day'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? $d : ( new \DateTimeImmutable( 'now', Settings::tz() ) )->format( 'Y-m-d' );
	}

	/* ================= Leht ================= */

	public static function page(): void {
		if ( ! current_user_can( 'sb_manage_bookings' ) ) {
			wp_die( esc_html__( 'Sul pole selleks õigust.', 'sasipea-broneering' ), 403 );
		}
		$ticket = null;
		if ( isset( $_GET['booking'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$ticket = self::ticket_for_booking( (int) $_GET['booking'] ); // phpcs:ignore WordPress.Security.NonceVerification
		} elseif ( isset( $_GET['arve'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$ticket = self::ticket( (int) $_GET['arve'] ); // phpcs:ignore WordPress.Security.NonceVerification
		} elseif ( self::wants_new_ticket( array_keys( $_GET ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			// Menüüst "Kassa": kohe avaneb arve. Päeva vaade on menüüs "Kassa toimingud".
			$cd     = self::cash_day( self::today() );
			$ticket = $cd && $cd['closed_at'] ? null : self::default_ticket();
		}
		echo '<div class="wrap sb-kassa">';
		self::styles();
		if ( $ticket ) {
			self::page_ticket( $ticket );
			if ( 'open' === $ticket['status'] && self::needs_opening() ) {
				self::open_dialog( (int) $ticket['id'] );
			}
		} elseif ( isset( $_GET['kinkekaardid'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			Giftcards::page();
		} elseif ( isset( $_GET['kuu'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::page_month();
		} elseif ( isset( $_GET['aruanne'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::page_report();
		} else {
			self::page_day();
			// Tänane kassa on avamata: pop-up, mida ei saa enne kinni panna, kui kassa on avatud. Varasemaid päevi saab vaadata.
			if ( self::day_param() === self::today() && self::needs_opening() ) {
				self::open_dialog();
			}
		}
		echo '</div>';
	}

	private static function styles(): void {
		echo '<style>
			.sb-kassa .sb-k-nav{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:12px 0}
			.sb-kassa td.num,.sb-kassa th.num{text-align:right;white-space:nowrap}
			.sb-kassa .sb-k-sum{display:flex;flex-wrap:wrap;gap:12px;margin:12px 0 20px}
			.sb-kassa .sb-k-box{flex:1 1 150px;max-width:240px;padding:12px 14px;border:1px solid #dcdcde;border-radius:8px;background:#fff}
			.sb-kassa .sb-k-box span{display:block;font-size:13px;color:#50575e}
			.sb-kassa .sb-k-box strong{font-size:22px}
			.sb-kassa .sb-k-grid{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(280px,1fr);gap:24px;align-items:start;max-width:1200px}
			.sb-kassa .sb-k-card{padding:16px;border:1px solid #dcdcde;border-radius:8px;background:#fff}
			.sb-kassa .sb-k-card h2{margin-top:0}
			.sb-kassa .sb-k-total{display:flex;justify-content:space-between;align-items:baseline;margin:14px 0;padding-top:12px;border-top:2px solid #1d2327;font-size:16px}
			.sb-kassa .sb-k-total strong{font-size:30px}
			.sb-kassa .sb-k-methods{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0 14px}
			.sb-kassa .sb-k-methods label{flex:1 1 90px;display:flex;align-items:center;justify-content:center;gap:6px;padding:10px;border:1px solid #c3c4c7;border-radius:8px;background:#fff;font-weight:600;cursor:pointer}
			.sb-kassa .sb-k-methods label:has(input:checked){border-color:#0f1114;background:#f3f4f6}
			.sb-kassa .sb-k-colors{margin:14px 0 4px;padding-top:6px;border-top:1px solid #e3e3e6}
			.sb-kassa .sb-k-colors h3{margin:10px 0 8px}
			.sb-kassa .sb-k-colors input[type=search]{min-height:36px}
			.sb-kassa .sb-k-add{display:flex;flex-wrap:wrap;gap:8px;align-items:end;margin:10px 0}
			.sb-kassa .sb-k-add label{display:flex;flex-direction:column;gap:3px;font-size:13px}
			.sb-kassa .sb-k-shop{flex:1 1 260px;position:relative}
			.sb-kassa .sb-k-shop input{width:100%}
			.sb-kassa .sb-k-hits{display:block}
			.sb-kassa .sb-k-toplinks{display:flex;justify-content:space-between;align-items:center;max-width:1200px}
			.sb-kassa .sb-k-toplinks h1{margin:0}
			.sb-kassa .sb-k-ops{position:relative}
			.sb-kassa .sb-k-ops summary{list-style:none;cursor:pointer}
			.sb-kassa .sb-k-ops summary::-webkit-details-marker{display:none}
			.sb-kassa .sb-k-ops summary::after{content:" ▾"}
			.sb-kassa .sb-k-badge{display:inline-block;min-width:18px;padding:0 5px;border-radius:9px;background:#b32d2e;color:#fff;font-size:12px;line-height:18px;text-align:center}
			.sb-kassa .sb-k-opslist{position:absolute;right:0;top:calc(100% + 6px);z-index:50;min-width:290px;padding:6px;border:1px solid #dcdcde;border-radius:10px;background:#fff;box-shadow:0 8px 24px rgba(0,0,0,.12)}
			.sb-kassa .sb-k-opslist a{display:block;padding:9px 12px;border-radius:6px;color:inherit;text-decoration:none}
			.sb-kassa .sb-k-opslist a:hover,.sb-kassa .sb-k-opslist a:focus{background:#faf5e8}
			.sb-kassa .sb-k-head{display:grid;grid-template-columns:1.1fr 1fr 1.2fr;gap:14px;max-width:1200px;margin:0 0 14px;align-items:stretch}
			.sb-kassa .sb-k-head .sb-k-client{margin-bottom:0}
			.sb-kassa .sb-k-head textarea,.sb-kassa .sb-k-head input[type=date]{width:100%;margin-top:6px}
			.sb-kassa .sb-k-head label{display:block}
			.sb-kassa .sb-k-saved{display:block;min-height:18px;margin-top:4px}
			.sb-kassa .sb-k-main{max-width:1200px}
			.sb-kassa .sb-k-bar{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-start;margin-bottom:12px}
			.sb-kassa .sb-k-bar select,.sb-kassa .sb-k-bar input{min-height:40px}
			.sb-kassa .sb-k-who{display:inline-flex;align-items:center;min-height:40px;padding:0 12px;border:1px solid #dcdcde;border-radius:8px;font-weight:600}
			.sb-kassa .sb-k-find{flex:1 1 320px;display:flex;flex-wrap:wrap;gap:8px;align-items:center;position:relative}
			.sb-kassa .sb-k-find input[type=search]{flex:1 1 220px;min-width:0}
			.sb-kassa .sb-k-find .sb-k-hits{flex:1 0 100%}
			.sb-kassa .sb-k-qty{display:inline-flex;align-items:center;gap:6px;font-size:13px}
			.sb-kassa .sb-k-qty input{width:64px;text-align:right}
			.sb-kassa .sb-k-tabs{display:inline-flex;gap:6px}
			.sb-kassa .sb-k-tab{min-height:40px;background:#e6cc94;border-color:#d9c086;color:#2b2212}
			.sb-kassa .sb-k-tab.is-on{background:#0f1114;border-color:#0f1114;color:#fff}
			.sb-kassa .sb-k-panel{margin:0 0 14px;padding:12px 14px;border:1px solid #e3e1dc;border-radius:8px;background:#faf5e8}
			.sb-kassa .sb-k-panel h3{margin:0 0 8px}
			.sb-kassa .sb-k-panel .sb-k-colors{margin:0;padding:0;border:0}
			.sb-kassa .sb-k-lines .sb-k-svcprice{width:90px;text-align:right}
			.sb-kassa .sb-k-lines .sb-k-rowstaff select{max-width:170px;min-height:34px;padding:2px 26px 2px 8px;border-color:transparent;background-color:transparent;font:inherit;cursor:pointer}
			.sb-kassa .sb-k-lines .sb-k-rowstaff select:hover,.sb-kassa .sb-k-lines .sb-k-rowstaff select:focus{border-color:#d9c086;background-color:#fff}
			.sb-kassa .sb-k-main .sb-k-total{justify-content:flex-end;gap:24px;border-top:0;margin:10px 0 4px}
			.sb-kassa .sb-k-payrow{border:0;padding:0;margin:8px 0 0;display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end}
			.sb-kassa .sb-k-payrow legend{padding:0;margin-bottom:6px}
			.sb-kassa .sb-k-payrow .sb-k-split{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-start}
			.sb-kassa .sb-k-payrow .sb-k-row{flex-direction:row;flex-wrap:wrap;margin:0;max-width:230px}
			.sb-kassa .sb-k-payrow .sb-k-row label{flex:1 0 100%;font-weight:400;font-size:13px}
			.sb-kassa .sb-k-payrow .sb-k-left{flex:1 1 220px;margin:0}
			.sb-kassa .sb-k-payrow .sb-k-giftrow{max-width:430px}
			.sb-kassa .sb-k-payrow .sb-k-giftrow #sb-k-gift-code{width:160px;text-align:left;text-transform:uppercase}
			.sb-kassa .sb-k-giftnote{flex:1 0 100%;font-size:13px;color:#50575e}
			.sb-kassa .sb-k-giftnote.is-ok{color:#1a7f37}
			.sb-kassa .sb-k-giftnote.is-bad{color:#b32d2e}
			.sb-kassa .sb-k-foot{display:flex;flex-wrap:wrap;gap:12px;justify-content:space-between;align-items:center;max-width:1200px;margin-top:16px;padding-top:14px;border-top:1px solid #e3e1dc}
			.sb-kassa .sb-k-mail{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
			.sb-kassa .sb-k-mail input[type=email]{min-width:230px}
			.sb-kassa .sb-k-actions{display:flex;gap:8px;align-items:center}
			.sb-kassa .sb-k-confirm{min-height:44px;padding:0 22px;font-size:15px}
			.sb-kassa .sb-k-info{margin-top:12px;padding-top:10px;border-top:1px solid #e3e1dc}
			@media (max-width:900px){.sb-kassa .sb-k-head{grid-template-columns:1fr}}
			/* Toonid (0.65.0): iga osa oma heleda tooniga, et oleks näha, mis kus on. */
			.sb-kassa .sb-k-head>.sb-k-card{border-top:4px solid #d9c086;background:#fdf9ef}
			.sb-kassa .sb-k-head>.sb-k-card.sb-k-c2{border-top-color:#a9c4d6;background:#f3f8fb}
			.sb-kassa .sb-k-head>.sb-k-card.sb-k-c3{border-top-color:#c9b6d6;background:#f8f5fb}
			.sb-kassa .sb-k-head>.sb-k-card input,.sb-kassa .sb-k-head>.sb-k-card textarea{background:#fff}
			.sb-kassa .sb-k-main>.sb-k-bar{margin:-4px -4px 14px;padding:12px;border:1px solid #e6d6ac;border-radius:12px;background:#f6ecd2}
			.sb-kassa .sb-k-main>.sb-k-bar input,.sb-kassa .sb-k-main>.sb-k-bar select{background:#fff}
			.sb-kassa .sb-k-tabs .sb-k-tab.button{font-weight:600;border:1px solid transparent}
			.sb-kassa .sb-k-tabs .sb-k-tab.button[data-panel="sb-k-p-service"]{background:#d5e8d6;border-color:#b5d3b7;color:#1f3d23}
			.sb-kassa .sb-k-tabs .sb-k-tab.button[data-panel="sb-k-p-material"]{background:#e4dbf0;border-color:#cbbde0;color:#35264d}
			.sb-kassa .sb-k-tabs .sb-k-tab.button[data-panel="sb-k-p-product"]{background:#d6e6f2;border-color:#b6cfe2;color:#1d3a50}
			.sb-kassa .sb-k-tabs .sb-k-tab.button[data-panel="sb-k-p-gift"]{background:#f5dcdc;border-color:#e6bdbd;color:#5a2323}
			.sb-kassa .sb-k-tabs .sb-k-tab.button.is-on{background:#0f1114;border-color:#0f1114;color:#fff}
			.sb-kassa #sb-k-p-service.sb-k-panel{background:#eef6ee;border-color:#b5d3b7}
			.sb-kassa #sb-k-p-material.sb-k-panel{background:#f4f0f9;border-color:#cbbde0}
			.sb-kassa #sb-k-p-product.sb-k-panel{background:#eef5fa;border-color:#b6cfe2}
			.sb-kassa #sb-k-p-gift.sb-k-panel{background:#fbf0f0;border-color:#e6bdbd}
			.sb-kassa table.sb-k-lines thead th{background:#efe4c8;color:#2b2212;font-weight:700}
			.sb-kassa table.sb-k-lines tbody tr:nth-child(even) td{background:#fcfaf4}
			.sb-kassa .sb-k-main>.sb-k-total{margin:12px 0;padding:12px 16px;border-radius:12px;background:#f6ecd2}
			.sb-kassa fieldset.sb-k-payrow{margin-top:12px;padding:14px 16px;border:1px solid #c9dcc9;border-radius:12px;background:#f1f7f1}
			.sb-kassa fieldset.sb-k-payrow legend{float:left;width:100%;font-size:15px}
			.sb-kassa fieldset.sb-k-payrow .sb-k-row label{font-weight:600}
			.sb-kassa fieldset.sb-k-payrow input{background:#fff}
			.sb-kassa .sb-k-foot{padding:14px 16px;border:1px solid #e3e1dc;border-radius:12px;background:#f7f7f5}
			.sb-kassa fieldset.sb-k-payrow .sb-k-rest.button{background:#fff;border:1px solid #c9dcc9}
			.sb-kassa fieldset.sb-k-payrow .sb-k-split{gap:10px}
			.sb-kassa fieldset.sb-k-payrow .sb-k-giftrow{max-width:415px}
			.sb-kassa fieldset.sb-k-payrow .sb-k-giftrow #sb-k-gift-code{width:142px}
			.sb-kassa .sb-k-client{margin-bottom:16px}.sb-kassa .sb-k-newclient{margin-top:10px}.sb-kassa .sb-k-newclient summary{cursor:pointer;margin-bottom:8px}
			.sb-kassa .sb-k-hits button{display:flex;justify-content:space-between;gap:10px;width:100%;margin-top:4px;padding:8px 10px;border:1px solid #c3c4c7;border-radius:6px;background:#fff;text-align:left;font:inherit;cursor:pointer}
			.sb-kassa .sb-k-hits button:hover,.sb-kassa .sb-k-hits button:focus{border-color:#0f1114;background:#f3f4f6}
			.sb-kassa .sb-k-hits button[disabled]{opacity:.55;cursor:not-allowed}
			.sb-kassa .sb-k-hits small{color:#50575e;white-space:nowrap}
			.sb-kassa .sb-k-hits em{display:block;margin-top:4px;color:#50575e;font-style:normal}
			.sb-kassa .sb-k-picked{border-color:#0f5c30!important;background:#e3f4ea!important}
			.sb-kassa .sb-k-row{display:flex;align-items:center;gap:8px;margin:6px 0}
			.sb-kassa tr.sb-k-color .sb-k-name{font-weight:700;color:#0f1114}
			.sb-kassa tr.sb-k-ox td{color:#8c8f94}
			.sb-kassa tr.sb-k-ox .sb-k-name{font-weight:400}
			.sb-kassa .sb-k-row label{flex:1 1 auto;font-weight:600}
			.sb-kassa .sb-k-row input{width:110px;text-align:right}
			.sb-kassa .sb-k-left,.sb-kassa .sb-k-back{display:flex;justify-content:space-between;align-items:baseline;margin:10px 0;padding:10px 12px;border-radius:8px;background:#fcf3e6;color:#6b4300;font-weight:600}
			.sb-kassa .sb-k-left strong,.sb-kassa .sb-k-back strong{font-size:22px}
			.sb-kassa .sb-k-left.is-ok,.sb-kassa .sb-k-back.is-ok{background:#e3f4ea;color:#0f5c30}
			.sb-kassa .sb-k-left.is-over,.sb-kassa .sb-k-back.is-over{background:#fbe9e9;color:#8a1f1f}
			.sb-kassa .sb-k-back{background:#f0f0f1;color:#1d2327}
			.sb-kassa .sb-k-change{margin:10px 0;padding:8px 12px;border:1px solid #dcdcde;border-radius:8px}
			.sb-kassa .sb-k-change .sb-k-back{margin-bottom:4px}
			.sb-kassa .sb-k-pay{width:100%;min-height:48px;font-size:16px;justify-content:center}
			.sb-kassa .sb-k-meta{color:#50575e;margin:0 0 12px}
			.sb-kassa .sb-k-paid{display:inline-block;padding:2px 10px;border-radius:999px;background:#e3f4ea;color:#0f5c30;font-weight:600;font-size:13px}
			.sb-kassa form.sb-inline{display:inline}
			.sb-kassa .sb-k-svcs{margin:8px 0}
			.sb-kassa .sb-k-svcs form{margin-right:14px;white-space:nowrap}
			.sb-kassa .sb-k-rep{max-width:860px}
			.sb-kassa .sb-k-rep table{margin:8px 0 22px}
			.sb-kassa .sb-k-rep tfoot td{font-weight:700;border-top:2px solid #1d2327}
			.sb-kassa .sb-k-rep input{width:120px;text-align:right}
			.sb-kassa .sb-k-rep .is-ok{color:#0f5c30;font-weight:700}
			.sb-kassa .sb-k-rep .is-bad{color:#8a1f1f;font-weight:700}
			.sb-kassa .sb-k-cash{max-width:1200px;margin:12px 0 4px}
			.sb-kassa .sb-k-cash h2{margin:0 0 6px}
			.sb-kassa .sb-k-cash table{margin:8px 0 14px}
			.sb-kassa .sb-k-dialog{width:min(440px,calc(100vw - 32px));padding:28px;border:0;border-radius:20px;box-shadow:0 24px 70px rgba(0,0,0,.28);color:#0f1114}
			.sb-kassa .sb-k-dialog::backdrop{background:rgba(15,17,20,.55)}
			.sb-kassa .sb-k-dialog h2{margin:0 0 8px;font-size:24px}
			.sb-kassa .sb-k-dialog p{margin:0 0 16px;color:#50575e}
			.sb-kassa .sb-k-dialog-form{display:flex;flex-direction:column;gap:14px}
			.sb-kassa .sb-k-dialog-form label{display:flex;flex-direction:column;gap:5px;font-weight:600}
			.sb-kassa .sb-k-dialog-form input{width:100%;min-height:46px;font-size:17px}
			.sb-kassa .sb-k-dialog-form .button{min-height:48px;font-size:16px;justify-content:center}
			.sb-kassa .sb-k-dialog-foot{margin:16px 0 0!important;text-align:center;font-size:14px}
			.sb-kassa .sb-k-warn{margin:10px 0;padding:10px 12px;border-radius:8px;background:#fcf3e6;color:#6b4300;font-weight:600}
			@media (max-width:900px){.sb-kassa .sb-k-grid{grid-template-columns:1fr}}
			@media print{.sb-kassa .sb-noprint{display:none!important}.sb-kassa .sb-k-rep input{border:0;border-bottom:1px solid #777;border-radius:0}.sb-kassa .sb-k-grid{display:block}.sb-kassa .sb-k-card{border:0;padding:0}}
		</style>';
	}

	private static function form_open( string $action, string $class = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>';
		wp_nonce_field( 'sb_kassa_' . $action );
		echo '<input type="hidden" name="action" value="sb_kassa_' . esc_attr( $action ) . '">';
	}

	/** Päeva vaade: maksmata broneeringud, avatud arved, makstud arved ja kokkuvõte. */
	private static function page_day(): void {
		global $wpdb;
		$day   = self::day_param();
		$d     = new \DateTimeImmutable( $day, Settings::tz() );
		[ $from, $to ] = Repo::day_bounds( $day );
		$staff = array_column( Repo::staff_list( false ), 'name', 'id' );
		$url   = static fn( string $extra ) => esc_url( Admin::url( 'sb-kassa&' . $extra ) );

		echo '<h1>' . esc_html__( 'Kassa', 'sasipea-broneering' ) . '</h1>';
		Admin::notice();
		echo '<form method="get" class="sb-k-nav sb-noprint"><input type="hidden" name="' . ( Admin::$front ? 'vaade' : 'page' ) . '" value="' . ( Admin::$front ? 'kassa' : 'sb-kassa' ) . '">';
		echo '<a class="button" href="' . $url( 'day=' . $d->modify( '-1 day' )->format( 'Y-m-d' ) ) . '">‹</a> <label class="screen-reader-text" for="sb-k-day">' . esc_html__( 'Kuupäev', 'sasipea-broneering' ) . '</label><input id="sb-k-day" type="date" name="day" value="' . esc_attr( $day ) . '" onchange="this.form.submit()"> <a class="button" href="' . $url( 'day=' . $d->modify( '+1 day' )->format( 'Y-m-d' ) ) . '">›</a> <strong>' . esc_html( Format::date_long( $d ) ) . '</strong> <a class="button button-primary" style="margin-left:auto" href="' . esc_url( Admin::url( 'sb-kassa' ) ) . '">' . esc_html__( 'Uus arve', 'sasipea-broneering' ) . '</a> <a class="button" href="' . $url( 'day=' . $day . '&aruanne=1' ) . '">' . esc_html__( 'Päevalõpu aruanne', 'sasipea-broneering' ) . '</a> <a class="button" href="' . $url( 'kinkekaardid=1' ) . '">' . esc_html__( 'Kinkekaardid', 'sasipea-broneering' ) . '</a>' . ( current_user_can( 'sb_manage_settings' ) ? ' <a class="button" href="' . $url( 'kuu=' . substr( $day, 0, 7 ) ) . '">' . esc_html__( 'Kuuaruanne', 'sasipea-broneering' ) . '</a>' : '' ) . '</form>';

		self::cash_box( $day );

		$paid = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'payments' ) . " WHERE status = 'paid' AND paid_at >= %s AND paid_at < %s ORDER BY paid_at", Repo::utc( $from ), Repo::utc( $to ) ), ARRAY_A );
		$sum  = self::summarize( $paid );
		// Müüdud kinkekaardid on ettemaks: käibesse lähevad alles siis, kui kaardiga makstakse.
		$pids = array_map( static fn( $p ) => (int) $p['id'], $paid );
		$gift_sold = $pids ? (int) $wpdb->get_var( 'SELECT COALESCE(SUM(total_cents),0) FROM ' . self::t( 'sales' ) . " WHERE kind = 'giftcard' AND payment_id IN (" . implode( ',', $pids ) . ')' ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL -- ainult täisarvud.
		echo '<div class="sb-k-sum"><div class="sb-k-box"><span>' . esc_html__( 'Päeva käive', 'sasipea-broneering' ) . '</span><strong>' . esc_html( Settings::money( $sum['total'] - $gift_sold ) ) . '</strong><span>' . esc_html( sprintf( /* translators: %d: count */ _n( '%d makse', '%d makset', $sum['count'], 'sasipea-broneering' ), $sum['count'] ) ) . '</span></div>';
		foreach ( self::METHODS as $k => $label ) {
			echo '<div class="sb-k-box"><span>' . esc_html( $label ) . '</span><strong>' . esc_html( Settings::money( $sum['methods'][ $k ] ) ) . '</strong></div>';
		}
		if ( $gift_sold ) {
			echo '<div class="sb-k-box"><span>' . esc_html__( 'Kinkekaartide müük', 'sasipea-broneering' ) . '</span><strong>' . esc_html( Settings::money( $gift_sold ) ) . '</strong><span>' . esc_html__( 'ettemaks, ei ole käive', 'sasipea-broneering' ) . '</span></div>';
		}
		echo '</div>';

		// Maksmata: päeva aktiivsed broneeringud, millel pole makstud arvet.
		$paid_bookings = array_map( 'intval', $wpdb->get_col( 'SELECT booking_id FROM ' . self::t( 'payments' ) . " WHERE status = 'paid' AND booking_id IS NOT NULL" ) );
		$waiting       = array_filter( Repo::bookings_between( $from, $to ), static fn( $b ) => 'no_show' !== $b['status'] && ! in_array( (int) $b['id'], $paid_bookings, true ) );
		echo '<h2>' . esc_html__( 'Ootab maksmist', 'sasipea-broneering' ) . '</h2>';
		if ( ! $waiting ) {
			echo '<p>' . esc_html__( 'Sellel päeval maksmata broneeringuid ei ole.', 'sasipea-broneering' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Aeg', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Klient', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Teenus', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Juuksuriõpilane', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Teenuse hind', 'sasipea-broneering' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $waiting as $b ) {
				$s = Format::local( $b['start_utc'] );
				$e = Format::local( $b['end_utc'] );
				printf(
					'<tr><td>%s</td><td><strong>%s</strong></td><td>%s</td><td>%s</td><td class="num">%s</td><td class="num"><a class="button button-primary" href="%s">%s</a></td></tr>',
					esc_html( $s->format( 'H:i' ) . '–' . $e->format( 'H:i' ) ),
					esc_html( trim( $b['first_name'] . ' ' . $b['last_name'] ) ),
					esc_html( (string) $b['service_name'] ),
					esc_html( (string) $b['staff_name'] ),
					esc_html( Settings::money( (int) $b['price_cents'] ) ),
					$url( 'booking=' . (int) $b['id'] ), // phpcs:ignore WordPress.Security.EscapeOutput -- $url() teeb esc_url.
					esc_html__( 'Kassasse', 'sasipea-broneering' )
				);
			}
			echo '</tbody></table>';
		}

		$open = $wpdb->get_results( 'SELECT p.* FROM ' . self::t( 'payments' ) . " p WHERE p.status = 'open' AND p.booking_id IS NULL AND " . self::started_sql() . ' ORDER BY p.id', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL -- muutujaid pole.
		if ( $open ) {
			echo '<h2>' . esc_html__( 'Pooleli müügid ilma broneeringuta', 'sasipea-broneering' ) . '</h2><table class="widefat striped"><tbody>';
			foreach ( $open as $p ) {
				printf( '<tr><td>%s</td><td>%s</td><td class="num"><a class="button" href="%s">%s</a></td></tr>', esc_html( Format::local( $p['created_at'] )->format( 'd.m H:i' ) ), esc_html( $staff[ (int) $p['staff_id'] ] ?? '' ), $url( 'arve=' . (int) $p['id'] ), esc_html__( 'Jätka', 'sasipea-broneering' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</tbody></table>';
		}

		echo '<h2 class="sb-noprint">' . esc_html__( 'Müük ilma broneeringuta', 'sasipea-broneering' ) . '</h2>';
		self::form_open( 'new', 'sb-k-add sb-noprint' );
		echo '<label>' . esc_html__( 'Müüja', 'sasipea-broneering' ) . '<select name="staff_id" required>';
		foreach ( Repo::staff_list( true ) as $s ) {
			printf( '<option value="%d">%s</option>', (int) $s['id'], esc_html( $s['name'] ) );
		}
		echo '</select></label><button class="button" type="submit">' . esc_html__( 'Alusta müüki', 'sasipea-broneering' ) . '</button></form>';

		echo '<h2>' . esc_html__( 'Makstud', 'sasipea-broneering' ) . '</h2>';
		if ( ! $paid ) {
			echo '<p>' . esc_html__( 'Sellel päeval makseid veel ei ole.', 'sasipea-broneering' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Kell', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Arve', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Klient', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Juuksuriõpilane', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Makseviis', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Summa', 'sasipea-broneering' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $paid as $p ) {
				printf(
					'<tr><td>%s</td><td>#%d</td><td>%s</td><td>%s</td><td>%s</td><td class="num">%s</td><td class="num"><a href="%s">%s</a></td></tr>',
					esc_html( Format::local( $p['paid_at'] )->format( 'H:i' ) ),
					(int) $p['id'],
					esc_html( $p['client_name'] ?: __( 'Eraisik', 'sasipea-broneering' ) ),
					esc_html( $staff[ (int) $p['staff_id'] ] ?? '' ),
					esc_html( self::method_label( $p ) ),
					esc_html( Settings::money( (int) $p['total_cents'] ) ),
					$url( 'arve=' . (int) $p['id'] ), // phpcs:ignore WordPress.Security.EscapeOutput
					esc_html__( 'Kviitung', 'sasipea-broneering' )
				);
			}
			echo '</tbody></table>';
		}
	}

	/** Päevalõpu aruanne: koond makseviiside kaupa, võrdlus kaardimakseterminali ja loetud sularahaga, maksete nimekiri. */
	private static function page_report(): void {
		global $wpdb;
		$day = self::day_param();
		$d   = new \DateTimeImmutable( $day, Settings::tz() );
		[ $from, $to ] = Repo::day_bounds( $day );
		$set  = Settings::get();
		$paid = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'payments' ) . " WHERE status = 'paid' AND paid_at >= %s AND paid_at < %s ORDER BY paid_at", Repo::utc( $from ), Repo::utc( $to ) ), ARRAY_A );
		$ids  = array_map( static fn( $p ) => (int) $p['id'], $paid );
		$sales = $ids ? $wpdb->get_results( 'SELECT kind, total_cents FROM ' . self::t( 'sales' ) . ' WHERE payment_id IN (' . implode( ',', $ids ) . ')', ARRAY_A ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL -- ainult täisarvud.
		$r    = self::day_report( $paid, $sales );
		$m    = static fn( int $c ): string => esc_html( Settings::money( $c ) );
		$user = wp_get_current_user();

		echo '<div class="sb-k-rep">';
		echo '<p class="sb-noprint"><a href="' . esc_url( Admin::url( 'sb-kassa&day=' . $day ) ) . '">‹ ' . esc_html__( 'Tagasi kassasse', 'sasipea-broneering' ) . '</a></p>';
		echo '<h1>' . esc_html__( 'Päevalõpu aruanne', 'sasipea-broneering' ) . '</h1>';
		Admin::notice();
		echo '<form method="get" class="sb-k-nav sb-noprint"><input type="hidden" name="' . ( Admin::$front ? 'vaade' : 'page' ) . '" value="' . ( Admin::$front ? 'kassa' : 'sb-kassa' ) . '"><input type="hidden" name="aruanne" value="1"><label class="screen-reader-text" for="sb-k-day">' . esc_html__( 'Kuupäev', 'sasipea-broneering' ) . '</label><input id="sb-k-day" type="date" name="day" value="' . esc_attr( $day ) . '" onchange="this.form.submit()"> <button class="button button-primary" type="button" onclick="window.print()">' . esc_html__( 'Prindi', 'sasipea-broneering' ) . '</button></form>';
		echo '<p class="sb-k-meta"><strong>' . esc_html( Format::date_long( $d ) ) . '</strong><br>' . esc_html( $set['from_name'] . ' · ' . $set['salon_address'] ) . '<br>' . esc_html( sprintf( /* translators: 1: time, 2: user name */ __( 'Koostatud %1$s, %2$s', 'sasipea-broneering' ), ( new \DateTimeImmutable( 'now', Settings::tz() ) )->format( 'd.m.Y H:i' ), $user->display_name ) ) . '</p>';

		// Hoiatus: aruanne ei ole lõplik, kuni päeval on maksmata broneeringuid või pooleli müüke.
		$paid_bookings = array_map( 'intval', $wpdb->get_col( 'SELECT booking_id FROM ' . self::t( 'payments' ) . " WHERE status = 'paid' AND booking_id IS NOT NULL" ) );
		$waiting       = count( array_filter( Repo::bookings_between( $from, $to ), static fn( $b ) => 'no_show' !== $b['status'] && ! in_array( (int) $b['id'], $paid_bookings, true ) ) );
		$open          = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t( 'payments' ) . " p WHERE p.status = 'open' AND p.booking_id IS NULL AND " . self::started_sql() ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $waiting || $open ) {
			$w = array();
			if ( $waiting ) {
				/* translators: %d: count */
				$w[] = sprintf( _n( '%d broneering on sellel päeval veel maksmata', '%d broneeringut on sellel päeval veel maksmata', $waiting, 'sasipea-broneering' ), $waiting );
			}
			if ( $open ) {
				/* translators: %d: count */
				$w[] = sprintf( _n( '%d müük ilma broneeringuta on pooleli', '%d müüki ilma broneeringuta on pooleli', $open, 'sasipea-broneering' ), $open );
			}
			echo '<p class="sb-k-warn">' . esc_html( implode( '; ', $w ) . '. ' . __( 'Aruanne näitab ainult makstud arveid.', 'sasipea-broneering' ) ) . '</p>';
		}

		// 1. Koond makseviiside kaupa.
		echo '<h2>' . esc_html__( 'Koond makseviiside kaupa', 'sasipea-broneering' ) . '</h2><table class="widefat"><thead><tr><th>' . esc_html__( 'Makseviis', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Tehinguid', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Summa', 'sasipea-broneering' ) . '</th></tr></thead><tbody>';
		foreach ( self::METHODS as $k => $label ) {
			echo '<tr><td>' . esc_html( $label ) . '</td><td class="num">' . (int) $r['counts'][ $k ] . '</td><td class="num">' . $m( $r['methods'][ $k ] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody><tfoot><tr><td>' . esc_html__( 'Arved kokku', 'sasipea-broneering' ) . '</td><td class="num">' . esc_html( sprintf( /* translators: %d: count */ _n( '%d arve', '%d arvet', $r['count'], 'sasipea-broneering' ), $r['count'] ) ) . '</td><td class="num">' . $m( $r['total'] ) . '</td></tr></tfoot></table>'; // phpcs:ignore WordPress.Security.EscapeOutput

		// 2. Sularaha kassas: vahetusraha, müük ja liikumised.
		$cd    = self::cash_day( $day );
		$moves = self::cash_moves( $day );
		$st    = self::cash_state( (int) ( $cd['float_cents'] ?? 0 ), $r['methods']['cash'], $moves );
		echo '<h2>' . esc_html__( 'Sularaha kassas', 'sasipea-broneering' ) . '</h2><table class="widefat"><tbody>';
		echo '<tr><td>' . esc_html__( 'Vahetusraha päeva algul', 'sasipea-broneering' ) . '</td><td class="num">' . $m( $st['float'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr><td>' . esc_html__( 'Sularahamüük', 'sasipea-broneering' ) . '</td><td class="num">+' . $m( $st['sales'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr><td>' . esc_html__( 'Sissemaksed', 'sasipea-broneering' ) . '</td><td class="num">+' . $m( $st['in'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr><td>' . esc_html__( 'Väljamaksed', 'sasipea-broneering' ) . '</td><td class="num">−' . $m( $st['out'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</tbody><tfoot><tr><td>' . esc_html__( 'Peab kassas olema', 'sasipea-broneering' ) . '</td><td class="num">' . $m( $st['expected'] ) . '</td></tr></tfoot></table>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( $moves ) {
			echo '<h3>' . esc_html__( 'Kassa liikumised', 'sasipea-broneering' ) . '</h3>';
			self::moves_table( $moves, false );
		}

		// 3. Päeva lõpp: loetud sularaha ja terminali summa. Suletud päeval näidatakse kinnitatud arve.
		echo '<h2 id="sb-k-close">' . esc_html__( 'Päeva lõpp', 'sasipea-broneering' ) . '</h2>';
		if ( $cd && $cd['opened_at'] ) {
			echo '<p>' . esc_html( sprintf( /* translators: 1: name, 2: time */ __( 'Kassa avas %1$s kell %2$s.', 'sasipea-broneering' ), $cd['opened_name'], Format::local( $cd['opened_at'] )->format( 'H:i' ) ) ) . '</p>';
		}
		$closed = $cd && $cd['closed_at'];
		$rows   = array(
			'counted'  => array( __( 'Loetud sularaha', 'sasipea-broneering' ), $closed ? (int) $cd['expected_cents'] : $st['expected'], $closed ? (int) $cd['counted_cents'] : null ),
			'terminal' => array( __( 'Kaardimakseterminali päevaaruanne', 'sasipea-broneering' ), $closed && null !== $cd['card_cents'] ? (int) $cd['card_cents'] : $r['methods']['card'], $closed && null !== $cd['terminal_cents'] ? (int) $cd['terminal_cents'] : null ),
		);
		if ( ! $closed ) {
			self::form_open( 'close_day' );
			echo '<input type="hidden" name="day" value="' . esc_attr( $day ) . '">';
		}
		echo '<table class="widefat" id="sb-k-cmp"><thead><tr><th></th><th class="num">' . esc_html__( 'Kassa järgi', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Tegelik', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Vahe', 'sasipea-broneering' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $k => $row ) {
			echo '<tr data-cents="' . (int) $row[1] . '"><td><label for="sb-k-cmp-' . esc_attr( $k ) . '">' . esc_html( $row[0] ) . '</label></td><td class="num">' . $m( $row[1] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			if ( $closed ) {
				$d = null === $row[2] ? null : $row[2] - $row[1];
				echo '<td class="num">' . ( null === $row[2] ? '–' : $m( $row[2] ) ) . '</td><td class="num ' . ( null === $d ? '' : ( 0 === $d ? 'is-ok' : 'is-bad' ) ) . '">' . esc_html( null === $d ? '–' : self::diff_label( $d ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} else {
				echo '<td class="num"><input id="sb-k-cmp-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" inputmode="decimal" autocomplete="off"' . ( 'counted' === $k ? ' required' : '' ) . '></td><td class="num sb-k-diff">–</td></tr>';
			}
		}
		echo '</tbody></table>';
		if ( $closed ) {
			echo '<p><strong>' . esc_html( sprintf( /* translators: 1: name, 2: time */ __( 'Kassa sulges %1$s, %2$s.', 'sasipea-broneering' ), $cd['closed_name'], Format::local( $cd['closed_at'] )->format( 'd.m.Y H:i' ) ) ) . '</strong>' . ( '' !== (string) $cd['note'] ? '<br>' . esc_html__( 'Märkus', 'sasipea-broneering' ) . ': ' . esc_html( $cd['note'] ) : '' ) . '</p>';
		} else {
			echo '<div class="sb-k-add sb-noprint" style="margin-top:-10px">' . self::name_field( __( 'Kassa sulgeb', 'sasipea-broneering' ), 'sb-k-names3' ) . '<label style="flex:1 1 220px">' . esc_html__( 'Märkus (kui vaja)', 'sasipea-broneering' ) . '<input name="note" maxlength="500"></label><button class="button button-primary" type="submit">' . esc_html__( 'Kinnita ja sulge kassa', 'sasipea-broneering' ) . '</button></div></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<p class="description sb-noprint">' . esc_html__( 'Loe kassas olev sularaha kokku (koos vahetusrahaga) ja kirjuta summa. Terminali summa võib jätta tühjaks. Pärast sulgemist uusi makseid teha ei saa, kuni kassa uuesti avatakse. Loetud summa pakutakse järgmisel hommikul vahetusrahaks; kui viid raha ära, tee enne sulgemist väljamakse.', 'sasipea-broneering' ) . '</p>';
			echo '<script>(function(){var ok=' . wp_json_encode( __( 'klapib', 'sasipea-broneering' ) ) . ';' . <<<'JS'
[].forEach.call(document.querySelectorAll('#sb-k-cmp tbody tr'),function(tr){var i=tr.querySelector('input'),d=tr.querySelector('.sb-k-diff'),want=parseInt(tr.getAttribute('data-cents'),10);
function eur(c){var a=Math.abs(c);return (c<0?'−':'+')+(a%100?(a/100).toFixed(2).replace('.',','):String(a/100))+' €';}
i.addEventListener('input',function(){var v=i.value.replace(/\s|€/g,'').replace(',','.');var n=parseFloat(v);if(v===''||isNaN(n)){d.textContent='–';d.className='num sb-k-diff';return;}var c=Math.round(n*100)-want;d.textContent=c===0?'✓ '+ok:eur(c);d.className='num sb-k-diff '+(c===0?'is-ok':'is-bad');});});
})();</script>
JS;
		}

		// 4. Käive liigiti.
		echo '<h2>' . esc_html__( 'Käive liigiti', 'sasipea-broneering' ) . '</h2><table class="widefat"><tbody>';
		$kinds = array(
			'service'  => __( 'Teenused', 'sasipea-broneering' ),
			'product'  => __( 'Tooted', 'sasipea-broneering' ),
			'material' => __( 'Materjal (värvid, vesinik)', 'sasipea-broneering' ),
		);
		foreach ( $kinds as $k => $label ) {
			echo '<tr><td>' . esc_html( $label ) . '</td><td class="num">' . $m( $r['kinds'][ $k ] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody><tfoot><tr><td>' . esc_html__( 'Päeva käive kokku', 'sasipea-broneering' ) . '</td><td class="num">' . $m( array_sum( $r['kinds'] ) - $r['kinds']['giftcard'] ) . '</td></tr></tfoot></table>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( $r['kinds']['giftcard'] || $r['methods']['gift'] ) {
			echo '<table class="widefat"><tbody><tr><td>' . esc_html__( 'Kinkekaartide müük (ettemaks, ei ole käive)', 'sasipea-broneering' ) . '</td><td class="num">' . $m( $r['kinds']['giftcard'] ) . '</td></tr><tr><td>' . esc_html__( 'Kinkekaardiga tasutud (raha laekus kaardi müügil)', 'sasipea-broneering' ) . '</td><td class="num">' . $m( $r['methods']['gift'] ) . '</td></tr></tbody></table>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}

		// 5. Kõik maksed ridahaaval: kaardi veergu saab võrrelda terminali tehingute nimekirjaga.
		echo '<h2>' . esc_html__( 'Maksed', 'sasipea-broneering' ) . '</h2>';
		if ( ! $paid ) {
			echo '<p>' . esc_html__( 'Sellel päeval makseid ei ole.', 'sasipea-broneering' ) . '</p></div>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Kell', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Arve', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Klient', 'sasipea-broneering' ) . '</th>';
		foreach ( self::METHODS as $label ) {
			echo '<th class="num">' . esc_html( $label ) . '</th>';
		}
		echo '<th class="num">' . esc_html__( 'Kokku', 'sasipea-broneering' ) . '</th></tr></thead><tbody>';
		foreach ( $paid as $p ) {
			$parts = self::split( $p );
			echo '<tr><td>' . esc_html( Format::local( $p['paid_at'] )->format( 'H:i' ) ) . '</td><td><a href="' . esc_url( Admin::url( 'sb-kassa&arve=' . (int) $p['id'] ) ) . '">#' . (int) $p['id'] . '</a></td><td>' . esc_html( $p['client_name'] ?: __( 'Eraisik', 'sasipea-broneering' ) ) . '</td>';
			foreach ( array_keys( self::METHODS ) as $k ) {
				echo '<td class="num">' . ( isset( $parts[ $k ] ) ? $m( $parts[ $k ] ) : '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '<td class="num">' . $m( (int) $p['total_cents'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody><tfoot><tr><td colspan="3">' . esc_html__( 'Kokku', 'sasipea-broneering' ) . '</td>';
		foreach ( array_keys( self::METHODS ) as $k ) {
			echo '<td class="num">' . $m( $r['methods'][ $k ] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<td class="num">' . $m( $r['total'] ) . '</td></tr></tfoot></table></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/* ================= Kuuaruanne ================= */

	private static function month_param(): string {
		$ym = '';
		foreach ( array( 'kuu', 'month' ) as $k ) {
			if ( isset( $_GET[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				$ym = sanitize_text_field( wp_unslash( $_GET[ $k ] ) ); // phpcs:ignore WordPress.Security.NonceVerification
				break;
			}
		}
		return preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $ym ) ? $ym : ( new \DateTimeImmutable( 'now', Settings::tz() ) )->format( 'Y-m' );
	}

	/** Kuu andmed andmebaasist: aruanne, liikumised ja kassapäevad. */
	private static function month_data( string $ym ): array {
		global $wpdb;
		$first = new \DateTimeImmutable( $ym . '-01 00:00:00', Settings::tz() );
		$next  = $first->modify( '+1 month' );
		$paid  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'payments' ) . " WHERE status = 'paid' AND paid_at >= %s AND paid_at < %s ORDER BY paid_at", Repo::utc( $first->getTimestamp() ), Repo::utc( $next->getTimestamp() ) ), ARRAY_A );
		foreach ( $paid as $i => $p ) {
			$paid[ $i ]['day'] = Format::local( $p['paid_at'] )->format( 'Y-m-d' );
		}
		$ids   = array_map( static fn( $p ) => (int) $p['id'], $paid );
		$sales = $ids ? (array) $wpdb->get_results( 'SELECT payment_id, kind, total_cents, woo_order_id, woo_product_id FROM ' . self::t( 'sales' ) . ' WHERE payment_id IN (' . implode( ',', $ids ) . ')', ARRAY_A ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL -- ainult täisarvud.
		$range = array( $first->format( 'Y-m-d' ), $next->format( 'Y-m-d' ) );
		$moves = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'cash_moves' ) . ' WHERE day >= %s AND day < %s ORDER BY day, id', ...$range ), ARRAY_A );
		$cdays = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'cash_days' ) . ' WHERE day >= %s AND day < %s ORDER BY day', ...$range ), ARRAY_A );
		$open  = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t( 'payments' ) . " p WHERE p.status = 'open' AND ( p.booking_id IS NOT NULL OR " . self::started_sql() . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array( 'first' => $first, 'report' => self::month_report( $paid, $sales, $moves ), 'moves' => $moves, 'cash_days' => $cdays, 'open' => $open );
	}

	/** Kuuaruande veerud: võti => pealkiri. Sama järjekord lehel ja CSV-failis. */
	private static function month_cols(): array {
		return array(
			'count'    => __( 'Arveid', 'sasipea-broneering' ),
			'service'  => __( 'Teenused', 'sasipea-broneering' ),
			'material' => __( 'Materjal', 'sasipea-broneering' ),
			'product'  => __( 'Tooted', 'sasipea-broneering' ),
			'shop'     => __( 'Veebipoe tooted', 'sasipea-broneering' ),
			'giftcard' => __( 'Kinkekaartide müük', 'sasipea-broneering' ),
			'total'    => __( 'Kokku', 'sasipea-broneering' ),
			'cash'     => __( 'Sularaha', 'sasipea-broneering' ),
			'card'     => __( 'Kaart', 'sasipea-broneering' ),
			'transfer' => __( 'Ülekanne', 'sasipea-broneering' ),
			'gift'     => __( 'Kinkekaart', 'sasipea-broneering' ),
		);
	}

	/** Kassa kuuaruanne: koond, käive liigiti, päevade kaupa ja kassa liikumised. Ainult omanikule. */
	private static function page_month(): void {
		if ( ! current_user_can( 'sb_manage_settings' ) ) {
			echo '<p>' . esc_html__( 'Kuuaruannet näeb ainult omanik.', 'sasipea-broneering' ) . '</p>';
			return;
		}
		$ym    = self::month_param();
		$data  = self::month_data( $ym );
		$first = $data['first'];
		$r     = $data['report'];
		$t     = $r['total'];
		$set   = Settings::get();
		$m     = static fn( int $c ): string => esc_html( number_format( $c / 100, 2, ',', ' ' ) . ' €' );
		$url   = static fn( \DateTimeImmutable $d ) => esc_url( Admin::url( 'sb-kassa&kuu=' . $d->format( 'Y-m' ) ) );
		$title = ucfirst( Format::months()[ (int) $first->format( 'n' ) ] ) . ' ' . $first->format( 'Y' );
		$own   = $t['service'] + $t['material'] + $t['product'];

		echo '<div class="sb-k-rep sb-k-month">';
		echo '<style>.sb-kassa .sb-k-month{max-width:1080px}.sb-kassa .sb-k-month .sb-k-narrow{max-width:560px}.sb-kassa .sb-k-month .sb-k-wide{overflow-x:auto}.sb-kassa .sb-k-month .sb-k-wide th,.sb-kassa .sb-k-month .sb-k-wide td{padding-left:8px;padding-right:8px}.sb-kassa .sb-k-month .sb-k-wide td.num,.sb-kassa .sb-k-month .sb-k-wide th.num{text-align:right}.sb-kassa .sb-k-month td.is-sep,.sb-kassa .sb-k-month th.is-sep{border-left:2px solid #dcdcde}.sb-kassa .sb-k-month tr.is-sub td{font-weight:700;border-top:1px solid #1d2327}@media print{.sb-kassa .sb-k-month{max-width:none}.sb-kassa .sb-k-month table{font-size:11px}}</style>';
		echo '<p class="sb-noprint"><a href="' . esc_url( Admin::url( 'sb-kassa' ) ) . '">‹ ' . esc_html__( 'Tagasi kassasse', 'sasipea-broneering' ) . '</a></p>';
		echo '<h1>' . esc_html__( 'Kassa kuuaruanne', 'sasipea-broneering' ) . '</h1>';
		echo '<div class="sb-k-nav sb-noprint"><a class="button" href="' . $url( $first->modify( '-1 month' ) ) . '">‹ ' . esc_html__( 'Eelmine kuu', 'sasipea-broneering' ) . '</a> <strong style="min-width:150px;text-align:center">' . esc_html( $title ) . '</strong> <a class="button" href="' . $url( $first->modify( '+1 month' ) ) . '">' . esc_html__( 'Järgmine kuu', 'sasipea-broneering' ) . ' ›</a> <a class="button button-primary" style="margin-left:auto" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sb_kassa_month_csv&month=' . $ym ), 'sb_kassa_month_csv' ) ) . '">' . esc_html__( 'Laadi alla (Excel/CSV)', 'sasipea-broneering' ) . '</a> <button class="button" type="button" onclick="window.print()">' . esc_html__( 'Prindi', 'sasipea-broneering' ) . '</button></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p class="sb-k-meta"><strong>' . esc_html( $title ) . '</strong><br>' . esc_html( $set['from_name'] . ' · ' . $set['salon_address'] ) . '<br>' . esc_html( sprintf( /* translators: 1: time, 2: user name */ __( 'Koostatud %1$s, %2$s', 'sasipea-broneering' ), ( new \DateTimeImmutable( 'now', Settings::tz() ) )->format( 'd.m.Y H:i' ), wp_get_current_user()->display_name ) ) . '</p>';
		if ( $data['open'] ) {
			echo '<p class="sb-k-warn">' . esc_html( sprintf( /* translators: %d: count */ _n( '%d arve on kassas veel maksmata.', '%d arvet on kassas veel maksmata.', $data['open'], 'sasipea-broneering' ), $data['open'] ) . ' ' . __( 'Aruanne näitab ainult makstud arveid makse kuupäeva järgi.', 'sasipea-broneering' ) ) . '</p>';
		}
		if ( ! $r['days'] ) {
			echo '<p>' . esc_html__( 'Selles kuus makseid ega kassa liikumisi ei ole.', 'sasipea-broneering' ) . '</p></div>';
			return;
		}

		// 1. Käive liigiti. Veebipoe laost müüdud tooted on eraldi, sest need on veebipoe (teise ettevõtte) tellimused.
		echo '<div class="sb-k-narrow"><h2>' . esc_html__( 'Käive liigiti', 'sasipea-broneering' ) . '</h2><table class="widefat"><tbody>';
		foreach ( array( 'service' => __( 'Teenused', 'sasipea-broneering' ), 'material' => __( 'Materjal (värvid, vesinik)', 'sasipea-broneering' ), 'product' => __( 'Tooted (oma ladu)', 'sasipea-broneering' ) ) as $k => $label ) {
			echo '<tr><td>' . esc_html( $label ) . '</td><td class="num">' . $m( $t[ $k ] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<tr class="is-sub"><td>' . esc_html__( 'Salongi käive', 'sasipea-broneering' ) . '</td><td class="num">' . $m( $own ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr><td>' . esc_html__( 'Veebipoe laost müüdud tooted (veebipoe tellimused)', 'sasipea-broneering' ) . '</td><td class="num">' . $m( $t['shop'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( $t['giftcard'] ) {
			echo '<tr><td>' . esc_html__( 'Kinkekaartide müük (ettemaks, käive tekib kaardi kasutamisel)', 'sasipea-broneering' ) . '</td><td class="num">' . $m( $t['giftcard'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody><tfoot><tr><td>' . esc_html( sprintf( /* translators: %d: count */ _n( 'Arved kokku (%d arve)', 'Arved kokku (%d arvet)', $t['count'], 'sasipea-broneering' ), $t['count'] ) ) . '</td><td class="num">' . $m( $t['total'] ) . '</td></tr></tfoot></table>'; // phpcs:ignore WordPress.Security.EscapeOutput

		// 2. Makseviisid.
		echo '<h2>' . esc_html__( 'Laekumine makseviiside kaupa', 'sasipea-broneering' ) . '</h2><table class="widefat"><tbody>';
		foreach ( self::METHODS as $k => $label ) {
			if ( 'gift' === $k ) {
				continue; // kinkekaardiga tasumisel raha ei laeku, see laekus kaardi müügil
			}
			echo '<tr><td>' . esc_html( $label ) . '</td><td class="num">' . $m( $t[ $k ] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody><tfoot><tr><td>' . esc_html__( 'Kassasse laekus kokku', 'sasipea-broneering' ) . '</td><td class="num">' . $m( $t['cash'] + $t['card'] + $t['transfer'] ) . '</td></tr></tfoot></table>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( $t['gift'] ) {
			echo '<p class="description">' . esc_html( sprintf( /* translators: %s: amount */ __( 'Lisaks tasuti kinkekaardiga %s. See raha laekus juba siis, kui kinkekaart müüdi.', 'sasipea-broneering' ), Settings::money( $t['gift'] ) ) ) . '</p>';
		}

		// 3. Sularaha liikumine kuus.
		echo '<h2>' . esc_html__( 'Sularaha kassas', 'sasipea-broneering' ) . '</h2><table class="widefat"><tbody>';
		echo '<tr><td>' . esc_html__( 'Sularahamüük', 'sasipea-broneering' ) . '</td><td class="num">+' . $m( $t['cash'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr><td>' . esc_html__( 'Sissemaksed', 'sasipea-broneering' ) . '</td><td class="num">+' . $m( $t['in'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr><td>' . esc_html__( 'Väljamaksed', 'sasipea-broneering' ) . '</td><td class="num">−' . $m( $t['out'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</tbody><tfoot><tr><td>' . esc_html__( 'Sularaha muutus kuus', 'sasipea-broneering' ) . '</td><td class="num">' . $m( $t['cash'] + $t['in'] - $t['out'] ) . '</td></tr></tfoot></table></div>'; // phpcs:ignore WordPress.Security.EscapeOutput

		// 4. Päevade kaupa.
		$cols = self::month_cols();
		echo '<h2>' . esc_html__( 'Päevade kaupa', 'sasipea-broneering' ) . '</h2><div class="sb-k-wide"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Kuupäev', 'sasipea-broneering' ) . '</th>';
		foreach ( $cols as $k => $label ) {
			echo '<th class="num' . ( 'cash' === $k ? ' is-sep' : '' ) . '">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$cell = static fn( string $k, int $v ): string => '<td class="num' . ( 'cash' === $k ? ' is-sep' : '' ) . '">' . ( 'count' === $k ? (string) $v : ( $v ? esc_html( number_format( $v / 100, 2, ',', ' ' ) ) : '' ) ) . '</td>';
		foreach ( $r['days'] as $day => $d ) {
			if ( ! $d['count'] ) {
				continue; // päev ainult kassa liikumistega on allpool liikumiste tabelis
			}
			echo '<tr><td><a href="' . esc_url( Admin::url( 'sb-kassa&day=' . $day . '&aruanne=1' ) ) . '">' . esc_html( ( new \DateTimeImmutable( $day ) )->format( 'd.m.Y' ) ) . '</a></td>';
			foreach ( array_keys( $cols ) as $k ) {
				echo $cell( $k, $d[ $k ] ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</tr>';
		}
		echo '</tbody><tfoot><tr><td>' . esc_html__( 'Kokku', 'sasipea-broneering' ) . '</td>';
		foreach ( array_keys( $cols ) as $k ) {
			echo $cell( $k, $t[ $k ] ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tr></tfoot></table></div>';

		// 5. Kassa liikumised ja päevade sulgemised.
		if ( $data['moves'] ) {
			echo '<h2>' . esc_html__( 'Kassa liikumised', 'sasipea-broneering' ) . '</h2><div class="sb-k-wide"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Kuupäev', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Liik', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Selgitus', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Kes tegi', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Summa', 'sasipea-broneering' ) . '</th></tr></thead><tbody>';
			foreach ( $data['moves'] as $mv ) {
				$out = 'out' === $mv['kind'];
				echo '<tr><td>' . esc_html( ( new \DateTimeImmutable( $mv['day'] ) )->format( 'd.m.Y' ) ) . '</td><td>' . esc_html( $out ? __( 'Väljamakse', 'sasipea-broneering' ) : __( 'Sissemakse', 'sasipea-broneering' ) ) . '</td><td>' . esc_html( $mv['reason'] ) . '</td><td>' . esc_html( $mv['name'] ) . '</td><td class="num">' . ( $out ? '−' : '+' ) . $m( (int) $mv['amount_cents'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</tbody></table></div>';
		}
		$closed = array_filter( $data['cash_days'], static fn( $c ) => ! empty( $c['closed_at'] ) );
		if ( $closed ) {
			echo '<h2>' . esc_html__( 'Kassa sulgemised', 'sasipea-broneering' ) . '</h2><div class="sb-k-wide"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Kuupäev', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Sulges', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Pidi olema', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Loetud', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Vahe', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Märkus', 'sasipea-broneering' ) . '</th></tr></thead><tbody>';
			foreach ( $closed as $c ) {
				$diff = (int) $c['counted_cents'] - (int) $c['expected_cents'];
				echo '<tr><td>' . esc_html( ( new \DateTimeImmutable( $c['day'] ) )->format( 'd.m.Y' ) ) . '</td><td>' . esc_html( (string) $c['closed_name'] ) . '</td><td class="num">' . $m( (int) $c['expected_cents'] ) . '</td><td class="num">' . $m( (int) $c['counted_cents'] ) . '</td><td class="num ' . ( 0 === $diff ? 'is-ok' : 'is-bad' ) . '">' . esc_html( self::diff_label( $diff ) ) . '</td><td>' . esc_html( (string) $c['note'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</tbody></table></div>';
		}
		echo '<p class="description">' . esc_html__( 'Arvesse lähevad makstud arved makse kuupäeva järgi. Hinnad on lõpphinnad. Kinkekaardi müük on ettemaks ja läheb käibesse siis, kui kaardiga makstakse. Veebipoe laost müüdud tooted on veebipoe tellimused ja kuuluvad veebipoe ettevõtte käibesse, kuigi raha laekus siia kassasse. Aruanne on abimaterjal raamatupidajale.', 'sasipea-broneering' ) . '</p></div>';
	}

	/**
	 * Kuuaruande CSV read. Puhas funktsioon (testitav). Summad komaga, ilma tuhandete eraldajata.
	 *
	 * @return list<list<string>>
	 */
	public static function month_csv_rows( string $ym, array $report, array $moves, array $cols ): array {
		$eur  = static fn( int $c ): string => number_format( $c / 100, 2, ',', '' );
		// Valemisüsti vältimiseks ei tohi lahter alata märgiga = + - @.
		$safe = static fn( string $v ): string => preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v;
		$line = static function ( string $first, array $d ) use ( $cols, $eur ): array {
			$row = array( $first );
			foreach ( array_keys( $cols ) as $k ) {
				$row[] = 'count' === $k ? (string) $d[ $k ] : $eur( $d[ $k ] );
			}
			$row[] = $eur( $d['in'] );
			$row[] = $eur( $d['out'] );
			return $row;
		};
		$rows   = array();
		$rows[] = array_merge( array( 'Kuupäev' ), array_map( static fn( $l ) => 'Arveid' === $l ? $l : $l . ' (€)', array_values( $cols ) ), array( 'Sissemaksed (€)', 'Väljamaksed (€)' ) );
		foreach ( $report['days'] as $day => $d ) {
			$rows[] = $line( ( new \DateTimeImmutable( $day ) )->format( 'd.m.Y' ), $d );
		}
		$rows[] = $line( 'KOKKU ' . $ym, $report['total'] );
		if ( $moves ) {
			$rows[] = array();
			$rows[] = array( 'Kassa liikumised' );
			$rows[] = array( 'Kuupäev', 'Liik', 'Selgitus', 'Kes tegi', 'Summa (€)' );
			foreach ( $moves as $mv ) {
				$out    = 'out' === ( $mv['kind'] ?? '' );
				$rows[] = array( ( new \DateTimeImmutable( $mv['day'] ) )->format( 'd.m.Y' ), $out ? 'Väljamakse' : 'Sissemakse', $safe( (string) $mv['reason'] ), $safe( (string) $mv['name'] ), $eur( ( $out ? -1 : 1 ) * (int) $mv['amount_cents'] ) );
			}
		}
		return $rows;
	}

	public static function handle_month_csv(): void {
		if ( ! current_user_can( 'sb_manage_settings' ) ) {
			wp_die( esc_html__( 'Sul pole selleks õigust.', 'sasipea-broneering' ), 403 );
		}
		check_admin_referer( 'sb_kassa_month_csv' );
		$ym   = self::month_param();
		$data = self::month_data( $ym );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="kassa-kuuaruanne-' . $ym . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // BOM, et Excel loeks täpitähti õigesti.
		foreach ( self::month_csv_rows( $ym, $data['report'], $data['moves'], self::month_cols() ) as $row ) {
			fputcsv( $out, $row, ';' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/** Ühe arve vaade: avatud arve koostamine või makstud arve kviitung. */
	private static function page_ticket( array $t ): void {
		$set   = Settings::get();
		$open  = 'open' === $t['status'];
		$sales = self::sales( $t );
		$b     = $t['booking_id'] ? Repo::booking( (int) $t['booking_id'] ) : null;
		$staff = Repo::staff( (int) $t['staff_id'] );
		$total = $open ? self::total( (int) $t['service_cents'], $sales ) : (int) $t['total_cents'];
		$when  = $b ? Format::local( $b['start_utc'] ) : null;
		$back  = Admin::url( 'sb-kassa' . ( $when ? '&day=' . $when->format( 'Y-m-d' ) : ( $open ? '&paev=1' : '' ) ) );
		if ( $open ) {
			self::page_ticket_open( $t, $sales, $b, $staff, $total, $back );
			return;
		}

		echo '<p class="sb-noprint"><a href="' . esc_url( $back ) . '">‹ ' . esc_html__( 'Tagasi kassasse', 'sasipea-broneering' ) . '</a></p>';
		/* translators: %d: receipt number */
		echo '<h1>' . esc_html( $open ? __( 'Arve', 'sasipea-broneering' ) : sprintf( __( 'Arve nr %d', 'sasipea-broneering' ), (int) $t['id'] ) ) . ( $open ? '' : ' <span class="sb-k-paid">' . esc_html__( 'Makstud', 'sasipea-broneering' ) . '</span>' ) . '</h1>';
		Admin::notice();
		if ( ! $open ) {
			echo '<p class="sb-k-meta">' . esc_html( $set['from_name'] . ' · ' . $set['salon_address'] . ' · ' . $set['salon_phone'] ) . '</p>';
		}
		$meta = array();
		if ( '' !== (string) $t['client_name'] ) {
			$meta[] = __( 'Klient', 'sasipea-broneering' ) . ': ' . $t['client_name'];
		}
		$meta[] = ( $b ? ( $open ? __( 'Juuksuriõpilane', 'sasipea-broneering' ) : __( 'Juuksuriõpilane', 'sasipea-broneering' ) ) : __( 'Müüja', 'sasipea-broneering' ) ) . ': ' . ( $staff['name'] ?? '' );
		if ( $when ) {
			$meta[] = __( 'Aeg', 'sasipea-broneering' ) . ': ' . $when->format( 'd.m.Y H:i' );
		}
		if ( ! $open ) {
			$meta[] = __( 'Makstud', 'sasipea-broneering' ) . ': ' . Format::local( $t['paid_at'] )->format( 'd.m.Y H:i' ) . ', ' . self::method_label( $t );
		}
		echo '<p class="sb-k-meta">' . esc_html( implode( ' · ', $meta ) ) . '</p>';

		echo '<div class="sb-k-grid"><div class="sb-k-card"><h2>' . esc_html__( 'Read', 'sasipea-broneering' ) . '</h2>';
		echo '<table class="widefat"><thead><tr><th>' . esc_html__( 'Nimetus', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Kogus', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Summa', 'sasipea-broneering' ) . '</th>' . ( $open ? '<th></th>' : '' ) . '</tr></thead><tbody>';
		if ( self::has_service( $t ) ) {
			foreach ( self::ticket_service_lines( $t, $b ) as $l ) {
				echo '<tr><td><strong>' . esc_html( $l['name'] ) . '</strong><br><span class="description">' . esc_html__( 'teenus', 'sasipea-broneering' ) . '</span></td><td class="num">1</td><td class="num">' . esc_html( Settings::money( $l['cents'] ) ) . '</td>' . ( $open ? '<td></td>' : '' ) . '</tr>';
			}
		}
		foreach ( $sales as $s ) {
			$tone = $s['tone'] ?? '';
			echo '<tr' . ( $tone ? ' class="sb-k-' . esc_attr( $tone ) . '"' : '' ) . '><td><span class="sb-k-name">' . esc_html( $s['label'] ) . '</span><br><span class="description">' . esc_html( 'ox' === $tone ? __( 'vesinik', 'sasipea-broneering' ) : ( 'color' === $tone ? __( 'värv', 'sasipea-broneering' ) : '' ) ) . esc_html( $tone ? '' : ( Giftcards::KIND === $s['kind'] ? __( 'kinkekaart', 'sasipea-broneering' ) : ( 'material' === $s['kind'] ? __( 'materjal', 'sasipea-broneering' ) : ( $s['woo_order_id'] ? __( 'toode poe laost', 'sasipea-broneering' ) : ( ! empty( $s['woo_pending'] ) ? __( 'toode poe laost, ladu väheneb maksmisel', 'sasipea-broneering' ) : __( 'toode', 'sasipea-broneering' ) ) ) ) ) ) . '</span></td><td class="num">' . esc_html( $s['qty_label'] ) . '</td><td class="num">' . esc_html( $s['total_label'] ) . '</td>';
			if ( $open ) {
				echo '<td class="num">';
				self::form_open( 'remove', 'sb-inline' );
				echo '<input type="hidden" name="arve" value="' . (int) $t['id'] . '"><input type="hidden" name="id" value="' . (int) $s['id'] . '"><button class="button button-small button-link-delete" type="submit" aria-label="' . esc_attr( sprintf( /* translators: %s: line name */ __( 'Eemalda rida %s', 'sasipea-broneering' ), $s['label'] ) ) . '">' . esc_html__( 'Eemalda', 'sasipea-broneering' ) . '</button></form></td>';
			}
			echo '</tr>';
		}
		if ( ! self::has_service( $t ) && ! $sales ) {
			echo '<tr><td colspan="4">' . esc_html__( 'Arvel pole veel ühtegi rida. Lisa allpool teenus, materjal (värv, vesinik) või toode.', 'sasipea-broneering' ) . '</td></tr>';
		}
		echo '</tbody></table>';

		echo '</div>';

		echo '<div class="sb-k-card">';
		{
			echo '<div class="sb-k-total" style="border-top:0;padding-top:0;margin-top:0"><span>' . esc_html__( 'Kokku', 'sasipea-broneering' ) . '</span><strong>' . esc_html( Settings::money( $total ) ) . '</strong></div>';
			echo '<p>' . esc_html__( 'Makseviis', 'sasipea-broneering' ) . ': <strong>' . esc_html( self::method_label( $t ) ) . '</strong></p>';
			foreach ( Giftcards::uses_for_payment( (int) $t['id'] ) as $u ) {
				echo '<p>' . esc_html( Giftcards::use_line( $u ) ) . '</p>';
			}
			foreach ( Giftcards::sold_remote( (int) $t['id'] ) as $g ) {
				/* translators: %s: gift card code */
				echo '<p class="sb-noprint"><a class="button" href="' . esc_url( Giftcards::pdf_action_url( (int) $g['id'] ) ) . '" target="_blank" rel="noopener">' . esc_html( sprintf( __( 'Prindi kinkekaart %s', 'sasipea-broneering' ), $g['code'] ) ) . '</a>' . ( $g['emailed'] ? ' <span class="description">' . esc_html__( 'sasipea.ee saatis kaardi PDF-i kliendi e-postile.', 'sasipea-broneering' ) . '</span>' : '' ) . '</p>';
			}
			if ( '' !== trim( (string) ( $t['info_text'] ?? '' ) ) ) {
				echo '<p class="sb-k-info">' . nl2br( esc_html( (string) $t['info_text'] ) ) . '</p>';
			}
			if ( '' !== trim( (string) ( $t['notes'] ?? '' ) ) ) {
				echo '<p class="sb-noprint description"><strong>' . esc_html__( 'Märkused (ei trükita)', 'sasipea-broneering' ) . ':</strong> ' . nl2br( esc_html( (string) $t['notes'] ) ) . '</p>';
			}
			$cash = self::split( $t )['cash'] ?? 0;
			if ( $cash > 0 && null !== $t['cash_given_cents'] && (int) $t['cash_given_cents'] > $cash ) {
				/* translators: 1: cash given, 2: change */
				echo '<p class="sb-noprint">' . esc_html( sprintf( __( 'Klient andis sularaha %1$s, tagasi anti %2$s.', 'sasipea-broneering' ), Settings::money( (int) $t['cash_given_cents'] ), Settings::money( (int) $t['cash_given_cents'] - $cash ) ) ) . '</p>';
			}
			if ( ! empty( $t['emailed_at'] ) ) {
				/* translators: 1: e-mail address, 2: time */
				echo '<p class="sb-noprint">' . esc_html( sprintf( __( 'Kviitung saadetud aadressile %1$s (%2$s).', 'sasipea-broneering' ), (string) $t['email'], Format::local( $t['emailed_at'] )->format( 'd.m.Y H:i' ) ) ) . '</p>';
			} else {
				echo '<p class="sb-noprint">' . esc_html__( 'Kviitungit ei ole e-postiga saadetud.', 'sasipea-broneering' ) . '</p>';
			}
			self::form_open( 'mail', 'sb-noprint' );
			echo '<input type="hidden" name="arve" value="' . (int) $t['id'] . '"><p><label for="sb-k-email2"><strong>' . esc_html( ! empty( $t['emailed_at'] ) ? __( 'Saada uuesti', 'sasipea-broneering' ) : __( 'Saada kviitung e-postiga', 'sasipea-broneering' ) ) . '</strong></label><br><input id="sb-k-email2" type="email" name="email" value="' . esc_attr( (string) ( $t['email'] ?: ( $b['email'] ?? '' ) ) ) . '" required style="width:100%"></p><p><button class="button button-primary" type="submit">' . esc_html__( 'Saada kviitung', 'sasipea-broneering' ) . '</button> <button class="button" type="button" onclick="window.print()">' . esc_html__( 'Prindi', 'sasipea-broneering' ) . '</button></p></form>';
			if ( current_user_can( 'sb_manage_settings' ) ) {
				self::form_open( 'reopen', 'sb-noprint' );
				echo '<input type="hidden" name="arve" value="' . (int) $t['id'] . '"><button class="button button-link-delete" type="submit">' . esc_html__( 'Tühista makse ja ava arve uuesti', 'sasipea-broneering' ) . '</button></form>';
				self::delete_form( $t, $sales );
			}
		}
		echo '</div></div>';
	}

	/**
	 * Maksmata arve leht (0.61.0): üleval klient, arve kuupäev, märkused ja infotekst; selle all üks rida
	 * teenindaja, otsingu ja nuppudega Teenus / Materjal / Toode; siis arve tabel, makse ja nupud.
	 */
	private static function page_ticket_open( array $t, array $sales, ?array $b, ?array $staff, int $total, string $back ): void {
		global $wpdb;
		$id      = (int) $t['id'];
		$waiting = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'payments' ) . " p WHERE p.status = 'open' AND p.booking_id IS NULL AND p.id <> %d AND " . self::started_sql(), $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		/* translators: %d: invoice number */
		echo '<div class="sb-noprint sb-k-toplinks"><h1>' . esc_html( sprintf( __( 'Arve nr %d', 'sasipea-broneering' ), $id ) ) . '</h1>';
		self::ops_menu( $waiting );
		echo '</div>';
		Admin::notice();

		// --- Päis: klient | kuupäev ja märkused | infotekst ---
		echo '<div class="sb-k-head">';
		if ( $t['booking_id'] ) {
			echo '<div class="sb-k-card"><h2>' . esc_html__( 'Klient', 'sasipea-broneering' ) . '</h2><p style="margin:0"><strong>';
			if ( $b && ! empty( $b['client_id'] ) ) {
				echo '<a href="' . esc_url( Admin::url( 'sb-clients&client=' . (int) $b['client_id'] ) ) . '">' . esc_html( (string) $t['client_name'] ) . '</a>';
			} else {
				echo esc_html( (string) $t['client_name'] );
			}
			echo '</strong></p>';
			if ( $b ) {
				echo '<p class="description">' . esc_html( implode( ' · ', array_filter( array( (string) ( $b['phone'] ?? '' ), __( 'Aeg', 'sasipea-broneering' ) . ': ' . Format::local( $b['start_utc'] )->format( 'd.m.Y H:i' ) ) ) ) ) . '</p>';
			}
			echo '</div>';
		} else {
			self::client_box( $t );
		}
		$date = (string) ( $t['invoice_date'] ?? '' ) ?: self::today();
		echo '<div class="sb-k-card sb-k-c2 sb-noprint"><form method="post" id="sb-k-metaform" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'sb_kassa_meta' );
		echo '<input type="hidden" name="action" value="sb_kassa_meta"><input type="hidden" name="arve" value="' . $id . '">';
		echo '<label for="sb-k-date"><strong>' . esc_html__( 'Arve kuupäev', 'sasipea-broneering' ) . '</strong></label><input id="sb-k-date" type="date" name="invoice_date" value="' . esc_attr( $date ) . '" max="' . esc_attr( self::today() ) . '">';
		echo '<label for="sb-k-notes" class="screen-reader-text">' . esc_html__( 'Märkused (ei trükita)', 'sasipea-broneering' ) . '</label><textarea id="sb-k-notes" name="notes" rows="2" placeholder="' . esc_attr__( 'Märkused (ei trükita)', 'sasipea-broneering' ) . '">' . esc_textarea( (string) ( $t['notes'] ?? '' ) ) . '</textarea>';
		echo '</form></div><div class="sb-k-card sb-k-c3 sb-noprint"><label for="sb-k-info"><strong>' . esc_html__( 'Infotekst arvel', 'sasipea-broneering' ) . '</strong></label><textarea id="sb-k-info" form="sb-k-metaform" name="info_text" rows="3" placeholder="' . esc_attr__( 'Tekst, mis trükitakse kviitungile', 'sasipea-broneering' ) . '">' . esc_textarea( (string) ( $t['info_text'] ?? '' ) ) . '</textarea><span class="description sb-k-saved" id="sb-k-meta-state" aria-live="polite"></span>';
		echo '</div></div>';

		// --- Üks rida: teenindaja, otsing, nupud ---
		echo '<div class="sb-k-card sb-k-main"><div class="sb-k-bar sb-noprint">';
		if ( $t['booking_id'] ) {
			echo '<span class="sb-k-who">' . esc_html( $staff['name'] ?? '' ) . '</span>';
		} else {
			self::form_open( 'staff', 'sb-inline' );
			echo '<input type="hidden" name="arve" value="' . $id . '"><label class="screen-reader-text" for="sb-k-staff">' . esc_html__( 'Teenindaja', 'sasipea-broneering' ) . '</label><select id="sb-k-staff" name="staff_id" onchange="this.form.submit()">';
			foreach ( Repo::staff_list( true ) as $st ) {
				echo '<option value="' . (int) $st['id'] . '"' . selected( (int) $st['id'], (int) $t['staff_id'], false ) . '>' . esc_html( $st['name'] ) . '</option>';
			}
			echo '</select></form>';
		}
		$own      = Repo::products();
		$woo      = Integrations\Woo::enabled();
		$services = array();
		foreach ( Repo::catalog( true ) as $cat ) {
			foreach ( $cat['services'] as $s ) {
				$services[] = array( 'id' => (int) $s['id'], 'name' => (string) $s['name'], 'price' => (string) $s['price_label'] );
			}
		}
		$can_service = ! $t['booking_id'] || $b;
		self::form_open( 'add', 'sb-k-find' );
		echo '<input type="hidden" name="arve" value="' . $id . '"><input type="hidden" name="item" id="sb-k-item"><input type="hidden" name="shop_key" id="sb-k-shop-key">';
		echo '<label class="screen-reader-text" for="sb-k-shop">' . esc_html__( 'Otsi toodet või teenust', 'sasipea-broneering' ) . '</label><input id="sb-k-shop" type="search" name="shop_code" autocomplete="off" placeholder="' . esc_attr__( 'Otsi toodet või teenust: nimi, triipkood või kood', 'sasipea-broneering' ) . '"' . ( $woo ? ' data-rest="' . esc_url( rest_url( 'sasipea/v1/admin/shop-search' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '"' : '' ) . '>';
		echo '<label class="sb-k-qty">' . esc_html__( 'tk', 'sasipea-broneering' ) . '<input name="qty" inputmode="decimal" value="1" aria-label="' . esc_attr__( 'Toote kogus (tk)', 'sasipea-broneering' ) . '"></label>';
		echo '<span id="sb-k-shop-list" class="sb-k-hits" role="listbox" aria-live="polite"></span></form>';
		echo '<span class="sb-k-tabs" role="group" aria-label="' . esc_attr__( 'Mida lisad', 'sasipea-broneering' ) . '">';
		if ( $can_service ) {
			echo '<button type="button" class="button sb-k-tab" data-panel="sb-k-p-service" aria-expanded="false">' . esc_html__( 'Teenus', 'sasipea-broneering' ) . '</button>';
			echo '<button type="button" class="button sb-k-tab" data-panel="sb-k-p-material" aria-expanded="false">' . esc_html__( 'Materjal', 'sasipea-broneering' ) . '</button>';
		}
		echo '<button type="button" class="button sb-k-tab" data-panel="sb-k-p-product" aria-expanded="false">' . esc_html__( 'Toode', 'sasipea-broneering' ) . '</button>';
		echo '<button type="button" class="button sb-k-tab" data-panel="sb-k-p-gift" aria-expanded="false">' . esc_html__( 'Kinkekaart', 'sasipea-broneering' ) . '</button></span></div>';

		// --- Paneelid (avanevad nupust) ---
		if ( $can_service ) {
			echo '<div id="sb-k-p-service" class="sb-k-panel sb-noprint" hidden>';
			self::services_box( $t, $b );
			echo '</div><div id="sb-k-p-material" class="sb-k-panel sb-noprint" hidden>';
			echo '<link rel="stylesheet" href="' . esc_url( SB_URL . 'assets/css/colors.css?ver=' . SB_VERSION ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources -- leht töötab ka töölaual ilma wp_head-ita.
			echo '<div id="sb-k-colors" class="sb-k-colors" data-rest="' . esc_url( rest_url( 'sasipea/v1/' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '" ' . ( $b ? 'data-booking="' . (int) $b['id'] . '"' : 'data-payment="' . $id . '"' ) . ' data-colors-url="' . esc_url( Admin::url( 'sb-colors' ) ) . '"><em>' . esc_html__( 'Laen värve…', 'sasipea-broneering' ) . '</em></div>';
			echo '<script src="' . esc_url( SB_URL . 'assets/js/colors.js?ver=' . SB_VERSION ) . '"></script></div>'; // phpcs:ignore WordPress.WP.EnqueuedResources
		}
		echo '<div id="sb-k-p-product" class="sb-k-panel sb-noprint" hidden><h3>' . esc_html__( 'Lisa toode', 'sasipea-broneering' ) . '</h3>';
		if ( $own ) {
			self::form_open( 'add', 'sb-k-add' );
			echo '<input type="hidden" name="arve" value="' . $id . '"><label>' . esc_html__( 'Oma toode', 'sasipea-broneering' ) . '<select name="item" required><option value="">' . esc_html__( '— vali —', 'sasipea-broneering' ) . '</option>';
			foreach ( $own as $p ) {
				printf( '<option value="product:%d">%s (%s)</option>', (int) $p['id'], esc_html( $p['name'] ), esc_html( $p['price_label'] ) );
			}
			echo '</select></label><label>' . esc_html__( 'Kogus (tk)', 'sasipea-broneering' ) . '<input name="qty" inputmode="decimal" value="1" style="width:90px" required></label><button class="button" type="submit">' . esc_html__( 'Lisa arvele', 'sasipea-broneering' ) . '</button></form>';
		}
		echo '<p class="description">' . esc_html( $woo ? __( 'Kirjuta ülal otsingusse toote nimi või loe triipkood ja vali toode; kogust saad muuta otsingu kõrval. Poe toote lisamine ladu veel ei muuda: veebipoodi tehakse tellimus ja ladu väheneb alles siis, kui vajutad "Kinnita arve".', 'sasipea-broneering' ) : __( 'Kirjuta ülal otsingusse toote nimi ja vali toode; kogust saad muuta otsingu kõrval.', 'sasipea-broneering' ) ) . '</p></div>';

		echo '<div id="sb-k-p-gift" class="sb-k-panel sb-noprint" hidden><h3>' . esc_html__( 'Müü kinkekaart', 'sasipea-broneering' ) . '</h3>';
		self::form_open( 'gift', 'sb-k-add' );
		echo '<input type="hidden" name="arve" value="' . $id . '"><label>' . esc_html__( 'Summa (€)', 'sasipea-broneering' ) . '<input name="amount" inputmode="decimal" autocomplete="off" style="width:110px" required></label><label>' . esc_html__( 'Kellele (kaardile)', 'sasipea-broneering' ) . '<input name="recipient" autocomplete="off" maxlength="190" style="width:170px"></label><label>' . esc_html__( 'Kellelt', 'sasipea-broneering' ) . '<input name="sender" autocomplete="off" maxlength="190" style="width:170px"></label><label>' . esc_html__( 'Tervitus', 'sasipea-broneering' ) . '<input name="greeting" autocomplete="off" maxlength="500" style="width:260px"></label><button class="button" type="submit">' . esc_html__( 'Lisa arvele', 'sasipea-broneering' ) . '</button></form>';
		echo '<p class="description">' . esc_html__( 'Summa 1 kuni 1000 €; kellele, kellelt ja tervitus ei ole kohustuslikud. Kood (SASI-…) tekib sasipea.ee-s siis, kui vajutad "Kinnita arve", ja kaart kehtib Tartu Sasipea Salongis, Sasipea Akadeemias ja e-poes sasipea.ee. Kui arve all on kliendi e-posti aadress, saadab sasipea.ee kaardi PDF-i kohe sinna. Kviitungi lehel on nupp "Prindi kinkekaart".', 'sasipea-broneering' ) . '</p></div>';

		// --- Arve tabel ---
		$who        = (string) ( $staff['name'] ?? '' );
		$staff_list = Repo::staff_list( true );
		echo '<table class="widefat sb-k-lines"><thead><tr><th>' . esc_html__( 'Kood', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Nimetus', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Teenindaja', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Hind', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Kogus', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Kokku', 'sasipea-broneering' ) . '</th><th></th></tr></thead><tbody>';
		if ( self::has_service( $t ) ) {
			$svc_lines = self::ticket_service_lines( $t, $b );
			$can_drop  = count( $svc_lines ) > ( $t['booking_id'] ? 1 : 0 );
			foreach ( $svc_lines as $i => $l ) {
				/* translators: %s: amount */
				$note = $l['saved'] > 0 ? ' · ' . sprintf( __( 'koos soodustus −%s', 'sasipea-broneering' ), Settings::money( $l['saved'] ) ) : '';
				echo '<tr><td></td><td><strong>' . esc_html( $l['name'] ) . '</strong><br><span class="description">' . esc_html( __( 'teenus', 'sasipea-broneering' ) . $note ) . '</span></td><td>';
				if ( ! $t['booking_id'] && $l['id'] ) {
					/* translators: %s: line name */
					self::row_staff_select( $id, 'service', (int) $l['id'], (int) ( $l['staff_id'] ?: $t['staff_id'] ), $staff_list, sprintf( __( 'Teenindaja: %s', 'sasipea-broneering' ), $l['name'] ) );
				} else {
					echo esc_html( $who );
				}
				echo '</td><td class="num"><input class="sb-k-svcprice" form="sb-k-payform" name="service_part[]" inputmode="decimal" value="' . esc_attr( number_format( $l['cents'] / 100, 2, ',', '' ) ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: service name */ __( 'Hind (€): %s', 'sasipea-broneering' ), $l['name'] ) ) . '" title="' . esc_attr__( 'Muuda, kui teed soodustust või hind erines.', 'sasipea-broneering' ) . '"><input type="hidden" form="sb-k-payform" name="service_part_name[]" value="' . esc_attr( $l['name'] ) . '"></td><td class="num">1</td><td class="num sb-k-svctotal">' . esc_html( Settings::money( $l['cents'] ) ) . '</td><td class="num sb-noprint">';
				if ( $can_drop && $l['id'] ) {
					self::form_open( 'service', 'sb-inline' );
					echo '<input type="hidden" name="arve" value="' . $id . '"><input type="hidden" name="remove" value="' . (int) $l['id'] . '"><button class="button button-small button-link-delete" type="submit" aria-label="' . esc_attr( sprintf( /* translators: %s: service name */ __( 'Eemalda teenus %s', 'sasipea-broneering' ), $l['name'] ) ) . '">' . esc_html__( 'Eemalda', 'sasipea-broneering' ) . '</button></form>';
				}
				echo '</td></tr>';
			}
		}
		foreach ( $sales as $s ) {
			$tone = $s['tone'] ?? '';
			$kind = 'ox' === $tone ? __( 'vesinik', 'sasipea-broneering' ) : ( 'color' === $tone ? __( 'värv', 'sasipea-broneering' ) : ( Giftcards::KIND === $s['kind'] ? __( 'kinkekaart, kood tekib arve kinnitamisel', 'sasipea-broneering' ) : ( 'material' === $s['kind'] ? __( 'materjal', 'sasipea-broneering' ) : ( $s['woo_order_id'] ? __( 'toode poe laost', 'sasipea-broneering' ) : ( ! empty( $s['woo_pending'] ) ? __( 'toode poe laost, ladu väheneb maksmisel', 'sasipea-broneering' ) : __( 'toode', 'sasipea-broneering' ) ) ) ) ) );
			echo '<tr' . ( $tone ? ' class="sb-k-' . esc_attr( $tone ) . '"' : '' ) . '><td>' . esc_html( (string) $s['sku'] ) . '</td><td><span class="sb-k-name">' . esc_html( $s['label'] ) . '</span><br><span class="description">' . esc_html( $kind ) . '</span></td><td>';
			/* translators: %s: line name */
			self::row_staff_select( $id, 'sale', (int) $s['id'], (int) $s['staff_id'], $staff_list, sprintf( __( 'Teenindaja: %s', 'sasipea-broneering' ), $s['label'] ) );
			echo '</td><td class="num">' . esc_html( self::unit_label( $s ) ) . '</td><td class="num">' . esc_html( $s['qty_label'] ) . '</td><td class="num">' . esc_html( $s['total_label'] ) . '</td><td class="num sb-noprint">';
			self::form_open( 'remove', 'sb-inline' );
			echo '<input type="hidden" name="arve" value="' . $id . '"><input type="hidden" name="id" value="' . (int) $s['id'] . '"><button class="button button-small button-link-delete" type="submit" aria-label="' . esc_attr( sprintf( /* translators: %s: line name */ __( 'Eemalda rida %s', 'sasipea-broneering' ), $s['label'] ) ) . '">' . esc_html__( 'Eemalda', 'sasipea-broneering' ) . '</button></form></td></tr>';
		}
		if ( ! self::has_service( $t ) && ! $sales ) {
			echo '<tr><td colspan="7">' . esc_html__( 'Arvel pole veel ühtegi rida. Otsi ülal toodet või teenust või vajuta Teenus, Materjal, Toode või Kinkekaart.', 'sasipea-broneering' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<div class="sb-k-total"><span>' . esc_html__( 'Kokku maksta', 'sasipea-broneering' ) . '</span><strong id="sb-k-total">' . esc_html( Settings::money( $total ) ) . '</strong></div>';

		// --- Makse ---
		echo '<form method="post" id="sb-k-payform" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'sb_kassa_pay' );
		echo '<input type="hidden" name="action" value="sb_kassa_pay"><input type="hidden" name="arve" value="' . $id . '">';
		echo '<fieldset class="sb-k-payrow"><legend><strong>' . esc_html__( 'Kuidas klient maksab', 'sasipea-broneering' ) . '</strong></legend><div class="sb-k-split" id="sb-k-split" data-total="' . (int) $total . '" data-extra="' . (int) ( $total - (int) $t['service_cents'] ) . '" data-gift-sold="' . (int) Giftcards::sold_cents( $sales ) . '">';
		foreach ( self::METHODS as $k => $label ) {
			echo '<div class="sb-k-row' . ( 'gift' === $k ? ' sb-k-giftrow' : '' ) . '"><label for="sb-k-pay-' . esc_attr( $k ) . '">' . esc_html( 'cash' === $k ? __( 'Sularaha (klient andis)', 'sasipea-broneering' ) : $label ) . '</label>';
			if ( 'gift' === $k ) {
				echo '<input id="sb-k-gift-code" name="gift_code" autocomplete="off" autocapitalize="characters" placeholder="' . esc_attr__( 'kood', 'sasipea-broneering' ) . '" aria-label="' . esc_attr__( 'Kinkekaardi kood', 'sasipea-broneering' ) . '" data-rest="' . esc_url( rest_url( 'sasipea/v1/admin/giftcard' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '">';
			}
			echo '<input id="sb-k-pay-' . esc_attr( $k ) . '" class="sb-k-part" name="pay_' . esc_attr( $k ) . '" inputmode="decimal" autocomplete="off" placeholder="0"><button type="button" class="button sb-k-rest" data-for="sb-k-pay-' . esc_attr( $k ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: payment method */ __( 'Kogu jääk: %s', 'sasipea-broneering' ), $label ) ) . '">' . esc_html__( 'Kogu jääk', 'sasipea-broneering' ) . '</button>' . ( 'gift' === $k ? '<span id="sb-k-gift-note" class="sb-k-giftnote" aria-live="polite"></span>' : '' ) . '</div>';
		}
		echo '</div><div class="sb-k-left" id="sb-k-left" aria-live="polite"><span>' . esc_html__( 'Veel maksta', 'sasipea-broneering' ) . '</span><strong>' . esc_html( Settings::money( $total ) ) . '</strong></div></fieldset>';
		echo '<p class="description">' . esc_html__( 'Kirjuta igale makseviisile summa. Sularaha juurde kirjuta see, mis klient tegelikult ulatas (nt 100): kassa arvutab tagasi antava raha.', 'sasipea-broneering' ) . ( $t['booking_id'] ? ' ' . esc_html__( 'Kinnitamisel märgitakse broneering staatusesse "Kohal" ja teenus läheb tasude arvestusse.', 'sasipea-broneering' ) : '' ) . '</p>';
		echo '</form></div>'; // .sb-k-main

		// --- Jalus: kviitung e-postile, Tühista, Pane ootele, Kinnita arve ---
		$email = (string) ( $b['email'] ?? ( Repo::client( (int) ( $t['client_id'] ?? 0 ) )['email'] ?? '' ) );
		echo '<div class="sb-k-foot sb-noprint"><div class="sb-k-mail"><label><input type="checkbox" form="sb-k-payform" name="send_receipt" value="1"> ' . esc_html__( 'Saada kviitung e-postiga kliendile', 'sasipea-broneering' ) . '</label> <label class="screen-reader-text" for="sb-k-email">' . esc_html__( 'Kviitungi e-posti aadress', 'sasipea-broneering' ) . '</label><input id="sb-k-email" type="email" form="sb-k-payform" name="email" value="' . esc_attr( $email ) . '" autocomplete="off" placeholder="' . esc_attr__( 'e-posti aadress', 'sasipea-broneering' ) . '"></div>';
		echo '<div class="sb-k-actions"><button class="button button-link-delete" type="submit" form="sb-k-delform" onclick="return window.confirm(this.getAttribute(\'data-confirm\'))" data-confirm="' . esc_attr__( 'Tühistan arve? Arve read eemaldatakse ja värvid lähevad värvilattu tagasi.', 'sasipea-broneering' ) . '">' . esc_html__( 'Tühista', 'sasipea-broneering' ) . '</button> <a class="button" href="' . esc_url( $back ) . '">' . esc_html__( 'Pane ootele', 'sasipea-broneering' ) . '</a> <button class="button button-primary sb-k-confirm" type="submit" form="sb-k-payform">' . esc_html__( 'Kinnita arve', 'sasipea-broneering' ) . '</button></div></div>';
		echo '<form method="post" id="sb-k-delform" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'sb_kassa_delete' );
		echo '<input type="hidden" name="action" value="sb_kassa_delete"><input type="hidden" name="arve" value="' . $id . '"></form>';

		$i18n = array(
			'left'      => __( 'Veel maksta', 'sasipea-broneering' ),
			'done'      => __( 'Makstud täpselt', 'sasipea-broneering' ),
			'back'      => __( 'Tagasi anda', 'sasipea-broneering' ),
			'over'      => __( 'Kaardi ja ülekandega liiga palju', 'sasipea-broneering' ),
			'searching' => __( 'Otsin poest…', 'sasipea-broneering' ),
			'none'      => __( 'Midagi ei leitud.', 'sasipea-broneering' ),
			'error'     => __( 'Poe otsing ebaõnnestus. Proovi uuesti.', 'sasipea-broneering' ),
			'service'   => __( 'teenus', 'sasipea-broneering' ),
			'product'   => __( 'toode', 'sasipea-broneering' ),
			'saved'     => __( 'Salvestatud', 'sasipea-broneering' ),
			'saving'    => __( 'Salvestan…', 'sasipea-broneering' ),
			'unsaved'   => __( 'Salvestamine ebaõnnestus', 'sasipea-broneering' ),
			'checking'  => __( 'Kontrollin…', 'sasipea-broneering' ),
			'giftfail'  => __( 'Kinkekaardi kontroll ei õnnestunud, proovi uuesti.', 'sasipea-broneering' ),
		);
		$data = array(
			'services' => $can_service ? $services : array(),
			'own'      => array_map( static fn( $p ) => array( 'id' => (int) $p['id'], 'name' => (string) $p['name'], 'price' => (string) $p['price_label'] ), $own ),
		);
		echo '<script>(function(){var T=' . wp_json_encode( $i18n ) . ',D=' . wp_json_encode( $data ) . ';' . <<<'JS'
/* Makse jaotus */
var box=document.getElementById('sb-k-split');if(box){
var prices=[].slice.call(document.querySelectorAll('.sb-k-svcprice')),tot=document.getElementById('sb-k-total'),left=document.getElementById('sb-k-left'),cash=document.getElementById('sb-k-pay-cash'),parts=[].slice.call(box.querySelectorAll('.sb-k-part')),base=parseInt(box.getAttribute('data-total'),10),extra=parseInt(box.getAttribute('data-extra'),10)||0;
function cents(v){v=String(v).replace(/\s|€/g,'').replace(',','.');if(v==='')return 0;var n=parseFloat(v);return isNaN(n)||n<0?null:Math.round(n*100);}
function eur(c){return (c%100?(c/100).toFixed(2).replace('.',','):String(c/100))+' €';}
function plain(c){return c%100?(c/100).toFixed(2).replace('.',','):String(c/100);}
function total(){if(!prices.length)return base;var sum=0,bad=false;prices.forEach(function(p){var c=cents(p.value);if(c===null)bad=true;else sum+=c;});return bad?base:sum+extra;}
function paid(skip){return parts.reduce(function(a,i){return a+(i===skip?0:(cents(i.value)||0));},0);}
function state(){var r=total()-paid(null),c=cents(cash.value)||0;if(r>0)return{k:'',t:T.left,v:eur(r),ok:false};if(r===0)return{k:' is-ok',t:T.done,v:'✓',ok:true};if(-r<=c)return{k:' is-ok',t:T.back,v:eur(-r),ok:true};return{k:' is-over',t:T.over,v:eur(-r-c),ok:false};}
function draw(){var s=state();tot.textContent=eur(total());prices.forEach(function(p){var c=cents(p.value),cell=p.closest('tr').querySelector('.sb-k-svctotal');if(c!==null&&cell)cell.textContent=eur(c);});left.className='sb-k-left'+s.k;left.firstChild.textContent=s.t;left.lastChild.textContent=s.v;return s;}
parts.forEach(function(i){i.addEventListener('input',draw);});prices.forEach(function(p){p.addEventListener('input',draw);});
var gbal=null,sold=parseInt(box.getAttribute('data-gift-sold'),10)||0;
function giftMax(i){var r=Math.min(total()-paid(i),total()-sold);return gbal===null?r:Math.min(r,gbal);}
[].forEach.call(box.querySelectorAll('.sb-k-rest'),function(b){b.addEventListener('click',function(){var i=document.getElementById(b.getAttribute('data-for')),r=i.id==='sb-k-pay-gift'?giftMax(i):total()-paid(i);i.value=r>0?plain(r):'';draw();i.focus();i.select();});});
/* Kinkekaart: koodi kontroll näitab jääki ja pakub summa */
var gc=document.getElementById('sb-k-gift-code');if(gc){var gn=document.getElementById('sb-k-gift-note'),gi=document.getElementById('sb-k-pay-gift'),gs=0;
function look(){var v=gc.value.trim();gbal=null;gn.textContent='';gn.className='sb-k-giftnote';if(v.length<4)return;var my=++gs,u=gc.getAttribute('data-rest');gn.textContent=T.checking;
fetch(u+(u.indexOf('?')<0?'?':'&')+'code='+encodeURIComponent(v),{credentials:'same-origin',headers:{'X-WP-Nonce':gc.getAttribute('data-nonce')}}).then(function(r){if(!r.ok)throw 0;return r.json();}).then(function(j){if(my!==gs)return;gn.textContent=j.message||'';gn.className='sb-k-giftnote '+(j.ok?'is-ok':'is-bad');if(j.ok){gbal=j.balance_cents;if(j.code)gc.value=j.code;if(!gi.value){var r=giftMax(gi);if(r>0){gi.value=plain(r);draw();}}}}).catch(function(){if(my===gs){gn.textContent=T.giftfail;gn.className='sb-k-giftnote is-bad';}});}
gc.addEventListener('change',look);gc.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();look();}});}
document.getElementById('sb-k-payform').addEventListener('submit',function(e){if(!draw().ok){e.preventDefault();left.className='sb-k-left is-over';left.scrollIntoView({block:'center'});}});
draw();}
/* Paneelid: Teenus / Materjal / Toode */
var tabs=[].slice.call(document.querySelectorAll('.sb-k-tab'));
function openPanel(id){tabs.forEach(function(b){var p=document.getElementById(b.getAttribute('data-panel')),on=b.getAttribute('data-panel')===id&&p.hidden;if(p)p.hidden=!on;b.setAttribute('aria-expanded',on?'true':'false');b.classList.toggle('is-on',on);if(on){var f=p.querySelector('select,input:not([type=hidden])');if(id==='sb-k-p-product'&&!D.own.length)f=document.getElementById('sb-k-shop');if(f)setTimeout(function(){f.focus();},60);}});}
tabs.forEach(function(b){b.addEventListener('click',function(){openPanel(b.getAttribute('data-panel'));try{var p=document.getElementById(b.getAttribute('data-panel'));sessionStorage.setItem('sbKPanel',p&&!p.hidden?p.id:'');}catch(e){}});});
try{var keep=sessionStorage.getItem('sbKPanel');if(keep&&document.getElementById(keep))openPanel(keep);}catch(e){}
/* Otsing: teenused ja oma tooted kohe, poe tooted otsinguga */
var q=document.getElementById('sb-k-shop');if(q){var key=document.getElementById('sb-k-shop-key'),item=document.getElementById('sb-k-item'),list=document.getElementById('sb-k-shop-list'),timer=null,seq=0,rest=q.getAttribute('data-rest');
function hit(name,small,fn,off){var b=document.createElement('button');b.type='button';b.setAttribute('role','option');var a=document.createElement('span');a.textContent=name;var m=document.createElement('small');m.textContent=small;b.appendChild(a);b.appendChild(m);if(off)b.disabled=true;b.addEventListener('click',fn);list.appendChild(b);}
function note(t){var e=document.createElement('em');e.textContent=t;e.className='sb-k-note';list.appendChild(e);}
function local(v){var w=v.toLowerCase().split(/\s+/).filter(Boolean),ok=function(n){n=n.toLowerCase();return w.every(function(x){return n.indexOf(x)!==-1;});},n=0;
D.services.filter(function(s){return ok(s.name);}).slice(0,6).forEach(function(s){n++;hit(s.name,T.service+' · '+s.price,function(){var f=document.querySelector('#sb-k-p-service select[name=add]');if(!f)return;f.value=String(s.id);if(f.value!==String(s.id))return;f.form.submit();});});
D.own.filter(function(p){return ok(p.name);}).slice(0,6).forEach(function(p){n++;hit(p.name,T.product+' · '+p.price,function(){item.value='product:'+p.id;key.value='';q.value='';q.form.submit();});});return n;}
function run(){var v=q.value.trim();key.value='';item.value='';list.textContent='';if(v.length<2)return;var n=local(v);if(!rest){if(!n)note(T.none);return;}var my=++seq;note(T.searching);
fetch(rest+(rest.indexOf('?')<0?'?':'&')+'q='+encodeURIComponent(v),{credentials:'same-origin',headers:{'X-WP-Nonce':q.getAttribute('data-nonce')}}).then(function(r){if(!r.ok)throw 0;return r.json();}).then(function(j){if(my!==seq)return;var e=list.querySelector('.sb-k-note');if(e)list.removeChild(e);j=Array.isArray(j)?j:[];j.forEach(function(it){hit(it.name,it.price_label+' · '+it.stock_label,function(){key.value=it.key;q.form.submit();},!it.in_stock);});if(!j.length&&!n)note(T.none);}).catch(function(){if(my!==seq)return;var e=list.querySelector('.sb-k-note');if(e)e.textContent=T.error;});}
q.addEventListener('input',function(){clearTimeout(timer);timer=setTimeout(run,300);});
q.form.addEventListener('submit',function(e){if(!q.value.trim()&&!key.value&&!item.value)e.preventDefault();});}
/* Kuupäev, märkused ja infotekst salvestuvad ise */
var date=document.getElementById('sb-k-date');if(date){var mf=document.getElementById('sb-k-metaform'),info=document.getElementById('sb-k-info'),st=document.getElementById('sb-k-meta-state');
function save(){var fd=new FormData(mf);fd.set('ajax','1');st.textContent=T.saving;fetch(mf.getAttribute('action'),{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){st.textContent=r.ok?T.saved:T.unsaved;}).catch(function(){st.textContent=T.unsaved;});}
[date,document.getElementById('sb-k-notes'),info].forEach(function(i){i.addEventListener('change',save);});}
})();</script>
JS;
	}

	/** Rea ühikuhind: materjalil grammi hind, muul tüki hind. */
	public static function unit_label( array $s ): string {
		$qty = (float) ( $s['qty'] ?? 0 );
		if ( $qty <= 0 ) {
			return '';
		}
		$unit = (int) round( (int) $s['total_cents'] / $qty );
		return 'material' === ( $s['kind'] ?? '' ) ? number_format( (int) $s['total_cents'] / $qty / 100, 2, ',', '' ) . ' €/g' : Settings::money( $unit );
	}

	/** Arve kuupäev, märkused ja infotekst (salvestub lehel ise). */
	public static function handle_meta(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_meta' );
		$t    = self::open_ticket_from_post();
		$date = Admin::post( 'invoice_date' );
		$ok   = (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && $date <= self::today() && false !== strtotime( $date );
		$wpdb->update(
			self::t( 'payments' ),
			array(
				'invoice_date' => $ok && $date !== self::today() ? $date : null,
				'notes'        => mb_substr( sanitize_textarea_field( wp_unslash( (string) ( $_POST['notes'] ?? '' ) ) ), 0, 2000 ), // phpcs:ignore WordPress.Security.NonceVerification -- kontrollitud guard()'is.
				'info_text'    => mb_substr( sanitize_textarea_field( wp_unslash( (string) ( $_POST['info_text'] ?? '' ) ) ), 0, 2000 ), // phpcs:ignore WordPress.Security.NonceVerification
			),
			array( 'id' => (int) $t['id'] )
		);
		if ( Admin::post( 'ajax' ) ) {
			status_header( $ok ? 200 : 400 );
			exit;
		}
		Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'arve' => (int) $t['id'] ) );
	}

	/** Broneeringuta arve teenindaja vahetus: ka arve read ja teenuse hind lähevad uue teenindaja järgi. */
	public static function handle_staff(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_staff' );
		$t     = self::open_ticket_from_post();
		$args  = array( 'sb_saved' => null, 'arve' => (int) $t['id'] );
		$staff = Repo::staff( (int) Admin::post( 'staff_id' ) );
		if ( $t['booking_id'] || ! $staff ) {
			Admin::back( 'sb-kassa', $args + array( 'sb_error' => __( 'Teenindajat ei saa sellel arvel muuta.', 'sasipea-broneering' ) ) );
		}
		$data  = array( 'staff_id' => (int) $staff['id'], 'service_staff' => null ); // arve teenindaja vahetus viib kõik read talle
		$combo = Repo::combo( (string) ( $t['service_ids'] ?? '' ) );
		if ( $combo ) {
			$data['service_cents'] = (int) Repo::service_terms( $combo, $staff )['price_cents'];
		}
		$wpdb->update( self::t( 'payments' ), $data, array( 'id' => (int) $t['id'] ) );
		$wpdb->update( self::t( 'sales' ), array( 'staff_id' => (int) $staff['id'] ), array( 'payment_id' => (int) $t['id'] ) );
		Admin::back( 'sb-kassa', $args );
	}

	/**
	 * Ühe rea teenindaja vahetus (nt üks õpilane tegi ema ja teine lapse teenuse). Teenuse real muutub ka hind
	 * uue teenindaja taseme järgi; tasu läheb rea teenindajale. Broneeringuga arve teenuse teenindaja tuleb broneeringult.
	 */
	public static function handle_row_staff(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_row_staff' );
		$t     = self::open_ticket_from_post();
		$args  = array( 'sb_saved' => null, 'arve' => (int) $t['id'] );
		$staff = Repo::staff( (int) Admin::post( 'staff_id' ) );
		$row   = (int) Admin::post( 'row' );
		if ( ! $staff || $row <= 0 ) {
			Admin::back( 'sb-kassa', $args + array( 'sb_error' => __( 'Vali teenindaja.', 'sasipea-broneering' ) ) );
		}
		if ( 'sale' === Admin::post( 'kind' ) ) {
			$wpdb->update( self::t( 'sales' ), array( 'staff_id' => (int) $staff['id'] ), array( 'id' => $row, 'payment_id' => (int) $t['id'] ) );
			Admin::back( 'sb-kassa', $args );
		}
		$ids = Repo::parse_ids( (string) ( $t['service_ids'] ?? '' ) );
		if ( $t['booking_id'] || ! in_array( $row, $ids, true ) ) {
			Admin::back( 'sb-kassa', $args + array( 'sb_error' => __( 'Selle rea teenindajat ei saa siin muuta.', 'sasipea-broneering' ) ) );
		}
		$map         = array_intersect_key( self::row_staff_map( $t ), array_flip( $ids ) );
		$map[ $row ] = (int) $staff['id'];
		$json        = wp_json_encode( $map );
		$wpdb->update(
			self::t( 'payments' ),
			array(
				'service_staff' => $json,
				'service_cents' => (int) array_sum( array_column( self::open_service_parts( array( 'service_staff' => $json ) + $t ), 'cents' ) ),
			),
			array( 'id' => (int) $t['id'] )
		);
		Admin::back( 'sb-kassa', $args );
	}

	/** Rea teenindaja valik: nimele vajutades avaneb nimekiri, valik salvestub kohe. */
	private static function row_staff_select( int $ticket, string $kind, int $row, int $current, array $list, string $label ): void {
		self::form_open( 'row_staff', 'sb-inline sb-k-rowstaff' );
		echo '<input type="hidden" name="arve" value="' . $ticket . '"><input type="hidden" name="kind" value="' . esc_attr( $kind ) . '"><input type="hidden" name="row" value="' . $row . '"><select name="staff_id" onchange="this.form.submit()" aria-label="' . esc_attr( $label ) . '">';
		$seen = false;
		foreach ( $list as $st ) {
			$seen = $seen || (int) $st['id'] === $current;
			echo '<option value="' . (int) $st['id'] . '"' . selected( (int) $st['id'], $current, false ) . '>' . esc_html( $st['name'] ) . '</option>';
		}
		if ( ! $seen && $current ) {
			$cur = Repo::staff( $current );
			echo '<option value="' . $current . '" selected>' . esc_html( (string) ( $cur['name'] ?? '' ) ) . '</option>';
		}
		echo '</select></form>';
	}

	/** Nupp "Kustuta arve": read eemaldatakse ja poe laost müüdud tooted lähevad lattu tagasi. */
	private static function delete_form( array $t, array $sales ): void {
		$shop = (bool) array_filter( $sales, static fn( $s ) => ! empty( $s['woo_order_id'] ) );
		$msg  = $shop
			? __( 'Kustutan arve? Arve read eemaldatakse, poe laost müüdud tooted lähevad poe lattu ja värvid värvilattu tagasi.', 'sasipea-broneering' )
			: __( 'Kustutan arve? Arvele lisatud read eemaldatakse ja värvid lähevad värvilattu tagasi.', 'sasipea-broneering' );
		self::form_open( 'delete', 'sb-noprint' );
		echo '<input type="hidden" name="arve" value="' . (int) $t['id'] . '"><p style="margin-top:14px"><button class="button button-link-delete" type="submit" onclick="return window.confirm(this.getAttribute(\'data-confirm\'))" data-confirm="' . esc_attr( $msg ) . '">' . esc_html__( 'Kustuta arve', 'sasipea-broneering' ) . '</button></p>';
		if ( $shop ) {
			echo '<p class="description">' . esc_html__( 'Kustutamisel tühistatakse poe tellimused ja tooted lähevad lattu tagasi.', 'sasipea-broneering' ) . '</p>';
		}
		if ( array_filter( $sales, static fn( $s ) => ! empty( $s['tone'] ) ) ) {
			echo '<p class="description">' . esc_html__( 'Arvel olevad värvid ja vesinik lähevad kustutamisel värvilattu tagasi ja kaovad ka broneeringu värvide alt.', 'sasipea-broneering' ) . '</p>';
		}
		echo '</form>';
	}

	/* ================= Salvestamine ================= */

	/**
	 * Teenuste nimekiri pärast lisamist või eemaldamist. Puhas funktsioon (testitav).
	 * Viimast teenust eemaldada ei saa ja korraga on kuni Repo::MAX_COMBO teenust.
	 *
	 * @param list<int> $ids praegused teenused
	 * @return list<int>|null null, kui muudatus ei ole lubatud
	 */
	public static function services_after( array $ids, int $add, int $remove ): ?array {
		$ids = array_values( array_map( 'intval', $ids ) );
		if ( $remove > 0 ) {
			if ( ! in_array( $remove, $ids, true ) || count( $ids ) < 2 ) {
				return null;
			}
			return array_values( array_diff( $ids, array( $remove ) ) );
		}
		if ( $add <= 0 || in_array( $add, $ids, true ) || count( $ids ) >= Repo::MAX_COMBO ) {
			return null;
		}
		$ids[] = $add;
		return $ids;
	}

	/** Broneeringuta arve klient: otsing olemasolevate hulgast (nimi, telefon, e-post) või uus klient. Ost jääb kliendi ajalukku. */
	private static function client_box( array $t ): void {
		$c = Repo::client( (int) ( $t['client_id'] ?? 0 ) );
		echo '<div class="sb-k-card sb-k-client sb-noprint"><h2>' . esc_html__( 'Klient', 'sasipea-broneering' ) . '</h2>';
		if ( $c ) {
			self::form_open( 'client', 'sb-inline' );
			echo '<input type="hidden" name="arve" value="' . (int) $t['id'] . '"><input type="hidden" name="client_id" value="0">';
			echo '<strong><a href="' . esc_url( Admin::url( 'sb-clients&client=' . (int) $c['id'] ) ) . '">' . esc_html( trim( $c['first_name'] . ' ' . $c['last_name'] ) ) . '</a></strong> <span class="description">' . esc_html( implode( ' · ', array_filter( array( (string) $c['phone'], (string) $c['email'] ) ) ) ) . '</span> ';
			echo '<button class="button button-small button-link-delete" type="submit">' . esc_html__( 'Eemalda klient arvelt', 'sasipea-broneering' ) . '</button></form>';
			echo '<p class="description">' . esc_html__( 'Ost jääb selle kliendi ajalukku (Kliendid → kliendi kaart → Arved).', 'sasipea-broneering' ) . '</p></div>';
			return;
		}
		echo '<p class="description" style="margin-top:0">' . esc_html__( 'Vali klient, kui tahad, et ost jääks tema ajalukku. Kui klienti ei vali, läheb arvele Eraisik.', 'sasipea-broneering' ) . '</p>';
		self::form_open( 'client', 'sb-k-add' );
		echo '<input type="hidden" name="arve" value="' . (int) $t['id'] . '"><input type="hidden" name="client_id" id="sb-k-client-id" value="">';
		echo '<label class="sb-k-shop">' . esc_html__( 'Otsi klienti: telefon, eesnimi või perekonnanimi', 'sasipea-broneering' ) . '<input id="sb-k-client-q" type="search" autocomplete="off" placeholder="' . esc_attr__( 'nt Mari või 5551234', 'sasipea-broneering' ) . '" data-rest="' . esc_url( rest_url( 'sasipea/v1/admin/clients' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '"><span id="sb-k-client-list" class="sb-k-hits" role="listbox" aria-live="polite"></span></label></form>';
		echo '<details class="sb-k-newclient"><summary>' . esc_html__( 'Lisa uus klient', 'sasipea-broneering' ) . '</summary>';
		self::form_open( 'client', 'sb-k-add' );
		echo '<input type="hidden" name="arve" value="' . (int) $t['id'] . '"><input type="hidden" name="new" value="1">';
		echo '<label>' . esc_html__( 'Eesnimi', 'sasipea-broneering' ) . '<input name="first_name" required autocomplete="off"></label><label>' . esc_html__( 'Perekonnanimi', 'sasipea-broneering' ) . '<input name="last_name" autocomplete="off"></label><label>' . esc_html__( 'Telefon', 'sasipea-broneering' ) . '<input name="phone" inputmode="tel" autocomplete="off"></label><label>' . esc_html__( 'E-post', 'sasipea-broneering' ) . '<input name="email" type="email" autocomplete="off"></label>';
		echo '<button class="button" type="submit">' . esc_html__( 'Lisa klient arvele', 'sasipea-broneering' ) . '</button></form></details></div>';
		$i18n = array(
			'searching' => __( 'Otsin…', 'sasipea-broneering' ),
			'none'      => __( 'Sellist klienti ei leitud. Lisa uus klient allpool.', 'sasipea-broneering' ),
			'error'     => __( 'Otsing ebaõnnestus. Proovi uuesti.', 'sasipea-broneering' ),
		);
		echo '<script>(function(){var T=' . wp_json_encode( $i18n ) . ';' . <<<'JS'
var q=document.getElementById('sb-k-client-q');if(!q)return;var id=document.getElementById('sb-k-client-id'),list=document.getElementById('sb-k-client-list'),timer=null,seq=0;
function msg(t){list.textContent='';var e=document.createElement('em');e.textContent=t;list.appendChild(e);}
function show(items){list.textContent='';if(!items.length){msg(T.none);return;}items.forEach(function(c){var b=document.createElement('button');b.type='button';b.setAttribute('role','option');var a=document.createElement('span');a.textContent=(c.first_name+' '+c.last_name).trim();var m=document.createElement('small');m.textContent=[c.phone,c.email].filter(Boolean).join(' · ');b.appendChild(a);b.appendChild(m);b.addEventListener('click',function(){id.value=c.id;q.form.submit();});list.appendChild(b);});}
function run(){var v=q.value.trim();if(v.length<2){list.textContent='';return;}var my=++seq;msg(T.searching);var u=q.getAttribute('data-rest');fetch(u+(u.indexOf('?')<0?'?':'&')+'q='+encodeURIComponent(v),{credentials:'same-origin',headers:{'X-WP-Nonce':q.getAttribute('data-nonce')}}).then(function(r){if(!r.ok)throw 0;return r.json();}).then(function(j){if(my===seq)show(Array.isArray(j)?j:[]);}).catch(function(){if(my===seq)msg(T.error);});}
q.addEventListener('input',function(){clearTimeout(timer);timer=setTimeout(run,300);});
q.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();var b=list.querySelectorAll('button');if(b.length===1)b[0].click();}});
})();</script>
JS;
	}

	/** Seob broneeringuta arve kliendiga (olemasolev või uus) või eemaldab kliendi arvelt. */
	public static function handle_client(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_client' );
		$t    = self::open_ticket_from_post();
		$args = array( 'sb_saved' => null, 'arve' => (int) $t['id'] );
		if ( $t['booking_id'] ) {
			Admin::back( 'sb-kassa', $args + array( 'sb_error' => __( 'Selle arve klient tuleb broneeringult.', 'sasipea-broneering' ) ) );
		}
		$id = (int) Admin::post( 'client_id' );
		if ( Admin::post( 'new' ) ) {
			$first = sanitize_text_field( Admin::post( 'first_name' ) );
			$email = sanitize_email( Admin::post( 'email' ) );
			if ( '' === $first || ( '' !== trim( Admin::post( 'email' ) ) && ! is_email( $email ) ) ) {
				Admin::back( 'sb-kassa', $args + array( 'sb_error' => __( 'Uuel kliendil peab olema eesnimi; e-post peab olema korrektne või tühi.', 'sasipea-broneering' ) ) );
			}
			$id = Repo::upsert_client(
				array(
					'first_name' => $first,
					'last_name'  => sanitize_text_field( Admin::post( 'last_name' ) ),
					'phone'      => sanitize_text_field( Admin::post( 'phone' ) ),
					'email'      => $email,
				)
			);
		}
		$c = $id ? Repo::client( $id ) : null;
		if ( $id && ! $c ) {
			Admin::back( 'sb-kassa', $args + array( 'sb_error' => __( 'Klienti ei leitud.', 'sasipea-broneering' ) ) );
		}
		$wpdb->update(
			self::t( 'payments' ),
			array(
				'client_id'   => $c ? (int) $c['id'] : null,
				'client_name' => $c ? mb_substr( trim( $c['first_name'] . ' ' . $c['last_name'] ), 0, 190 ) : '',
			),
			array( 'id' => (int) $t['id'] )
		);
		Admin::back( 'sb-kassa', $args );
	}

	/**
	 * Teenuse read arvel: iga teenus eraldi oma hinnaga. Puhas funktsioon (testitav).
	 * Kui osade summa ei klapi arve teenuse hinnaga (hinda on käsitsi muudetud), läheb vahe viimasele reale.
	 *
	 * @param list<array{id?:int,name:string,cents:int,saved?:int}> $parts
	 * @return list<array{id:int,name:string,cents:int,saved:int}>
	 */
	public static function service_lines( array $parts, int $total, string $fallback ): array {
		$out = array();
		foreach ( $parts as $p ) {
			$out[] = array( 'id' => (int) ( $p['id'] ?? 0 ), 'name' => (string) $p['name'], 'cents' => max( 0, (int) $p['cents'] ), 'saved' => max( 0, (int) ( $p['saved'] ?? 0 ) ), 'staff_id' => (int) ( $p['staff_id'] ?? 0 ) );
		}
		if ( ! $out ) {
			return array( array( 'id' => 0, 'name' => $fallback, 'cents' => max( 0, $total ), 'saved' => 0, 'staff_id' => 0 ) );
		}
		$diff = $total - array_sum( array_column( $out, 'cents' ) );
		if ( 0 !== $diff ) {
			$last = count( $out ) - 1;
			if ( $out[ $last ]['cents'] + $diff < 0 ) {
				return array( array( 'id' => 0, 'name' => $fallback, 'cents' => max( 0, $total ), 'saved' => 0, 'staff_id' => 0 ) );
			}
			$out[ $last ]['cents'] += $diff;
			$out[ $last ]['saved']  = 0;
		}
		return $out;
	}

	/**
	 * Rea teenindajad broneeringuta arvel: teenuse id => teenindaja id. Teenus, mida siin pole, on arve teenindaja oma.
	 *
	 * @return array<int,int>
	 */
	public static function row_staff_map( array $t ): array {
		$raw = json_decode( (string) ( $t['service_staff'] ?? '' ), true );
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $sid => $staff_id ) {
			if ( (int) $sid > 0 && (int) $staff_id > 0 ) {
				$out[ (int) $sid ] = (int) $staff_id;
			}
		}
		return $out;
	}

	/** Maksmata arve teenuste osad: iga teenus oma teenindaja hinnaga (teenindaja tase määrab hinna). */
	private static function open_service_parts( array $t, ?array $b = null ): array {
		$b     = $b ?? ( $t['booking_id'] ? Repo::booking( (int) $t['booking_id'] ) : null );
		$combo = $b ? Repo::booking_service( $b ) : Repo::combo( (string) ( $t['service_ids'] ?? '' ) );
		$map   = $b ? array() : self::row_staff_map( $t );
		$staff = array();
		$parts = array();
		if ( $combo ) {
			$ids = Repo::ids_of( $combo );
			foreach ( $combo['parts'] ?? array() as $i => $part ) {
				$sid = (int) ( $ids[ $i ] ?? 0 );
				$who = (int) ( $map[ $sid ] ?? $t['staff_id'] );
				$staff[ $who ] ??= Repo::staff( $who );
				if ( ! $staff[ $who ] ) {
					$who             = (int) $t['staff_id'];
					$staff[ $who ] ??= Repo::staff( $who );
				}
				$svc     = Repo::service( $sid );
				$parts[] = array(
					'id'       => $sid,
					'name'     => (string) ( $svc['name'] ?? $t['service_label'] ),
					'cents'    => Pricing::price( (int) $part['price_cents'], (int) ( $staff[ $who ]['discount_pct'] ?? 0 ) ),
					'saved'    => (int) ( $part['saved_cents'] ?? 0 ),
					'staff_id' => $who,
				);
			}
		}
		return $parts;
	}

	/** Arve teenuse read: makstud arvel salvestatud read, maksmata arvel teenuste järgi arvutatud. */
	public static function ticket_service_lines( array $t, ?array $b = null ): array {
		$label = (string) $t['service_label'];
		$total = (int) $t['service_cents'];
		$saved = json_decode( (string) ( $t['service_lines'] ?? '' ), true );
		if ( 'paid' === $t['status'] ) {
			return self::service_lines( is_array( $saved ) ? $saved : array(), $total, $label );
		}
		$parts = self::open_service_parts( $t, $b );
		return self::service_lines( $parts, $total, $label );
	}

	/** Kas arvel on teenuse rida: broneeringuga arvel alati, broneeringuta arvel siis, kui teenus on lisatud. */
	public static function has_service( array $t ): bool {
		return ! empty( $t['booking_id'] ) || '' !== (string) ( $t['service_ids'] ?? '' );
	}

	/**
	 * Broneeringuta arve teenused pärast lisamist või eemaldamist (viimase võib ka eemaldada); null = ei sobi.
	 *
	 * @param list<int> $ids
	 * @return list<int>|null
	 */
	public static function ticket_services_after( array $ids, int $add, int $remove ): ?array {
		$ids = array_values( array_map( 'intval', $ids ) );
		if ( $remove > 0 ) {
			return in_array( $remove, $ids, true ) ? array_values( array_diff( $ids, array( $remove ) ) ) : null;
		}
		if ( $add <= 0 || in_array( $add, $ids, true ) || count( $ids ) >= Repo::MAX_COMBO ) {
			return null;
		}
		$ids[] = $add;
		return $ids;
	}

	/** Arve all: broneeringu teenused ja lisateenuse lisamine (nt klient võttis kohapeal hoolduse juurde). */
	private static function services_box( array $t, ?array $b ): void {
		$service = $b ? Repo::booking_service( $b ) : null;
		$ids     = $b ? ( $service ? Repo::ids_of( $service ) : array( (int) $b['service_id'] ) ) : Repo::parse_ids( (string) ( $t['service_ids'] ?? '' ) );
		echo '<h3>' . esc_html__( 'Lisa teenus', 'sasipea-broneering' ) . '</h3>';
		if ( count( $ids ) > ( $b ? 1 : 0 ) ) {
			echo '<div class="sb-k-svcs">';
			foreach ( $ids as $sid ) {
				$s = Repo::service( $sid );
				self::form_open( 'service', 'sb-inline' );
				echo '<input type="hidden" name="arve" value="' . (int) $t['id'] . '"><input type="hidden" name="remove" value="' . (int) $sid . '">';
				echo '<span>' . esc_html( $s['name'] ?? '' ) . '</span> <button class="button button-small button-link-delete" type="submit" aria-label="' . esc_attr( sprintf( /* translators: %s: service name */ __( 'Eemalda teenus %s', 'sasipea-broneering' ), $s['name'] ?? '' ) ) . '">' . esc_html__( 'Eemalda', 'sasipea-broneering' ) . '</button></form> ';
			}
			echo '</div>';
		}
		if ( count( $ids ) >= Repo::MAX_COMBO ) {
			echo '<p class="description">' . esc_html( sprintf( /* translators: %d: max services */ __( 'Ühel arvel saab olla kuni %d teenust.', 'sasipea-broneering' ), Repo::MAX_COMBO ) ) . '</p>';
			return;
		}
		self::form_open( 'service', 'sb-k-add' );
		echo '<input type="hidden" name="arve" value="' . (int) $t['id'] . '">';
		echo '<label>' . esc_html__( 'Teenus', 'sasipea-broneering' ) . '<select name="add" required><option value="">' . esc_html__( '— vali —', 'sasipea-broneering' ) . '</option>';
		foreach ( Repo::catalog( true ) as $cat ) {
			echo '<optgroup label="' . esc_attr( $cat['name'] ) . '">';
			foreach ( $cat['services'] as $s ) {
				if ( in_array( (int) $s['id'], $ids, true ) ) {
					continue;
				}
				$hint = $s['combo_pct'] ? sprintf( ' (%s, %s −%d %%)', $s['price_label'], __( 'koos teise teenusega', 'sasipea-broneering' ), $s['combo_pct'] ) : sprintf( ' (%s)', $s['price_label'] );
				printf( '<option value="%d">%s%s</option>', (int) $s['id'], esc_html( $s['name'] ), esc_html( $hint ) );
			}
			echo '</optgroup>';
		}
		echo '</select></label><button class="button" type="submit">' . esc_html__( 'Lisa teenus arvele', 'sasipea-broneering' ) . '</button></form>';
		echo '<p class="description">' . esc_html( ! $b ? __( 'Teenus läheb arvele müüja hinnaga ja tema tasu arvestusse makse kuupäevaga. Päevaplaani broneeringut ei teki. Koos teise teenusega kehtiv soodustus arvestatakse hinnas automaatselt.', 'sasipea-broneering' ) : __( 'Teenus lisatakse sama juuksuriõpilase broneeringule ja läheb tema tasu arvestusse. Koos teise teenusega kehtiv soodustus arvestatakse hinnas automaatselt. Broneeringu aeg kalendris ei muutu.', 'sasipea-broneering' ) ) . '</p>';
	}

	/** Lisab broneeringule teenuse või eemaldab selle; arve teenuse rida ja summa võetakse uuesti broneeringult. */
	public static function handle_service(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_service' );
		$t    = self::open_ticket_from_post();
		$args = array( 'sb_saved' => null, 'arve' => (int) $t['id'] );
		$b    = $t['booking_id'] ? Repo::booking( (int) $t['booking_id'] ) : null;
		if ( ! $b ) {
			// Broneeringuta arve: teenused elavad arvel endal (service_ids), hind müüja taseme järgi.
			$ids   = self::ticket_services_after( Repo::parse_ids( (string) ( $t['service_ids'] ?? '' ) ), (int) Admin::post( 'add' ), (int) Admin::post( 'remove' ) );
			$combo = $ids ? Repo::combo( $ids ) : null;
			if ( null === $ids || ( $ids && ! $combo ) ) {
				Admin::back( 'sb-kassa', $args + array( 'sb_error' => __( 'Vali teenus, mida arvel veel ei ole.', 'sasipea-broneering' ) ) );
			}
			$map   = array_intersect_key( self::row_staff_map( $t ), array_flip( $ids ) );
			$next  = array( 'service_ids' => $ids ? implode( ',', $ids ) : '', 'service_staff' => $map ? wp_json_encode( $map ) : '' ) + $t;
			$wpdb->update(
				self::t( 'payments' ),
				array(
					'service_ids'   => $ids ? implode( ',', $ids ) : null,
					'service_label' => $combo ? mb_substr( (string) $combo['name'], 0, 190 ) : '',
					'service_cents' => (int) array_sum( array_column( self::open_service_parts( $next ), 'cents' ) ),
					'service_staff' => $map ? wp_json_encode( $map ) : null,
				),
				array( 'id' => (int) $t['id'] )
			);
			Admin::back( 'sb-kassa', $args );
		}
		$service = Repo::booking_service( $b );
		$ids     = self::services_after( $service ? Repo::ids_of( $service ) : array( (int) $b['service_id'] ), (int) Admin::post( 'add' ), (int) Admin::post( 'remove' ) );
		$res     = null === $ids
			? new \WP_Error( 'sb_invalid', __( 'Vali teenus, mida arvel veel ei ole.', 'sasipea-broneering' ) )
			: BookingService::update( (int) $b['id'], array( 'service_ids' => $ids, 'keep_time' => true, 'notify' => false ), true );
		if ( is_wp_error( $res ) ) {
			Admin::back( 'sb-kassa', $args + array( 'sb_error' => $res->get_error_message() ) );
		}
		$wpdb->update( self::t( 'payments' ), array( 'service_label' => (string) $res['service_name'], 'service_cents' => (int) $res['price_cents'] ), array( 'id' => (int) $t['id'] ) );
		Admin::back( 'sb-kassa', $args );
	}

	private static function open_ticket_from_post(): array {
		$t = self::ticket( (int) Admin::post( 'arve' ) );
		if ( ! $t || 'open' !== $t['status'] ) {
			Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'sb_error' => __( 'Arvet ei leitud või see on juba makstud.', 'sasipea-broneering' ) ) );
		}
		return $t;
	}

	public static function handle_new(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_new' );
		if ( self::needs_opening() ) {
			Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'sb_error' => __( 'Kassa on avamata. Loe vahetusraha üle ja ava kassa, siis saad müüki alustada.', 'sasipea-broneering' ) ) );
		}
		$staff = Repo::staff( (int) Admin::post( 'staff_id' ) );
		if ( ! $staff ) {
			Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'sb_error' => __( 'Vali müüja.', 'sasipea-broneering' ) ) );
		}
		$wpdb->insert(
			self::t( 'payments' ),
			array(
				'staff_id'      => (int) $staff['id'],
				'client_name'   => '',
				'service_label' => '',
				'service_cents' => 0,
				'status'        => 'open',
				'created_at'    => Repo::utc( time() ),
				'created_by'    => get_current_user_id() ?: null,
			)
		);
		Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'arve' => (int) $wpdb->insert_id ) );
	}

	/**
	 * Otsingu tulemustest üheselt selge toode: ainus täpne koodivaste või ainus leid üldse.
	 *
	 * @param list<array> $found
	 */
	public static function pick_hit( array $found ): ?string {
		$exact = array_values( array_filter( $found, static fn( $f ) => ! empty( $f['exact'] ) ) );
		if ( 1 === count( $exact ) ) {
			return (string) $exact[0]['key'];
		}
		return ! $exact && 1 === count( $found ) ? (string) $found[0]['key'] : null;
	}

	public static function handle_add(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_add' );
		$t    = self::open_ticket_from_post();
		$item = Admin::post( 'item' );
		$code = Admin::post( 'shop_code' );
		$key  = Admin::post( 'shop_key' );
		$res  = null;
		if ( preg_match( '/^woo:\d+:\d+$/', $key ) ) {
			// Otsingu tulemustest valitud poe toode. Hind ja nimi võetakse müügi hetkel poest.
			$item = $key;
		} elseif ( '' !== $code ) {
			// Kood või nimi ilma valikuta (nt triipkoodilugeja ja Enter): sobib täpne koodivaste või ainus leid.
			$found = Integrations\Woo::search( $code );
			$pick  = self::pick_hit( is_wp_error( $found ) ? array() : $found );
			if ( is_wp_error( $found ) ) {
				$res = $found;
			} elseif ( null === $pick ) {
				$res = new \WP_Error( 'sb_invalid', $found ? __( 'Leiti mitu toodet. Vali õige toode otsingu tulemustest.', 'sasipea-broneering' ) : __( 'Sellist toodet poest ei leitud. Proovi nime osa või triipkoodi.', 'sasipea-broneering' ) );
			} else {
				$item = $pick;
			}
		}
		$res = $res ?? Repo::add_sale( (int) $t['staff_id'], $t['booking_id'] ? (int) $t['booking_id'] : null, $item, (float) str_replace( ',', '.', Admin::post( 'qty' ) ), time(), true );
		if ( is_wp_error( $res ) ) {
			Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'arve' => (int) $t['id'], 'sb_error' => $res->get_error_message() ) );
		}
		$wpdb->update( self::t( 'sales' ), array( 'payment_id' => (int) $t['id'] ), array( 'id' => (int) $res ) );
		Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'arve' => (int) $t['id'] ) );
	}

	/** Kinkekaardi müük: arvele lisatakse rida vaba summaga. Kood tekib arve maksmisel. */
	public static function handle_gift(): void {
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_gift' );
		$t     = self::open_ticket_from_post();
		$args  = array( 'sb_saved' => null, 'arve' => (int) $t['id'] );
		$cents = self::parse_money( Admin::post( 'amount' ) );
		$res   = null === $cents ? new \WP_Error( 'sb_invalid', __( 'Kinkekaardi summa ei ole korrektne.', 'sasipea-broneering' ) ) : Giftcards::add_to_ticket( $t, $cents, array( 'recipient' => Admin::post( 'recipient' ), 'sender' => Admin::post( 'sender' ), 'greeting' => Admin::post( 'greeting' ) ) );
		if ( is_wp_error( $res ) ) {
			$args['sb_error'] = $res->get_error_message();
		}
		Admin::back( 'sb-kassa', $args );
	}

	/** Leht Kinkekaardid: kinnitamata SASI-kaardi toimingu uus katse (tagastus kaardile). */
	public static function handle_gift_retry(): void {
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_gift_retry' );
		$res  = Giftcards::retry_unsettled( (int) Admin::post( 'id' ) );
		$args = array( 'kinkekaardid' => 1 );
		if ( is_wp_error( $res ) ) {
			$args['sb_saved'] = null;
			$args['sb_error'] = $res->get_error_message();
		}
		Admin::back( 'sb-kassa', $args );
	}

	/** Nupp "Prindi kinkekaart": suunab sasipea.ee kaardi PDF-ile (allkirjastatud link, võtit brauserisse ei lähe). */
	public static function handle_gift_pdf(): void {
		if ( ! current_user_can( 'sb_manage_bookings' ) ) {
			wp_die( esc_html__( 'Sul pole selleks õigust.', 'sasipea-broneering' ), 403 );
		}
		check_admin_referer( 'sb_kassa_gift_pdf' );
		$url = Giftcards::pdf_link( isset( $_GET['id'] ) ? (int) $_GET['id'] : 0 );
		if ( '' === $url ) {
			wp_die( esc_html__( 'Kinkekaardi PDF-i ei saanud avada. Proovi uuesti või ava kaart sasipea.ee-s: WooCommerce → Kinkekaardid.', 'sasipea-broneering' ), 502 );
		}
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect -- aadress on kontrollitud: seadistatud poe host, https.
		exit;
	}

	public static function handle_remove(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_remove' );
		$t  = self::open_ticket_from_post();
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'sales' ) . ' WHERE id = %d AND payment_id = %d', (int) Admin::post( 'id' ), (int) $t['id'] ) );
		$res = $id ? Repo::delete_sale( $id ) : true;
		$args = array( 'sb_saved' => null, 'arve' => (int) $t['id'] );
		if ( is_wp_error( $res ) ) {
			$args['sb_error'] = $res->get_error_message();
		}
		Admin::back( 'sb-kassa', $args );
	}

	public static function handle_pay(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_pay' );
		$t      = self::open_ticket_from_post();
		$err    = null;
		$today  = self::cash_day( self::today() );
		if ( ! $today ) {
			Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'arve' => (int) $t['id'], 'sb_error' => __( 'Kassa on avamata. Loe vahetusraha üle ja ava kassa, siis saad makse teha.', 'sasipea-broneering' ) ) );
		}
		if ( $today && $today['closed_at'] ) {
			Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'arve' => (int) $t['id'], 'sb_error' => __( 'Kassa on tänaseks suletud. Makse tegemiseks ava kassa uuesti (Kassa lehel nupp "Ava kassa uuesti").', 'sasipea-broneering' ) ) );
		}
		$inv_day = (string) ( $t['invoice_date'] ?? '' );
		$inv_cd  = '' !== $inv_day && $inv_day < self::today() ? self::cash_day( $inv_day ) : null;
		if ( $inv_cd && $inv_cd['closed_at'] ) {
			Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'arve' => (int) $t['id'], 'sb_error' => __( 'Arve kuupäeva kassa on juba suletud. Muuda arve kuupäeva või ava selle päeva kassa uuesti.', 'sasipea-broneering' ) ) );
		}
		$service   = (int) $t['service_cents'];
		$svc_lines = array();
		if ( self::has_service( $t ) ) {
			// Iga teenus on arvel eraldi real oma hinnaga; teenuse hind kokku on ridade summa.
			$raw_parts = isset( $_POST['service_part'] ) && is_array( $_POST['service_part'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['service_part'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification -- kontrollitud guard()'is.
			$raw_names = isset( $_POST['service_part_name'] ) && is_array( $_POST['service_part_name'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['service_part_name'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
			if ( $raw_parts ) {
				$service    = 0;
				$open_lines = self::ticket_service_lines( $t );
				foreach ( array_values( $raw_parts ) as $i => $v ) {
					$c = self::parse_money( (string) $v );
					if ( null === $c ) {
						$err = __( 'Teenuse hind ei ole korrektne summa.', 'sasipea-broneering' );
						break;
					}
					$service      += $c;
					$open_line   = $open_lines[ $i ] ?? array();
					$svc_lines[] = array(
						'id'       => (int) ( $open_line['id'] ?? 0 ),
						'name'     => mb_substr( (string) ( $open_line['name'] ?? ( array_values( $raw_names )[ $i ] ?? $t['service_label'] ) ), 0, 190 ),
						'cents'    => $c,
						'staff_id' => (int) ( $open_line['staff_id'] ?? 0 ) ?: (int) $t['staff_id'],
					);
				}
			} else {
				$parsed = self::parse_money( Admin::post( 'service_price' ) );
				if ( null === $parsed ) {
					$err = __( 'Teenuse hind ei ole korrektne summa.', 'sasipea-broneering' );
				} else {
					$service = $parsed;
				}
			}
		}
		$sales = self::sales( $t );
		if ( ! self::has_service( $t ) && ! $sales ) {
			$err = __( 'Arvel pole ühtegi rida.', 'sasipea-broneering' );
		}
		$split = null;
		if ( ! $err ) {
			$raw = array();
			foreach ( array_keys( self::METHODS ) as $m ) {
				$raw[ $m ] = Admin::post( 'pay_' . $m );
			}
			$split = self::settle( self::total( $service, $sales ), $raw );
			$err   = is_string( $split ) ? $split : null;
		}
		// Kinkekaardiga makstav osa: kood peab kehtima ja jääki peab jätkuma. Uut kinkekaarti kinkekaardiga osta ei saa.
		$gift_card   = null;
		$gift_remote = '';
		$gift        = ! $err ? (int) $split['parts']['gift'] : 0;
		if ( $gift > 0 ) {
			$code      = Admin::post( 'gift_code' );
			$payable   = self::total( $service, $sales ) - Giftcards::sold_cents( $sales );
			if ( '' === $code ) {
				$err = __( 'Kirjuta kinkekaardi kood.', 'sasipea-broneering' );
			} elseif ( Integrations\GiftApi::is_code( $code ) ) {
				// sasipea.ee kaart (SASI-…): jääk ja kehtivus küsitakse sasipea.ee-st.
				$gift_remote = Integrations\GiftApi::normalize( $code );
				$err         = Giftcards::remote_check( $gift_remote, $gift, $payable );
			} else {
				$gift_card = Giftcards::find( $code );
				$err       = Giftcards::check_use( $gift_card, $gift, $payable, self::today() );
			}
		}
		if ( $err ) {
			Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'arve' => (int) $t['id'], 'sb_error' => $err ) );
		}
		// Poe tooted: tellimus tehakse ja ladu väheneb alles nüüd, arve maksmisel.
		$shop = Repo::complete_shop_sales( (int) $t['id'], $t['booking_id'] ? (int) $t['booking_id'] : null );
		if ( is_wp_error( $shop ) ) {
			Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'arve' => (int) $t['id'], 'sb_error' => __( 'Makset ei salvestatud, sest poe tellimuse tegemine ebaõnnestus: ', 'sasipea-broneering' ) . $shop->get_error_message() ) );
		}
		$fail = static function ( string $msg ) use ( $t ): void {
			Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'arve' => (int) $t['id'], 'sb_error' => $msg ) );
		};
		// Müüdavad kinkekaardid: kood (SASI-…) tehakse sasipea.ee-s. Kliendi e-posti olemasolul saadab sasipea.ee PDF-i kohe.
		$pdf_to = sanitize_email( Admin::post( 'email' ) );
		$issued = Giftcards::issue_for_payment( (int) $t['id'], is_email( $pdf_to ) ? $pdf_to : '' );
		if ( is_wp_error( $issued ) ) {
			$fail( __( 'Arvet ei kinnitatud, sest kinkekaardi müük ei õnnestunud: ', 'sasipea-broneering' ) . $issued->get_error_message() );
		}
		// SASI-kaardiga makstav osa võetakse kaardilt maha viimase sammuna; kui see ei õnnestu, arvet kinni ei panda.
		if ( '' !== $gift_remote ) {
			$used = Giftcards::remote_use( (int) $t['id'], $gift_remote, $gift );
			if ( is_wp_error( $used ) ) {
				$fail( __( 'Arvet ei kinnitatud: ', 'sasipea-broneering' ) . $used->get_error_message() );
			}
		} else {
			// Varasem pooleli jäänud SASI-kaardi katse sellel arvel: pannakse kaardile tagasi. Kui sasipea.ee ei vasta,
			// jääb see lehele Kinkekaardid kinnitamata toiminguks ja muu makse läheb edasi.
			Giftcards::settle_stale( (int) $t['id'] );
		}
		if ( $gift_card && ! Giftcards::redeem( (int) $gift_card['id'], (int) $t['id'], $gift ) ) {
			Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'arve' => (int) $t['id'], 'sb_error' => __( 'Makset ei salvestatud, sest kinkekaardi jääk muutus vahepeal. Kontrolli koodi uuesti.', 'sasipea-broneering' ) ) );
		}
		$method = $split['method'];
		$now    = Repo::utc( time() );
		// Arve kuupäev: varasema päeva arve läheb selle päeva aruandesse (kellaaeg jääb praegune).
		$paid_at = $now;
		$inv     = (string) ( $t['invoice_date'] ?? '' );
		if ( '' !== $inv && $inv < self::today() ) {
			$paid_at = Repo::utc( ( new \DateTimeImmutable( $inv . ' ' . wp_date( 'H:i:s' ), Settings::tz() ) )->getTimestamp() );
		}
		$wpdb->update(
			self::t( 'payments' ),
			array(
				'service_cents' => $service,
				'service_lines' => $svc_lines ? wp_json_encode( $svc_lines ) : null,
				'total_cents'   => self::total( $service, $sales ),
				'method'        => $method,
				'cash_cents'    => $split['parts']['cash'],
				'card_cents'    => $split['parts']['card'],
				'transfer_cents' => $split['parts']['transfer'],
				'gift_cents'    => $split['parts']['gift'],
				// Kliendita müük: arvele läheb "Eraisik".
				'client_name'   => ! $t['booking_id'] && '' === trim( (string) $t['client_name'] ) ? __( 'Eraisik', 'sasipea-broneering' ) : (string) $t['client_name'],
				'cash_given_cents' => $split['given'],
				'status'        => 'paid',
				'paid_at'       => $paid_at,
				'paid_by'       => get_current_user_id() ?: null,
			),
			array( 'id' => (int) $t['id'] )
		);
		if ( $t['booking_id'] ) {
			$b = Repo::booking( (int) $t['booking_id'] );
			// Tasu arvestus loeb teenust broneeringu hinna ja staatuse "Kohal" järgi.
			$wpdb->update( self::t( 'bookings' ), array( 'price_cents' => $service, 'updated_at' => $now ), array( 'id' => (int) $t['booking_id'] ) );
			if ( $b && 'arrived' !== $b['status'] ) {
				BookingService::update( (int) $t['booking_id'], array( 'status' => 'arrived' ) );
			}
			Repo::log( (int) $t['booking_id'], 'paid', array( 'payment' => (int) $t['id'], 'method' => $method, 'total' => self::total( $service, $sales ) ) );
			// Päevaplaanis lõpeb broneering arve tegemise ajal: varem tehtud arve lühendab, hiljem tehtud pikendab.
			if ( $b ) {
				$old_end = Repo::ts( $b['end_utc'] );
				$new_end = self::end_after_payment( Repo::ts( $b['start_utc'] ), $old_end, time() );
				if ( $new_end !== $old_end ) {
					$wpdb->update( self::t( 'bookings' ), array( 'end_utc' => Repo::utc( $new_end ) ), array( 'id' => (int) $t['booking_id'] ) );
					Repo::log( (int) $t['booking_id'], 'end_adjusted', array( 'from' => $b['end_utc'], 'to' => Repo::utc( $new_end ) ) );
				}
			}
		}
		$args  = array( 'arve' => (int) $t['id'] );
		$email = Admin::post( 'send_receipt' ) ? sanitize_email( Admin::post( 'email' ) ) : '';
		if ( Admin::post( 'send_receipt' ) && '' === $email ) {
			$args['sb_error'] = __( 'Makse on salvestatud, aga kviitungit ei saadetud, sest e-posti aadress puudub või on vigane. Saada see kviitungi lehelt.', 'sasipea-broneering' );
		}
		if ( '' !== $email && ! self::send_receipt( (int) $t['id'], $email ) ) {
			$args['sb_error'] = __( 'Makse on salvestatud, aga kviitungi saatmine e-postiga ebaõnnestus. Proovi kviitungi lehelt uuesti.', 'sasipea-broneering' );
		}
		Admin::back( 'sb-kassa', $args );
	}

	public static function handle_mail(): void {
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_mail' );
		$id    = (int) Admin::post( 'arve' );
		$t     = self::ticket( $id );
		$email = sanitize_email( Admin::post( 'email' ) );
		$args  = array( 'arve' => $id, 'sb_saved' => null );
		if ( ! $t || 'paid' !== $t['status'] ) {
			$args['sb_error'] = __( 'Kviitungit saab saata ainult makstud arve kohta.', 'sasipea-broneering' );
		} elseif ( ! is_email( $email ) ) {
			$args['sb_error'] = __( 'Sisesta korrektne e-posti aadress.', 'sasipea-broneering' );
		} elseif ( ! self::send_receipt( $id, $email ) ) {
			$args['sb_error'] = __( 'Kviitungi saatmine ebaõnnestus. Proovi uuesti.', 'sasipea-broneering' );
		} else {
			$args['sb_sent'] = 1;
		}
		Admin::back( 'sb-kassa', $args );
	}

	/**
	 * Kviitungi read e-kirja jaoks. Puhas funktsioon (testitav).
	 *
	 * @param list<array{label:string,qty:string,total:string}> $lines
	 */
	public static function receipt_html( array $head, array $lines, string $total ): string {
		$e    = static fn( string $v ): string => htmlspecialchars( $v, ENT_QUOTES, 'UTF-8' );
		$td   = 'padding:8px 10px;border-bottom:1px solid #eee;';
		$html = '<p style="margin:0 0 12px">' . implode( '<br>', array_map( $e, $head ) ) . '</p>';
		$html .= '<table role="presentation" cellspacing="0" cellpadding="0" style="border-collapse:collapse;width:100%;max-width:520px">';
		foreach ( $lines as $l ) {
			$html .= '<tr><td style="' . $td . '">' . $e( $l['label'] ) . '</td><td style="' . $td . 'text-align:right;white-space:nowrap">' . $e( $l['qty'] ) . '</td><td style="' . $td . 'text-align:right;white-space:nowrap">' . $e( $l['total'] ) . '</td></tr>';
		}
		$html .= '<tr><td colspan="2" style="padding:10px;font-weight:bold">Kokku</td><td style="padding:10px;text-align:right;font-weight:bold;white-space:nowrap">' . $e( $total ) . '</td></tr></table>';
		return $html;
	}

	/** Saadab makstud arve kviitungi e-postiga ja jätab meelde, kuhu ja millal. */
	public static function send_receipt( int $id, string $to ): bool {
		global $wpdb;
		$t = self::ticket( $id );
		if ( ! $t || 'paid' !== $t['status'] || ! is_email( $to ) ) {
			return false;
		}
		$set   = Settings::get();
		$staff = Repo::staff( (int) $t['staff_id'] );
		$lines = array();
		if ( self::has_service( $t ) ) {
			foreach ( self::ticket_service_lines( $t ) as $l ) {
				$lines[] = array( 'label' => $l['name'], 'qty' => '1', 'total' => Settings::money( $l['cents'] ) );
			}
		}
		foreach ( self::sales( $t ) as $s ) {
			$lines[] = array( 'label' => $s['label'], 'qty' => $s['qty_label'], 'total' => $s['total_label'] );
		}
		/* translators: %d: receipt number */
		$title = sprintf( __( 'Arve nr %d', 'sasipea-broneering' ), $id );
		$head  = array_filter(
			array(
				'' !== (string) $t['client_name'] ? __( 'Klient', 'sasipea-broneering' ) . ': ' . $t['client_name'] : '',
				( $t['booking_id'] ? __( 'Teenindas', 'sasipea-broneering' ) : __( 'Müüja', 'sasipea-broneering' ) ) . ': ' . ( $staff['name'] ?? '' ),
				__( 'Makstud', 'sasipea-broneering' ) . ': ' . Format::local( $t['paid_at'] )->format( 'd.m.Y H:i' ) . ', ' . self::method_label( $t ),
			)
		);
		$web  = esc_html( $set['salon_web'] );
		$body = '<div style="font-family:Arial,sans-serif;font-size:15px;line-height:1.5;color:#222"><h2 style="margin:0 0 4px;font-size:20px">' . esc_html( $title ) . '</h2>'
			. '<p style="margin:0 0 16px;color:#555">' . esc_html( $set['from_name'] ) . '</p>'
			. self::receipt_html( array_values( $head ), $lines, Settings::money( (int) $t['total_cents'] ) )
			. implode( '', array_map( static fn( $u ) => '<p style="margin:10px 0 0">' . esc_html( Giftcards::use_line( $u ) ) . '</p>', Giftcards::uses_for_payment( $id ) ) )
			. ( '' !== trim( (string) ( $t['info_text'] ?? '' ) ) ? '<p style="margin:14px 0 0">' . nl2br( esc_html( (string) $t['info_text'] ) ) . '</p>' : '' )
			. '<p style="margin:18px 0 0">' . esc_html__( 'Aitäh, et käisid! Ootame sind tagasi.', 'sasipea-broneering' ) . '</p>'
			. '<hr style="border:none;border-top:1px solid #ddd;margin:24px 0 12px"><p style="color:#555;font-size:13px;margin:0">' . esc_html( $set['from_name'] . ' · ' . $set['salon_address'] . ' · tel ' . $set['salon_phone'] ) . ' · <a href="https://' . $web . '">' . $web . '</a></p></div>';
		$ok = wp_mail(
			$to,
			$title . ' – ' . $set['from_name'],
			$body,
			array(
				'Content-Type: text/html; charset=UTF-8',
				sprintf( 'From: %s <%s>', $set['from_name'], $set['from_email'] ),
			)
		);
		if ( $ok ) {
			$wpdb->update( self::t( 'payments' ), array( 'email' => $to, 'emailed_at' => Repo::utc( time() ) ), array( 'id' => $id ) );
		}
		return (bool) $ok;
	}

	/** Omanik saab makse tühistada (nt vale makseviis); arve avaneb uuesti muutmiseks. */
	public static function handle_reopen(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_settings', 'sb_kassa_reopen' );
		$id = (int) Admin::post( 'arve' );
		$t  = self::ticket( $id );
		if ( $t && 'paid' === $t['status'] ) {
			$back = Giftcards::refund_payment( $id ); // kinkekaardiga makstud osa läheb kaardile tagasi
			if ( is_wp_error( $back ) ) {
				Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'arve' => $id, 'sb_error' => __( 'Makset ei tühistatud, sest kinkekaardile tagastamine ei õnnestunud: ', 'sasipea-broneering' ) . $back->get_error_message() ) );
			}
		}
		$wpdb->update( self::t( 'payments' ), array( 'status' => 'open', 'method' => null, 'cash_cents' => 0, 'card_cents' => 0, 'transfer_cents' => 0, 'gift_cents' => 0, 'service_lines' => null, 'service_cents' => (int) ( $t ? array_sum( array_column( self::open_service_parts( array( 'status' => 'open' ) + $t ), 'cents' ) ) ?: $t['service_cents'] : 0 ), 'cash_given_cents' => null, 'paid_at' => null, 'paid_by' => null, 'total_cents' => 0, 'emailed_at' => null ), array( 'id' => $id, 'status' => 'paid' ) );
		Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'arve' => $id ) );
	}

	/**
	 * Kustutab arve koos ridadega. Poe laost müüdud toote rida eemaldatakse alles siis, kui poe tellimuse
	 * tühistamine õnnestus (pood paneb toote lattu tagasi); kui mõni tühistamine ebaõnnestub, jääb arve alles.
	 * Makstud arvet saab kustutada ainult omanik.
	 */
	public static function handle_delete(): void {
		global $wpdb;
		Admin::guard( 'sb_manage_bookings', 'sb_kassa_delete' );
		$t = self::ticket( (int) Admin::post( 'arve' ) );
		if ( ! $t ) {
			Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'sb_error' => __( 'Arvet ei leitud.', 'sasipea-broneering' ) ) );
		}
		if ( 'paid' === $t['status'] && ! current_user_can( 'sb_manage_settings' ) ) {
			wp_die( esc_html__( 'Sul pole selleks õigust.', 'sasipea-broneering' ), 403 );
		}
		// Sellel arvel müüdud sasipea.ee kinkekaardid tühistatakse koos arvega. Kui mõnda on juba kasutatud, jääb arve alles.
		$can = Giftcards::can_cancel_sold( (int) $t['id'] );
		if ( is_wp_error( $can ) ) {
			Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'arve' => (int) $t['id'], 'sb_error' => __( 'Arvet ei tühistatud: ', 'sasipea-broneering' ) . $can->get_error_message() ) );
		}
		// Kinkekaardiga makstud osa pannakse kaardile tagasi enne, kui midagi kustutatakse.
		$back = Giftcards::refund_payment( (int) $t['id'] );
		if ( is_wp_error( $back ) ) {
			Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'arve' => (int) $t['id'], 'sb_error' => __( 'Arvet ei tühistatud, sest kinkekaardile tagastamine ei õnnestunud: ', 'sasipea-broneering' ) . $back->get_error_message() ) );
		}
		$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'sales' ) . ' WHERE payment_id = %d OR ( booking_id IS NOT NULL AND booking_id = %d AND payment_id IS NULL ) ORDER BY id', (int) $t['id'], (int) $t['booking_id'] ) ) );
		foreach ( $ids as $sale_id ) {
			$res = Repo::delete_sale( $sale_id );
			if ( is_wp_error( $res ) ) {
				Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'arve' => (int) $t['id'], 'sb_error' => __( 'Arvet ei kustutatud: ', 'sasipea-broneering' ) . $res->get_error_message() ) );
			}
		}
		$wpdb->delete( self::t( 'payments' ), array( 'id' => (int) $t['id'] ) );
		if ( $t['booking_id'] ) {
			Repo::log( (int) $t['booking_id'], 'payment_deleted', array( 'payment' => (int) $t['id'] ) );
		}
		Admin::back( 'sb-kassa', array( 'sb_saved' => null, 'sb_deleted' => 1 ) );
	}
}
