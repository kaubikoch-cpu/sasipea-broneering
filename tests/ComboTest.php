<?php
use PHPUnit\Framework\TestCase;
use SB\Repo;

/** Mitme teenuse broneerimine korraga: kestused ja hinnad liidetakse. */
final class ComboTest extends TestCase {

	private function svc( int $id, string $name, int $min, int $cents, bool $material = false ): array {
		return array( 'id' => $id, 'name' => $name, 'duration' => $min, 'price_cents' => $cents, 'material_extra' => $material, 'hidden' => false, 'note' => 'x' );
	}

	public function test_id_de_lugemine(): void {
		$this->assertSame( array( 3, 7 ), Repo::parse_ids( '3,7' ) );
		$this->assertSame( array( 3 ), Repo::parse_ids( 3 ) );
		$this->assertSame( array( 3, 7 ), Repo::parse_ids( '3,7,3,0,abc' ) );
		$this->assertSame( array(), Repo::parse_ids( '' ) );
		$this->assertSame( Repo::MAX_COMBO, count( Repo::parse_ids( '1,2,3,4,5,6,7,8' ) ) );
	}

	public function test_uks_teenus_jaab_samaks(): void {
		$c = Repo::combine( array( $this->svc( 3, 'Juukselõikus', 60, 1500 ) ) );
		$this->assertSame( 'Juukselõikus', $c['name'] );
		$this->assertSame( 60, $c['duration'] );
		$this->assertSame( array( 3 ), $c['ids'] );
		$this->assertSame( array( 3 ), Repo::ids_of( $c ) );
	}

	public function test_kahe_teenuse_ajad_ja_hinnad_liidetakse(): void {
		$c = Repo::combine( array( $this->svc( 3, 'Juukselõikus', 60, 1500 ), $this->svc( 7, 'Triibutamine', 150, 4000, true ) ) );
		$this->assertSame( 'Juukselõikus + Triibutamine', $c['name'] );
		$this->assertSame( 210, $c['duration'] );
		$this->assertSame( 5500, $c['price_cents'] );
		$this->assertSame( 3, $c['id'] );
		$this->assertSame( array( 3, 7 ), $c['ids'] );
		$this->assertSame( true, $c['material_extra'] );
		$this->assertSame( '3 h 30 min', $c['duration_label'] );
	}

	public function test_praktikandi_lisaaeg_ja_soodustus_iga_teenuse_kohta(): void {
		$c = Repo::combine( array( $this->svc( 3, 'Juukselõikus', 60, 1500 ), $this->svc( 7, 'Triibutamine', 150, 4000 ) ) );
		$t = Repo::service_terms( $c, array( 'extra_min' => 30, 'discount_pct' => 10 ) );
		$this->assertSame( 270, $t['duration'] );
		$one = Repo::service_terms( $this->svc( 3, 'Juukselõikus', 60, 1500 ), array( 'extra_min' => 30, 'discount_pct' => 10 ) );
		$two = Repo::service_terms( $this->svc( 7, 'Triibutamine', 150, 4000 ), array( 'extra_min' => 30, 'discount_pct' => 10 ) );
		$this->assertSame( $one['price_cents'] + $two['price_cents'], $t['price_cents'] );
		$this->assertSame( 90, $one['duration'] );
	}

	public function test_hooldus_koos_teise_teenusega_on_soodsam_ja_luhem(): void {
		$hooldus = $this->svc( 9, 'Hooldus', 45, 2000 ) + array( 'combo_pct' => 30, 'combo_min' => 15 );
		$yksi    = Repo::combine( array( $hooldus ) );
		$this->assertSame( 2000, $yksi['price_cents'] );
		$this->assertSame( 45, $yksi['duration'] );
		$this->assertSame( 0, $yksi['saved_cents'] );
		$c = Repo::combine( array( $this->svc( 3, 'Juukselõikus', 60, 1500 ), $hooldus ) );
		$this->assertSame( 1500 + 1400, $c['price_cents'] );
		$this->assertSame( 60 + 30, $c['duration'] );
		$this->assertSame( 600, $c['saved_cents'] );
		$this->assertSame( 15, $c['saved_min'] );
		$this->assertSame( '1 h 30 min', $c['duration_label'] );
		// Juuksuriõpilase tase tuleb soodsama hinna peale: 1500*0,9 + 1400*0,9, aeg +30 min teenuse kohta.
		$t = Repo::service_terms( $c, array( 'extra_min' => 30, 'discount_pct' => 10 ) );
		$this->assertSame( 1350 + 1260, $t['price_cents'] );
		$this->assertSame( 150, $t['duration'] );
	}

	public function test_kaks_hooldust_kallim_jaab_taishinnaga(): void {
		$a = $this->svc( 9, 'Hooldus', 45, 2000 ) + array( 'combo_pct' => 30, 'combo_min' => 15 );
		$b = $this->svc( 10, 'Süvahooldus', 60, 3000 ) + array( 'combo_pct' => 30, 'combo_min' => 15 );
		$c = Repo::combine( array( $a, $b ) );
		$this->assertSame( 1400 + 3000, $c['price_cents'] );
		$this->assertSame( 30 + 60, $c['duration'] );
		$p = \SB\Pricing::combo_parts( array( $a, $a ) );
		$this->assertSame( array( 0, 600 ), array_column( $p, 'saved_cents' ) );
	}

	public function test_aeg_ei_lahe_alla_viie_minuti(): void {
		$p = \SB\Pricing::combo_parts( array( array( 'duration' => 60, 'price_cents' => 1000 ), array( 'duration' => 15, 'price_cents' => 500, 'combo_min' => 60 ) ) );
		$this->assertSame( 5, $p[1]['duration'] );
		$this->assertSame( 500, $p[1]['price_cents'] );
	}

	public function test_tuhi_valik(): void {
		$this->assertSame( null, Repo::combine( array() ) );
	}
}
