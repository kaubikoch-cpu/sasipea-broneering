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

	/* ---------- 0.27.0: Meeskond ---------- */

	public function test_kaardi_vahelehed(): void {
		$this->assertSame( array( 'pohiandmed', 'rollid', 'broneerimine', 'broneeringud', 'palk', 'palgalehed' ), Profile::card_tabs( true, true ) );
		$this->assertSame( array( 'pohiandmed', 'rollid', 'palk', 'palgalehed' ), Profile::card_tabs( true, false ) );
		// Juuksuriõpilane ise broneerimise seadeid (tase, tasumäärad) ei näe.
		$this->assertSame( array( 'pohiandmed', 'rollid', 'broneeringud', 'palk', 'palgalehed' ), Profile::card_tabs( false, true ) );
		$this->assertSame( array(), array_diff( Profile::card_tabs( true, true ), array_keys( Profile::tabs() ) ) );
	}

	public function test_teiste_pluginate_inimesed(): void {
		$rows = Profile::clean_people(
			array(
				array( 'user_id' => '7', 'name' => ' Mari Maasikas ', 'label' => 'Lisatööd', 'email' => 'mari@example.com', 'active' => 0, 'url' => 'https://x.test/tood/' ),
				array( 'name' => 'Nimeta rollita' ),
				array( 'name' => '', 'label' => 'Lisatööd' ),
				'jama',
				array( 'name' => 'Kontota', 'label' => 'Lisatööd', 'user_id' => -3 ),
			)
		);
		$this->assertSame( 2, count( $rows ) );
		$this->assertSame( array( 'user_id' => 7, 'name' => 'Mari Maasikas', 'email' => 'mari@example.com', 'label' => 'Lisatööd', 'active' => false, 'url' => 'https://x.test/tood/' ), $rows[0] );
		$this->assertSame( 0, $rows[1]['user_id'] );
		$this->assertSame( true, $rows[1]['active'] );
		$this->assertSame( array(), Profile::clean_people( 'katki' ) );
	}

	public function test_teiste_pluginate_jaotised(): void {
		$this->assertSame(
			array( array( 'title' => 'Lisatööd', 'html' => '<p>x</p>' ) ),
			Profile::clean_sections( array( array( 'title' => ' Lisatööd ', 'html' => '<p>x</p>' ), array( 'title' => '', 'html' => 'y' ), array( 'html' => 'z' ), 5 ) )
		);
		$this->assertSame( array(), Profile::clean_sections( null ) );
	}

	public function test_uue_konto_roll(): void {
		$this->assertSame( 'sb_omanik', Profile::new_role( true, true, true, false ) );
		$this->assertSame( 'sb_juhendaja', Profile::new_role( true, true, false, false ) );
		$this->assertSame( 'sb_praktikant', Profile::new_role( true, false, false, true ) );
		// Juuksuriõpilane ilma kontota on ainult broneeritav.
		$this->assertSame( '', Profile::new_role( true, false, false, false ) );
		$this->assertSame( '', Profile::new_role( false, false, false, true ) );
		// 0.48.0: sotsiaalmeedia roll ainult sellele, kellel suuremat rolli pole.
		$this->assertSame( 'sb_sotsiaal', Profile::new_role( false, false, false, true, true ) );
		$this->assertSame( 'sb_juhendaja', Profile::new_role( false, true, false, true, true ) );
		$this->assertSame( 'sb_praktikant', Profile::new_role( true, false, false, true, true ) );
		$this->assertSame( 'sb_sotsiaal', \SB\Users::managed_role( array( 'sl_tootaja', 'sb_sotsiaal' ) ) );
		$this->assertSame( 'sb_juhendaja', \SB\Users::managed_role( array( 'sb_sotsiaal', 'sb_juhendaja' ) ) );
		$this->assertSame( true, \SB\Dashboard::roles_salon_only( array( 'sb_sotsiaal', 'sl_tootaja' ), array( 'sl_tootaja' ) ) );
	}

	public function test_vanad_lehed_suunatakse_meeskonda(): void {
		$this->assertSame( 'sb-people', \SB\Admin::old_page_target( 'sb-staff', array() ) );
		$this->assertSame( 'sb-people&p=s5&tab=broneerimine', \SB\Admin::old_page_target( 'sb-staff', array( 'edit' => '5' ) ) );
		$this->assertSame( 'sb-people&p=u12&tab=rollid', \SB\Admin::old_page_target( 'sb-users', array( 'edit' => 12 ) ) );
		$this->assertSame( 'sb-people', \SB\Admin::old_page_target( 'sb-users', array( 'edit' => array( 1 ) ) ) );
		$this->assertSame( null, \SB\Admin::old_page_target( 'sb-people', array() ) );
	}
}
