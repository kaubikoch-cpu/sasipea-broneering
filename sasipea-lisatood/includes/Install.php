<?php
namespace SL;

defined( 'ABSPATH' ) || exit;

final class Install {

	public const ROLE = 'sl_tootaja';

	public static function t( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'sl_' . $name;
	}

	public static function activate(): void {
		self::migrate();
		Sync::schedule();
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'sl_db_version' ) !== SL_DB_VERSION ) {
			self::migrate();
		}
	}

	public static function migrate(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$t = array( self::class, 't' );

		dbDelta(
			"CREATE TABLE {$t('employees')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NULL,
			name varchar(120) NOT NULL,
			email varchar(190) NOT NULL DEFAULT '',
			color tinyint(3) unsigned NOT NULL DEFAULT 7,
			active tinyint(1) NOT NULL DEFAULT 1,
			invited_at datetime NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id)
			) $c;"
		);
		dbDelta(
			"CREATE TABLE {$t('types')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(120) NOT NULL,
			sort int(11) NOT NULL DEFAULT 0,
			active tinyint(1) NOT NULL DEFAULT 1,
			PRIMARY KEY  (id)
			) $c;"
		);
		dbDelta(
			"CREATE TABLE {$t('rates')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			employee_id bigint(20) unsigned NOT NULL,
			rate_cents int(11) NOT NULL,
			valid_from date NOT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY employee_id (employee_id)
			) $c;"
		);
		dbDelta(
			"CREATE TABLE {$t('entries')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			employee_id bigint(20) unsigned NOT NULL,
			work_date date NOT NULL,
			start_time varchar(5) NOT NULL,
			end_time varchar(5) NOT NULL,
			minutes int(11) NOT NULL,
			minutes_manual tinyint(1) NOT NULL DEFAULT 0,
			type_id bigint(20) unsigned NOT NULL,
			description text NOT NULL,
			note text NOT NULL,
			status varchar(20) NOT NULL,
			reject_reason text NOT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			confirmed_by bigint(20) unsigned NULL,
			confirmed_at datetime NULL,
			deleted_at datetime NULL,
			gcal_event_id varchar(255) NOT NULL DEFAULT '',
			gcal_state varchar(10) NOT NULL DEFAULT 'pending',
			gcal_error text NOT NULL,
			gcal_attempts int(11) NOT NULL DEFAULT 0,
			gcal_next_try datetime NULL,
			PRIMARY KEY  (id),
			KEY employee_date (employee_id,work_date),
			KEY status (status),
			KEY gcal_state (gcal_state)
			) $c;"
		);
		dbDelta(
			"CREATE TABLE {$t('log')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			entry_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_name varchar(120) NOT NULL DEFAULT '',
			at datetime NOT NULL,
			action varchar(30) NOT NULL,
			changes longtext NOT NULL,
			PRIMARY KEY  (id),
			KEY entry_id (entry_id)
			) $c;"
		);
		dbDelta(
			"CREATE TABLE {$t('locks')} (
			month varchar(7) NOT NULL,
			locked_at datetime NOT NULL,
			locked_by bigint(20) unsigned NOT NULL DEFAULT 0,
			locked_name varchar(120) NOT NULL DEFAULT '',
			PRIMARY KEY  (month)
			) $c;"
		);

		if ( ! get_role( self::ROLE ) ) {
			add_role( self::ROLE, 'Sasipea töötaja', array( 'read' => true ) );
		}
		foreach ( array( 'administrator', 'sb_omanik' ) as $slug ) {
			$role = get_role( $slug );
			if ( $role ) {
				$role->add_cap( 'sl_manage' );
			}
		}

		if ( ! get_option( 'sl_seeded' ) ) {
			$i = 0;
			foreach ( array( 'E-pood', 'Sotsiaalmeedia', 'Ladu', 'Koolitus', 'Koristus ja hooldus', 'Muu' ) as $name ) {
				$wpdb->insert( self::t( 'types' ), array( 'name' => $name, 'sort' => ++$i * 10, 'active' => 1 ) );
			}
			$colors = array( 7, 2, 4, 5, 3, 6, 10 );
			foreach ( array( 'Liisa', 'Janeli', 'Elis', 'Lee' ) as $k => $name ) {
				$wpdb->insert(
					self::t( 'employees' ),
					array(
						'name'       => $name,
						'email'      => strtolower( $name ) . '@sasipea.ee',
						'color'      => $colors[ $k ],
						'active'     => 1,
						'created_at' => Calc::now(),
					)
				);
			}
			add_option(
				'sl_plan_cals',
				array(
					array( 'name' => 'Sotsiaalmeedia', 'id' => '', 'color' => '#e67c73', 'staff_edit' => 0 ),
					array( 'name' => 'Sasipea tiim', 'id' => '', 'color' => '#039be5', 'staff_edit' => 0 ),
					array( 'name' => 'Sasipea Akadeemia', 'id' => '', 'color' => '#c9a24b', 'staff_edit' => 0 ),
				),
				'',
				false
			);
			update_option( 'sl_seeded', 1, false );
		}
		update_option( 'sl_db_version', SL_DB_VERSION );
	}
}
