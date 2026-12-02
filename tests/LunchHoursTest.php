<?php
use PHPUnit\Framework\TestCase;
use SB\Admin;

/** 0.21.9: päevaplaanis lõunaks märgitud kinnine aeg arvatakse töögraafiku tööajast maha. */
final class LunchHoursTest extends TestCase {

	public function test_louna_tuvastamine_pohjuse_jargi(): void {
		$this->assertSame( true, Admin::is_lunch( 'Lõuna' ) );
		$this->assertSame( true, Admin::is_lunch( 'lõunapaus' ) );
		$this->assertSame( true, Admin::is_lunch( 'Paus' ) );
		$this->assertSame( true, Admin::is_lunch( 'louna' ) );
		$this->assertSame( false, Admin::is_lunch( 'Toimetused salongis' ) );
		$this->assertSame( false, Admin::is_lunch( '' ) );
	}

	public function test_louna_laheb_tooajast_maha(): void {
		$h = 3600;
		// 9–19 tööd, lõuna 13.30–14.30.
		$this->assertSame( array( 'work' => 540, 'lunch' => 60 ), Admin::net_minutes( array( array( 9 * $h, 19 * $h ) ), array( array( 13 * $h + 1800, 14 * $h + 1800 ) ) ) );
		// Ilma lõunata.
		$this->assertSame( array( 'work' => 600, 'lunch' => 0 ), Admin::net_minutes( array( array( 9 * $h, 19 * $h ) ), array() ) );
	}

	public function test_ainult_tooaja_sisse_jaav_osa_ja_kattuvad_lounad(): void {
		$h = 3600;
		// Lõuna 8–10 kattub tööajaga 9–15 ainult ühe tunni; kaks kattuvat lõunat loetakse üks kord.
		$net = Admin::net_minutes( array( array( 9 * $h, 15 * $h ) ), array( array( 8 * $h, 10 * $h ), array( 12 * $h, 13 * $h ), array( 12 * $h, 13 * $h ) ) );
		$this->assertSame( array( 'work' => 240, 'lunch' => 120 ), $net );
		// Lõuna vabal päeval ei muuda midagi.
		$this->assertSame( array( 'work' => 0, 'lunch' => 0 ), Admin::net_minutes( array(), array( array( 12 * $h, 13 * $h ) ) ) );
	}
}
