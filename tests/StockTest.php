<?php
use PHPUnit\Framework\TestCase;
use SB\Stock;

final class StockTest extends TestCase {

	public function test_kuu_muuk_toodete_kaupa(): void {
		$s = Stock::sold(
			array(
				array( 'label' => 'Pure Mask 150 ml', 'qty' => '1.00', 'total_cents' => 1800, 'sku' => '4035', 'woo_product_id' => 7, 'woo_variation_id' => 0 ),
				array( 'label' => 'Pure Mask 150 ml', 'qty' => '2.00', 'total_cents' => 3600, 'sku' => '4035', 'woo_product_id' => 7, 'woo_variation_id' => 0 ),
				array( 'label' => 'Kamm', 'qty' => '1', 'total_cents' => 500, 'sku' => '', 'woo_product_id' => 0, 'woo_variation_id' => 0 ),
				array( 'label' => 'kamm', 'qty' => '1', 'total_cents' => 500, 'sku' => '', 'woo_product_id' => 0, 'woo_variation_id' => 0 ),
			)
		);
		$this->assertCount( 2, $s['rows'] );
		$this->assertSame( 'Kamm', $s['rows'][0]['name'] );
		$this->assertSame( 2.0, $s['rows'][0]['qty'] );
		$this->assertSame( false, $s['rows'][0]['shop'] );
		$this->assertSame( 3.0, $s['rows'][1]['qty'] );
		$this->assertSame( 5400, $s['rows'][1]['total_cents'] );
		$this->assertSame( true, $s['rows'][1]['shop'] );
		$this->assertSame( 5.0, $s['qty'] );
		$this->assertSame( 6400, $s['total_cents'] );
	}

	public function test_tuhi_kuu(): void {
		$s = Stock::sold( array() );
		$this->assertSame( array(), $s['rows'] );
		$this->assertSame( 0, $s['total_cents'] );
	}

	public function test_lao_valikus_on_neli_lehte(): void {
		$d = Stock::tabs_def();
		$this->assertSame( array( 'varvid', 'tooted', 'muuk', 'inventuur' ), array_keys( $d ) );
		$this->assertSame( 'kasutus', $d['varvid'][1] );
		$this->assertSame( 'kasutus', $d['tooted'][1] );
		$this->assertSame( 'muuk', $d['muuk'][1] );
	}
}
