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
		'lisatood'   => array( 'label' => 'Muud tööd', 'url' => 'https://example.test/tood/', 'order' => 20 ),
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

echo $fail ? "$fail / $n testi ebaõnnestus\n" : "Kõik $n testi läbitud\n";
exit( $fail ? 1 : 0 );
