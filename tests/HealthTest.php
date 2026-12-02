<?php
use PHPUnit\Framework\TestCase;
use SB\Health;

final class HealthTest extends TestCase {

	private function facts( array $over = array() ): array {
		return array_merge(
			array(
				'beat'      => 1000000,
				'since'     => 900000,
				'overdue'   => 0,
				'mail'      => array( 'n' => 0, 'last' => 0, 'err' => '' ),
				'db_ok'     => true,
				'notify_ok' => true,
				'shop'      => array( 'enabled' => false, 'error' => '', 'index' => 0 ),
			),
			$over
		);
	}

	private function status( array $checks, string $key ): ?string {
		foreach ( $checks as $c ) {
			if ( $c['key'] === $key ) {
				return $c['status'];
			}
		}
		return null;
	}

	public function test_kui_koik_tootab_siis_probleeme_pole(): void {
		$c = Health::evaluate( $this->facts(), 1000000 + 600 );
		$this->assertCount( 0, Health::problems( $c ) );
		$this->assertSame( '', Health::signature( $c ) );
		// Veebipood pole ühendatud: selle kohta rida ei tule.
		$this->assertSame( null, $this->status( $c, 'shop' ) );
	}

	public function test_seisev_taustatoo_on_viga(): void {
		$c = Health::evaluate( $this->facts(), 1000000 + 2 * 3600 + 1 );
		$this->assertSame( 'fail', $this->status( $c, 'cron' ) );
		$c = Health::evaluate( $this->facts(), 1000000 + 2 * 3600 );
		$this->assertSame( 'ok', $this->status( $c, 'cron' ) );
		// Värskelt paigaldatud: taustatöö pole veel käinud, aga algusest on vähe aega möödas.
		$c = Health::evaluate( $this->facts( array( 'beat' => 0, 'since' => 2000000 ) ), 2000000 + 1800 );
		$this->assertSame( 'ok', $this->status( $c, 'cron' ) );
	}

	public function test_saatmata_meeldetuletus_kirjaviga_ja_andmebaas(): void {
		$c = Health::evaluate( $this->facts( array( 'overdue' => 2, 'mail' => array( 'n' => 3, 'last' => 1, 'err' => 'SMTP' ), 'db_ok' => false, 'notify_ok' => false ) ), 1000100 );
		$this->assertSame( 'fail', $this->status( $c, 'reminders' ) );
		$this->assertSame( 'fail', $this->status( $c, 'mail' ) );
		$this->assertSame( 'fail', $this->status( $c, 'db' ) );
		$this->assertSame( 'warn', $this->status( $c, 'notify' ) );
		$this->assertSame( 'db:fail,mail:fail,notify:warn,reminders:fail', Health::signature( $c ) );
	}

	public function test_veebipoe_uhendus(): void {
		$now = 1000100;
		$c   = Health::evaluate( $this->facts( array( 'shop' => array( 'enabled' => true, 'error' => '', 'index' => $now - 3600 ) ) ), $now );
		$this->assertSame( 'ok', $this->status( $c, 'shop' ) );
		$c = Health::evaluate( $this->facts( array( 'shop' => array( 'enabled' => true, 'error' => '401', 'index' => $now - 3600 ) ) ), $now );
		$this->assertSame( 'fail', $this->status( $c, 'shop' ) );
		$c = Health::evaluate( $this->facts( array( 'shop' => array( 'enabled' => true, 'error' => '', 'index' => $now - 4 * 86400 ) ) ), $now );
		$this->assertSame( 'warn', $this->status( $c, 'shop' ) );
	}

	public function test_kirjavead_unustatakse_oopaeva_parast(): void {
		$this->assertSame( 2, Health::mail_state( array( 'n' => 2, 'last' => 5000, 'err' => 'x' ), 5000 + 86400 )['n'] );
		$this->assertSame( 0, Health::mail_state( array( 'n' => 2, 'last' => 5000, 'err' => 'x' ), 5000 + 86401 )['n'] );
		$this->assertSame( 0, Health::mail_state( false, 5000 )['n'] );
	}

	public function test_kiri_tuleb_uue_vea_korral_kohe_ja_sama_vea_korral_kord_oopaevas(): void {
		$this->assertSame( '', Health::mail_kind( '', '', 0, 1000 ) );
		$this->assertSame( 'problem', Health::mail_kind( 'cron:fail', '', 0, 1000 ) );
		$this->assertSame( '', Health::mail_kind( 'cron:fail', 'cron:fail', 1000, 1000 + 3600 ) );
		$this->assertSame( 'problem', Health::mail_kind( 'cron:fail', 'cron:fail', 1000, 1000 + 23 * 3600 ) );
		$this->assertSame( 'problem', Health::mail_kind( 'cron:fail,mail:fail', 'cron:fail', 1000, 1000 + 60 ) );
		// Viga kadus: üks teade, et jälle korras, ja edasi vaikus.
		$this->assertSame( 'recovered', Health::mail_kind( '', 'cron:fail', 1000, 2000 ) );
	}
}
