<?php
/**
 * Lihtsad testid arvutusreeglitele. Käivita: php tests/run.php
 */
if ( 'cli' !== PHP_SAPI ) {
	http_response_code( 404 );
	exit;
}
define( 'ABSPATH', __DIR__ );
require dirname( __DIR__ ) . '/includes/Calc.php';
use SL\Calc;

$fail = 0;
$n    = 0;
function same( $want, $got, string $msg ): void {
	global $fail, $n;
	++$n;
	if ( $want !== $got ) {
		++$fail;
		echo "FAIL $msg: ootasin " . var_export( $want, true ) . ', sain ' . var_export( $got, true ) . "\n";
	}
}

// Kestus.
same( 150, Calc::minutes( '13:00', '15:30' ), 'kestus 2,5 h' );
same( null, Calc::minutes( '15:00', '15:00' ), 'null kestus keelatud' );
same( null, Calc::minutes( '16:00', '15:00' ), 'lõpp enne algust' );
same( null, Calc::minutes( '25:00', '26:00' ), 'vigane kellaaeg' );
same( '09:05', Calc::time( '9:05' ), 'kellaaja kuju' );
same( '2,50', Calc::hours( 150 ), 'tunnid kahe komakohaga' );
same( '0,33', Calc::hours( 20 ), 'tunnid ümardatakse' );
same( 150, Calc::parse_hours( '2,5' ), 'tunnid komaga' );
same( 150, Calc::parse_hours( '2:30' ), 'tunnid kooloniga' );
same( null, Calc::parse_hours( 'abc' ), 'vigased tunnid' );
same( 1250, Calc::parse_eur( '12,50 €' ), 'eurod' );
same( '1 234,50 €', Calc::eur( 123450 ), 'eurode kuju' );

// Tunnihind kehtivuse järgi.
$rates = array(
	array( 'valid_from' => '2026-01-01', 'rate_cents' => 1000 ),
	array( 'valid_from' => '2026-06-01', 'rate_cents' => 1200 ),
);
same( null, Calc::rate_for( $rates, '2025-12-31' ), 'enne esimest hinda hinda pole' );
same( 1000, Calc::rate_for( $rates, '2026-05-31' ), 'vana hind kehtib kuni uue alguseni' );
same( 1200, Calc::rate_for( $rates, '2026-06-01' ), 'uus hind alates alguskuupäevast' );
same( 1000, Calc::rate_for( array_reverse( $rates ), '2026-03-01' ), 'järjekord ei loe' );
same( 3125, Calc::bonus_cents( 150, 1250 ), 'lisatasu 2,5 h × 12,50' );

// Kokkuvõte: ainult kinnitatud lähevad lisatasusse, hinnamuutus ei muuda varasemat.
$e = array(
	array( 'employee_id' => 1, 'work_date' => '2026-05-20', 'minutes' => 120, 'type_id' => 1, 'status' => 'confirmed' ),
	array( 'employee_id' => 1, 'work_date' => '2026-06-02', 'minutes' => 60, 'type_id' => 2, 'status' => 'confirmed' ),
	array( 'employee_id' => 1, 'work_date' => '2026-06-03', 'minutes' => 90, 'type_id' => 2, 'status' => 'pending' ),
	array( 'employee_id' => 1, 'work_date' => '2026-06-04', 'minutes' => 90, 'type_id' => 2, 'status' => 'rejected' ),
	array( 'employee_id' => 1, 'work_date' => '2026-06-05', 'minutes' => 90, 'type_id' => 2, 'status' => 'planned' ),
	array( 'employee_id' => 2, 'work_date' => '2026-06-05', 'minutes' => 60, 'type_id' => 1, 'status' => 'confirmed' ),
);
$s = Calc::summarize( $e, array( 1 => $rates ) );
same( 180, $s[1]['minutes'], 'kinnitatud minutid' );
same( 2000 + 1200, $s[1]['bonus_cents'], 'lisatasu kahe hinnaga' );
same( array( 1 => 120, 2 => 60 ), $s[1]['by_type'], 'tööliikide kaupa' );
same( 1, $s[1]['pending_count'], 'ootel eraldi' );
same( 90, $s[1]['pending_minutes'], 'ootel minutid' );
same( 0, $s[2]['bonus_cents'], 'hinnata töötajal lisatasu 0' );
same( 60, $s[2]['no_rate_minutes'], 'hinnata tunnid märgitud' );

// Kalender ja õigused.
same( '[ootel] Liisa – Ladu', Calc::event_title( 'Liisa', 'Ladu', 'pending' ), 'ootel eesliide' );
same( 'Liisa – Ladu', Calc::event_title( 'Liisa', 'Ladu', 'confirmed' ), 'kinnitatud pealkiri' );
same( false, Calc::wants_event( 'rejected', false ), 'tagasi lükatud ei ole kalendris' );
same( false, Calc::wants_event( 'confirmed', true ), 'kustutatud ei ole kalendris' );
same( true, Calc::wants_event( 'planned', false ), 'planeeritud on kalendris' );
same( false, Calc::employee_can_edit( 'confirmed', false ), 'kinnitatud on töötajale lukus' );
same( false, Calc::employee_can_edit( 'pending', true ), 'lukus kuu' );
same( true, Calc::employee_can_edit( 'rejected', false ), 'tagasi lükatut saab parandada' );
same( 5, Calc::backoff_minutes( 1 ), 'esimene uus katse 5 min' );
same( 360, Calc::backoff_minutes( 20 ), 'viivitus kuni 6 h' );
same( array( '2026-02-01', '2026-02-28' ), Calc::month_bounds( '2026-02' ), 'kuu piirid' );
same( '2027-01', Calc::month_shift( '2026-12', 1 ), 'järgmine kuu üle aasta' );

// Vahetaja teiste Sasipea pluginatega.
$apps = Calc::clean_apps(
	array(
		'lisatood'   => array( 'label' => 'Lisatööd', 'url' => 'https://example.test/tood/', 'order' => 20 ),
		'katki'      => 'jama',
		'broneering' => array( 'label' => 'Broneerimine', 'url' => 'https://example.test/salong/', 'order' => 10 ),
	)
);
same( array( 'broneering', 'lisatood' ), array_keys( $apps ), 'vahetaja järjekord ja vigased read' );
same( array(), Calc::clean_apps( false ), 'vigane filtri tulemus' );
same( true, Calc::roles_staff_only( array( 'sl_tootaja' ), array(), 'sl_tootaja' ), 'töötaja ei näe admin-riba' );
same( true, Calc::roles_staff_only( array( 'sl_tootaja', 'sb_juhendaja' ), array( 'sb_juhendaja' ), 'sl_tootaja' ), 'töötaja ja juhendaja ei näe admin-riba' );
same( false, Calc::roles_staff_only( array( 'sl_tootaja', 'editor' ), array( 'sb_juhendaja' ), 'sl_tootaja' ), 'muu rolliga kasutaja riba ei muudeta' );
same( false, Calc::roles_staff_only( array(), array(), 'sl_tootaja' ), 'rollita kasutaja' );
same( true, Calc::roles_only_employee( array( 'sl_tootaja' ), 'sl_tootaja' ), 'ainult töötaja ei näe WP töölauda' );
same( false, Calc::roles_only_employee( array( 'sl_tootaja', 'sb_juhendaja' ), 'sl_tootaja' ), 'juhendaja üle otsustab broneerimisplugin' );
same( false, Calc::roles_only_employee( array( 'administrator' ), 'sl_tootaja' ), 'admin näeb WP töölauda' );
same( false, Calc::roles_only_employee( array(), 'sl_tootaja' ), 'rollita kasutajat ei suunata' );

// ---------- Sotsiaalmeedia (0.5.0) ----------
if ( ! function_exists( '__' ) ) {
	function __( $s ) {
		return $s;
	}
}
require dirname( __DIR__ ) . '/includes/Social.php';
use SL\Social;
// test_oleku_normaliseerimine
same( 'avaldatud', Social::norm_status( 'Avaldatud' ), 'sotsiaalmeedia 1' );
same( 'ajastatud', Social::norm_status( ' ajastatud ' ), 'sotsiaalmeedia 2' );
same( 'kinnitatud', Social::norm_status( 'Kinnitatud' ), 'sotsiaalmeedia 3' );
same( 'uus', Social::norm_status( 'Kinnitamata' ), 'sotsiaalmeedia 4' );
same( 'uus', Social::norm_status( '' ), 'sotsiaalmeedia 5' );
same( 'uus', Social::norm_status( 'midagi muud' ), 'sotsiaalmeedia 6' );
same( array( 'uus', 'kinnitatud', 'ajastatud', 'avaldatud' ), array_keys( Social::statuses() ), 'sotsiaalmeedia 7' );
// test_kuupaeva_lugemine
same( '2026-12-04', Social::parse_date( '2026-12-04' ), 'sotsiaalmeedia 8' );
same( '2026-12-04', Social::parse_date( '4.12.2026' ), 'sotsiaalmeedia 9' );
same( '2026-12-04', Social::parse_date( '04.12.26' ), 'sotsiaalmeedia 10' );
same( '2027-03-05', Social::parse_date( '5/3/2027' ), 'sotsiaalmeedia 11' );
same( '2026-11-24', Social::parse_date( '2026-11-24T00:00:00' ), 'sotsiaalmeedia 12' );
same( null, Social::parse_date( '31.02.2026' ), 'sotsiaalmeedia 13' );
same( null, Social::parse_date( 'homme' ), 'sotsiaalmeedia 14' );
same( null, Social::parse_date( '' ), 'sotsiaalmeedia 15' );
// test_kuu_kalender_algab_esmaspaevaga
$w = Social::month_weeks( '2026-12' ); // 1. detsember 2026 on teisipäev
same( 5, count( $w ), 'sotsiaalmeedia 16' );
same( '2026-11-30', $w[0][0]['date'], 'sotsiaalmeedia 17' );
same( false, $w[0][0]['in'], 'sotsiaalmeedia 18' );
same( '2026-12-01', $w[0][1]['date'], 'sotsiaalmeedia 19' );
same( true, $w[0][1]['in'], 'sotsiaalmeedia 20' );
same( '2027-01-03', $w[4][6]['date'], 'sotsiaalmeedia 21' );
foreach ( $w as $week ) {
same( 7, count( $week ), 'sotsiaalmeedia 22' );
}
same( 4, count( Social::month_weeks( '2027-02' ) ), 'sotsiaalmeedia 23' );
same( 6, count( Social::month_weeks( '2026-08' ) ), 'sotsiaalmeedia 24' );
// test_kuu_nihutamine_ja_nimi
same( '2027-01', Social::shift_month( '2026-12', 1 ), 'sotsiaalmeedia 25' );
same( '2026-12', Social::shift_month( '2027-01', -1 ), 'sotsiaalmeedia 26' );
same( '2026-11', Social::shift_month( '2026-12', -1 ), 'sotsiaalmeedia 27' );
same( 'Detsember 2026', Social::month_label( '2026-12' ), 'sotsiaalmeedia 28' );
same( '2026-12', Social::norm_month( 'jama', '2026-12' ), 'sotsiaalmeedia 29' );
same( '2027-02', Social::norm_month( '2027-02', '2026-12' ), 'sotsiaalmeedia 30' );
same( '2026-12', Social::norm_month( '2027-13', '2026-12' ), 'sotsiaalmeedia 31' );
same( 'R 4.12', Social::day_label( '2026-12-04' ), 'sotsiaalmeedia 32' );
same( 'E 30.11.2026', Social::day_label( '2026-11-30', true ), 'sotsiaalmeedia 33' );
// test_tekst_koos_uhise_lopuga
same( "Tekst\n\n#fuente", Social::compose( "Tekst\r\n", ' #fuente ' ), 'sotsiaalmeedia 34' );
same( 'Tekst', Social::compose( 'Tekst', '' ), 'sotsiaalmeedia 35' );
same( '#fuente', Social::compose( '', '#fuente' ), 'sotsiaalmeedia 36' );
same( "Tekst\n\n#fuente", Social::compose( "Tekst\n\n#fuente", '#fuente' ), 'sotsiaalmeedia 37' );
// test_hilinenud_postitus
same( true, Social::is_late( '2026-12-02', 'kinnitatud', '2026-12-04' ), 'sotsiaalmeedia 38' );
same( false, Social::is_late( '2026-12-02', 'avaldatud', '2026-12-04' ), 'sotsiaalmeedia 39' );
same( false, Social::is_late( '2026-12-04', 'uus', '2026-12-04' ), 'sotsiaalmeedia 40' );
// test_fuente_kalendri_pais_ja_rida
$map = Social::map_header( array( "\xEF\xBB\xBFKuupäev", 'Päev', 'Olek', 'Teema', 'Postituse tekst (IG + FB)', 'Pilt (Fuente SharePoint)', 'Story pealkiri', 'Märkus' ) );
same( 'post', $map['type'], 'sotsiaalmeedia 41' );
same( array( 0 => 'post_date', 2 => 'status', 3 => 'topic', 4 => 'body', 5 => 'image_ref', 6 => 'story', 7 => 'note' ), $map['cols'], 'sotsiaalmeedia 42' );
$row = Social::map_row( $map, array( '2026-12-07', 'E', 'Kinnitamata', 'Moisture Shampoo', "Rida 1\nRida 2", '1. Product Photos › Moisture_Shampoo_250ml_1', 'Moisture Shampoo', '' ) );
same( '2026-12-07', $row['post_date'], 'sotsiaalmeedia 43' );
same( 'uus', $row['status'], 'sotsiaalmeedia 44' );
same( "Rida 1\nRida 2", $row['body'], 'sotsiaalmeedia 45' );
same( null, Social::map_row( $map, array( '', 'E', '', 'Ilma kuupäevata' ) ), 'sotsiaalmeedia 46' );
same( null, Social::map_row( $map, array( '2026-12-07', 'E', '', '' ) ), 'sotsiaalmeedia 47' );
// test_piltide_tabeli_pais_ja_rida
$map = Social::map_header( array( 'Tähtaeg', 'Postituse kuupäev', 'Postitus', 'Vajalikkus', 'Mida teha', 'Formaat', 'Tehtud' ) );
same( 'task', $map['type'], 'sotsiaalmeedia 48' );
$row = Social::map_row( $map, array( '30.11.2026', '2026-12-02', 'Elastiktest', 'Kindlasti', 'Lühivideo', 'Video 9:16', 'false' ) );
same( '2026-11-30', $row['due_date'], 'sotsiaalmeedia 49' );
same( '2026-12-02', $row['post_date'], 'sotsiaalmeedia 50' );
same( 'must', $row['need'], 'sotsiaalmeedia 51' );
same( 0, $row['done'], 'sotsiaalmeedia 52' );
$row = Social::map_row( $map, array( '', '', "Story'd (jooksvalt)", 'Hea, kui jõuab', '', '', 'TRUE' ) );
same( null, $row['due_date'], 'sotsiaalmeedia 53' );
same( 'nice', $row['need'], 'sotsiaalmeedia 54' );
same( 1, $row['done'], 'sotsiaalmeedia 55' );
// test_tundmatu_tabel_ja_albumi_link
same( '', Social::map_header( array( 'Nimi', 'Hind' ) )['type'], 'sotsiaalmeedia 56' );
$map = Social::map_header( array( 'Kuupäev', 'Teema', 'Album' ) );
same( 'https://example.com/a', Social::map_row( $map, array( '2026-12-07', 'A', 'https://example.com/a' ) )['album_url'], 'sotsiaalmeedia 57' );
same( '', Social::map_row( $map, array( '2026-12-07', 'A', 'javascript:alert(1)' ) )['album_url'], 'sotsiaalmeedia 58' );
// test_eraldaja_ja_id_d
same( ';', Social::detect_delim( 'Kuupäev;Olek;Teema' ), 'sotsiaalmeedia 59' );
same( ',', Social::detect_delim( 'Kuupäev,Olek,Teema' ), 'sotsiaalmeedia 60' );
same( "\t", Social::detect_delim( "Kuupäev\tOlek\tTeema" ), 'sotsiaalmeedia 61' );
same( array( 12, 5, 7 ), Social::ids( '12,5,,7,5,abc' ), 'sotsiaalmeedia 62' );
same( array(), Social::ids( '' ), 'sotsiaalmeedia 63' );

// ---------- Automaatne postitamine (0.6.0) ----------
if ( ! class_exists( 'SL\\Sync' ) ) {
	eval( 'namespace SL; final class Sync { const HOOK = "sl_sync"; }' );
}
require dirname( __DIR__ ) . '/includes/Meta.php';
use SL\Meta;
same( '18:05', Meta::norm_time( '18:5' ), 'kellaaeg lühike' );
same( '09:30', Meta::norm_time( ' 9.30 ' ), 'kellaaeg punktiga' );
same( '', Meta::norm_time( '24:00' ), 'vigane tund' );
same( '', Meta::norm_time( 'homme' ), 'vigane kellaaeg' );
same( 3, Meta::hashtags( "Tere #fuente ja #juuksed\n#tartu a#b" ), 'teemaviidete arv' );
same( 'early', Meta::due( '2026-12-04', '18:00', '2026-12-04 17:59' ), 'veel vara' );
same( 'due', Meta::due( '2026-12-04', '18:00', '2026-12-04 18:00' ), 'aeg käes' );
same( 'due', Meta::due( '2026-12-04', '18:00', '2026-12-05 05:59' ), 'kuni 12 h hiljem postitatakse' );
same( 'stale', Meta::due( '2026-12-04', '18:00', '2026-12-05 06:01' ), 'üle 12 h vana ise ei lähe' );
same( 'stale', Meta::due( '2026-11-27', '10:00', '2026-12-04 12:00' ), 'vana postitus ise ei lähe' );
$link = array( 'page' => '111', 'ig' => true, 'fb' => true, 'has_ig' => true );
$post = array( 'status' => 'kinnitatud', 'post_time' => '18:00' );
same( array(), Meta::missing( $post, $link, 1, 'Tekst' ), 'kõik olemas' );
same( array(), Meta::missing( array( 'status' => 'ajastatud', 'post_time' => '18:00' ), $link, 1, 'Tekst' ), 'ajastatud läheb ka ise üles' );
same( 1, count( Meta::missing( array( 'status' => 'avaldatud', 'post_time' => '18:00' ), $link, 1, 'Tekst' ) ), 'avaldatud ei lähe uuesti' );
same( 1, count( Meta::missing( $post, array( 'page' => '' ), 1, 'Tekst' ) ), 'ühendamata konto' );
same( 1, count( Meta::missing( $post, array( 'page' => '111', 'ig' => false, 'fb' => false ), 1, 'Tekst' ) ), 'kumbki kanal pole valitud' );
same( 3, count( Meta::missing( array( 'status' => 'uus', 'post_time' => '' ), $link, 0, 'Tekst' ) ), 'olek, kellaaeg ja pilt puudu' );
same( 1, count( Meta::missing( $post, $link, 11, 'Tekst' ) ), 'üle 10 faili' );
same( 1, count( Meta::missing( $post, $link, 1, str_repeat( 'a', 2201 ) ) ), 'liiga pikk tekst Instagrami' );
same( 0, count( Meta::missing( $post, array( 'page' => '111', 'ig' => false, 'fb' => true ), 1, str_repeat( 'a', 2201 ) ) ), 'pikk tekst sobib Facebooki' );
same( 1, count( Meta::missing( $post, $link, 1, str_repeat( '#a ', 31 ) ) ), 'üle 30 teemaviite' );
same( 1, count( Meta::missing( $post, array( 'page' => '222', 'ig' => true, 'fb' => true, 'has_ig' => false ), 1, 'Tekst' ) ), 'lehel pole Instagrami kontot' );
same( true, str_contains( Meta::explain( 190, 'x' ), 'aegunud' ), 'aegunud võtme selgitus' );

// Aastaplaani tööülesanded.
$te = array(
	array( 'id' => 5, 'employee_id' => 2, 'type_id' => 7, 'work_date' => '2026-12-22', 'start_time' => '10:00:00', 'end_time' => '12:00:00', 'description' => 'Värvikoolitus', 'status' => 'planned', 'deleted_at' => null ),
	array( 'id' => 6, 'employee_id' => 2, 'type_id' => 7, 'work_date' => '2026-12-23', 'start_time' => '10:00', 'end_time' => '12:00', 'description' => '', 'status' => 'pending', 'deleted_at' => null ),
	array( 'id' => 7, 'employee_id' => 9, 'type_id' => 7, 'work_date' => '2026-12-24', 'start_time' => '10:00', 'end_time' => '12:00', 'description' => '', 'status' => 'planned', 'deleted_at' => null ),
);
$tm = array( 2 => array( 'name' => 'Liisa' ) );
$tt = array( 7 => array( 'name' => 'Koolitaja' ) );
$ev = Calc::task_events( $te, $tm, $tt, 3, false );
same( 1, count( $ev ), 'ülesanne: ainult planeeritud ja tuntud töötaja' );
same( 'Liisa – Koolitaja', $ev[0]['title'], 'ülesande pealkiri' );
same( '10:00', $ev[0]['start_time'], 'ülesande kellaaeg ilma sekunditeta' );
same( '', $ev[0]['desc'], 'võõra ülesande kirjeldust ei näe' );
same( false, $ev[0]['own'], 'võõrast ülesannet avada ei saa' );
same( 'Värvikoolitus', Calc::task_events( $te, $tm, $tt, 2, false )[0]['desc'], 'oma ülesande kirjeldus' );
same( true, Calc::task_events( $te, $tm, $tt, 0, true )[0]['own'], 'admin saab ülesande avada' );

echo $fail ? "$fail / $n testi ebaõnnestus\n" : "Kõik $n testi läbitud\n";
exit( $fail ? 1 : 0 );
