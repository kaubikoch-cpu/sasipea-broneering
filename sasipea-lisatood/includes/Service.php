<?php
namespace SL;

defined( 'ABSPATH' ) || exit;

/** Kannete reeglid: kes mida tohib, lukud, ajalugu. Tagastab vea tekstina või null, kui õnnestus. */
final class Service {

	private const LABELS = array(
		'employee_id' => 'töötaja',
		'work_date'   => 'kuupäev',
		'start_time'  => 'algus',
		'end_time'    => 'lõpp',
		'minutes'     => 'kestus',
		'type_id'     => 'tööliik',
		'description' => 'kirjeldus',
		'note'        => 'märkus',
		'status'      => 'staatus',
	);

	public static function label( string $field ): string {
		return self::LABELS[ $field ] ?? $field;
	}

	/**
	 * Lisa või muuda kannet.
	 *
	 * @param array<string,mixed> $in Vormi väljad (juba unslash'itud).
	 * @return array{0:?string,1:int} viga ja kande ID
	 */
	public static function save( array $in, int $id = 0 ): array {
		global $wpdb;
		$admin = Access::is_admin();
		$me    = Access::employee();
		$old   = $id ? Repo::entry( $id ) : null;
		if ( $id && ! $old ) {
			return array( 'Kannet ei leitud.', 0 );
		}
		if ( ! $admin ) {
			if ( ! $me || ( $old && (int) $old['employee_id'] !== (int) $me['id'] ) ) {
				return array( 'Selle kande muutmiseks pole õigust.', 0 );
			}
			if ( $old && Calc::CONFIRMED === $old['status'] ) {
				return array( 'Kinnitatud kannet ei saa enam muuta.', 0 );
			}
		}

		$emp_id = $admin ? (int) ( $in['employee_id'] ?? ( $old['employee_id'] ?? 0 ) ) : (int) $me['id'];
		$emp    = Repo::employee( $emp_id );
		if ( ! $emp ) {
			return array( 'Vali töötaja.', 0 );
		}
		$date = (string) ( $in['work_date'] ?? '' );
		if ( ! Calc::valid_date( $date ) ) {
			return array( 'Kuupäev on vigane.', 0 );
		}
		$start = Calc::time( (string) ( $in['start_time'] ?? '' ) );
		$end   = Calc::time( (string) ( $in['end_time'] ?? '' ) );
		$auto  = ( $start && $end ) ? Calc::minutes( $start, $end ) : null;
		if ( null === $auto ) {
			return array( 'Sisesta algus- ja lõpukellaaeg nii, et lõpp on algusest hiljem.', 0 );
		}
		$types   = Repo::types();
		$type_id = (int) ( $in['type_id'] ?? 0 );
		if ( ! isset( $types[ $type_id ] ) ) {
			return array( 'Vali tööliik.', 0 );
		}
		if ( Repo::is_locked( $date ) || ( $old && Repo::is_locked( (string) $old['work_date'] ) ) ) {
			return array( 'See kuu on lukus (Saloninfrasse sisestatud). Kandeid saab muuta pärast seda, kui admin luku maha võtab.', 0 );
		}

		// Kestus: arvutatakse kellaaegadest, admin võib käsitsi muuta.
		$minutes = $auto;
		$manual  = 0;
		if ( $admin && '' !== trim( (string) ( $in['hours'] ?? '' ) ) ) {
			$h = Calc::parse_hours( (string) $in['hours'] );
			if ( null === $h ) {
				return array( 'Kestus on vigane. Kirjuta tunnid kujul 2,5 või 2:30.', 0 );
			}
			if ( $h !== $auto ) {
				$minutes = $h;
				$manual  = 1;
			}
		}

		if ( $admin ) {
			$status = (string) ( $in['status'] ?? ( $old['status'] ?? Calc::PLANNED ) );
			if ( ! isset( Calc::STATUSES[ $status ] ) || Calc::REJECTED === $status ) {
				$status = $old['status'] ?? Calc::PLANNED;
			}
		} else {
			// Töötaja salvestus tähendab alati "tehtud, ootab kinnitust".
			$status = Calc::PENDING;
		}

		$row = array(
			'employee_id'    => $emp_id,
			'work_date'      => $date,
			'start_time'     => $start,
			'end_time'       => $end,
			'minutes'        => $minutes,
			'minutes_manual' => $manual,
			'type_id'        => $type_id,
			'description'    => sanitize_textarea_field( (string) ( $in['description'] ?? '' ) ),
			'note'           => sanitize_textarea_field( (string) ( $in['note'] ?? '' ) ),
			'status'         => $status,
			'updated_at'     => Calc::now(),
		);
		if ( Calc::CONFIRMED === $status && ( ! $old || Calc::CONFIRMED !== $old['status'] ) ) {
			$row['confirmed_by'] = get_current_user_id();
			$row['confirmed_at'] = Calc::now();
		}
		if ( Calc::REJECTED !== $status ) {
			$row['reject_reason'] = '';
		}

		if ( $old ) {
			$changes = array();
			foreach ( array_keys( self::LABELS ) as $f ) {
				if ( (string) $old[ $f ] !== (string) $row[ $f ] ) {
					$changes[ $f ] = array( self::show( $f, $old[ $f ] ), self::show( $f, $row[ $f ] ) );
				}
			}
			if ( false === $wpdb->update( Install::t( 'entries' ), $row, array( 'id' => $id ) ) ) {
				return array( 'Salvestamine ebaõnnestus. Proovi uuesti.', 0 );
			}
			if ( $changes ) {
				Repo::log( $id, 'muudetud', $changes );
			}
		} else {
			$row += array(
				'reject_reason' => '',
				'gcal_error'    => '',
				'created_by'    => get_current_user_id(),
				'created_at'    => Calc::now(),
			);
			if ( ! $wpdb->insert( Install::t( 'entries' ), $row ) ) {
				return array( 'Salvestamine ebaõnnestus. Proovi uuesti.', 0 );
			}
			$id = (int) $wpdb->insert_id;
			Repo::log( $id, 'lisatud', array( 'status' => array( '', Calc::STATUSES[ $status ] ) ) );
		}
		Sync::touch( array( $id ) );
		return array( null, $id );
	}

	private static function show( string $field, $value ): string {
		switch ( $field ) {
			case 'minutes':
				return Calc::hours( (int) $value ) . ' h';
			case 'status':
				return Calc::STATUSES[ (string) $value ] ?? (string) $value;
			case 'type_id':
				$t = Repo::types();
				return (string) ( $t[ (int) $value ]['name'] ?? $value );
			case 'employee_id':
				$e = Repo::employee( (int) $value );
				return (string) ( $e['name'] ?? $value );
		}
		return (string) $value;
	}

	/**
	 * Admin: kinnita, lükka tagasi või saada tagasi ootele.
	 *
	 * @param int[] $ids
	 * @return array{0:int,1:string[]} muudetud kannete arv ja vead
	 */
	public static function set_status( array $ids, string $status, string $reason = '' ): array {
		global $wpdb;
		if ( ! Access::is_admin() ) {
			return array( 0, array( 'Õigus puudub.' ) );
		}
		$reason = sanitize_textarea_field( $reason );
		if ( Calc::REJECTED === $status && '' === trim( $reason ) ) {
			return array( 0, array( 'Tagasilükkamisel kirjuta põhjus, töötaja näeb seda.' ) );
		}
		$done   = array();
		$errors = array();
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$e = Repo::entry( $id );
			if ( ! $e || $e['status'] === $status ) {
				continue;
			}
			if ( Repo::is_locked( (string) $e['work_date'] ) ) {
				$errors[] = Calc::month_label( Calc::month_of( (string) $e['work_date'] ) ) . ' on lukus.';
				continue;
			}
			$row = array(
				'status'        => $status,
				'reject_reason' => Calc::REJECTED === $status ? $reason : '',
				'updated_at'    => Calc::now(),
				'confirmed_by'  => Calc::CONFIRMED === $status ? get_current_user_id() : null,
				'confirmed_at'  => Calc::CONFIRMED === $status ? Calc::now() : null,
			);
			$wpdb->update( Install::t( 'entries' ), $row, array( 'id' => $id ) );
			$chg = array( 'status' => array( Calc::STATUSES[ $e['status'] ], Calc::STATUSES[ $status ] ) );
			if ( Calc::REJECTED === $status ) {
				$chg['põhjus'] = array( '', $reason );
			}
			Repo::log( $id, 'staatus', $chg );
			$done[] = $id;
		}
		Sync::touch( $done );
		return array( count( $done ), array_values( array_unique( $errors ) ) );
	}

	public static function delete( int $id ): ?string {
		global $wpdb;
		$e = Repo::entry( $id );
		if ( ! $e ) {
			return 'Kannet ei leitud.';
		}
		if ( ! Access::is_admin() ) {
			$me = Access::employee();
			if ( ! $me || (int) $e['employee_id'] !== (int) $me['id'] ) {
				return 'Selle kande kustutamiseks pole õigust.';
			}
			if ( Calc::CONFIRMED === $e['status'] ) {
				return 'Kinnitatud kannet ei saa kustutada.';
			}
			if ( (int) $e['created_by'] !== get_current_user_id() ) {
				return 'Admini pandud ülesannet ei saa ise kustutada. Kirjuta märkusesse, kui see jäi tegemata.';
			}
		}
		if ( Repo::is_locked( (string) $e['work_date'] ) ) {
			return 'See kuu on lukus.';
		}
		$wpdb->update( Install::t( 'entries' ), array( 'deleted_at' => Calc::now(), 'updated_at' => Calc::now() ), array( 'id' => $id ) );
		Repo::log( $id, 'kustutatud' );
		Sync::touch( array( $id ) );
		return null;
	}

	public static function lock_month( string $month, bool $lock ): ?string {
		global $wpdb;
		if ( ! Access::is_admin() || ! Calc::valid_month( $month ) ) {
			return 'Õigus puudub.';
		}
		if ( $lock ) {
			if ( Repo::lock( $month ) ) {
				return null;
			}
			$wpdb->insert(
				Install::t( 'locks' ),
				array(
					'month'       => $month,
					'locked_at'   => Calc::now(),
					'locked_by'   => get_current_user_id(),
					'locked_name' => Access::actor_name(),
				)
			);
			Repo::log( 0, 'kuu lukku', array( 'kuu' => array( '', $month ) ) );
		} else {
			$wpdb->delete( Install::t( 'locks' ), array( 'month' => $month ) );
			Repo::log( 0, 'kuu lukust lahti', array( 'kuu' => array( $month, '' ) ) );
		}
		return null;
	}
}
