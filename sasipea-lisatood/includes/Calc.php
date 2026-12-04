<?php
namespace SL;

defined( 'ABSPATH' ) || exit;

/** Puhas arvutus ja reeglid: ei puuduta andmebaasi, kaetud testidega. */
final class Calc {

	public const PLANNED   = 'planned';
	public const PENDING   = 'pending';
	public const CONFIRMED = 'confirmed';
	public const REJECTED  = 'rejected';

	public const STATUSES = array(
		self::PLANNED   => 'Planeeritud',
		self::PENDING   => 'Ootab kinnitust',
		self::CONFIRMED => 'Kinnitatud',
		self::REJECTED  => 'Tagasi lükatud',
	);

	/** Google'i kalendri sündmuse värvid (colorId => nimi, toon). */
	public const COLORS = array(
		1  => array( 'Lavendel', '#7986cb' ),
		2  => array( 'Salvei', '#33b679' ),
		3  => array( 'Viinamari', '#8e24aa' ),
		4  => array( 'Flamingo', '#e67c73' ),
		5  => array( 'Banaan', '#f6bf26' ),
		6  => array( 'Mandariin', '#f4511e' ),
		7  => array( 'Paabulind', '#039be5' ),
		8  => array( 'Grafiit', '#616161' ),
		9  => array( 'Mustikas', '#3f51b5' ),
		10 => array( 'Basiilik', '#0b8043' ),
		11 => array( 'Tomat', '#d50000' ),
	);

	public static function tz(): \DateTimeZone {
		return new \DateTimeZone( 'Europe/Tallinn' );
	}

	public static function today(): string {
		return ( new \DateTimeImmutable( 'now', self::tz() ) )->format( 'Y-m-d' );
	}

	public static function now(): string {
		return ( new \DateTimeImmutable( 'now', self::tz() ) )->format( 'Y-m-d H:i:s' );
	}

	public static function valid_date( string $d ): bool {
		$x = \DateTimeImmutable::createFromFormat( '!Y-m-d', $d );
		return $x && $x->format( 'Y-m-d' ) === $d;
	}

	public static function valid_month( string $m ): bool {
		return 1 === preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $m );
	}

	/** "9:5" või "09:05:00" -> "09:05"; vigane -> null. */
	public static function time( string $t ): ?string {
		if ( ! preg_match( '/^(\d{1,2}):(\d{2})(?::\d{2})?$/', trim( $t ), $m ) ) {
			return null;
		}
		$h = (int) $m[1];
		$i = (int) $m[2];
		return ( $h > 23 || $i > 59 ) ? null : sprintf( '%02d:%02d', $h, $i );
	}

	/** Minutid alguse ja lõpu vahel; null, kui lõpp ei ole algusest hiljem. */
	public static function minutes( string $start, string $end ): ?int {
		$s = self::time( $start );
		$e = self::time( $end );
		if ( null === $s || null === $e ) {
			return null;
		}
		$d = ( (int) substr( $e, 0, 2 ) * 60 + (int) substr( $e, 3 ) ) - ( (int) substr( $s, 0, 2 ) * 60 + (int) substr( $s, 3 ) );
		return $d > 0 ? $d : null;
	}

	/** "2,5", "2.5" või "2:30" -> minutid. */
	public static function parse_hours( string $raw ): ?int {
		$raw = trim( $raw );
		if ( preg_match( '/^(\d{1,2}):([0-5]\d)$/', $raw, $m ) ) {
			return (int) $m[1] * 60 + (int) $m[2];
		}
		$raw = str_replace( array( ' ', ',' ), array( '', '.' ), $raw );
		if ( '' === $raw || ! is_numeric( $raw ) || (float) $raw <= 0 || (float) $raw > 24 ) {
			return null;
		}
		return (int) round( (float) $raw * 60 );
	}

	/** "12,50" -> 1250 senti. */
	public static function parse_eur( string $raw ): ?int {
		$raw = str_replace( array( ' ', '€', ',' ), array( '', '', '.' ), trim( $raw ) );
		if ( '' === $raw || ! is_numeric( $raw ) || (float) $raw < 0 ) {
			return null;
		}
		return (int) round( (float) $raw * 100 );
	}

	public static function hours( int $minutes ): string {
		return number_format( $minutes / 60, 2, ',', ' ' );
	}

	public static function eur( int $cents ): string {
		return number_format( $cents / 100, 2, ',', ' ' ) . ' €';
	}

	public static function bonus_cents( int $minutes, int $rate_cents ): int {
		return (int) round( $minutes * $rate_cents / 60 );
	}

	/**
	 * Kuupäeval kehtiv tunnihind: viimane, mille kehtivuse algus ei ole kuupäevast hilisem.
	 *
	 * @param array<int,array{valid_from:string,rate_cents:int|string}> $rates
	 */
	public static function rate_for( array $rates, string $date ): ?int {
		$best = null;
		$from = '';
		foreach ( $rates as $r ) {
			$vf = (string) $r['valid_from'];
			if ( $vf <= $date && $vf >= $from ) {
				$from = $vf;
				$best = (int) $r['rate_cents'];
			}
		}
		return $best;
	}

	public static function month_of( string $date ): string {
		return substr( $date, 0, 7 );
	}

	/** @return array{0:string,1:string} kuu esimene ja viimane päev */
	public static function month_bounds( string $month ): array {
		$d = new \DateTimeImmutable( $month . '-01', self::tz() );
		return array( $d->format( 'Y-m-d' ), $d->format( 'Y-m-t' ) );
	}

	public static function month_shift( string $month, int $by ): string {
		return ( new \DateTimeImmutable( $month . '-01', self::tz() ) )->modify( ( $by >= 0 ? '+' : '' ) . $by . ' month' )->format( 'Y-m' );
	}

	public static function month_label( string $month ): string {
		$names = array( 1 => 'jaanuar', 'veebruar', 'märts', 'aprill', 'mai', 'juuni', 'juuli', 'august', 'september', 'oktoober', 'november', 'detsember' );
		return $names[ (int) substr( $month, 5, 2 ) ] . ' ' . substr( $month, 0, 4 );
	}

	public static function date_label( string $date ): string {
		$days = array( 'P', 'E', 'T', 'K', 'N', 'R', 'L' );
		$d    = new \DateTimeImmutable( $date, self::tz() );
		return $days[ (int) $d->format( 'w' ) ] . ' ' . $d->format( 'd.m.Y' );
	}

	/** Kas kandel peab kalendris sündmus olema. */
	public static function wants_event( string $status, bool $deleted ): bool {
		return ! $deleted && self::REJECTED !== $status;
	}

	public static function event_title( string $employee, string $type, string $status ): string {
		return ( self::PENDING === $status ? '[ootel] ' : '' ) . $employee . ' – ' . $type;
	}

	/**
	 * Aastaplaani kiht "Tööülesanded": admini antud ülesanded (olek "planeeritud") sündmustena.
	 * Kirjeldust näeb admin ja ülesande saaja ise; teised näevad ainult nime ja tööliiki.
	 *
	 * @param array<int,array<string,mixed>> $entries   Kanded.
	 * @param array<int,array<string,mixed>> $employees Töötajad id järgi.
	 * @param array<int,array<string,mixed>> $types     Tööliigid id järgi.
	 * @return array<int,array<string,mixed>>
	 */
	public static function task_events( array $entries, array $employees, array $types, int $viewer_emp, bool $admin ): array {
		$out = array();
		foreach ( $entries as $e ) {
			$emp = (int) ( $e['employee_id'] ?? 0 );
			if ( self::PLANNED !== ( $e['status'] ?? '' ) || ! empty( $e['deleted_at'] ) || ! isset( $employees[ $emp ] ) ) {
				continue;
			}
			$own   = $admin || ( $viewer_emp > 0 && $viewer_emp === $emp );
			$out[] = array(
				'id'         => 't' . (int) $e['id'],
				'entry'      => (int) $e['id'],
				'emp'        => $emp,
				'own'        => $own,
				'title'      => (string) $employees[ $emp ]['name'] . ' – ' . (string) ( $types[ (int) ( $e['type_id'] ?? 0 ) ]['name'] ?? 'Ülesanne' ),
				'start'      => (string) $e['work_date'],
				'end'        => (string) $e['work_date'],
				'start_time' => substr( (string) ( $e['start_time'] ?? '' ), 0, 5 ),
				'end_time'   => substr( (string) ( $e['end_time'] ?? '' ), 0, 5 ),
				'desc'       => $own ? trim( (string) ( $e['description'] ?? '' ) ) : '',
				'recurring'  => false,
			);
		}
		return $out;
	}

	/** Töötaja saab oma kannet muuta, kuni see pole kinnitatud ja kuu pole lukus. */
	public static function employee_can_edit( string $status, bool $locked ): bool {
		return ! $locked && self::CONFIRMED !== $status;
	}

	/** Uuesti proovimise viivitus minutites: 5, 10, 20 ... kuni 6 tundi. */
	public static function backoff_minutes( int $attempts ): int {
		return (int) min( 360, 5 * ( 2 ** max( 0, min( 10, $attempts - 1 ) ) ) );
	}

	/**
	 * Kuu kokkuvõte töötaja kaupa. Lisatasusse lähevad ainult kinnitatud kanded,
	 * igaüks oma kuupäeval kehtinud tunnihinnaga.
	 *
	 * @param array<int,array<string,mixed>> $entries  employee_id, work_date, minutes, type_id, status
	 * @param array<int,array<int,array<string,mixed>>> $rates employee_id => hinnad
	 * @return array<int,array<string,mixed>> employee_id => rida
	 */
	public static function summarize( array $entries, array $rates ): array {
		$out = array();
		foreach ( $entries as $e ) {
			$emp = (int) $e['employee_id'];
			if ( ! isset( $out[ $emp ] ) ) {
				$out[ $emp ] = array(
					'minutes'         => 0,
					'by_type'         => array(),
					'bonus_cents'     => 0,
					'rates'           => array(),
					'no_rate_minutes' => 0,
					'pending_count'   => 0,
					'pending_minutes' => 0,
					'planned_count'   => 0,
					'rejected_count'  => 0,
				);
			}
			$min = (int) $e['minutes'];
			switch ( $e['status'] ) {
				case self::CONFIRMED:
					$out[ $emp ]['minutes'] += $min;
					$tid                     = (int) $e['type_id'];
					$out[ $emp ]['by_type'][ $tid ] = ( $out[ $emp ]['by_type'][ $tid ] ?? 0 ) + $min;
					$rate                    = self::rate_for( $rates[ $emp ] ?? array(), (string) $e['work_date'] );
					if ( null === $rate ) {
						$out[ $emp ]['no_rate_minutes'] += $min;
					} else {
						$out[ $emp ]['bonus_cents']    += self::bonus_cents( $min, $rate );
						$out[ $emp ]['rates'][ $rate ] = ( $out[ $emp ]['rates'][ $rate ] ?? 0 ) + $min;
					}
					break;
				case self::PENDING:
					++$out[ $emp ]['pending_count'];
					$out[ $emp ]['pending_minutes'] += $min;
					break;
				case self::PLANNED:
					++$out[ $emp ]['planned_count'];
					break;
				default:
					++$out[ $emp ]['rejected_count'];
			}
		}
		return $out;
	}

	/* ---------- ühine vahetaja (puhtad funktsioonid, testitavad ilma WordPressita) ---------- */

	/**
	 * Puhasta ja järjesta filtrist `sasipea_apps` tulnud nimekiri; vigased read jäetakse välja.
	 *
	 * @param mixed $apps
	 * @return array<string, array{label:string, url:string, order:int}>
	 */
	public static function clean_apps( $apps ): array {
		$out = array();
		foreach ( is_array( $apps ) ? $apps : array() as $key => $a ) {
			if ( ! is_array( $a ) || ! is_string( $a['label'] ?? null ) || ! is_string( $a['url'] ?? null ) || '' === trim( $a['label'] ) || '' === trim( $a['url'] ) ) {
				continue;
			}
			$out[ (string) $key ] = array(
				'label' => $a['label'],
				'url'   => $a['url'],
				'order' => (int) ( $a['order'] ?? 50 ),
			);
		}
		uasort( $out, static fn( array $x, array $y ): int => $x['order'] <=> $y['order'] );
		return $out;
	}

	/** Kas kasutajal on ainult lisatööde töötaja roll (siis WordPressi töölauda ei näidata). */
	public static function roles_only_employee( array $roles, string $own ): bool {
		return array( $own ) === array_values( array_unique( array_map( 'strval', $roles ) ) );
	}

	/** Kas kasutajal on ainult Sasipea tööliste rollid (siis WP admin-riba ei näidata). */
	public static function roles_staff_only( array $roles, array $staff, string $own ): bool {
		$staff[] = $own;
		return (bool) $roles && ! array_diff( $roles, $staff );
	}
}
