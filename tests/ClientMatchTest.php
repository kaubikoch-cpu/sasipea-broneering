<?php
use PHPUnit\Framework\TestCase;
use SB\Repo;
use SB\Security;

final class ClientMatchTest extends TestCase {

	public function test_sama_telefon_voi_epost_ei_kirjuta_teist_inimest_ule(): void {
		$rows = array(
			array( 'id' => 9, 'first_name' => 'Liisa' ),
			array( 'id' => 4, 'first_name' => 'Mari' ),
		);
		// Ema (Mari) ja tütar (Liisa) sama telefoniga: kumbki jääb oma kliendikaardile.
		$this->assertSame( 4, Repo::same_person( $rows, 'Mari' ) );
		$this->assertSame( 9, Repo::same_person( $rows, 'Liisa' ) );
		$this->assertSame( 4, Repo::same_person( $rows, '  mari ' ) );
		$this->assertSame( 4, Repo::same_person( $rows, 'MARI' ) );
		// Uus inimene sama numbriga saab uue kaardi.
		$this->assertSame( 0, Repo::same_person( $rows, 'Tiina' ) );
		$this->assertSame( 0, Repo::same_person( $rows, '' ) );
		$this->assertSame( 0, Repo::same_person( array(), 'Mari' ) );
	}

	public function test_taishaalikutega_nimi(): void {
		$this->assertSame( 2, Repo::same_person( array( array( 'id' => 2, 'first_name' => 'Ülle' ) ), 'ülle' ) );
	}

	public function test_kuupaeva_kontroll(): void {
		$this->assertSame( true, Security::valid_date( '2026-12-02' ) );
		$this->assertSame( true, Security::valid_date( '2028-02-29' ) );
		$this->assertSame( false, Security::valid_date( '2026-02-31' ) );
		$this->assertSame( false, Security::valid_date( '2026-13-01' ) );
		$this->assertSame( false, Security::valid_date( '2026-00-01' ) );
		$this->assertSame( false, Security::valid_date( '2026-12-99' ) );
		$this->assertSame( false, Security::valid_date( '2026-12' ) );
		$this->assertSame( false, Security::valid_date( "2026-12-02' OR 1=1" ) );
	}
}
