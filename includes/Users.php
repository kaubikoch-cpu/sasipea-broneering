<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

/**
 * Töölaua kasutajakontod (vormid on töötaja kaardil, vt Profile): omanik loob juuksuriõpilase, juhendaja või teise omaniku konto, saadab
 * kutse e-postiga, muudab rolli ja peatab konto. Parooli ei näe ega määra siin keegi peale
 * kasutaja enda: konto luuakse juhusliku parooliga ja kasutaja seab oma parooli kutse lingilt.
 *
 * Hallata saab ainult selle plugina rollidega kontosid. WordPressi administraatoreid ja teiste
 * pluginate rolle siit muuta ei saa.
 */
final class Users {

	public const DISABLED = 'sb_disabled';
	public const INVITED  = 'sb_invited';

	public static function init(): void {
		add_filter( 'authenticate', array( self::class, 'block_disabled' ), 99 );
		// Kes on juba sisse loginud, sellel ei ole kutse enam "saatmata".
		add_action(
			'wp_login',
			static function ( $login, $user = null ): void {
				if ( $user instanceof \WP_User ) {
					delete_user_meta( $user->ID, self::NO_INVITE );
				}
			},
			10,
			2
		);
		foreach ( array( 'save', 'invite', 'toggle' ) as $a ) {
			add_action( 'admin_post_sb_user_' . $a, array( self::class, 'handle_' . $a ) );
		}
	}

	/** @return array<string,string> roll => nimi */
	public static function roles(): array {
		return array(
			Roles::PRAKTIKANT => __( 'Juuksuriõpilane', 'sasipea-broneering' ),
			Roles::JUHENDAJA  => __( 'Juhendaja', 'sasipea-broneering' ),
			Roles::OMANIK     => __( 'Omanik', 'sasipea-broneering' ),
			Roles::SOTSIAAL   => __( 'Sotsiaalmeedia', 'sasipea-broneering' ),
		);
	}

	/**
	 * Rollide põhjal: kas kontot tohib töölaualt hallata ja mis roll sellel on.
	 * Puhas funktsioon, et seda saaks eraldi testida.
	 *
	 * @param string[] $user_roles
	 * @return ?string hallatav roll (kõige suuremate õigustega) või null, kui kontot hallata ei tohi
	 */
	public static function managed_role( array $user_roles ): ?string {
		if ( in_array( 'administrator', $user_roles, true ) ) {
			return null;
		}
		foreach ( array( Roles::OMANIK, Roles::JUHENDAJA, Roles::PRAKTIKANT, Roles::SOTSIAAL ) as $r ) {
			if ( in_array( $r, $user_roles, true ) ) {
				return $r;
			}
		}
		return null;
	}

	/**
	 * Kas olemasolevale kontole tohib töölaualt salongi rolli juurde anda.
	 * Ainult siis, kui kontol on üksnes teise Sasipea plugina roll (või tavaline tellija roll); adminni ega muid rolle siit ei puututa.
	 *
	 * @param string[] $user_roles
	 * @param string[] $staff_roles teiste Sasipea pluginate rollid (filter sasipea_staff_roles)
	 */
	public static function adoptable( array $user_roles, array $staff_roles ): bool {
		if ( null !== self::managed_role( $user_roles ) || in_array( 'administrator', $user_roles, true ) ) {
			return false;
		}
		return ! array_diff( $user_roles, $staff_roles, array( 'subscriber' ) );
	}

	/** Kasutajanimi e-posti algusest: ainult a-z, 0-9, punkt, kriips ja alakriips. */
	public static function login_base( string $email ): string {
		$local = strtolower( (string) strstr( $email, '@', true ) );
		$base  = trim( (string) preg_replace( '/[^a-z0-9._-]+/', '', $local ), '._-' );
		return '' !== $base ? substr( $base, 0, 40 ) : 'kasutaja';
	}

	public static function is_disabled( int $user_id ): bool {
		return (bool) get_user_meta( $user_id, self::DISABLED, true );
	}

	/** Peatatud konto ei saa sisse logida (ei töölaual ega WordPressis). */
	public static function block_disabled( $user ) {
		if ( $user instanceof \WP_User && self::is_disabled( (int) $user->ID ) ) {
			return new \WP_Error( 'sb_disabled', __( 'See konto on peatatud. Pöördu salongi omaniku poole.', 'sasipea-broneering' ) );
		}
		return $user;
	}

	/* ================= Salvestamine =================
	 * Vormid on töötaja kaardil (Profile, vaheleht "Rollid ja konto") ja lehel Meeskond ("Lisa meeskonnaliige").
	 * Eraldi lehte "Kasutajad" alates 0.27.0 ei ole.
	 */

	public const NO_INVITE = 'sb_noinvite';

	/** Kuhu pärast salvestamist tagasi: töötaja kaardile (väli back_p) või Meeskonna nimekirja. */
	private static function back_page( int $user_id = 0 ): string {
		$key = Profile::parse_key( sanitize_key( Admin::post( 'back_p' ) ) );
		if ( $key ) {
			return 'sb-people&p=' . $key[0] . $key[1] . '&tab=rollid';
		}
		return $user_id ? 'sb-people&p=u' . $user_id . '&tab=rollid' : 'sb-people';
	}

	private static function fail( string $msg, int $user_id = 0 ): void {
		Admin::back( self::back_page( $user_id ), array( 'sb_saved' => null, 'sb_error' => $msg ) );
	}

	/** Hallatav kasutaja POST-ist; administraatorit ja võõraid rolle ei anta. */
	private static function target( int $id ): ?\WP_User {
		$u = $id ? get_userdata( $id ) : null;
		return $u && null !== self::managed_role( (array) $u->roles ) ? $u : null;
	}

	/**
	 * Loo konto, anna olemasolevale kontole salongi roll või muuda hallatavat kontot.
	 * Kutse saadetakse ainult siis, kui $invite on tõene: ilma omaniku nupuvajutuseta kirju välja ei lähe.
	 *
	 * @return array{id:int, created:bool, invited:?bool, error:string} invited: null = ei proovitud
	 */
	public static function save_account( int $id, string $name, string $email, string $role, int $staff, bool $invite ): array {
		global $wpdb;
		$out = array( 'id' => $id, 'created' => false, 'invited' => null, 'error' => '' );
		$me  = get_current_user_id();
		if ( '' === $name || ! is_email( $email ) ) {
			$out['error'] = __( 'Sisesta nimi ja korrektne e-posti aadress.', 'sasipea-broneering' );
			return $out;
		}
		if ( ! isset( self::roles()[ $role ] ) ) {
			$out['error'] = __( 'Vali roll.', 'sasipea-broneering' );
			return $out;
		}
		$owner = email_exists( $email );
		$adopt = null;
		if ( $owner && (int) $owner !== $id ) {
			// Konto on juba olemas teise Sasipea plugina kaudu (nt lisatööde töötaja): sama inimene saab salongi rolli juurde.
			$existing = get_userdata( (int) $owner );
			$extra    = array_map( 'strval', (array) apply_filters( 'sasipea_staff_roles', array( 'sl_tootaja' ) ) );
			if ( ! $id && $existing && self::adoptable( (array) $existing->roles, $extra ) && ! self::is_disabled( (int) $owner ) ) {
				$adopt     = $existing;
				$id        = (int) $owner;
				$out['id'] = $id;
			} else {
				$out['error'] = __( 'Selle e-posti aadressiga konto on juba olemas.', 'sasipea-broneering' );
				return $out;
			}
		}
		if ( Roles::PRAKTIKANT === $role && ! $staff ) {
			$out['error'] = __( 'Juuksuriõpilase rolli saab anda ainult inimesele, kes on märgitud juuksuriõpilaseks (broneeritav).', 'sasipea-broneering' );
			return $out;
		}
		$table = Install::table( 'staff' );
		if ( $staff ) {
			$linked = $wpdb->get_row( $wpdb->prepare( "SELECT id, user_id FROM $table WHERE id = %d", $staff ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! $linked || ( $linked['user_id'] && (int) $linked['user_id'] !== $id ) ) {
				$out['error'] = __( 'See juuksuriõpilane on juba teise kontoga seotud.', 'sasipea-broneering' );
				return $out;
			}
		}

		if ( $adopt ) {
			// Nime, e-posti ega parooli ei muudeta: inimene logib sisse sama kontoga nagu seni.
			$adopt->add_role( $role );
		} elseif ( $id ) {
			$u = self::target( $id );
			if ( ! $u ) {
				$out['error'] = __( 'Seda kontot siit muuta ei saa.', 'sasipea-broneering' );
				return $out;
			}
			$upd = array( 'ID' => $id, 'user_email' => $email );
			if ( $u->display_name !== $name ) {
				$upd['display_name'] = $name;
			}
			$res = wp_update_user( $upd );
			if ( is_wp_error( $res ) ) {
				$out['error'] = $res->get_error_message();
				return $out;
			}
			// Enda rolli ei saa muuta, et omanik ennast kogemata välja ei lukustaks.
			if ( $id !== $me ) {
				foreach ( array_keys( self::roles() ) as $r ) {
					$u->remove_role( $r );
				}
				$u->add_role( $role );
			}
		} else {
			$base  = self::login_base( $email );
			$login = $base;
			for ( $i = 2; username_exists( $login ); $i++ ) {
				$login = $base . $i;
			}
			[ $first, $last ] = Profile::split_name( $name );
			$new              = wp_insert_user(
				array(
					'user_login'   => $login,
					'user_email'   => $email,
					'display_name' => $name,
					'first_name'   => $first,
					'last_name'    => $last,
					'user_pass'    => wp_generate_password( 32, true, true ), // kasutaja seab oma parooli kutse lingilt
					'role'         => $role,
				)
			);
			if ( is_wp_error( $new ) ) {
				$out['error'] = $new->get_error_message();
				return $out;
			}
			$id             = (int) $new;
			$out['id']      = $id;
			$out['created'] = true;
			update_user_meta( $id, self::NO_INVITE, time() );
		}
		$wpdb->update( $table, array( 'user_id' => null ), array( 'user_id' => $id ) );
		if ( $staff ) {
			$wpdb->update( $table, array( 'user_id' => $id ), array( 'id' => $staff ) );
		}
		if ( $out['created'] && $invite ) {
			$out['invited'] = self::send_invite( $id );
		}
		return $out;
	}

	public static function handle_save(): void {
		Admin::guard( 'sb_manage_settings', 'sb_user_save' );
		$id  = (int) Admin::post( 'id' );
		$res = self::save_account( $id, sanitize_text_field( Admin::post( 'name' ) ), sanitize_email( Admin::post( 'email' ) ), Admin::post( 'role' ), (int) Admin::post( 'staff_id' ), (bool) Admin::post( 'invite' ) );
		if ( '' !== $res['error'] ) {
			self::fail( $res['error'], $id );
		}
		if ( false === $res['invited'] ) {
			Admin::back( self::back_page( $res['id'] ), array( 'sb_error' => __( 'Konto on loodud, aga kutse saatmine e-postiga ebaõnnestus. Proovi nupuga "Saada kutse".', 'sasipea-broneering' ) ) );
		}
		Admin::back( self::back_page( $res['id'] ), true === $res['invited'] ? array( 'sb_saved' => null, 'sb_invited' => 1 ) : array() );
	}

	public static function handle_invite(): void {
		Admin::guard( 'sb_manage_settings', 'sb_user_invite' );
		$id = (int) Admin::post( 'id' );
		$u  = self::target( $id );
		if ( ! $u || self::is_disabled( (int) $u->ID ) ) {
			self::fail( __( 'Sellele kontole ei saa kutset saata.', 'sasipea-broneering' ), $id );
		}
		if ( ! self::send_invite( (int) $u->ID ) ) {
			self::fail( __( 'Kutse saatmine e-postiga ebaõnnestus. Proovi uuesti.', 'sasipea-broneering' ), $id );
		}
		Admin::back( self::back_page( $id ), array( 'sb_saved' => null, 'sb_invited' => 1 ) );
	}

	public static function handle_toggle(): void {
		Admin::guard( 'sb_manage_settings', 'sb_user_toggle' );
		$id = (int) Admin::post( 'id' );
		$u  = self::target( $id );
		if ( ! $u || (int) $u->ID === get_current_user_id() ) {
			self::fail( __( 'Seda kontot ei saa peatada.', 'sasipea-broneering' ), $id );
		}
		if ( self::is_disabled( (int) $u->ID ) ) {
			delete_user_meta( $u->ID, self::DISABLED );
		} else {
			update_user_meta( $u->ID, self::DISABLED, time() );
			// Peatatud konto logitakse kõikjalt välja.
			\WP_Session_Tokens::get_instance( $u->ID )->destroy_all();
		}
		Admin::back( self::back_page( $id ) );
	}

	/** Saadab lingi, kust kasutaja seab endale parooli. Link kehtib nii kaua kui WordPressi parooli lähtestamise link (vaikimisi 24 h). */
	public static function send_invite( int $user_id ): bool {
		$u = get_userdata( $user_id );
		if ( ! $u ) {
			return false;
		}
		$key = get_password_reset_key( $u );
		if ( is_wp_error( $key ) ) {
			return false;
		}
		$set  = Settings::get();
		$link = Dashboard::url( 'kutse' ) . '&key=' . rawurlencode( $key ) . '&u=' . rawurlencode( $u->user_login );
		/* translators: %s: salon name */
		$subject = sprintf( __( '%s: sinu konto salongi töölaual', 'sasipea-broneering' ), $set['from_name'] );
		$body    = sprintf(
			/* translators: 1: name, 2: salon name, 3: link, 4: e-mail, 5: dashboard address */
			__( "Tere, %1\$s!\n\n%2\$s lõi sulle konto salongi töölaual. Parooli seadmiseks ava see link (kehtib 24 tundi):\n%3\$s\n\nEdaspidi logid sisse aadressil %5\$s oma e-posti aadressiga %4\$s.\n\nKui sa seda kutset ei oodanud, võid selle kirja lihtsalt kustutada.", 'sasipea-broneering' ),
			$u->display_name,
			$set['from_name'],
			$link,
			$u->user_email,
			Dashboard::home()
		);
		$ok = wp_mail( $u->user_email, $subject, $body );
		if ( $ok ) {
			update_user_meta( $user_id, self::INVITED, time() );
			delete_user_meta( $user_id, self::NO_INVITE );
		}
		return (bool) $ok;
	}
}
