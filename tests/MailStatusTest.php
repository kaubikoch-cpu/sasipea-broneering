<?php
use PHPUnit\Framework\TestCase;
use SB\Mailer;

final class MailStatusTest extends TestCase {

	private const START = 2000000;
	private const SINCE = 1000000;

	private function status( array $b, array $log, int $now ): array {
		$b   = $b + array( 'email' => 'a@b.ee', 'status' => 'booked', 'start' => self::START, 'created' => self::SINCE + 10, 'reminder_at' => null );
		$out = array();
		foreach ( Mailer::mail_status( $b, $log, $now, self::SINCE, static fn( int $t ): string => 'T' . $t ) as $r ) {
			$out[ $r['kind'] ] = $r;
		}
		return $out;
	}

	private function row( string $kind, string $result, int $at, ?string $reason = null, string $error = '' ): array {
		return array( 'kind' => $kind, 'result' => $result, 'reason' => $reason, 'to_email' => 'a@b.ee', 'error' => $error, 'at' => $at );
	}

	public function test_saadetud_kinnitus_naitab_aega_ja_aadressi(): void {
		$s = $this->status( array(), array( $this->row( 'confirm', 'sent', 1000020 ) ), 1000100 );
		$this->assertSame( 'ok', $s['confirm']['state'] );
		$this->assertSame( 'Saadetud T1000020 aadressile a@b.ee', $s['confirm']['text'] );
	}

	public function test_ebaonnestunud_kinnitus_naitab_viga(): void {
		$s = $this->status( array(), array( $this->row( 'confirm', 'failed', 1000020, null, 'SMTP viga' ) ), 1000100 );
		$this->assertSame( 'fail', $s['confirm']['state'] );
		$this->assertSame( 'Saatmine ebaõnnestus T1000020. SMTP viga', $s['confirm']['text'] );
	}

	public function test_uuesti_saatmine_parast_viga_on_korras(): void {
		$s = $this->status( array(), array( $this->row( 'confirm', 'failed', 1000020 ), $this->row( 'confirm', 'sent', 1000050 ) ), 1000100 );
		$this->assertSame( 'ok', $s['confirm']['state'] );
	}

	public function test_linnukeseta_lisatud_broneeringul_on_pohjus(): void {
		$s = $this->status( array(), array( $this->row( 'confirm', 'skipped', 1000020, 'notify_off' ) ), 1000100 );
		$this->assertSame( 'off', $s['confirm']['state'] );
		$this->assertSame( 'notify_off', Mailer::skip_reason( true, false ) );
		$this->assertSame( 'no_email', Mailer::skip_reason( false, true ) );
		$this->assertSame( 'past', Mailer::skip_reason( true, true ) );
	}

	public function test_vana_broneeringu_kinnituse_kohta_andmeid_pole(): void {
		$s = $this->status( array( 'created' => self::SINCE - 5 ), array(), 1000100 );
		$this->assertSame( 'unknown', $s['confirm']['state'] );
	}

	public function test_meeldetuletus_ootab_24_tundi_enne_aega(): void {
		$s = $this->status( array(), array(), self::START - 3 * DAY_IN_SECONDS );
		$this->assertSame( 'wait', $s['reminder']['state'] );
		$this->assertSame( 'Saadetakse T' . ( self::START - DAY_IN_SECONDS ) . ' (24 tundi enne aega).', $s['reminder']['text'] );
	}

	public function test_hilja_tehtud_broneeringule_meeldetuletust_ei_tule(): void {
		$s = $this->status( array( 'created' => self::START - 3600 ), array(), self::START - 1800 );
		$this->assertSame( 'off', $s['reminder']['state'] );
	}

	public function test_imporditud_broneeringu_meeldetuletus_on_valja_lulitatud(): void {
		$s = $this->status( array( 'reminder_at' => self::START - 10 * DAY_IN_SECONDS ), array(), self::START - 5 * DAY_IN_SECONDS );
		$this->assertSame( 'off', $s['reminder']['state'] );
	}

	public function test_saadetud_ja_ebaonnestunud_meeldetuletus(): void {
		$at = self::START - DAY_IN_SECONDS + 300;
		$s  = $this->status( array( 'reminder_at' => $at ), array( $this->row( 'reminder', 'sent', $at ) ), $at + 10 );
		$this->assertSame( 'ok', $s['reminder']['state'] );
		$s = $this->status( array( 'reminder_at' => $at ), array( $this->row( 'reminder', 'failed', $at, null, 'viga' ) ), $at + 10 );
		$this->assertSame( 'fail', $s['reminder']['state'] );
	}

	public function test_enne_arvestust_saadetud_meeldetuletuse_tulemus_pole_teada(): void {
		$at = self::START - DAY_IN_SECONDS + 300;
		$s  = $this->status( array( 'reminder_at' => $at ), array(), $at + 10 );
		$this->assertSame( 'unknown', $s['reminder']['state'] );
	}

	public function test_aja_muutmisel_ootab_uus_meeldetuletus_vana_rida_ei_loe(): void {
		$s = $this->status( array(), array( $this->row( 'reminder', 'sent', 1500000 ) ), self::START - 3 * DAY_IN_SECONDS );
		$this->assertSame( 'wait', $s['reminder']['state'] );
	}

	public function test_tuhistatud_broneeringule_meeldetuletust_ei_saadeta_ja_tuhistuskiri_on_naha(): void {
		$s = $this->status( array( 'status' => 'cancelled_salon' ), array( $this->row( 'cancel', 'sent', 1000500 ) ), 1000600 );
		$this->assertSame( 'off', $s['reminder']['state'] );
		$this->assertSame( 'ok', $s['cancel']['state'] );
	}
}
