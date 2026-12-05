<?php
use PHPUnit\Framework\TestCase;
use SB\Kassa;

final class KassaTest extends TestCase {

	public function test_hind_muutub_teenuste_vahe_vorra(): void {
		// Lõikus 20 € + hooldus koos teise teenusega 14 €: 20 -> 34.
		$this->assertSame( 3400, \SB\BookingService::price_after_change( 2000, 2000, 3400 ) );
		// Käsitsi kokku lepitud 15 € jääb aluseks: 15 + 14.
		$this->assertSame( 2900, \SB\BookingService::price_after_change( 1500, 2000, 3400 ) );
		// Eemaldamine viib tagasi; alla nulli ei lähe.
		$this->assertSame( 2000, \SB\BookingService::price_after_change( 3400, 3400, 2000 ) );
		$this->assertSame( 0, \SB\BookingService::price_after_change( 500, 3400, 2000 ) );
	}

	public function test_lisateenuse_lisamine_ja_eemaldamine(): void {
		$this->assertSame( array( 1, 13 ), \SB\Kassa::services_after( array( 1 ), 13, 0 ) );
		$this->assertSame( null, \SB\Kassa::services_after( array( 1, 13 ), 13, 0 ) ); // juba arvel
		$this->assertSame( null, \SB\Kassa::services_after( array( 1 ), 0, 0 ) );
		$this->assertSame( array( 1 ), \SB\Kassa::services_after( array( 1, 13 ), 0, 13 ) );
		$this->assertSame( array( 13 ), \SB\Kassa::services_after( array( 1, 13 ), 0, 1 ) );
		$this->assertSame( null, \SB\Kassa::services_after( array( 1 ), 0, 1 ) ); // viimast ei saa eemaldada
		$this->assertSame( null, \SB\Kassa::services_after( array( 1, 2, 3, 4, 5 ), 6, 0 ) ); // kuni 5 teenust
	}


	public function test_arve_summa_on_teenus_pluss_read(): void {
		$this->assertSame( 2000 + 900 + 1800, Kassa::total( 2000, array( array( 'total_cents' => 900 ), array( 'total_cents' => '1800' ) ) ) );
		$this->assertSame( 1800, Kassa::total( 0, array( array( 'total_cents' => 1800 ) ) ) );
		$this->assertSame( 0, Kassa::total( -5, array() ) );
	}

	public function test_paeva_kokkuvote_makseviiside_kaupa(): void {
		$s = Kassa::summarize(
			array(
				array( 'method' => 'cash', 'total_cents' => 2000 ),
				array( 'method' => 'card', 'total_cents' => '4750' ),
				array( 'method' => 'card', 'total_cents' => 1250 ),
				array( 'method' => 'transfer', 'total_cents' => 3000 ),
			)
		);
		$this->assertSame( array( 'cash' => 2000, 'card' => 6000, 'transfer' => 3000, 'gift' => 0 ), $s['methods'] );
		$this->assertSame( 4, $s['count'] );
		$this->assertSame( 11000, $s['total'] );
	}

	public function test_paevalopu_aruanne_tehingute_arv_ja_liigid(): void {
		$r = Kassa::day_report(
			array(
				array( 'method' => 'card', 'total_cents' => 3350, 'card_cents' => 3350, 'service_cents' => 2000 ),
				array( 'method' => 'mixed', 'total_cents' => 4500, 'cash_cents' => 1000, 'card_cents' => 1000, 'transfer_cents' => 2500, 'service_cents' => 0 ),
				array( 'method' => 'cash', 'total_cents' => 2000, 'service_cents' => 2000 ), // vana makse ilma osadeta
			),
			array(
				array( 'kind' => 'material', 'total_cents' => '1350' ),
				array( 'kind' => 'product', 'total_cents' => 4500 ),
			)
		);
		$this->assertSame( array( 'cash' => 3000, 'card' => 4350, 'transfer' => 2500, 'gift' => 0 ), $r['methods'] );
		$this->assertSame( array( 'cash' => 2, 'card' => 2, 'transfer' => 1, 'gift' => 0 ), $r['counts'] );
		$this->assertSame( array( 'service' => 4000, 'product' => 4500, 'material' => 1350, 'giftcard' => 0 ), $r['kinds'] );
		$this->assertSame( 9850, $r['total'] );
		$this->assertSame( $r['total'], array_sum( $r['kinds'] ) );
		$this->assertSame( 3, $r['count'] );
	}

	public function test_sularaha_seis_kassas(): void {
		$st = Kassa::cash_state( 5000, 5390, array( array( 'kind' => 'in', 'amount_cents' => '2000' ), array( 'kind' => 'out', 'amount_cents' => 1250 ), array( 'kind' => 'out', 'amount_cents' => 300 ) ) );
		$this->assertSame( array( 'float' => 5000, 'sales' => 5390, 'in' => 2000, 'out' => 1550, 'expected' => 10840 ), $st );
		$this->assertSame( 0, Kassa::cash_state( 0, 0, array() )['expected'] );
		$this->assertSame( 'klapib', Kassa::diff_label( 0 ) );
		$this->assertSame( '+2,50 €', Kassa::diff_label( 250 ) );
		$this->assertSame( '−3,90 €', Kassa::diff_label( -390 ) );
	}

	public function test_poe_toode_ootab_maksmist_kuni_tellimust_pole(): void {
		$base = array( 'id' => 1, 'booking_id' => null, 'staff_id' => 1, 'kind' => 'product', 'label' => 'Juuksekumm', 'qty' => '1.00', 'total_cents' => 950, 'sold_at' => '2026-12-02 10:00:00' );
		$this->assertSame( true, \SB\Repo::sale_out( $base + array( 'woo_order_id' => null, 'woo_product_id' => 55 ) )['woo_pending'] );
		$this->assertSame( false, \SB\Repo::sale_out( $base + array( 'woo_order_id' => 87692, 'woo_product_id' => 55 ) )['woo_pending'] );
		$this->assertSame( false, \SB\Repo::sale_out( $base + array( 'woo_order_id' => null, 'woo_product_id' => 0 ) )['woo_pending'] );
	}

	public function test_kviitungi_kiri_sisaldab_ridu_ja_kogusummat(): void {
		$html = Kassa::receipt_html( array( 'Klient: Mari <Tamm>' ), array( array( 'label' => 'Juukselõikus', 'qty' => '1', 'total' => '20 €' ), array( 'label' => 'Värv', 'qty' => '45 g', 'total' => '13,50 €' ) ), '33,50 €' );
		$this->assertSame( true, str_contains( $html, 'Juukselõikus' ) );
		$this->assertSame( true, str_contains( $html, '45 g' ) );
		$this->assertSame( true, str_contains( $html, '33,50 €' ) );
		$this->assertSame( true, str_contains( $html, 'Mari &lt;Tamm&gt;' ) );
		$this->assertSame( false, str_contains( $html, '<Tamm>' ) );
	}

	public function test_summa_sisestus_eurodes(): void {
		$this->assertSame( 1250, Kassa::parse_money( '12,5' ) );
		$this->assertSame( 1250, Kassa::parse_money( '12.50 €' ) );
		$this->assertSame( 0, Kassa::parse_money( '0' ) );
		$this->assertSame( 1999, Kassa::parse_money( '19,99' ) );
		$this->assertSame( null, Kassa::parse_money( '' ) );
		$this->assertSame( null, Kassa::parse_money( 'abc' ) );
		$this->assertSame( null, Kassa::parse_money( '-3' ) );
	}

	public function test_poe_otsingust_valitakse_ainult_uhene_toode(): void {
		$a = array( 'key' => 'woo:1:0', 'exact' => true );
		$b = array( 'key' => 'woo:2:0', 'exact' => false );
		$c = array( 'key' => 'woo:3:0', 'exact' => false );
		$this->assertSame( 'woo:1:0', Kassa::pick_hit( array( $b, $a, $c ) ) );
		$this->assertSame( 'woo:2:0', Kassa::pick_hit( array( $b ) ) );
		$this->assertSame( null, Kassa::pick_hit( array( $b, $c ) ) );
		$this->assertSame( null, Kassa::pick_hit( array() ) );
		$this->assertSame( null, Kassa::pick_hit( array( $a, array( 'key' => 'woo:9:0', 'exact' => true ) ) ) );
	}

	public function test_jagatud_makse_osad_peavad_andma_kogusumma(): void {
		$r = Kassa::settle( 5000, array( 'cash' => '10', 'card' => '10', 'transfer' => '30' ) );
		$this->assertSame( array( 'cash' => 1000, 'card' => 1000, 'transfer' => 3000, 'gift' => 0 ), $r['parts'] );
		$this->assertSame( 'mixed', $r['method'] );
		$this->assertSame( true, is_string( Kassa::settle( 5000, array( 'cash' => '10', 'card' => '10' ) ) ) );
		$this->assertSame( true, is_string( Kassa::settle( 5000, array( 'card' => '60' ) ) ) );
		$this->assertSame( true, is_string( Kassa::settle( 5000, array( 'card' => 'abc' ) ) ) );
		$one = Kassa::settle( 5000, array( 'card' => '50,00' ) );
		$this->assertSame( 'card', $one['method'] );
		$this->assertSame( 'cash', Kassa::settle( 0, array() )['method'] );
	}

	public function test_sularaha_tagasiandmine(): void {
		// Arve 56 €, klient annab 100 €: tagasi 44 €, sularahana läheb kirja 56 €.
		$r = Kassa::settle( 5600, array( 'cash' => '100' ) );
		$this->assertSame( 'cash', $r['method'] );
		$this->assertSame( 5600, $r['parts']['cash'] );
		$this->assertSame( 10000, $r['given'] );
		$this->assertSame( 4400, $r['change'] );
		$exact = Kassa::settle( 5600, array( 'cash' => '56' ) );
		$this->assertSame( 0, $exact['change'] );
		$this->assertSame( null, $exact['given'] );
		// Jagatud makse: kaart 40, sularaha 20 antud, arve 50: tagasi 10, sularaha kirjas 10.
		$m = Kassa::settle( 5000, array( 'cash' => '20', 'card' => '40' ) );
		$this->assertSame( 1000, $m['change'] );
		$this->assertSame( array( 'cash' => 1000, 'card' => 4000, 'transfer' => 0, 'gift' => 0 ), $m['parts'] );
		// Kaardiga üle makstud summat ei saa sularahas tagasi anda.
		$this->assertSame( true, is_string( Kassa::settle( 5000, array( 'card' => '60', 'cash' => '5' ) ) ) );
		// Kogu arve kaeti kaardiga, sularaha anti asjata: kõik sularaha tagasi, kirja läheb ainult kaart.
		$c = Kassa::settle( 5000, array( 'card' => '50', 'cash' => '5' ) );
		$this->assertSame( 'card', $c['method'] );
		$this->assertSame( 500, $c['change'] );
	}

	public function test_paeva_kokkuvote_jagab_jagatud_makse_makseviisidesse(): void {
		$s = Kassa::summarize(
			array(
				array( 'method' => 'mixed', 'total_cents' => 5000, 'cash_cents' => 1000, 'card_cents' => 1000, 'transfer_cents' => 3000 ),
				array( 'method' => 'card', 'total_cents' => 2000, 'cash_cents' => 0, 'card_cents' => 0, 'transfer_cents' => 0 ),
			)
		);
		$this->assertSame( array( 'cash' => 1000, 'card' => 3000, 'transfer' => 3000, 'gift' => 0 ), $s['methods'] );
		$this->assertSame( 7000, $s['total'] );
		$this->assertSame( 2, $s['count'] );
		$this->assertSame( 'kaart', Kassa::method_label( array( 'method' => 'card', 'total_cents' => 2000 ) ) );
		$this->assertSame( 'sularaha 10 €, ülekanne 30 €', Kassa::method_label( array( 'method' => 'mixed', 'total_cents' => 4000, 'cash_cents' => 1000, 'transfer_cents' => 3000 ) ) );
	}

	public function test_arve_varem_luhendab_broneeringut(): void {
		$start = strtotime( '2026-11-25 12:00:00 UTC' );
		$end   = strtotime( '2026-11-25 14:00:00 UTC' );
		$this->assertSame( strtotime( '2026-11-25 13:15:00 UTC' ), Kassa::end_after_payment( $start, $end, strtotime( '2026-11-25 13:12:40 UTC' ) ) );
	}

	public function test_arve_hiljem_pikendab_broneeringut(): void {
		$start = strtotime( '2026-11-25 12:00:00 UTC' );
		$end   = strtotime( '2026-11-25 14:00:00 UTC' );
		$this->assertSame( strtotime( '2026-11-25 14:40:00 UTC' ), Kassa::end_after_payment( $start, $end, strtotime( '2026-11-25 14:40:00 UTC' ) ) );
	}

	public function test_arve_enne_algust_voi_palju_hiljem_ei_muuda_aega(): void {
		$start = strtotime( '2026-11-25 12:00:00 UTC' );
		$end   = strtotime( '2026-11-25 14:00:00 UTC' );
		$this->assertSame( $end, Kassa::end_after_payment( $start, $end, strtotime( '2026-11-25 11:30:00 UTC' ) ) );
		$this->assertSame( $end, Kassa::end_after_payment( $start, $end, strtotime( '2026-11-26 10:00:00 UTC' ) ) );
		// Rohkem kui 1 tund pärast lõppu: arvet ei jõutud varem teha, aeg jääb samaks. Täpselt 1 tund veel pikendab.
		$this->assertSame( $end, Kassa::end_after_payment( $start, $end, strtotime( '2026-11-25 15:05:00 UTC' ) ) );
		$this->assertSame( strtotime( '2026-11-25 15:00:00 UTC' ), Kassa::end_after_payment( $start, $end, strtotime( '2026-11-25 15:00:00 UTC' ) ) );
		// Kohe alguses tehtud arve jätab vähemalt 15 minutit.
		$this->assertSame( $start + 900, Kassa::end_after_payment( $start, $end, $start + 60 ) );
	}

	public function test_kuuaruanne_paevade_ja_liikide_kaupa(): void {
		$r = Kassa::month_report(
			array(
				array( 'id' => 1, 'day' => '2026-12-02', 'method' => 'card', 'total_cents' => 4850, 'card_cents' => 4850, 'service_cents' => 2000 ),
				array( 'id' => 2, 'day' => '2026-12-02', 'method' => 'mixed', 'total_cents' => 3000, 'cash_cents' => 1000, 'transfer_cents' => 2000, 'service_cents' => 3000 ),
				array( 'id' => 3, 'day' => '2026-12-01', 'method' => 'cash', 'total_cents' => 1500, 'service_cents' => 0 ),
			),
			array(
				array( 'payment_id' => 1, 'kind' => 'material', 'total_cents' => '1350' ),
				array( 'payment_id' => 1, 'kind' => 'product', 'total_cents' => 1500, 'woo_order_id' => 0, 'woo_product_id' => 77 ), // poe toode, tellimus tehtud maksel
				array( 'payment_id' => 3, 'kind' => 'product', 'total_cents' => 1500, 'woo_order_id' => null, 'woo_product_id' => 0 ),
				array( 'payment_id' => 99, 'kind' => 'product', 'total_cents' => 9999 ), // teise kuu arve rida ei loe
			),
			array(
				array( 'day' => '2026-12-02', 'kind' => 'out', 'amount_cents' => 5000 ),
				array( 'day' => '2026-12-05', 'kind' => 'in', 'amount_cents' => 2000 ),
			)
		);
		$this->assertSame( array( '2026-12-01', '2026-12-02', '2026-12-05' ), array_keys( $r['days'] ) );
		$d = $r['days']['2026-12-02'];
		$this->assertSame( array( 2, 5000, 1350, 0, 1500, 7850 ), array( $d['count'], $d['service'], $d['material'], $d['product'], $d['shop'], $d['total'] ) );
		$this->assertSame( array( 1000, 4850, 2000, 0, 5000 ), array( $d['cash'], $d['card'], $d['transfer'], $d['in'], $d['out'] ) );
		$t = $r['total'];
		$this->assertSame( 9350, $t['total'] );
		// Liigid ja makseviisid annavad mõlemad sama kogusumma.
		$this->assertSame( $t['total'], $t['service'] + $t['material'] + $t['product'] + $t['shop'] );
		$this->assertSame( $t['total'], $t['cash'] + $t['card'] + $t['transfer'] );
		$this->assertSame( array( 1500, 1500, 2000, 5000, 3 ), array( $t['product'], $t['shop'], $t['in'], $t['out'], $t['count'] ) );
	}

	public function test_kuuaruande_csv_read(): void {
		$cols = array( 'count' => 'Arveid', 'service' => 'Teenused', 'total' => 'Kokku', 'cash' => 'Sularaha' );
		$zero = array( 'count' => 0, 'service' => 0, 'total' => 0, 'cash' => 0, 'in' => 0, 'out' => 0 );
		$day  = array( 'count' => 2, 'service' => 123450, 'total' => 123450, 'cash' => 500 ) + $zero;
		$rows = Kassa::month_csv_rows( '2026-12', array( 'days' => array( '2026-12-02' => $day ), 'total' => $day ), array( array( 'day' => '2026-12-02', 'kind' => 'out', 'amount_cents' => 5000, 'reason' => '=SUM(A1)', 'name' => 'Kaubi' ) ), $cols );
		$this->assertSame( array( 'Kuupäev', 'Arveid', 'Teenused (€)', 'Kokku (€)', 'Sularaha (€)', 'Sissemaksed (€)', 'Väljamaksed (€)' ), $rows[0] );
		$this->assertSame( array( '02.12.2026', '2', '1234,50', '1234,50', '5,00', '0,00', '0,00' ), $rows[1] );
		$this->assertSame( 'KOKKU 2026-12', $rows[2][0] );
		$this->assertSame( array( '02.12.2026', 'Väljamakse', "'=SUM(A1)", 'Kaubi', '-50,00' ), $rows[6] );
	}

	public function test_broneeringuta_arve_teenused(): void {
		$this->assertSame( array( 4 ), \SB\Kassa::ticket_services_after( array(), 4, 0 ) );
		$this->assertSame( array( 4, 7 ), \SB\Kassa::ticket_services_after( array( 4 ), 7, 0 ) );
		$this->assertSame( null, \SB\Kassa::ticket_services_after( array( 4 ), 4, 0 ) );
		$this->assertSame( array(), \SB\Kassa::ticket_services_after( array( 4 ), 0, 4 ) );
		$this->assertSame( null, \SB\Kassa::ticket_services_after( array( 4 ), 0, 9 ) );
		$this->assertSame( true, \SB\Kassa::has_service( array( 'booking_id' => 3 ) ) );
		$this->assertSame( true, \SB\Kassa::has_service( array( 'booking_id' => null, 'service_ids' => '4' ) ) );
		$this->assertSame( false, \SB\Kassa::has_service( array( 'booking_id' => null, 'service_ids' => null ) ) );
	}

	public function test_rea_uhikuhind(): void {
		$this->assertSame( '0,30 €/g', \SB\Kassa::unit_label( array( 'kind' => 'material', 'qty' => 30, 'total_cents' => 900 ) ) );
		$this->assertSame( '', \SB\Kassa::unit_label( array( 'kind' => 'product', 'qty' => 0, 'total_cents' => 0 ) ) );
	}

	public function test_kinkekaardi_muuk_on_ettemaks_ja_kasutamine_makseviis(): void {
		// Päev 1: müüakse 50 € kinkekaart (kaardimaksega). Päev 2: 30 € teenus, 20 € kinkekaardiga ja 10 € sularahas.
		$pay = array(
			array( 'id' => 1, 'day' => '2026-12-01', 'method' => 'card', 'total_cents' => 5000, 'card_cents' => 5000, 'service_cents' => 0 ),
			array( 'id' => 2, 'day' => '2026-12-02', 'method' => 'mixed', 'total_cents' => 3000, 'cash_cents' => 1000, 'gift_cents' => 2000, 'service_cents' => 3000 ),
		);
		$sales = array( array( 'payment_id' => 1, 'kind' => 'giftcard', 'total_cents' => 5000 ) );
		$r = Kassa::month_report( $pay, $sales );
		$t = $r['total'];
		$this->assertSame( array( 5000, 3000, 2000 ), array( $t['giftcard'], $t['service'], $t['gift'] ) );
		// Käive (ilma kinkekaardi müügita) on ainult teenus; kassasse laekus kaardi müük ja sularaha.
		$this->assertSame( 3000, $t['total'] - $t['giftcard'] );
		$this->assertSame( 6000, $t['cash'] + $t['card'] + $t['transfer'] );
		$this->assertSame( $t['total'], $t['cash'] + $t['card'] + $t['transfer'] + $t['gift'] );
		$d = Kassa::day_report( array( $pay[0] ), $sales );
		$this->assertSame( array( 'service' => 0, 'product' => 0, 'material' => 0, 'giftcard' => 5000 ), $d['kinds'] );
		$s = Kassa::settle( 3000, array( 'cash' => '20', 'gift' => '20' ) );
		$this->assertSame( array( 'cash' => 1000, 'card' => 0, 'transfer' => 0, 'gift' => 2000 ), $s['parts'] );
		$this->assertSame( 1000, $s['change'] );
		$this->assertSame( 'sularaha 10 €, kinkekaart 20 €', Kassa::method_label( $pay[1] ) );
		// Kinkekaardiga ei saa maksta rohkem kui arve.
		$this->assertSame( true, is_string( Kassa::settle( 3000, array( 'gift' => '40' ) ) ) );
	}

	public function test_kinkekaardi_kood_kehtivus_ja_kontroll(): void {
		$i    = 0;
		$code = \SB\Giftcards::make_code( static function ( int $max ) use ( &$i ): int { return $i++ % ( $max + 1 ); } );
		$this->assertSame( 'SK-ABCD-EFGH', $code );
		$this->assertSame( 1, preg_match( '/^SK-[A-HJKMNP-Z2-9]{4}-[A-HJKMNP-Z2-9]{4}$/', \SB\Giftcards::make_code() ) );
		$this->assertSame( 'SK-ABCD-2345', \SB\Giftcards::normalize( ' sk abcd 2345 ' ) );
		$this->assertSame( 'SK-ABCD-2345', \SB\Giftcards::normalize( 'sk-abcd-2345' ) );
		$this->assertSame( '2027-12-04', \SB\Giftcards::expires( '2026-12-04' ) );
		$card = array( 'balance_cents' => 3000, 'expires_on' => '2027-12-04' );
		$this->assertSame( 'active', \SB\Giftcards::state( $card, '2027-12-04' ) ); // viimane päev kehtib veel
		$this->assertSame( 'expired', \SB\Giftcards::state( $card, '2027-12-05' ) );
		$this->assertSame( 'used', \SB\Giftcards::state( array( 'balance_cents' => 0 ) + $card, '2026-12-10' ) );
		$this->assertSame( null, \SB\Giftcards::check_use( $card, 3000, 5000, '2026-12-10' ) );
		$this->assertSame( null, \SB\Giftcards::check_use( $card, 2000, 2000, '2026-12-10' ) ); // jääk 10 € jääb kaardile
		$this->assertSame( true, is_string( \SB\Giftcards::check_use( null, 1000, 5000, '2026-12-10' ) ) );
		$this->assertSame( true, is_string( \SB\Giftcards::check_use( $card, 3500, 5000, '2026-12-10' ) ) ); // jääki ei jätku
		$this->assertSame( true, is_string( \SB\Giftcards::check_use( $card, 1000, 5000, '2027-12-05' ) ) ); // aegunud
		$this->assertSame( true, is_string( \SB\Giftcards::check_use( $card, 1000, 0, '2026-12-10' ) ) ); // kinkekaarti kinkekaardiga ei osta
		$this->assertSame( 5000, \SB\Giftcards::sold_cents( array( array( 'kind' => 'giftcard', 'total_cents' => 5000 ), array( 'kind' => 'product', 'total_cents' => 900 ) ) ) );
		$this->assertSame( 'Kinkekaart SK-ABCD-2345 (kehtib kuni 04.12.2027)', \SB\Giftcards::sale_label( 'SK-ABCD-2345', '2027-12-04' ) );
	}

	public function test_kassa_menuust_avaneb_kohe_arve(): void {
		$this->assertSame( true, Kassa::wants_new_ticket( array( 'vaade' ) ) );
		$this->assertSame( true, Kassa::wants_new_ticket( array( 'page', 'sb_deleted' ) ) );
		foreach ( array( 'day', 'paev', 'arve', 'booking', 'kuu', 'aruanne', 'kinkekaardid' ) as $k ) {
			$this->assertSame( false, Kassa::wants_new_ticket( array( 'vaade', $k ) ) );
		}
	}

	public function test_teenused_on_arvel_eraldi_ridadel(): void {
		$parts = array( array( 'id' => 1, 'name' => 'Juukselõikus', 'cents' => 2000 ), array( 'id' => 2, 'name' => 'Värvimine', 'cents' => 4500, 'saved' => 500 ) );
		$l = Kassa::service_lines( $parts, 6500, 'Juukselõikus + Värvimine' );
		$this->assertSame( array( 'Juukselõikus', 'Värvimine' ), array_column( $l, 'name' ) );
		$this->assertSame( array( 2000, 4500 ), array_column( $l, 'cents' ) );
		$this->assertSame( 500, $l[1]['saved'] );
		// Käsitsi muudetud hind: vahe läheb viimasele reale, summa jääb õigeks.
		$l = Kassa::service_lines( $parts, 6000, 'x' );
		$this->assertSame( array( 2000, 4000 ), array_column( $l, 'cents' ) );
		// Osi pole (vana arve) või vahe ei mahu: üks koondrida.
		$this->assertSame( array( array( 'id' => 0, 'name' => 'Koond', 'cents' => 3000, 'saved' => 0, 'staff_id' => 0 ) ), Kassa::service_lines( array(), 3000, 'Koond' ) );
		$this->assertCount( 1, Kassa::service_lines( $parts, 1000, 'Koond' ) );
	}

	public function test_rea_teenindaja_ja_tasu_jagamine(): void {
		$this->assertSame( array( 5 => 2 ), Kassa::row_staff_map( array( 'service_staff' => '{"5":2,"0":3,"7":0}' ) ) );
		$this->assertSame( array(), Kassa::row_staff_map( array( 'service_staff' => null ) ) );
		$l = Kassa::service_lines( array( array( 'id' => 5, 'name' => 'Lõikus', 'cents' => 2000, 'staff_id' => 2 ) ), 2000, 'x' );
		$this->assertSame( 2, $l[0]['staff_id'] );
		// Tasu arvestus: iga rida oma teenindajale; vana arve (ridadeta) jääb arve teenindajale.
		$row = array( 'id' => 0, 'staff_id' => 1, 'start_utc' => '2026-12-04 10:00:00', 'price_cents' => 5500, 'service_name' => 'A + B', 'first_name' => 'Eraisik', 'last_name' => '' );
		$out = \SB\Repo::split_service_row( $row + array( 'service_lines' => '[{"id":5,"name":"A","cents":2000,"staff_id":2},{"id":6,"name":"B","cents":3500,"staff_id":0}]' ) );
		$this->assertSame( array( 2, 1 ), array_column( $out, 'staff_id' ) );
		$this->assertSame( array( 2000, 3500 ), array_column( $out, 'price_cents' ) );
		$this->assertSame( array( 'A', 'B' ), array_column( $out, 'service_name' ) );
		$this->assertSame( array( $row ), \SB\Repo::split_service_row( $row + array( 'service_lines' => null ) ) );
	}

	/** 0.67.0: sasipea.ee kinkekaardid (SASI-…): koodi äratundmine, summad, viited ja liidese vastuse tõlgendus. */
	public function test_sasipea_ee_kinkekaardi_liides(): void {
		$api = '\\SB\\Integrations\\GiftApi';
		$this->assertSame( true, $api::is_code( ' sasi-abcd-2345' ) );
		$this->assertSame( false, $api::is_code( 'SK-ABCD-2345' ) );
		$this->assertSame( 'SASI-ABCD-2345', $api::normalize( 'sasi abcd 2345' ) );
		$this->assertSame( 'SASI-ABCD-2345', $api::normalize( 'SASI-ABCD-2345' ) );
		$this->assertSame( 50, $api::cents( 0.5 ) );
		$this->assertSame( 1250, $api::cents( '12,50' ) );
		$this->assertSame( 1999, $api::cents( 19.99 ) );
		$this->assertSame( 0.5, $api::euros( 50 ) );
		// Viide: sama arve esimene makse AK-12, pärast tühistust uus makse AK-12-2 (muidu loeks liides selle korduseks).
		$this->assertSame( 'AK-12', $api::use_ref( 12, 0 ) );
		$this->assertSame( 'AK-12-2', $api::use_ref( 12, 1 ) );
		$this->assertSame( 'AK-12-M40', $api::sale_ref( 12, 40 ) );
		$card = $api::card( array( 'kood' => 'SASI-ABCD-2345', 'algne' => 50, 'jaak' => '30.50', 'kehtib_kuni' => '2027-12-05', 'staatus' => 'Kehtiv', 'kehtiv' => true, 'saaja' => 'Mari', 'korduv' => true ) );
		$this->assertSame( array( 'SASI-ABCD-2345', 5000, 3050, '2027-12-05', true, true ), array( $card['code'], $card['amount_cents'], $card['balance_cents'], $card['expires_on'], $card['valid'], $card['repeat'] ) );
		$this->assertSame( null, $api::check_use( $card, 3050, 5000 ) );
		$this->assertSame( true, is_string( $api::check_use( $card, 3100, 5000 ) ) ); // jääki ei jätku
		$this->assertSame( true, is_string( $api::check_use( $card, 1000, 500 ) ) );  // kinkekaarti kinkekaardiga ei osta
		$this->assertSame( 'Aegunud 01.12.2026', $api::check_use( array( 'valid' => false, 'message' => 'Aegunud 01.12.2026' ) + $card, 100, 5000 ) );
		$this->assertSame( 'Kinkekaart SASI-ABCD-2345: kasutatud 20 €, jääk pärast makset 30,50 € (kehtib kuni 05.12.2027)', \SB\Giftcards::use_line( array( 'code' => 'SASI-ABCD-2345', 'amount_cents' => 2000, 'balance_cents' => 3050, 'expires_on' => '2027-12-05', 'remote' => true ) ) );
	}
}
