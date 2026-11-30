<?php
use PHPUnit\Framework\TestCase;

final class PluginFileTest extends TestCase {

	/** Viga 0.17.2-s: plugina põhifail läks pakki tühjana ja WordPress ei tundnud pluginat ära. */
	public function test_pohifailis_on_pais_ja_versioon(): void {
		$src = (string) file_get_contents( dirname( __DIR__ ) . '/sasipea-broneering.php' );
		$this->assertSame( 1, preg_match( '/^\s*\*\s*Plugin Name:\s*Sasipea Broneering/m', $src ) );
		$this->assertSame( 1, preg_match( '/^\s*\*\s*Version:\s*(\S+)/m', $src, $head ) );
		$this->assertSame( 1, preg_match( "/define\( 'SB_VERSION', '([^']+)' \)/", $src, $const ) );
		$this->assertSame( $head[1], $const[1] );
	}
}
