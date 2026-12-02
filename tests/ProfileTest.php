<?php
use PHPUnit\Framework\TestCase;
use SB\Profile;

/** 0.22.0: töötaja profiilikaart. */
final class ProfileTest extends TestCase {

	public function test_nime_jagamine(): void {
		$this->assertSame( array( 'Cätlyn', 'Tirp' ), Profile::split_name( 'Cätlyn Tirp' ) );
		$this->assertSame( array( 'Mari-Liis', 'Kask Tamm' ), Profile::split_name( '  Mari-Liis   Kask Tamm ' ) );
		$this->assertSame( array( 'Anna', '' ), Profile::split_name( 'Anna' ) );
		$this->assertSame( array( '', '' ), Profile::split_name( '' ) );
	}

	public function test_pangakonto_kontroll(): void {
		$this->assertSame( true, Profile::valid_iban( 'EE38 2200 2210 2014 5685' ) );
		$this->assertSame( true, Profile::valid_iban( 'ee382200221020145685' ) );
		$this->assertSame( true, Profile::valid_iban( 'GB82WEST12345698765432' ) );
		$this->assertSame( false, Profile::valid_iban( 'EE382200221020145686' ) ); // üks number vale
		$this->assertSame( false, Profile::valid_iban( '221020145685' ) );
		$this->assertSame( false, Profile::valid_iban( '' ) );
		$this->assertSame( 'EE382200221020145685', Profile::norm_iban( ' ee38 2200 2210 2014 5685 ' ) );
	}

	public function test_isikukoodi_kontroll(): void {
		$this->assertSame( true, Profile::valid_id_code( '37605030299' ) );
		$this->assertSame( true, Profile::valid_id_code( '49403136515' ) );
		$this->assertSame( false, Profile::valid_id_code( '37605030298' ) ); // vale kontrolljärk
		$this->assertSame( false, Profile::valid_id_code( '123' ) );
		$this->assertSame( false, Profile::valid_id_code( '3760503 0299' ) );
		// Teise riigi kood võetakse vastu nii, nagu on.
		$this->assertSame( true, Profile::valid_id_code( '131052-308T' ) );
	}

	public function test_kuupaev(): void {
		$this->assertSame( '2026-12-02', Profile::clean_date( '2026-12-02' ) );
		$this->assertSame( '', Profile::clean_date( '' ) );
		$this->assertSame( null, Profile::clean_date( '2026-02-30' ) );
		$this->assertSame( null, Profile::clean_date( '02.12.2026' ) );
	}

	public function test_voti(): void {
		$this->assertSame( array( 's', 12 ), Profile::parse_key( 's12' ) );
		$this->assertSame( array( 'u', 5 ), Profile::parse_key( 'u5' ) );
		$this->assertSame( null, Profile::parse_key( 's0' ) );
		$this->assertSame( null, Profile::parse_key( 'x3' ) );
		$this->assertSame( null, Profile::parse_key( 's1 OR 1=1' ) );
	}

	public function test_igauks_naeb_ainult_enda_kaarti(): void {
		$this->assertSame( true, Profile::allowed( false, 7, 7 ) );
		$this->assertSame( false, Profile::allowed( false, 7, 8 ) );
		// Kontota inimese kaarti (kasutaja 0) näeb ainult omanik, ka sisse logimata vaataja mitte.
		$this->assertSame( false, Profile::allowed( false, 7, 0 ) );
		$this->assertSame( false, Profile::allowed( false, 0, 0 ) );
		$this->assertSame( true, Profile::allowed( true, 1, 0 ) );
		$this->assertSame( true, Profile::allowed( true, 1, 8 ) );
	}

	public function test_teise_plugina_palgaread(): void {
		$in = array(
			array( 'label' => 'Lisatasu', 'cents' => 3125, 'note' => '2,50 h' ),
			array( 'label' => '', 'cents' => 100 ),
			array( 'cents' => 100 ),
			'jama',
			array( 'label' => 'X', 'cents' => 'abc' ),
		);
		$out = Profile::clean_extra( $in );
		$this->assertCount( 1, $out );
		$this->assertSame( 3125, $out[0]['cents'] );
		$this->assertSame( array(), Profile::clean_extra( 'vigane' ) );
		$this->assertSame( 3125 + 4000, Profile::slip_total( array( 'total_pay' => 4000 ), $out ) );
		$this->assertSame( 3125, Profile::slip_total( null, $out ) );
	}
}
