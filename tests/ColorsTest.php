<?php
use PHPUnit\Framework\TestCase;
use SB\Colors;

final class ColorsTest extends TestCase {

	public function test_grammide_sisestus(): void {
		$this->assertSame( 30.0, Colors::parse_grams( '30' ) );
		$this->assertSame( 25.5, Colors::parse_grams( '25,5' ) );
		$this->assertSame( 12.25, Colors::parse_grams( ' 12.25 g' ) );
		$this->assertSame( null, Colors::parse_grams( '0' ) );
		$this->assertSame( null, Colors::parse_grams( '-5' ) );
		$this->assertSame( null, Colors::parse_grams( 'palju' ) );
		$this->assertSame( null, Colors::parse_grams( '' ) );
		$this->assertSame( null, Colors::parse_grams( '99999' ) );
	}

	public function test_grammide_kirjapilt(): void {
		$this->assertSame( '30 g', Colors::g( 30.0 ) );
		$this->assertSame( '25,5 g', Colors::g( 25.5 ) );
		$this->assertSame( '−12 g', Colors::g( -12.0 ) );
		$this->assertSame( '0 g', Colors::g( 0.0 ) );
	}

	public function test_tuubi_suurus_toote_nimest(): void {
		$this->assertSame( 100.0, Colors::pack_from_name( 'Fuente Colour 7.1 tuhkblond 100 ml' ) );
		$this->assertSame( 60.0, Colors::pack_from_name( 'Fuente 6.0 60ml' ) );
		$this->assertSame( 1000.0, Colors::pack_from_name( 'Fuente Oxidant 6% 1000 ml' ) );
		$this->assertSame( 1000.0, Colors::pack_from_name( 'Fuente Oxidant 3% 1 L' ) );
		$this->assertSame( 100.0, Colors::pack_from_name( 'Fuente 8.3' ) );
	}

	public function test_varvikood_toote_nimest(): void {
		$this->assertSame( '7.1', Colors::code_from_name( 'Fuente Colour 7.1 tuhkblond 100 ml' ) );
		$this->assertSame( '10.32', Colors::code_from_name( 'Fuente juuksevärv 10.32 100ml' ) );
		$this->assertSame( '6.0', Colors::code_from_name( 'Fuente 6,0 60 ml' ) );
		$this->assertSame( '5', Colors::code_from_name( 'Fuente 5 helepruun 100 ml' ) );
		$this->assertSame( '', Colors::code_from_name( 'Fuente Oxidant 6% 1000 ml' ) );
		$this->assertSame( '', Colors::code_from_name( 'Fuente blondeerimispulber' ) );
	}

	public function test_laoseis_tuubides_ja_tase(): void {
		$this->assertSame( '≈ 2,3 tuubi', Colors::packs_label( 230.0, 100.0 ) );
		$this->assertSame( '≈ 0 tuubi', Colors::packs_label( -20.0, 100.0 ) );
		$this->assertSame( 'pudel', Colors::pack_kind( 'Fuente Activator 6 %', true ) );
		$this->assertSame( 'pudel', Colors::pack_kind( 'Fuente Shine Color 7.1' ) );
		$this->assertSame( 'pudel', Colors::pack_kind( 'Fuente Shine Activator 1,5%' ) );
		$this->assertSame( 'kott', Colors::pack_kind( 'Fuente Tierra Powder 500 g' ) );
		$this->assertSame( 'tuub', Colors::pack_kind( 'Fuente Cream Color 5.0' ) );
		$this->assertSame( '≈ 1,5 pudelit', Colors::packs_label( 1500.0, 1000.0, 'pudel' ) );
		$this->assertSame( '≈ 4 kotti', Colors::packs_label( 2000.0, 500.0, 'kott' ) );
		$this->assertSame( '≈ 1 pudel', Colors::packs_label( 1000.0, 1000.0, 'pudel' ) );
		$this->assertSame( 'out', Colors::level( 0.0, 100.0 ) );
		$this->assertSame( 'out', Colors::level( -15.0, 100.0 ) );
		$this->assertSame( 'low', Colors::level( 49.0, 100.0 ) );
		$this->assertSame( 'ok', Colors::level( 50.0, 100.0 ) );
	}

	public function test_retsept_uhe_reana(): void {
		$this->assertSame(
			'7.1 30 g + 8.3 20,5 g',
			Colors::formula_text( array( array( 'code' => '7.1', 'name' => 'x', 'grams' => 30.0 ), array( 'code' => '8.3', 'name' => 'y', 'grams' => 20.5 ) ) )
		);
		$this->assertSame( 'Oxidant 6% 60 g', Colors::formula_text( array( array( 'code' => '', 'name' => 'Oxidant 6%', 'grams' => 60.0 ) ) ) );
	}

	public function test_arve_vaikevalik_nime_jargi(): void {
		$mats = array( array( 'id' => 'pulber', 'name' => 'Blondeerimispulber' ), array( 'id' => 'varv', 'name' => 'Värv' ) );
		$this->assertSame( '-', Colors::bill_from_name( 'Fuente Oxidant 6% 1000 ml', $mats ) );
		$this->assertSame( 'pulber', Colors::bill_from_name( 'Fuente blondeerimispulber 500 g', $mats ) );
		$this->assertSame( 'pulber', Colors::bill_from_name( 'Fuente Powder Shine Clear 500 g', $mats ) );
		$this->assertSame( null, Colors::bill_from_name( 'Fuente Cream 7.1 100 ml', $mats ) );
		$this->assertSame( null, Colors::bill_from_name( 'Fuente blondeerimispulber 500 g', array( array( 'id' => 'varv', 'name' => 'Värv' ) ) ) );
	}

	public function test_vesiniku_grammid_segusuhte_jargi(): void {
		$this->assertSame( 80.0, Colors::ox_grams( 80.0, 1.0 ) );
		$this->assertSame( 60.0, Colors::ox_grams( 40.0, 1.5 ) );
		$this->assertSame( 68.0, Colors::ox_grams( 45.5, 1.5 ) );
		$this->assertSame( 60.0, Colors::ox_grams( 30.0, 2.0 ) );
		$this->assertSame( 0.0, Colors::ox_grams( 30.0, 0.0 ) );
		$this->assertSame( '1:1,5', Colors::ratio_label( 1.5 ) );
		$this->assertSame( '1:2', Colors::ratio_label( 2.0 ) );
		$this->assertSame( 1.5, Colors::parse_ratio( '1,5' ) );
		$this->assertSame( null, Colors::parse_ratio( '7' ) );
	}

	public function test_vesinik_ja_vaikesuhe_nime_jargi(): void {
		$this->assertSame( true, Colors::is_ox_name( 'Fuente Oxidant 6% 1000 ml' ) );
		$this->assertSame( false, Colors::is_ox_name( 'Fuente Cream 7.1 100 ml' ) );
		$this->assertSame( 0.0, Colors::ratio_from_name( 'Fuente Oxidant 3% 1000 ml' ) );
		$this->assertSame( '6%', Colors::ox_code( 'Fuente Oxidant 6% 1000 ml' ) );
		$this->assertSame( '1,9%', Colors::ox_code( 'Fuente Activator 1.9% 1000 ml' ) );
		$this->assertSame( 2.0, Colors::ratio_from_name( 'Fuente Powder Shine Clear 500 g' ) );
		$this->assertSame( 1.0, Colors::ratio_from_name( 'Fuente Shine 7.1 60 ml' ) );
	}

	public function test_mitu_pakendit_poest_juurde(): void {
		$this->assertSame( 0, Colors::packs_needed( 100.0, 80.0, 100.0 ) );
		$this->assertSame( 0, Colors::packs_needed( 80.0, 80.0, 100.0 ) );
		$this->assertSame( 1, Colors::packs_needed( 0.0, 80.0, 100.0 ) );
		$this->assertSame( 1, Colors::packs_needed( 20.0, 80.0, 100.0 ) );
		$this->assertSame( 2, Colors::packs_needed( 20.0, 150.0, 100.0 ) );
		$this->assertSame( 2, Colors::packs_needed( -30.0, 80.0, 60.0 ) );
		$this->assertSame( 5, Colors::packs_needed( 0.0, 5000.0, 100.0 ) );
		$this->assertSame( 0, Colors::packs_needed( 0.0, 50.0, 0.0 ) );
	}

	public function test_poe_tooted_mida_varvilaos_pole(): void {
		$index = array(
			array( 'p' => 1, 'v' => 0, 'n' => 'Fuente Cream 7.1 100 ml', 's' => 'F71', 'g' => '' ),
			array( 'p' => 2, 'v' => 0, 'n' => 'Šampoon 250 ml', 's' => 'S1', 'g' => '' ),
			array( 'p' => 3, 'v' => 0, 'n' => 'Fuente Oxidant 6% 1000 ml', 's' => 'FO6', 'g' => '' ),
			array( 'p' => 4, 'v' => 9, 'n' => 'Fuente Shine 8.3 60 ml', 's' => 'FS83', 'g' => '' ),
		);
		$c = Colors::shop_candidates( $index, 'Fuente', array( '1:0' ) );
		$this->assertSame( array( 'woo:3:0', 'woo:4:9' ), array_column( $c, 'id' ) );
		$this->assertSame( true, $c[0]['is_ox'] );
		$this->assertSame( '6%', $c[0]['code'] );
		$this->assertSame( '8.3', $c[1]['code'] );
		$this->assertSame( '60 g', $c[1]['pack'] );
		$this->assertSame( 'shop', $c[1]['level'] );
		$this->assertSame( array(), Colors::shop_candidates( $index, '', array() ) );
	}

	public function test_poe_nimekirjast_ainult_fuente(): void {
		$items = array(
			array( 'p' => 1, 'v' => 0, 'n' => 'Fuente Colour 7.1 100 ml', 's' => 'F71', 'g' => '' ),
			array( 'p' => 2, 'v' => 0, 'n' => 'Šampoon 250 ml', 's' => 'S1', 'g' => '' ),
			array( 'p' => 3, 'v' => 0, 'n' => 'FUENTE Oxidant 6% 1000 ml', 's' => 'FO6', 'g' => '' ),
		);
		$this->assertSame( array( 1, 3 ), array_column( Colors::filter_index( $items, 'fuente' ), 'p' ) );
		$this->assertSame( array( 1 ), array_column( Colors::filter_index( $items, 'Fuente colour' ), 'p' ) );
		$this->assertSame( array(), Colors::filter_index( $items, '  ' ) );
		// Kaubamärk võib olla ainult kategoorias.
		$this->assertSame( array( 9 ), array_column( Colors::filter_index( array( array( 'p' => 9, 'v' => 0, 'n' => 'Cream Color 3.6 100 ml', 's' => '7536', 'g' => '', 'c' => 'Fuente PRO' ), array( 'p' => 8, 'v' => 0, 'n' => 'Kamm', 's' => '', 'g' => '' ) ), 'fuente' ), 'p' ) );
	}

	public function test_liin_ja_luhinimi(): void {
		$this->assertSame( 'Cream', Colors::line_from_name( 'Cream Color 11.0 100 ml', '11.0' ) );
		$this->assertSame( 'Shine', Colors::line_from_name( 'Shine Color 10.11 60 ml', '10.11' ) );
		$this->assertSame( 'Clean', Colors::line_from_name( 'Fuente Clean Color 7.1 100 ml', '7.1' ) );
		$this->assertSame( '', Colors::line_from_name( 'Fuente 5 helepruun 100 ml', '5' ) );
		$this->assertSame( 'Cream 11.0', Colors::short_label( '11.0', 'Cream Color 11.0 100 ml', false ) );
		$this->assertSame( 'vesinik 6%', Colors::short_label( '6%', 'Activator 2 - 6% 1000 ml', true ) );
		$this->assertSame( 'Shine Color CLEAR 400 ml', Colors::short_label( '', 'Shine Color CLEAR 400 ml', false ) );
		$this->assertSame( 'Cream 11.0 30 g + vesinik 6% 45 g', Colors::formula_text( array( array( 'code' => '11.0', 'short' => 'Cream 11.0', 'grams' => 30 ), array( 'code' => '6%', 'short' => 'vesinik 6%', 'grams' => 45 ) ) ) );
	}

	public function test_nimekirja_liin_filter_ja_lehed(): void {
		$mk = static fn( string $code, string $name, bool $ox = false, string $level = 'ok' ) => array( 'code' => $code, 'name' => $name, 'sku' => '', 'gtin' => '', 'is_ox' => $ox, 'active' => true, 'level' => $level );
		$this->assertSame( 'Cream', Colors::line( $mk( '5.1', 'Cream Color 5.1 100 ml' ) ) );
		$this->assertSame( 'Clean', Colors::line( $mk( '7.1', 'Fuente Clean Color 7.1 100 ml' ) ) );
		$this->assertSame( 'Powder', Colors::line( $mk( 'T', 'Tierra Lightening Powder 500 g' ) ) );
		$this->assertSame( 'Vesinik', Colors::line( $mk( '6%', 'Activator 2 - 6% 1000 ml', true ) ) );
		$all = array();
		for ( $i = 1; $i <= 45; $i++ ) {
			$all[] = $mk( '1.' . $i, 'Cream Color 1.' . $i . ' 100 ml', false, 0 === $i % 5 ? 'out' : 'ok' );
		}
		$all[] = $mk( '8.0', 'Shine Color 8.0 60 ml' );
		[ $rows, $total, $pages, $page ] = Colors::filter_list( $all, 'Cream', '', false, 3 );
		$this->assertSame( array( 5, 45, 3, 3 ), array( count( $rows ), $total, $pages, $page ) );
		[ $rows, $total, $pages, $page ] = Colors::filter_list( $all, 'Cream', '', false, 99 );
		$this->assertSame( 3, $page, 'liiga suur lehe number läheb viimasele lehele' );
		[ $rows, $total ] = Colors::filter_list( $all, '', 'shine', false, 1 );
		$this->assertSame( array( 1, '8.0' ), array( $total, $rows[0]['code'] ) );
		[ , $total ] = Colors::filter_list( $all, '', '', true, 1 );
		$this->assertSame( 9, $total );
		[ $rows, $total, $pages ] = Colors::filter_list( array(), '', '', false, 1 );
		$this->assertSame( array( 0, 0, 1 ), array( count( $rows ), $total, $pages ) );
	}
}
