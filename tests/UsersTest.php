<?php
use PHPUnit\Framework\TestCase;
use SB\Users;
use SB\Dashboard;

final class UsersTest extends TestCase {

	public function test_hallata_saab_ainult_oma_rollidega_kontosid(): void {
		$this->assertSame( 'sb_praktikant', Users::managed_role( array( 'sb_praktikant' ) ) );
		$this->assertSame( 'sb_omanik', Users::managed_role( array( 'sb_praktikant', 'sb_omanik' ) ) );
		$this->assertSame( 'sb_juhendaja', Users::managed_role( array( 'subscriber', 'sb_juhendaja' ) ) );
		// Administraatorit ei saa töölaualt muuta ka siis, kui tal on lisaks salongi roll.
		$this->assertSame( null, Users::managed_role( array( 'administrator', 'sb_omanik' ) ) );
		$this->assertSame( null, Users::managed_role( array( 'editor' ) ) );
		$this->assertSame( null, Users::managed_role( array() ) );
	}

	public function test_olemasolevale_tootaja_kontole_saab_salongi_rolli_juurde(): void {
		$staff = array( 'sl_tootaja' );
		// Muude tööde töötaja, kellest saab ka juhendaja: sama konto.
		$this->assertSame( true, Users::adoptable( array( 'sl_tootaja' ), $staff ) );
		$this->assertSame( true, Users::adoptable( array( 'subscriber' ), $staff ) );
		$this->assertSame( true, Users::adoptable( array(), $staff ) );
		// Adminni, muu rolliga kontot ega juba salongi rolliga kontot siit ei puututa.
		$this->assertSame( false, Users::adoptable( array( 'administrator' ), $staff ) );
		$this->assertSame( false, Users::adoptable( array( 'sl_tootaja', 'editor' ), $staff ) );
		$this->assertSame( false, Users::adoptable( array( 'shop_manager' ), $staff ) );
		$this->assertSame( false, Users::adoptable( array( 'sl_tootaja', 'sb_juhendaja' ), $staff ) );
	}

	public function test_kasutajanimi_e_posti_algusest(): void {
		$this->assertSame( 'mari.tamm', Users::login_base( 'Mari.Tamm@example.test' ) );
		$this->assertSame( 'marisalong', Users::login_base( 'mari+salong@example.test' ) );
		$this->assertSame( 'kasutaja', Users::login_base( '@example.test' ) );
		$this->assertSame( 'kasutaja', Users::login_base( '...@example.test' ) );
	}

	public function test_google_sisselogimine_ainult_lubatud_kontodele(): void {
		$this->assertSame( true, Dashboard::google_allowed( array( 'sb_praktikant' ), true, false, false ) );
		$this->assertSame( false, Dashboard::google_allowed( array( 'sb_praktikant' ), true, true, false ) );
		$this->assertSame( false, Dashboard::google_allowed( array( 'subscriber' ), false, false, true ) );
		$this->assertSame( false, Dashboard::google_allowed( array( 'administrator' ), true, false, false ) );
		$this->assertSame( true, Dashboard::google_allowed( array( 'administrator' ), true, false, true ) );
		$this->assertSame( false, Dashboard::google_allowed( array( 'administrator' ), true, true, true ) );
	}

	public function test_vahetaja_nimekiri_puhastatakse_ja_jarjestatakse(): void {
		$apps = Dashboard::clean_apps(
			array(
				'lisatood'   => array( 'label' => 'Muud tööd', 'url' => 'https://example.test/tood/', 'order' => 20 ),
				'katki'      => 'jama',
				'tyhi'       => array( 'label' => ' ', 'url' => 'https://example.test/' ),
				'broneering' => array( 'label' => 'Broneerimine', 'url' => 'https://example.test/salong/', 'order' => 10 ),
			)
		);
		$this->assertSame( array( 'broneering', 'lisatood' ), array_keys( $apps ) );
		$this->assertSame( array(), Dashboard::clean_apps( null ) );
	}

	public function test_juhendaja_kes_on_ka_lisatoode_tootaja_jaab_toolauale(): void {
		$this->assertSame( true, Dashboard::roles_salon_only( array( 'sb_juhendaja' ) ) );
		$this->assertSame( true, Dashboard::roles_salon_only( array( 'sl_tootaja', 'sb_juhendaja' ), array( 'sl_tootaja' ) ) );
		// Ainult teise plugina roll ei tee inimesest salongi töölaua kasutajat.
		$this->assertSame( false, Dashboard::roles_salon_only( array( 'sl_tootaja' ), array( 'sl_tootaja' ) ) );
		$this->assertSame( false, Dashboard::roles_salon_only( array( 'administrator', 'sb_omanik' ), array( 'sl_tootaja' ) ) );
		$this->assertSame( false, Dashboard::roles_salon_only( array() ) );
	}
}
