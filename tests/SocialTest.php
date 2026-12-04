<?php
use PHPUnit\Framework\TestCase;
use SB\Social;

final class SocialTest extends TestCase {

	public function test_oleku_normaliseerimine(): void {
		$this->assertSame( 'avaldatud', Social::norm_status( 'Avaldatud' ) );
		$this->assertSame( 'ajastatud', Social::norm_status( ' ajastatud ' ) );
		$this->assertSame( 'kinnitatud', Social::norm_status( 'Kinnitatud' ) );
		$this->assertSame( 'uus', Social::norm_status( 'Kinnitamata' ) );
		$this->assertSame( 'uus', Social::norm_status( '' ) );
		$this->assertSame( 'uus', Social::norm_status( 'midagi muud' ) );
		$this->assertSame( array( 'uus', 'kinnitatud', 'ajastatud', 'avaldatud' ), array_keys( Social::statuses() ) );
	}

	public function test_kuupaeva_lugemine(): void {
		$this->assertSame( '2026-12-04', Social::parse_date( '2026-12-04' ) );
		$this->assertSame( '2026-12-04', Social::parse_date( '4.12.2026' ) );
		$this->assertSame( '2026-12-04', Social::parse_date( '04.12.26' ) );
		$this->assertSame( '2027-03-05', Social::parse_date( '5/3/2027' ) );
		$this->assertSame( '2026-11-24', Social::parse_date( '2026-11-24T00:00:00' ) );
		$this->assertSame( null, Social::parse_date( '31.02.2026' ) );
		$this->assertSame( null, Social::parse_date( 'homme' ) );
		$this->assertSame( null, Social::parse_date( '' ) );
	}

	public function test_kuu_kalender_algab_esmaspaevaga(): void {
		$w = Social::month_weeks( '2026-12' ); // 1. detsember 2026 on teisipäev
		$this->assertCount( 5, $w );
		$this->assertSame( '2026-11-30', $w[0][0]['date'] );
		$this->assertSame( false, $w[0][0]['in'] );
		$this->assertSame( '2026-12-01', $w[0][1]['date'] );
		$this->assertSame( true, $w[0][1]['in'] );
		$this->assertSame( '2027-01-03', $w[4][6]['date'] );
		foreach ( $w as $week ) {
			$this->assertCount( 7, $week );
		}
		// Veebruar 2027 algab esmaspäevaga ja mahub täpselt nelja nädalasse.
		$this->assertCount( 4, Social::month_weeks( '2027-02' ) );
		// Kuu, mis algab pühapäevaga, vajab kuut nädalat.
		$this->assertCount( 6, Social::month_weeks( '2026-08' ) );
	}

	public function test_kuu_nihutamine_ja_nimi(): void {
		$this->assertSame( '2027-01', Social::shift_month( '2026-12', 1 ) );
		$this->assertSame( '2026-12', Social::shift_month( '2027-01', -1 ) );
		$this->assertSame( '2026-11', Social::shift_month( '2026-12', -1 ) );
		$this->assertSame( 'Detsember 2026', Social::month_label( '2026-12' ) );
		$this->assertSame( '2026-12', Social::norm_month( 'jama', '2026-12' ) );
		$this->assertSame( '2027-02', Social::norm_month( '2027-02', '2026-12' ) );
		$this->assertSame( '2026-12', Social::norm_month( '2027-13', '2026-12' ) );
		$this->assertSame( 'R 4.12', Social::day_label( '2026-12-04' ) );
		$this->assertSame( 'E 30.11.2026', Social::day_label( '2026-11-30', true ) );
	}

	public function test_tekst_koos_uhise_lopuga(): void {
		$this->assertSame( "Tekst\n\n#fuente", Social::compose( "Tekst\r\n", ' #fuente ' ) );
		$this->assertSame( 'Tekst', Social::compose( 'Tekst', '' ) );
		$this->assertSame( '#fuente', Social::compose( '', '#fuente' ) );
		// Kui lõpp on juba tekstis, ei lisata seda teist korda.
		$this->assertSame( "Tekst\n\n#fuente", Social::compose( "Tekst\n\n#fuente", '#fuente' ) );
	}

	public function test_hilinenud_postitus(): void {
		$this->assertSame( true, Social::is_late( '2026-12-02', 'kinnitatud', '2026-12-04' ) );
		$this->assertSame( false, Social::is_late( '2026-12-02', 'avaldatud', '2026-12-04' ) );
		$this->assertSame( false, Social::is_late( '2026-12-04', 'uus', '2026-12-04' ) );
	}

	public function test_fuente_kalendri_pais_ja_rida(): void {
		$map = Social::map_header( array( "\xEF\xBB\xBFKuupäev", 'Päev', 'Olek', 'Teema', 'Postituse tekst (IG + FB)', 'Pilt (Fuente SharePoint)', 'Story pealkiri', 'Märkus' ) );
		$this->assertSame( 'post', $map['type'] );
		$this->assertSame( array( 0 => 'post_date', 2 => 'status', 3 => 'topic', 4 => 'body', 5 => 'image_ref', 6 => 'story', 7 => 'note' ), $map['cols'] );
		$row = Social::map_row( $map, array( '2026-12-07', 'E', 'Kinnitamata', 'Moisture Shampoo', "Rida 1\nRida 2", '1. Product Photos › Moisture_Shampoo_250ml_1', 'Moisture Shampoo', '' ) );
		$this->assertSame( '2026-12-07', $row['post_date'] );
		$this->assertSame( 'uus', $row['status'] );
		$this->assertSame( "Rida 1\nRida 2", $row['body'] );
		$this->assertSame( null, Social::map_row( $map, array( '', 'E', '', 'Ilma kuupäevata' ) ) );
		$this->assertSame( null, Social::map_row( $map, array( '2026-12-07', 'E', '', '' ) ) );
	}

	public function test_piltide_tabeli_pais_ja_rida(): void {
		$map = Social::map_header( array( 'Tähtaeg', 'Postituse kuupäev', 'Postitus', 'Vajalikkus', 'Mida teha', 'Formaat', 'Tehtud' ) );
		$this->assertSame( 'task', $map['type'] );
		$row = Social::map_row( $map, array( '30.11.2026', '2026-12-02', 'Elastiktest', 'Kindlasti', 'Lühivideo', 'Video 9:16', 'false' ) );
		$this->assertSame( '2026-11-30', $row['due_date'] );
		$this->assertSame( '2026-12-02', $row['post_date'] );
		$this->assertSame( 'must', $row['need'] );
		$this->assertSame( 0, $row['done'] );
		$row = Social::map_row( $map, array( '', '', "Story'd (jooksvalt)", 'Hea, kui jõuab', '', '', 'TRUE' ) );
		$this->assertSame( null, $row['due_date'] );
		$this->assertSame( 'nice', $row['need'] );
		$this->assertSame( 1, $row['done'] );
	}

	public function test_tundmatu_tabel_ja_albumi_link(): void {
		$this->assertSame( '', Social::map_header( array( 'Nimi', 'Hind' ) )['type'] );
		$map = Social::map_header( array( 'Kuupäev', 'Teema', 'Album' ) );
		$this->assertSame( 'https://example.com/a', Social::map_row( $map, array( '2026-12-07', 'A', 'https://example.com/a' ) )['album_url'] );
		$this->assertSame( '', Social::map_row( $map, array( '2026-12-07', 'A', 'javascript:alert(1)' ) )['album_url'] );
	}

	public function test_eraldaja_ja_id_d(): void {
		$this->assertSame( ';', Social::detect_delim( 'Kuupäev;Olek;Teema' ) );
		$this->assertSame( ',', Social::detect_delim( 'Kuupäev,Olek,Teema' ) );
		$this->assertSame( "\t", Social::detect_delim( "Kuupäev\tOlek\tTeema" ) );
		$this->assertSame( array( 12, 5, 7 ), Social::ids( '12,5,,7,5,abc' ) );
		$this->assertSame( array(), Social::ids( '' ) );
	}
}
