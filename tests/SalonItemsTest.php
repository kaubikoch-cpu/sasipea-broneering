<?php
use PHPUnit\Framework\TestCase;
use SB\SalonItems;

final class SalonItemsTest extends TestCase {

	public function test_poe_toote_voti(): void {
		$this->assertSame( array( 12, 0 ), SalonItems::parse_key( 'woo:12:0' ) );
		$this->assertSame( array( 12, 34 ), SalonItems::parse_key( 'woo:12:34' ) );
		$this->assertSame( null, SalonItems::parse_key( 'woo:0:0' ) );
		$this->assertSame( null, SalonItems::parse_key( '12' ) );
		$this->assertSame( null, SalonItems::parse_key( 'woo:12:0; DROP' ) );
		$this->assertSame( null, SalonItems::parse_key( '' ) );
	}

	public function test_tukkide_arv(): void {
		$this->assertSame( 3, SalonItems::parse_qty( '3' ) );
		$this->assertSame( 200, SalonItems::parse_qty( ' 200 ' ) );
		$this->assertSame( null, SalonItems::parse_qty( '0' ) );
		$this->assertSame( null, SalonItems::parse_qty( '201' ) );
		$this->assertSame( null, SalonItems::parse_qty( '-1' ) );
		$this->assertSame( null, SalonItems::parse_qty( '2,5' ) );
		$this->assertSame( null, SalonItems::parse_qty( '' ) );
		$this->assertSame( 0, SalonItems::parse_qty( '0', 0, 999 ) ); // inventuuris võib riiul tühi olla
	}

	public function test_kuu_vahemik(): void {
		$this->assertSame( array( '2026-12-01 00:00:00', '2027-01-01 00:00:00' ), SalonItems::month_range( '2026-12' ) );
		$this->assertSame( array( '2026-02-01 00:00:00', '2026-03-01 00:00:00' ), SalonItems::month_range( '2026-02' ) );
		$this->assertSame( null, SalonItems::month_range( '2026-13' ) );
		$this->assertSame( null, SalonItems::month_range( '2026-1' ) );
		$this->assertSame( null, SalonItems::month_range( 'detsember' ) );
	}

	public function test_kuu_kokkuvote_toodete_kaupa(): void {
		$s = SalonItems::summary(
			array(
				array( 'name' => 'Fuente Šampoon 1000 ml', 'sku' => 'F100', 'price_cents' => 2400 ),
				array( 'name' => 'Fuente Mask 500 ml', 'sku' => 'F200', 'price_cents' => 1890 ),
				array( 'name' => 'Fuente Šampoon 1000 ml', 'sku' => 'F100', 'price_cents' => 2600 ), // hind vahepeal muutus
			)
		);
		$this->assertCount( 2, $s['lines'] );
		$this->assertSame( 'Fuente Mask 500 ml', $s['lines'][0]['name'] );
		$this->assertSame( 2, $s['lines'][1]['qty'] );
		$this->assertSame( 5000, $s['lines'][1]['total_cents'] );
		$this->assertSame( 3, $s['qty'] );
		$this->assertSame( 6890, $s['total_cents'] );
	}

	public function test_tuhi_kuu(): void {
		$s = SalonItems::summary( array() );
		$this->assertCount( 0, $s['lines'] );
		$this->assertSame( 0, $s['total_cents'] );
	}

	public function test_kasutuses_oldud_paevad(): void {
		$this->assertSame( 0, SalonItems::days( 1000, 1000 + 3600 ) );
		$this->assertSame( 1, SalonItems::days( 1000, 1000 + 86400 ) );
		$this->assertSame( 12, SalonItems::days( 0, 12 * 86400 + 500 ) );
		$this->assertSame( 0, SalonItems::days( 5000, 1000 ) );
		$this->assertSame( 'täna', SalonItems::days_label( 0 ) );
		$this->assertSame( '1 päev', SalonItems::days_label( 1 ) );
		$this->assertSame( '12 päeva', SalonItems::days_label( 12 ) );
	}
}
