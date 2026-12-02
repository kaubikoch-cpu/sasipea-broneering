<?php
namespace SL;

defined( 'ABSPATH' ) || exit;

final class Csv {

	public static function send(): void {
		$month = isset( $_GET['kuu'] ) ? sanitize_text_field( wp_unslash( $_GET['kuu'] ) ) : ''; // phpcs:ignore
		$what  = isset( $_GET['mis'] ) ? sanitize_key( wp_unslash( $_GET['mis'] ) ) : 'kokku'; // phpcs:ignore
		if ( ! Calc::valid_month( $month ) || ! isset( $_GET['_n'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_n'] ) ), 'sl_csv' ) ) {
			wp_die( 'Link aegus. Ava kuu kokkuvõte uuesti.' );
		}
		$admin = Access::is_admin();
		$me    = Access::employee();
		$f     = array( 'month' => $month, 'order' => 'asc' );
		if ( ! $admin ) {
			if ( ! $me ) {
				wp_die( 'Ligipääs puudub.', 403 );
			}
			$f['employee_id'] = (int) $me['id']; // Töötaja saab ainult enda andmed.
		}
		$entries = Repo::entries( $f );
		$emps    = Repo::employees();
		$types   = Repo::types();
		$rates   = Repo::rates();
		$rows    = array();

		if ( 'kanded' === $what ) {
			$rows[] = array( 'Töötaja', 'Kuupäev', 'Algus', 'Lõpp', 'Tunnid', 'Tööliik', 'Kirjeldus', 'Märkus', 'Staatus', 'Tunnihind', 'Lisatasu (bruto)' );
			foreach ( $entries as $e ) {
				$rate   = Calc::rate_for( $rates[ (int) $e['employee_id'] ] ?? array(), (string) $e['work_date'] );
				$conf   = Calc::CONFIRMED === $e['status'];
				$rows[] = array(
					$emps[ (int) $e['employee_id'] ]['name'] ?? '',
					gmdate( 'd.m.Y', strtotime( $e['work_date'] ) ),
					$e['start_time'],
					$e['end_time'],
					self::num( (int) $e['minutes'] / 60 ),
					$types[ (int) $e['type_id'] ]['name'] ?? '',
					$e['description'],
					$e['note'],
					Calc::STATUSES[ $e['status'] ] ?? $e['status'],
					null === $rate ? '' : self::num( $rate / 100 ),
					( $conf && null !== $rate ) ? self::num( Calc::bonus_cents( (int) $e['minutes'], $rate ) / 100 ) : '',
				);
			}
		} else {
			$sum  = Calc::summarize( $entries, $rates );
			$head = array( 'Töötaja', 'Kinnitatud tunnid' );
			foreach ( $types as $t ) {
				$head[] = $t['name'] . ' (h)';
			}
			$rows[] = array_merge( $head, array( 'Tunnihind', 'Lisatasu (bruto, €)', 'Ootel kandeid', 'Ootel tunnid' ) );
			foreach ( $emps as $id => $emp ) {
				if ( ! isset( $sum[ $id ] ) ) {
					continue;
				}
				$s   = $sum[ $id ];
				$row = array( $emp['name'], self::num( $s['minutes'] / 60 ) );
				foreach ( $types as $tid => $t ) {
					$row[] = self::num( ( $s['by_type'][ $tid ] ?? 0 ) / 60 );
				}
				$rk = array_keys( $s['rates'] );
				sort( $rk );
				$row[]  = implode( ' / ', array_map( static fn( $c ) => self::num( $c / 100 ), $rk ) );
				$row[]  = self::num( $s['bonus_cents'] / 100 );
				$row[]  = (string) $s['pending_count'];
				$row[]  = self::num( $s['pending_minutes'] / 60 );
				$rows[] = $row;
			}
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="lisatood-' . ( 'kanded' === $what ? 'kanded' : 'kokkuvote' ) . '-' . $month . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		foreach ( $rows as $r ) {
			// Valemisüsti vastu: tabelarvutus ei tohi lahtrit valemina käivitada.
			$r = array_map( static fn( $v ) => preg_match( '/^[=+\-@\t\r]/', (string) $v ) && ! is_numeric( str_replace( ',', '.', (string) $v ) ) ? "'" . $v : (string) $v, $r );
			fputcsv( $out, $r, ';', '"', '\\' );
		}
		fclose( $out );
		exit;
	}

	private static function num( float $n ): string {
		return number_format( $n, 2, ',', '' );
	}
}
