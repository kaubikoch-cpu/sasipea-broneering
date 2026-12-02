<?php
namespace SL;

defined( 'ABSPATH' ) || exit;

/**
 * Aastaplaani kalendrid (nt Sotsiaalmeedia, Sasipea tiim, Sasipea Akadeemia).
 * Sündmused elavad Google'i kalendris: siin loetakse neid sealt ja muudatused kirjutatakse sinna tagasi.
 */
final class Plan {

	/** @return array<int,array{name:string,id:string,color:string,staff_edit:int}> */
	public static function calendars( bool $only_set = false ): array {
		$out = array();
		foreach ( (array) get_option( 'sl_plan_cals', array() ) as $c ) {
			if ( ! is_array( $c ) || '' === trim( (string) ( $c['name'] ?? '' ) ) ) {
				continue;
			}
			$c = array(
				'name'       => (string) $c['name'],
				'id'         => trim( (string) ( $c['id'] ?? '' ) ),
				'color'      => preg_match( '/^#[0-9a-f]{6}$/i', (string) ( $c['color'] ?? '' ) ) ? (string) $c['color'] : '#c9a24b',
				'staff_edit' => empty( $c['staff_edit'] ) ? 0 : 1,
			);
			if ( ! $only_set || '' !== $c['id'] ) {
				$out[] = $c;
			}
		}
		return $out;
	}

	public static function can_edit( array $cal ): bool {
		return Access::is_admin() || ( $cal['staff_edit'] && null !== Access::employee() );
	}

	private static function cache_key( string $cal_id, int $year ): string {
		return 'sl_plan_' . md5( $cal_id . '|' . $year . '|' . (int) get_option( 'sl_plan_ver', 0 ) );
	}

	public static function bust(): void {
		update_option( 'sl_plan_ver', (int) get_option( 'sl_plan_ver', 0 ) + 1, false );
	}

	/**
	 * Aasta sündmused kõigist kalendritest.
	 *
	 * @return array{events:array<int,array<string,mixed>>,errors:string[]}
	 */
	public static function year( int $year ): array {
		$events = array();
		$errors = array();
		$tz     = Calc::tz();
		foreach ( self::calendars( true ) as $i => $cal ) {
			$key    = self::cache_key( $cal['id'], $year );
			$cached = get_transient( $key );
			if ( ! is_array( $cached ) ) {
				$cached = array();
				$page   = '';
				$fail   = false;
				do {
					$q = array(
						'timeMin'      => ( new \DateTimeImmutable( "$year-01-01 00:00:00", $tz ) )->format( 'c' ),
						'timeMax'      => ( new \DateTimeImmutable( ( $year + 1 ) . '-01-01 00:00:00', $tz ) )->format( 'c' ),
						'singleEvents' => 'true',
						'orderBy'      => 'startTime',
						'maxResults'   => 2500,
					);
					if ( '' !== $page ) {
						$q['pageToken'] = $page;
					}
					$res = Google::request( 'GET', Google::events_path( $cal['id'] ), null, $q );
					if ( is_wp_error( $res ) ) {
						$errors[] = $cal['name'] . ': ' . $res->get_error_message();
						$fail     = true;
						break;
					}
					foreach ( (array) ( $res['items'] ?? array() ) as $it ) {
						$ev = self::normalize( $it );
						if ( $ev ) {
							$cached[] = $ev;
						}
					}
					$page = (string) ( $res['nextPageToken'] ?? '' );
				} while ( '' !== $page );
				if ( ! $fail ) {
					set_transient( $key, $cached, 5 * MINUTE_IN_SECONDS );
				}
			}
			foreach ( $cached as $ev ) {
				$ev['cal'] = $i;
				$events[]  = $ev;
			}
		}
		usort( $events, static fn( $a, $b ) => strcmp( $a['start'] . $a['start_time'], $b['start'] . $b['start_time'] ) );
		return array( 'events' => $events, 'errors' => $errors );
	}

	/** Google'i sündmus lihtsale kujule: start/end on kuupäevad (end kaasa arvatud). */
	public static function normalize( array $it ): ?array {
		if ( 'cancelled' === ( $it['status'] ?? '' ) || empty( $it['start'] ) ) {
			return null;
		}
		$tz = Calc::tz();
		if ( ! empty( $it['start']['date'] ) ) {
			$start = (string) $it['start']['date'];
			$end   = ( new \DateTimeImmutable( (string) ( $it['end']['date'] ?? $start ), $tz ) )->modify( '-1 day' )->format( 'Y-m-d' );
			$st    = '';
			$et    = '';
		} else {
			try {
				$s = ( new \DateTimeImmutable( (string) $it['start']['dateTime'] ) )->setTimezone( $tz );
				$e = ( new \DateTimeImmutable( (string) ( $it['end']['dateTime'] ?? $it['start']['dateTime'] ) ) )->setTimezone( $tz );
			} catch ( \Exception $ex ) {
				return null;
			}
			$start = $s->format( 'Y-m-d' );
			$end   = $e->format( 'Y-m-d' );
			$st    = $s->format( 'H:i' );
			$et    = $e->format( 'H:i' );
		}
		return array(
			'id'         => (string) ( $it['id'] ?? '' ),
			'title'      => (string) ( $it['summary'] ?? '(pealkirjata)' ),
			'desc'       => (string) ( $it['description'] ?? '' ),
			'start'      => $start,
			'end'        => max( $start, $end ),
			'start_time' => $st,
			'end_time'   => $et,
			'recurring'  => ! empty( $it['recurringEventId'] ),
		);
	}

	/**
	 * Lisa või muuda sündmust Google'i kalendris.
	 *
	 * @return ?string viga
	 */
	public static function save( int $cal_index, string $event_id, array $in ): ?string {
		$cals = self::calendars( true );
		$cal  = $cals[ $cal_index ] ?? null;
		if ( ! $cal ) {
			return 'Vali kalender.';
		}
		if ( ! self::can_edit( $cal ) ) {
			return 'Selle kalendri muutmiseks pole õigust.';
		}
		$title = sanitize_text_field( (string) ( $in['title'] ?? '' ) );
		$start = (string) ( $in['start'] ?? '' );
		$end   = (string) ( $in['end'] ?? '' );
		$end   = '' === $end ? $start : $end;
		if ( '' === $title || ! Calc::valid_date( $start ) || ! Calc::valid_date( $end ) || $end < $start ) {
			return 'Sisesta pealkiri ja kuupäevad (lõpp ei tohi olla enne algust).';
		}
		$body = array(
			'summary'     => $title,
			'description' => sanitize_textarea_field( (string) ( $in['desc'] ?? '' ) ),
		);
		$st   = Calc::time( (string) ( $in['start_time'] ?? '' ) );
		$et   = Calc::time( (string) ( $in['end_time'] ?? '' ) );
		if ( $st ) {
			if ( ! $et || ( $start === $end && $et <= $st ) ) {
				$et = ( new \DateTimeImmutable( "$start $st", Calc::tz() ) )->modify( '+1 hour' )->format( 'H:i' );
				if ( $et < $st ) {
					$et = '23:59';
				}
			}
			$body['start'] = array( 'dateTime' => $start . 'T' . $st . ':00', 'timeZone' => 'Europe/Tallinn', 'date' => null );
			$body['end']   = array( 'dateTime' => $end . 'T' . $et . ':00', 'timeZone' => 'Europe/Tallinn', 'date' => null );
		} else {
			// null tühjendab muutmisel varasema kellaaja (kogu päeva sündmus).
			$body['start'] = array( 'date' => $start, 'dateTime' => null, 'timeZone' => null );
			$body['end']   = array( 'date' => ( new \DateTimeImmutable( $end, Calc::tz() ) )->modify( '+1 day' )->format( 'Y-m-d' ), 'dateTime' => null, 'timeZone' => null );
		}
		$res = '' !== $event_id
			? Google::request( 'PATCH', Google::events_path( $cal['id'], $event_id ), $body )
			: Google::request( 'POST', Google::events_path( $cal['id'] ), $body );
		self::bust();
		return is_wp_error( $res ) ? $res->get_error_message() : null;
	}

	public static function delete( int $cal_index, string $event_id ): ?string {
		$cals = self::calendars( true );
		$cal  = $cals[ $cal_index ] ?? null;
		if ( ! $cal || '' === $event_id ) {
			return 'Sündmust ei leitud.';
		}
		if ( ! self::can_edit( $cal ) ) {
			return 'Selle kalendri muutmiseks pole õigust.';
		}
		$res = Google::request( 'DELETE', Google::events_path( $cal['id'], $event_id ) );
		self::bust();
		return ( is_wp_error( $res ) && ! in_array( Google::status( $res ), array( 404, 410 ), true ) ) ? $res->get_error_message() : null;
	}
}
