<?php
use PHPUnit\Framework\TestCase;
use SB\Admin;

/** 0.21.8: töögraafikus märgitakse lahtiolekuajast erinevad tunnid teise värviga. */
final class OddHoursTest extends TestCase {

	public function test_sama_mis_lahtiolekuaeg_ei_ole_erand(): void {
		$this->assertSame( false, Admin::is_odd_hours( array( array( 720, 1140 ) ), array( array( 720, 1140 ) ) ) );
		$this->assertSame( false, Admin::is_odd_hours( array(), array( array( 720, 1140 ) ) ) );
		$this->assertSame( false, Admin::is_odd_hours( array( array( '720', '1140' ) ), array( array( 720, 1140 ) ) ) );
	}

	public function test_teine_kellaaeg_voi_paus_on_erand(): void {
		$this->assertSame( true, Admin::is_odd_hours( array( array( 540, 1140 ) ), array( array( 720, 1140 ) ) ) );
		$this->assertSame( true, Admin::is_odd_hours( array( array( 720, 780 ), array( 810, 1140 ) ), array( array( 720, 1140 ) ) ) );
	}

	public function test_suletud_paeval_tootamine_on_erand(): void {
		$this->assertSame( true, Admin::is_odd_hours( array( array( 600, 960 ) ), array() ) );
	}
}
