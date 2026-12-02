<?php
use PHPUnit\Framework\TestCase;
use SB\Site;

final class SiteTest extends TestCase {

	public function test_lahtiolekuajad_ruhmitatakse_sama_ajaga_paevad(): void {
		$lines = Site::hours_lines(
			array(
				'1' => array(),
				'2' => array( array( '12:00', '19:00' ) ),
				'3' => array( array( '10:00', '16:00' ) ),
				'4' => array( array( '12:00', '19:00' ) ),
				'5' => array( array( '10:00', '16:00' ) ),
				'6' => array(),
				'7' => array(),
			)
		);
		$this->assertSame( array( array( 'T, N', '12:00–19:00' ), array( 'K, R', '10:00–16:00' ) ), $lines );
	}

	public function test_jarjestikused_paevad_vahemikuna_ja_mitu_vahemikku(): void {
		$day   = array( array( '10:00', '13:00' ), array( '14:00', '18:00' ) );
		$lines = Site::hours_lines( array( 1 => $day, 2 => $day, 3 => $day, 6 => array( array( '10:00', '14:00' ) ) ) );
		$this->assertSame( array( array( 'E–K', '10:00–13:00, 14:00–18:00' ), array( 'L', '10:00–14:00' ) ), $lines );
		$this->assertSame( array(), Site::hours_lines( array() ) );
	}

	public function test_vigased_kaardid_jaetakse_valja_ja_jarjestatakse(): void {
		$out = Site::clean_entries(
			array(
				'b'   => array( 'title' => 'Töötaja', 'url' => '/tood/', 'order' => 30 ),
				'bad' => array( 'title' => '', 'url' => '/x/' ),
				'x'   => 'jama',
				'a'   => array( 'title' => 'Juuksuriõpilane', 'text' => ' Tekst ', 'url' => '/salong/', 'button' => 'Sisene', 'order' => 10 ),
			)
		);
		$this->assertSame( array( 'a', 'b' ), array_keys( $out ) );
		$this->assertSame( 'Tekst', $out['a']['text'] );
		$this->assertSame( 'Sisene', $out['a']['button'] );
		$this->assertSame( 'Logi sisse', $out['b']['button'] );
		$this->assertSame( array(), Site::clean_entries( null ) );
	}
}
