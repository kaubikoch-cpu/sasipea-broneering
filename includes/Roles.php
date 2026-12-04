<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

/**
 * Õigused:
 *  - sb_manage_settings: teenused, juuksuriõpilased, tasud, seaded (admin, salongi omanik)
 *  - sb_manage_bookings: kõik broneeringud ja päevaplaan (admin, omanik, juhendaja)
 *  - sb_view_own: ainult enda graafik ja broneeringud (juuksuriõpilane)
 *  - sb_social: sotsiaalmeedia postituste kalender (admin, omanik ja roll sb_sotsiaal, kes näeb ainult seda vaadet)
 *  Roll sb_salong (salongi arvuti ühiskonto) saab sb_manage_bookings, kuid Kiosk::is_kiosk() piirab vaateid.
 */
final class Roles {

	public const PRAKTIKANT = 'sb_praktikant';
	public const JUHENDAJA  = 'sb_juhendaja';
	public const OMANIK     = 'sb_omanik';
	public const SOTSIAAL   = 'sb_sotsiaal';

	public static function install(): void {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( array( 'sb_manage_settings', 'sb_manage_bookings', 'sb_view_own', 'sb_social' ) as $cap ) {
				$admin->add_cap( $cap );
			}
		}

		// Oma rollid neile, kes töötavad ainult salongi töölaual (/salong/) ega vaja WP adminni.
		if ( ! get_role( self::JUHENDAJA ) ) {
			add_role( self::JUHENDAJA, __( 'Salongi juhendaja', 'sasipea-broneering' ), array( 'read' => true ) );
		}
		if ( ! get_role( self::OMANIK ) ) {
			add_role( self::OMANIK, __( 'Salongi omanik', 'sasipea-broneering' ), array( 'read' => true ) );
		}
		$owner = get_role( self::OMANIK );
		if ( $owner ) {
			foreach ( array( 'sb_manage_settings', 'sb_manage_bookings', 'sb_view_own', 'sb_social' ) as $cap ) {
				$owner->add_cap( $cap );
			}
		}

		// Sotsiaalmeedia tegija: näeb töölaual ainult vaadet Sotsiaalmeedia (0.48.0).
		if ( ! get_role( self::SOTSIAAL ) ) {
			add_role(
				self::SOTSIAAL,
				__( 'Sotsiaalmeedia', 'sasipea-broneering' ),
				array(
					'read'      => true,
					'sb_social' => true,
				)
			);
		}

		// OLETUS: modellide plugina juhendaja roll sisaldab nimes või slugis sõna "juhendaja".
		// Täpne slug selgub, kui sasipea-modellid kood on käes.
		foreach ( self::juhendaja_roles() as $slug ) {
			$role = get_role( $slug );
			if ( $role ) {
				$role->add_cap( 'sb_manage_bookings' );
				$role->add_cap( 'sb_view_own' );
			}
		}

		// Salongi arvuti ühiskonto: teenindab kliente (broneeringud, kassa), aga ei näe tasusid ega seadeid.
		if ( ! get_role( Kiosk::ROLE ) ) {
			add_role(
				Kiosk::ROLE,
				__( 'Salongi arvuti', 'sasipea-broneering' ),
				array(
					'read'               => true,
					'sb_manage_bookings' => true,
					'sb_view_own'        => true,
				)
			);
		}

		if ( ! get_role( self::PRAKTIKANT ) ) {
			add_role(
				self::PRAKTIKANT,
				__( 'Juuksuriõpilane', 'sasipea-broneering' ),
				array(
					'read'        => true,
					'sb_view_own' => true,
				)
			);
		}
	}

	/** @return string[] */
	public static function juhendaja_roles(): array {
		$out = array();
		foreach ( wp_roles()->get_names() as $slug => $name ) {
			if ( stripos( $slug, 'juhendaja' ) !== false || stripos( (string) $name, 'juhendaja' ) !== false ) {
				$out[] = $slug;
			}
		}
		return (array) apply_filters( 'sb_juhendaja_roles', $out );
	}

	/** Juuksuriõpilase rida, mis on seotud praeguse WP kasutajaga. */
	public static function current_staff_id(): ?int {
		global $wpdb;
		$uid = get_current_user_id();
		if ( ! $uid ) {
			return null;
		}
		$id = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Install::table( 'staff' ) . ' WHERE user_id = %d', $uid ) );
		return $id ? (int) $id : null;
	}
}
