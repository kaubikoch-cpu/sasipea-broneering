<?php
use PHPUnit\Framework\TestCase;
use SB\Kiosk;

final class KioskTest extends TestCase {

	public function test_uhiskonto_roll_ei_kehti_omanikule_ega_adminile(): void {
		$this->assertSame( true, Kiosk::is_role( array( 'sb_salong' ) ) );
		$this->assertSame( false, Kiosk::is_role( array( 'sb_salong', 'sb_omanik' ) ) );
		$this->assertSame( false, Kiosk::is_role( array( 'sb_salong', 'administrator' ) ) );
		$this->assertSame( false, Kiosk::is_role( array( 'sb_juhendaja' ) ) );
		$this->assertSame( false, Kiosk::is_role( array() ) );
	}

	public function test_sisse_saab_ainult_lubatud_seadme_kupsisega(): void {
		$secret  = str_repeat( 'ab', 20 );
		$devices = array( '0123abcd' => array( 'hash' => Kiosk::hash( $secret ) ) );
		$this->assertSame( '0123abcd', Kiosk::match( $devices, '0123abcd.' . $secret ) );
		// Vale saladus, tundmatu seade, eemaldatud seade ja vigane väärtus ei sobi.
		$this->assertSame( null, Kiosk::match( $devices, '0123abcd.' . str_repeat( 'cd', 20 ) ) );
		$this->assertSame( null, Kiosk::match( $devices, 'ffffffff.' . $secret ) );
		$this->assertSame( null, Kiosk::match( array(), '0123abcd.' . $secret ) );
		$this->assertSame( null, Kiosk::match( $devices, '' ) );
		$this->assertSame( null, Kiosk::match( $devices, '0123abcd' ) );
		$this->assertSame( null, Kiosk::match( array( '0123abcd' => array( 'hash' => '' ) ), '0123abcd.' . $secret ) );
	}

	public function test_pin_peab_olema_4_kuni_6_numbrit_ja_mitte_liiga_lihtne(): void {
		$this->assertSame( true, Kiosk::pin_ok( '4821' ) );
		$this->assertSame( true, Kiosk::pin_ok( '907315' ) );
		$this->assertSame( false, Kiosk::pin_ok( '123' ) );
		$this->assertSame( false, Kiosk::pin_ok( '1234567' ) );
		$this->assertSame( false, Kiosk::pin_ok( '12a4' ) );
		$this->assertSame( false, Kiosk::pin_ok( '1111' ) );
		$this->assertSame( false, Kiosk::pin_ok( '1234' ) );
		$this->assertSame( false, Kiosk::pin_ok( '' ) );
	}

	public function test_viis_valet_pini_lukustab_kumneks_minutiks(): void {
		$d   = array( 'fails' => 0, 'locked_until' => 0 );
		$now = 1000000;
		for ( $i = 0; $i < 4; $i++ ) {
			$d = Kiosk::after_fail( $d, $now );
			$this->assertSame( false, Kiosk::locked( $d, $now ) );
		}
		$d = Kiosk::after_fail( $d, $now );
		$this->assertSame( true, Kiosk::locked( $d, $now ) );
		$this->assertSame( true, Kiosk::locked( $d, $now + 599 ) );
		$this->assertSame( false, Kiosk::locked( $d, $now + 600 ) );
		$this->assertSame( 0, $d['fails'] );
	}

	public function test_pikk_paus_lopetab_seansi(): void {
		$d = array( 'seen' => 1000000 );
		$this->assertSame( false, Kiosk::idle( $d, 1000000 + 119 * 60, 120 ) );
		$this->assertSame( false, Kiosk::idle( $d, 1000000 + 120 * 60, 120 ) );
		$this->assertSame( true, Kiosk::idle( $d, 1000000 + 120 * 60 + 1, 120 ) );
		$this->assertSame( true, Kiosk::idle( array(), 1000000, 30 ) );
	}
}
