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
			social tinyint(1) NOT NULL DEFAULT 0,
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

		// 0.5.0: sotsiaalmeedia postituste kalender (toodud üle broneerimispluginast, vt migrate_social()).
		dbDelta(
			"CREATE TABLE {$t('social_posts')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			account varchar(40) NOT NULL DEFAULT '',
			post_date date NOT NULL,
			post_time varchar(5) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'uus',
			topic varchar(190) NOT NULL DEFAULT '',
			body longtext NULL,
			story varchar(190) NOT NULL DEFAULT '',
			album_url text NULL,
			image_ref text NULL,
			note text NULL,
			media text NULL,
			published_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			pub_state varchar(10) NOT NULL DEFAULT '',
			pub_error text NULL,
			pub_ig varchar(64) NOT NULL DEFAULT '',
			pub_fb varchar(64) NOT NULL DEFAULT '',
			pub_step text NULL,
			pub_tries int(11) NOT NULL DEFAULT 0,
			pub_at datetime NULL,
			PRIMARY KEY  (id),
			KEY post_date (post_date),
			KEY account (account)
			) $c;"
		);
		dbDelta(
			"CREATE TABLE {$t('social_tasks')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			account varchar(40) NOT NULL DEFAULT '',
			title varchar(190) NOT NULL DEFAULT '',
			due_date date NULL,
			post_date date NULL,
			need varchar(10) NOT NULL DEFAULT 'must',
			todo text NULL,
			format varchar(190) NOT NULL DEFAULT '',
			done tinyint(1) NOT NULL DEFAULT 0,
			done_at datetime NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY due_date (due_date)
			) $c;"
		);
		self::migrate_social();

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

	/**
	 * 0.5.0: vaade Sotsiaalmeedia oli versioonides 0.47.0 ja 0.48.0 broneerimisplugina töölaual (tabelid sb_social_*,
	 * seade sb_social, roll sb_sotsiaal). Andmed tuuakse siia üle üks kord. Vana tabel kustutatakse ainult siis,
	 * kui kõik read on kohal; muidu jääb see puutumata ja proovitakse järgmisel korral uuesti.
	 */
	private static function migrate_social(): void {
		global $wpdb;
		if ( get_option( 'sl_social_moved' ) ) {
			return;
		}
		$ok   = true;
		$cols = array(
			'social_posts' => 'id, account, post_date, status, topic, body, story, album_url, image_ref, note, media, published_at, created_at, updated_at, created_by',
			'social_tasks' => 'id, account, title, due_date, post_date, need, todo, format, done, done_at, created_at',
		);
		foreach ( $cols as $name => $list ) {
			$old = $wpdb->prefix . 'sb_' . $name;
			$new = self::t( $name );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ) !== $old ) {
				continue;
			}
			$n_old = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $old" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $n_old && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $new" ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "INSERT INTO $new ($list) SELECT $list FROM $old" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
			if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM $new" ) >= $n_old ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "DROP TABLE $old" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			} else {
				$ok = false;
			}
		}
		$opt = get_option( 'sb_social' );
		if ( is_array( $opt ) ) {
			if ( false === get_option( 'sl_social' ) ) {
				update_option( 'sl_social', $opt, false );
			}
			delete_option( 'sb_social' );
		}
		// Kellel oli roll "Sotsiaalmeedia" ja kes on lisatööde töötaja, saab siin sama ligipääsu.
		foreach ( (array) $wpdb->get_results( 'SELECT id, user_id FROM ' . self::t( 'employees' ) . ' WHERE user_id IS NOT NULL', ARRAY_A ) as $e ) {
			$u = get_userdata( (int) $e['user_id'] );
			if ( $u && ! empty( $u->caps['sb_sotsiaal'] ) ) { // roll ise võib olla juba eemaldatud, kasutaja küljes on see alles
				$wpdb->update( self::t( 'employees' ), array( 'social' => 1 ), array( 'id' => (int) $e['id'] ) );
			}
		}
		if ( $ok ) {
			update_option( 'sl_social_moved', 1, false );
		}
	}
}
