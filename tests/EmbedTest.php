<?php
use PHPUnit\Framework\TestCase;
use SB\Embed;

final class EmbedTest extends TestCase {

	public function test_lubatud_lehed_puhastatakse_ja_www_lisatakse(): void {
		$this->assertSame(
			array( 'https://sasipeaakadeemia.ee', 'https://www.sasipeaakadeemia.ee' ),
			Embed::origins( " SasipeaAkadeemia.ee/modellid/ \n" )
		);
		$this->assertSame(
			array( 'https://www.oppesalong.ee', 'https://oppesalong.ee', 'http://localhost:8081' ),
			Embed::origins( "https://www.oppesalong.ee\nhttp://localhost:8081" )
		);
	}

	public function test_vigased_read_jaavad_valja(): void {
		$this->assertSame( array(), Embed::origins( "*\n'unsafe-inline'\nhttps://\njama;script-src\nexample" ) );
		$this->assertSame( array(), Embed::origins( '' ) );
	}

	public function test_paise_vaartus(): void {
		$this->assertSame( "frame-ancestors 'self'", Embed::frame_ancestors( '' ) );
		$this->assertSame( "frame-ancestors 'self' https://sasipeaakadeemia.ee https://www.sasipeaakadeemia.ee", Embed::frame_ancestors( 'sasipeaakadeemia.ee' ) );
	}
}
