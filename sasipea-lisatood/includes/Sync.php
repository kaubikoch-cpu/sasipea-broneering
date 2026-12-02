<?php
namespace SL;

defined( 'ABSPATH' ) || exit;

/**
 * Kannete sünk Google'i kalendrisse (ainult süsteemist kalendrisse).
 * Kanne salvestub alati enne; kalendrisse kirjutamine on järjekorras ja ebaõnnestumisel proovitakse uuesti.
 */
final class Sync {

	public const HOOK = 'sl_sync';

	public static function init(): void {
		add_filter( 'cron_schedules', array( self::class, 'intervals' ) ); // phpcs:ignore WordPress.WP.CronInterval
		add_action( self::HOOK, array( self::class, 'run' ) );
		add_filter( 'sasipea_health_checks', array( self::class, 'health_check' ) );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule();
		}
	}

	public static function intervals( array $s ): array {
		$s['sl_5min'] = array( 'interval' => 300, 'display' => 'Iga 5 minuti järel' );
		return $s;
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, 'sl_5min', self::HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Märgi kanded sünki ootele ja proovi kohe (kuni mõne sekundi jooksul); ülejäänu teeb taustatöö.
	 *
	 * @param int[] $ids
	 */
	public static function touch( array $ids ): void {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $ids ) );
		if ( ! $ids ) {
			return;
		}
		$t = Install::t( 'entries' );
		foreach ( $ids as $id ) {
			$wpdb->update( $t, array( 'gcal_state' => 'pending', 'gcal_next_try' => null ), array( 'id' => $id ) );
		}
		if ( ! Google::configured() ) {
			return;
		}
		$deadline = microtime( true ) + 6;
		foreach ( $ids as $id ) {
			if ( microtime( true ) > $deadline ) {
				break;
			}
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ), ARRAY_A );
			if ( $row && ! self::push( $row ) ) {
				break; // Google ei vasta: ära hoia kasutajat kinni, taustatöö proovib uuesti.
			}
		}
	}

	/** Taustatöö: saada ootel ja ebaõnnestunud kanded. */
	public static function run( bool $force = false ): int {
		global $wpdb;
		if ( ! Google::configured() ) {
			return 0;
		}
		$t    = Install::t( 'entries' );
		$sql  = "SELECT * FROM $t WHERE gcal_state IN ('pending','error')";
		$sql .= $force ? '' : $wpdb->prepare( ' AND (gcal_next_try IS NULL OR gcal_next_try <= %s)', Calc::now() );
		$rows = (array) $wpdb->get_results( $sql . ' ORDER BY id ASC LIMIT 40', ARRAY_A );
		$ok   = 0;
		$end  = microtime( true ) + 40;
		foreach ( $rows as $row ) {
			if ( microtime( true ) > $end ) {
				break;
			}
			if ( self::push( $row ) ) {
				++$ok;
			}
		}
		return $ok;
	}

	/** Vii üks kanne kalendriga vastavusse. */
	public static function push( array $row ): bool {
		global $wpdb;
		$cal   = Google::calendar_id();
		$id    = (int) $row['id'];
		$ev_id = (string) $row['gcal_event_id'];
		$want  = Calc::wants_event( (string) $row['status'], null !== $row['deleted_at'] );
		$res   = array();

		if ( $want ) {
			$body = self::event_body( $row );
			if ( '' !== $ev_id ) {
				$res = Google::request( 'PUT', Google::events_path( $cal, $ev_id ), $body );
				if ( is_wp_error( $res ) && in_array( Google::status( $res ), array( 404, 410 ), true ) ) {
					$ev_id = '';
				}
			}
			if ( '' === $ev_id ) {
				$res = Google::request( 'POST', Google::events_path( $cal ), $body );
				if ( ! is_wp_error( $res ) ) {
					$ev_id = (string) ( $res['id'] ?? '' );
				}
			}
		} elseif ( '' !== $ev_id ) {
			$res = Google::request( 'DELETE', Google::events_path( $cal, $ev_id ) );
			if ( ! is_wp_error( $res ) || in_array( Google::status( $res ), array( 404, 410 ), true ) ) {
				$res   = array();
				$ev_id = '';
			}
		}

		if ( is_wp_error( $res ) ) {
			$n = (int) $row['gcal_attempts'] + 1;
			$wpdb->update(
				Install::t( 'entries' ),
				array(
					'gcal_state'    => 'error',
					'gcal_error'    => $res->get_error_message(),
					'gcal_attempts' => $n,
					'gcal_next_try' => ( new \DateTimeImmutable( 'now', Calc::tz() ) )->modify( '+' . Calc::backoff_minutes( $n ) . ' minutes' )->format( 'Y-m-d H:i:s' ),
				),
				array( 'id' => $id )
			);
			return false;
		}
		$wpdb->update(
			Install::t( 'entries' ),
			array(
				'gcal_state'    => 'ok',
				'gcal_event_id' => $ev_id,
				'gcal_error'    => '',
				'gcal_attempts' => 0,
				'gcal_next_try' => null,
			),
			array( 'id' => $id )
		);
		return true;
	}

	public static function event_body( array $row ): array {
		$emp   = Repo::employee( (int) $row['employee_id'] );
		$types = Repo::types();
		$type  = (string) ( $types[ (int) $row['type_id'] ]['name'] ?? 'Muu' );
		$desc  = array();
		if ( '' !== trim( (string) $row['description'] ) ) {
			$desc[] = trim( (string) $row['description'] );
		}
		$desc[] = 'Staatus: ' . ( Calc::STATUSES[ $row['status'] ] ?? $row['status'] );
		$desc[] = 'Kestus: ' . Calc::hours( (int) $row['minutes'] ) . ' h';
		if ( '' !== trim( (string) $row['note'] ) ) {
			$desc[] = 'Märkus: ' . trim( (string) $row['note'] );
		}
		return array(
			'summary'     => Calc::event_title( (string) ( $emp['name'] ?? 'Töötaja' ), $type, (string) $row['status'] ),
			'description' => implode( "\n", $desc ),
			'start'       => array( 'dateTime' => $row['work_date'] . 'T' . $row['start_time'] . ':00', 'timeZone' => 'Europe/Tallinn' ),
			'end'         => array( 'dateTime' => $row['work_date'] . 'T' . $row['end_time'] . ':00', 'timeZone' => 'Europe/Tallinn' ),
			'colorId'     => (string) max( 1, min( 11, (int) ( $emp['color'] ?? 7 ) ) ),
		);
	}

	/** @return array{errors:int,waiting:int,last:string} */
	public static function health(): array {
		global $wpdb;
		$t = Install::t( 'entries' );
		return array(
			'errors'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE gcal_state = 'error'" ),
			'waiting' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE gcal_state = 'pending'" ),
			'last'    => (string) $wpdb->get_var( "SELECT gcal_error FROM $t WHERE gcal_state = 'error' ORDER BY id DESC LIMIT 1" ),
		);
	}

	/**
	 * Broneerimisplugina tervisekontrolli rida kalendri kohta. Puhas funktsioon (testitav).
	 *
	 * @param array{errors:int,waiting:int,last:string} $h
	 * @return array{key:string,label:string,status:string,msg:string}
	 */
	public static function health_row( array $h ): array {
		$row = array( 'key' => 'calendar', 'label' => 'Muude tööde kalender', 'status' => 'ok', 'msg' => 'Kanded jõuavad Google\'i kalendrisse.' );
		if ( (int) $h['errors'] > 0 ) {
			$row['status'] = 'warn';
			$row['msg']    = trim( 'Kalendrisse saatmata kandeid: ' . (int) $h['errors'] . '. ' . (string) $h['last'] );
		}
		return $row;
	}

	/** Nõrk sidumine: vastab filtrile ainult siis, kui kalender on seadistatud. */
	public static function health_check( $rows ) {
		$rows = is_array( $rows ) ? $rows : array();
		if ( Google::configured() ) {
			$rows[] = self::health_row( self::health() );
		}
		return $rows;
	}

	/** Kalendri vahetamisel: unusta vanad sündmuse ID-d ja saada kõik uuesti. */
	public static function resend_all(): void {
		global $wpdb;
		$wpdb->query( 'UPDATE ' . Install::t( 'entries' ) . " SET gcal_event_id = '', gcal_state = 'pending', gcal_attempts = 0, gcal_next_try = NULL WHERE deleted_at IS NULL" );
	}
}
