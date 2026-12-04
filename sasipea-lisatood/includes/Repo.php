<?php
namespace SL;

defined( 'ABSPATH' ) || exit;

final class Repo {

	/* ---------- töötajad ---------- */

	public static function employees( bool $only_active = false ): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . Install::t( 'employees' ) . ( $only_active ? ' WHERE active = 1' : '' ) . ' ORDER BY active DESC, name ASC', ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['id'] ] = $r;
		}
		return $out;
	}

	public static function employee( int $id ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Install::t( 'employees' ) . ' WHERE id = %d', $id ), ARRAY_A );
		return $r ?: null;
	}

	public static function employee_by_user( int $user_id ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Install::t( 'employees' ) . ' WHERE user_id = %d AND active = 1', $user_id ), ARRAY_A );
		return $r ?: null;
	}

	/* ---------- tööliigid ---------- */

	public static function types( bool $only_active = false ): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . Install::t( 'types' ) . ( $only_active ? ' WHERE active = 1' : '' ) . ' ORDER BY sort ASC, id ASC', ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['id'] ] = $r;
		}
		return $out;
	}

	/* ---------- tunnihinnad ---------- */

	/** @return array<int,array<int,array<string,mixed>>> employee_id => hinnad */
	public static function rates(): array {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . Install::t( 'rates' ) . ' ORDER BY valid_from DESC, id DESC', ARRAY_A ) as $r ) {
			$out[ (int) $r['employee_id'] ][] = $r;
		}
		return $out;
	}

	/* ---------- kanded ---------- */

	public static function entry( int $id ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Install::t( 'entries' ) . ' WHERE id = %d AND deleted_at IS NULL', $id ), ARRAY_A );
		return $r ?: null;
	}

	/**
	 * @param array{employee_id?:int,month?:string,status?:string[]|string,from?:string,limit?:int,order?:string} $f
	 */
	public static function entries( array $f = array() ): array {
		global $wpdb;
		$where = array( 'deleted_at IS NULL' );
		$args  = array();
		if ( ! empty( $f['employee_id'] ) ) {
			$where[] = 'employee_id = %d';
			$args[]  = (int) $f['employee_id'];
		}
		if ( ! empty( $f['month'] ) && Calc::valid_month( $f['month'] ) ) {
			list( $a, $b ) = Calc::month_bounds( $f['month'] );
			$where[]       = 'work_date >= %s AND work_date <= %s';
			$args[]        = $a;
			$args[]        = $b;
		}
		if ( ! empty( $f['from'] ) ) {
			$where[] = 'work_date >= %s';
			$args[]  = $f['from'];
		}
		if ( ! empty( $f['to'] ) ) {
			$where[] = 'work_date <= %s';
			$args[]  = $f['to'];
		}
		if ( ! empty( $f['status'] ) ) {
			$st      = array_values( array_intersect( (array) $f['status'], array_keys( Calc::STATUSES ) ) );
			$where[] = 'status IN (' . implode( ',', array_fill( 0, max( 1, count( $st ) ), '%s' ) ) . ')';
			$args    = array_merge( $args, $st ?: array( '' ) );
		}
		$order = 'asc' === ( $f['order'] ?? '' ) ? 'ASC' : 'DESC';
		$sql   = 'SELECT * FROM ' . Install::t( 'entries' ) . ' WHERE ' . implode( ' AND ', $where ) . " ORDER BY work_date $order, start_time $order, id $order";
		if ( ! empty( $f['limit'] ) ) {
			$sql .= ' LIMIT ' . (int) $f['limit'];
		}
		return (array) $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql, ARRAY_A );
	}

	public static function pending_count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Install::t( 'entries' ) . ' WHERE deleted_at IS NULL AND status = %s', Calc::PENDING ) );
	}

	/* ---------- lukud ---------- */

	public static function lock( string $month ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Install::t( 'locks' ) . ' WHERE month = %s', $month ), ARRAY_A );
		return $r ?: null;
	}

	public static function is_locked( string $date ): bool {
		return null !== self::lock( Calc::month_of( $date ) );
	}

	/* ---------- ajalugu ---------- */

	public static function log( int $entry_id, string $action, array $changes = array() ): void {
		global $wpdb;
		$wpdb->insert(
			Install::t( 'log' ),
			array(
				'entry_id'  => $entry_id,
				'user_id'   => get_current_user_id(),
				'user_name' => Access::actor_name(),
				'at'        => Calc::now(),
				'action'    => $action,
				'changes'   => (string) wp_json_encode( $changes, JSON_UNESCAPED_UNICODE ),
			)
		);
	}

	public static function history( int $entry_id ): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Install::t( 'log' ) . ' WHERE entry_id = %d ORDER BY id DESC', $entry_id ), ARRAY_A );
	}
}
