<?php
use PHPUnit\Framework\TestCase;
use SB\Format;

/** 0.21.6: klientidele näidatakse juuksuriõpilasest ainult eesnime. */
final class PublicNameTest extends TestCase {

	public function test_ainult_eesnimi(): void {
		$this->assertSame( 'Cätlyn', Format::public_name( 'Cätlyn Tirp' ) );
		$this->assertSame( 'Mari-Liis', Format::public_name( '  Mari-Liis   Kask Tamm ' ) );
		$this->assertSame( 'Anna', Format::public_name( 'Anna' ) );
		$this->assertSame( '', Format::public_name( '' ) );
	}
}
