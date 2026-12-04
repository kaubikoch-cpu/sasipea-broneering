<?php
use PHPUnit\Framework\TestCase;
use SB\Inventory;

final class InventoryTest extends TestCase {

	public function test_koodi_puhastamine(): void {
		$this->assertSame( '8717591680352', Inventory::norm_code( " 8717591680352\r\n" ) );
		$this->assertSame( 'AY-12 3', Inventory::norm_code( "AY-12  3" ) );
		$this->assertSame( '', Inventory::norm_code( ' ' ) );
		$this->assertSame( '', Inventory::norm_code( '7' ) );
		$this->assertSame( 100, mb_strlen( Inventory::norm_code( str_repeat( '9', 300 ) ) ) );
	}

	public function test_kogus(): void {
		$this->assertSame( 12, Inventory::parse_qty( '12', 1 ) );
		$this->assertSame( 0, Inventory::parse_qty( '0' ) );
		$this->assertSame( null, Inventory::parse_qty( '0', 1 ) );
		$this->assertSame( null, Inventory::parse_qty( '-3' ) );
		$this->assertSame( null, Inventory::parse_qty( '2,5' ) );
		$this->assertSame( null, Inventory::parse_qty( '10000' ) );
		$this->assertSame( null, Inventory::parse_qty( '' ) );
		$this->assertSame( 9999, Inventory::parse_qty( 9999 ) );
	}

	public function test_sama_kood(): void {
		$this->assertSame( true, Inventory::same_code( '0717591680352', '717591680352' ) ); // EAN-13 ja UPC-A
		$this->assertSame( true, Inventory::same_code( 'ay-100', 'AY-100' ) );
		$this->assertSame( false, Inventory::same_code( '', '' ) );
		$this->assertSame( false, Inventory::same_code( '4035', '4036' ) );
	}

	public function test_lattu_kandmise_plaan(): void {
		$lines = array(
			array( 'name' => 'Pure Mask', 'qty' => 3, 'stock_id' => 1, 'kind' => 'stock' ),
			array( 'name' => 'Volume Oil', 'qty' => 4, 'stock_id' => 2, 'kind' => 'stock' ),
			array( 'name' => 'Uus toode', 'qty' => 2, 'stock_id' => 0, 'kind' => 'shop' ),
			array( 'name' => '', 'qty' => 5, 'stock_id' => 0, 'kind' => 'unknown' ),
			array( 'name' => 'Cream Color 5.0', 'qty' => 1, 'stock_id' => 0, 'kind' => 'color' ),
		);
		$stock = array( 1 => 1, 2 => 4, 3 => 7, 4 => 0 );
		$p     = Inventory::plan( $lines, $stock, false );
		$this->assertSame( array( 1 => 3 ), $p['set'] ); // 2 klapib, ei muutu
		$this->assertCount( 1, $p['add'] );
		$this->assertSame( 'Uus toode', $p['add'][0]['name'] );
		$this->assertSame( 2, $p['skip'] );
		$this->assertSame( array(), $p['zero'] );
		$p = Inventory::plan( $lines, $stock, true );
		$this->assertSame( array( 3 ), $p['zero'] ); // 4 on juba null
	}

	public function test_kustutatud_laotoode_lisatakse_uuena(): void {
		$p = Inventory::plan( array( array( 'name' => 'Kamm', 'qty' => 1, 'stock_id' => 9, 'kind' => 'stock' ) ), array( 1 => 2 ), false );
		$this->assertSame( array(), $p['set'] );
		$this->assertCount( 1, $p['add'] );
	}
}
