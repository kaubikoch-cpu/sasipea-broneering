<?php
use PHPUnit\Framework\TestCase;
use SB\Hardening;
use SB\Repo;
use SB\Security;

final class HardeningTest extends TestCase {

	public function test_aadress_kuulub_vahemikku(): void {
		$this->assertSame( true, Security::in_cidr( '173.245.48.9', '173.245.48.0/20' ) );
		$this->assertSame( true, Security::in_cidr( '173.245.63.255', '173.245.48.0/20' ) );
		$this->assertSame( false, Security::in_cidr( '173.245.64.0', '173.245.48.0/20' ) );
		$this->assertSame( true, Security::in_cidr( '2606:4700::1', '2606:4700::/32' ) );
		$this->assertSame( false, Security::in_cidr( '2606:4701::1', '2606:4700::/32' ) );
		// IPv4 ei kuulu IPv6 vahemikku ja vigane sisend ei sobi kunagi.
		$this->assertSame( false, Security::in_cidr( '173.245.48.9', '2606:4700::/32' ) );
		$this->assertSame( false, Security::in_cidr( 'jama', '173.245.48.0/20' ) );
		$this->assertSame( false, Security::in_cidr( '173.245.48.9', 'jama' ) );
	}

	public function test_cloudflare_paist_usutakse_ainult_cloudflare_aadressilt(): void {
		// Otse tulnud päring: võltsitud päist ei arvestata, muidu saaks piirangust mööda.
		$this->assertSame( '203.0.113.7', Security::resolve_ip( '203.0.113.7', '1.2.3.4' ) );
		$this->assertSame( '1.2.3.4', Security::resolve_ip( '173.245.48.9', '1.2.3.4' ) );
		$this->assertSame( '173.245.48.9', Security::resolve_ip( '173.245.48.9', 'pole aadress' ) );
		$this->assertSame( '173.245.48.9', Security::resolve_ip( '173.245.48.9', '' ) );
	}

	public function test_turvapaised_lisatakse_olemasolevaid_muutmata(): void {
		$h = Hardening::with_headers( array(), true );
		$this->assertSame( 'nosniff', $h['X-Content-Type-Options'] );
		$this->assertSame( 'strict-origin-when-cross-origin', $h['Referrer-Policy'] );
		$this->assertSame( 'max-age=2592000', $h['Strict-Transport-Security'] );
		// Ilma HTTPS-ita HSTS-i ei saadeta; teise plugina seatud päis jääb alles.
		$h = Hardening::with_headers( array( 'referrer-policy' => 'no-referrer' ), false );
		$this->assertSame( false, isset( $h['Strict-Transport-Security'] ) );
		$this->assertSame( false, isset( $h['Referrer-Policy'] ) );
		$this->assertSame( 'no-referrer', $h['referrer-policy'] );
	}

	public function test_kasutajate_nimekirja_marsruudid(): void {
		$this->assertSame( true, Hardening::is_user_route( '/wp/v2/users' ) );
		$this->assertSame( true, Hardening::is_user_route( '/wp/v2/users/(?P<id>[\d]+)' ) );
		$this->assertSame( true, Hardening::is_user_route( '/wp/v2/users/me' ) );
		$this->assertSame( false, Hardening::is_user_route( '/wp/v2/posts' ) );
		$this->assertSame( false, Hardening::is_user_route( '/sasipea/v1/admin/day' ) );
		$this->assertSame( false, Hardening::is_user_route( '/wp/v2/usersettings' ) );
	}

	public function test_makstud_arve_ja_eraldi_muugi_rida_on_lukus(): void {
		$this->assertSame( null, Repo::sale_lock_of( null, null ) );
		// Broneeringu lahtine rida: iga juhendaja võib eemaldada.
		$this->assertSame( '', Repo::sale_lock_of( array( 'booking_id' => 5, 'payment_id' => null ), null ) );
		$this->assertSame( '', Repo::sale_lock_of( array( 'booking_id' => 5, 'payment_id' => 9 ), 'open' ) );
		$this->assertSame( 'paid', Repo::sale_lock_of( array( 'booking_id' => 5, 'payment_id' => 9 ), 'paid' ) );
		$this->assertSame( 'standalone', Repo::sale_lock_of( array( 'booking_id' => null, 'payment_id' => null ), null ) );
	}
}
