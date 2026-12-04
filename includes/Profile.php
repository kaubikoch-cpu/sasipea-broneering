<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

/**
 * Töötaja profiilikaart: põhiandmed, kasutajakonto, aktiivsed broneeringud, palga andmed ja palgalehed.
 *
 * Kaart kuulub inimesele, kes on kas juuksuriõpilane (rida tabelis sb_staff), töölaua kasutaja
 * (juhendaja, omanik) või mõlemat. Igaüks näeb ja muudab ainult enda kaarti, omanik kõiki.
 * Isikukood ja pangakonto on ainult sellel kaardil: neid ei näidata nimekirjades, ei saadeta
 * REST-i ega e-kirjadesse. Klientidele läheb endiselt ainult eesnimi ja pilt.
 *
 * Teised Sasipea pluginad lisavad palgalehele oma rea filtriga `sasipea_pay_extra`
 * ( array $read, int $user_id, string $kuu 'Y-m' ) => list<array{label:string, cents:int, note?:string}>.
 * Teise plugina koodi otse ei kutsuta: ilma selleta on palgalehel lihtsalt vähem ridu.
 */
final class Profile {

	/** Väljad, mida inimene ise muuta tohib. */
	public const SELF_FIELDS = array( 'first_name', 'last_name', 'phone', 'birthday', 'address', 'id_code', 'iban' );

	/** Väljad, mida muudab ainult omanik. */
	public const OWNER_FIELDS = array( 'email', 'job_title', 'contract_from', 'contract_to', 'notes' );

	private const PHOTO_MAX = 8 * 1024 * 1024;

	public static function init(): void {
		foreach ( array( 'save' => 'handle_save', 'add' => 'handle_add', 'staff' => 'handle_make_staff' ) as $a => $fn ) {
			add_action( 'admin_post_sb_profile_' . $a, array( self::class, $fn ) );
		}
		add_filter( 'sasipea_people_url', array( self::class, 'people_url' ) );
	}

	/** Teised Sasipea pluginad lingivad oma töötajate lehelt siia (ainult omanikule). */
	public static function people_url( $url ) {
		return current_user_can( 'sb_manage_settings' ) ? Dashboard::url( 'meeskond' ) : $url;
	}

	/** @return array<string,string> */
	public static function tabs(): array {
		return array(
			'pohiandmed'   => __( 'Põhiandmed', 'sasipea-broneering' ),
			'rollid'       => __( 'Rollid ja konto', 'sasipea-broneering' ),
			'broneerimine' => __( 'Broneerimine', 'sasipea-broneering' ),
			'broneeringud' => __( 'Aktiivsed broneeringud', 'sasipea-broneering' ),
			'palk'         => __( 'Palga andmed', 'sasipea-broneering' ),
			'palgalehed'   => __( 'Palgalehed', 'sasipea-broneering' ),
		);
	}

	/**
	 * Vahelehed, mida sellel kaardil näidatakse. Puhas funktsioon (testitav).
	 *
	 * @param bool $owner     vaataja on omanik
	 * @param bool $has_staff inimene on juuksuriõpilane (broneeritav)
	 * @return string[] vahelehtede võtmed
	 */
	public static function card_tabs( bool $owner, bool $has_staff ): array {
		$out = array( 'pohiandmed', 'rollid' );
		if ( $has_staff ) {
			if ( $owner ) {
				$out[] = 'broneerimine';
			}
			$out[] = 'broneeringud';
		}
		$out[] = 'palk';
		$out[] = 'palgalehed';
		return $out;
	}

	/**
	 * Teiste Sasipea pluginate inimesed ühisesse nimekirja (filter `sasipea_people`): vigased read jäetakse välja.
	 *
	 * @param mixed $rows
	 * @return list<array{user_id:int, name:string, email:string, label:string, active:bool, url:string}>
	 */
	public static function clean_people( $rows ): array {
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			if ( ! is_array( $r ) || ! isset( $r['name'], $r['label'] ) || ! is_string( $r['name'] ) || ! is_string( $r['label'] ) || '' === trim( $r['name'] ) || '' === trim( $r['label'] ) ) {
				continue;
			}
			$out[] = array(
				'user_id' => max( 0, (int) ( $r['user_id'] ?? 0 ) ),
				'name'    => trim( $r['name'] ),
				'email'   => isset( $r['email'] ) && is_string( $r['email'] ) ? trim( $r['email'] ) : '',
				'label'   => trim( $r['label'] ),
				'active'  => ! isset( $r['active'] ) || (bool) $r['active'],
				'url'     => isset( $r['url'] ) && is_string( $r['url'] ) ? $r['url'] : '',
			);
		}
		return $out;
	}

	/**
	 * Teiste pluginate jaotised töötaja kaardil (filter `sasipea_person_sections`): [ title, html ].
	 *
	 * @param mixed $rows
	 * @return list<array{title:string, html:string}>
	 */
	public static function clean_sections( $rows ): array {
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			if ( is_array( $r ) && isset( $r['title'], $r['html'] ) && is_string( $r['title'] ) && is_string( $r['html'] ) && '' !== trim( $r['title'] ) ) {
				$out[] = array( 'title' => trim( $r['title'] ), 'html' => $r['html'] );
			}
		}
		return $out;
	}

	/* ================= Puhtad funktsioonid (testitavad ilma WordPressita) ================= */

	/**
	 * "Mari-Liis Kask Tamm" => [ 'Mari-Liis', 'Kask Tamm' ].
	 *
	 * @return array{0:string,1:string}
	 */
	public static function split_name( string $name ): array {
		$parts = preg_split( '/\s+/u', trim( $name ), 2 );
		return array( (string) ( $parts[0] ?? '' ), (string) ( $parts[1] ?? '' ) );
	}

	/** Pangakonto ilma tühikuteta ja suurtähtedega. */
	public static function norm_iban( string $iban ): string {
		return strtoupper( (string) preg_replace( '/\s+/', '', $iban ) );
	}

	/** IBAN-i kontrollsumma (mod 97). Tühi ei ole kehtiv. */
	public static function valid_iban( string $iban ): bool {
		$iban = self::norm_iban( $iban );
		if ( ! preg_match( '/^[A-Z]{2}[0-9]{2}[A-Z0-9]{10,30}$/', $iban ) ) {
			return false;
		}
		$moved = substr( $iban, 4 ) . substr( $iban, 0, 4 );
		$rem   = 0;
		foreach ( str_split( $moved ) as $ch ) {
			$n = ctype_digit( $ch ) ? $ch : (string) ( ord( $ch ) - 55 );
			foreach ( str_split( $n ) as $d ) {
				$rem = ( $rem * 10 + (int) $d ) % 97;
			}
		}
		return 1 === $rem;
	}

	/**
	 * Isikukood: 11-kohalisel (Eesti) koodil kontrollitakse kontrolljärku. Muu riigi kood
	 * (tähed, numbrid, kriips, kuni 20 märki) võetakse vastu nii, nagu on.
	 */
	public static function valid_id_code( string $code ): bool {
		$code = trim( $code );
		if ( ! preg_match( '/^[A-Za-z0-9-]{5,20}$/', $code ) ) {
			return false;
		}
		if ( ! preg_match( '/^[0-9]{11}$/', $code ) ) {
			return true;
		}
		$d = array_map( 'intval', str_split( $code ) );
		foreach ( array( array( 1, 2, 3, 4, 5, 6, 7, 8, 9, 1 ), array( 3, 4, 5, 6, 7, 8, 9, 1, 2, 3 ) ) as $w ) {
			$sum = 0;
			foreach ( $w as $i => $k ) {
				$sum += $d[ $i ] * $k;
			}
			if ( $sum % 11 < 10 ) {
				return $sum % 11 === $d[10];
			}
		}
		return 0 === $d[10];
	}

	/** 'Y-m-d' või tühi; vigane kuupäev annab null. */
	public static function clean_date( string $raw ): ?string {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return '';
		}
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', $raw );
		return $d && $d->format( 'Y-m-d' ) === $raw ? $raw : null;
	}

	/** Aadressi võti: "s12" (juuksuriõpilane) või "u5" (kasutaja). */
	public static function parse_key( string $key ): ?array {
		return preg_match( '/^([su])([1-9][0-9]{0,9})$/', $key, $m ) ? array( $m[1], (int) $m[2] ) : null;
	}

	/** Kas vaataja tohib kaarti avada: omanik kõiki, teised ainult enda oma. */
	public static function allowed( bool $owner, int $viewer_id, int $target_user_id ): bool {
		return $owner || ( $viewer_id > 0 && $viewer_id === $target_user_id );
	}

	/**
	 * Teiste pluginate palgaread: vigased jäetakse välja.
	 *
	 * @param mixed $lines
	 * @return list<array{label:string, cents:int, note:string}>
	 */
	public static function clean_extra( $lines ): array {
		$out = array();
		foreach ( is_array( $lines ) ? $lines : array() as $l ) {
			if ( ! is_array( $l ) || ! isset( $l['label'], $l['cents'] ) || ! is_string( $l['label'] ) || '' === trim( $l['label'] ) || ! is_numeric( $l['cents'] ) ) {
				continue;
			}
			$out[] = array(
				'label' => trim( $l['label'] ),
				'cents' => (int) $l['cents'],
				'note'  => isset( $l['note'] ) && is_string( $l['note'] ) ? trim( $l['note'] ) : '',
			);
		}
		return $out;
	}

	/** Palgalehe summa: süsteemi tasu (kui on) + teiste pluginate read. */
	public static function slip_total( ?array $summary, array $extra ): int {
		return (int) ( $summary['total_pay'] ?? 0 ) + (int) array_sum( array_column( $extra, 'cents' ) );
	}

	/* ================= Andmed ================= */

	private static function blank(): array {
		return array(
			'id'            => 0,
			'first_name'    => '',
			'last_name'     => '',
			'phone'         => '',
			'email'         => '',
			'birthday'      => '',
			'address'       => '',
			'id_code'       => '',
			'job_title'     => '',
			'iban'          => '',
			'contract_from' => '',
			'contract_to'   => '',
			'notes'         => '',
			'photo_id'      => 0,
		);
	}

	private static function row_out( ?array $r ): array {
		$out = self::blank();
		if ( $r ) {
			foreach ( $out as $k => $v ) {
				$out[ $k ] = is_int( $v ) ? (int) ( $r[ $k ] ?? 0 ) : (string) ( $r[ $k ] ?? '' );
			}
			foreach ( array( 'birthday', 'contract_from', 'contract_to' ) as $k ) {
				if ( '0000-00-00' === $out[ $k ] ) {
					$out[ $k ] = '';
				}
			}
			$out['exists'] = true;
		}
		return $out;
	}

	private static function user_ok( ?\WP_User $u ): bool {
		if ( ! $u instanceof \WP_User || ! $u->exists() || Kiosk::is_kiosk( $u ) ) {
			return false;
		}
		if ( user_can( $u, 'sb_view_own' ) || user_can( $u, 'sb_manage_bookings' ) || user_can( $u, 'sb_manage_settings' ) || user_can( $u, Social::CAP ) ) {
			return true;
		}
		// Teise Sasipea plugina töötaja (nt lisatööde töötaja), kellel salongi töölauale ligipääsu ei ole.
		$extra = array_map( 'strval', (array) apply_filters( 'sasipea_staff_roles', array( 'sl_tootaja' ) ) );
		return (bool) array_intersect( (array) $u->roles, $extra );
	}

	/**
	 * Inimene võtme järgi: juuksuriõpilase rida, kasutajakonto ja profiil (puuduvad väljad eeltäidetud).
	 *
	 * @return ?array{key:string, staff:?array, user:?\WP_User, profile:array, name:string}
	 */
	public static function person( string $key ): ?array {
		global $wpdb;
		$p = self::parse_key( $key );
		if ( ! $p ) {
			return null;
		}
		$staff = null;
		$user  = null;
		if ( 's' === $p[0] ) {
			$staff = Repo::staff( $p[1] );
			if ( ! $staff ) {
				return null;
			}
			$user = $staff['user_id'] ? ( get_userdata( (int) $staff['user_id'] ) ?: null ) : null;
		} else {
			$user = get_userdata( $p[1] ) ?: null;
			if ( ! self::user_ok( $user ) ) {
				return null;
			}
			$sid   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Install::table( 'staff' ) . ' WHERE user_id = %d ORDER BY id LIMIT 1', $p[1] ) );
			$staff = $sid ? Repo::staff( $sid ) : null;
		}
		$t = Install::table( 'profiles' );
		if ( $staff ) {
			// Kaart kuulub juuksuriõpilase reale; enne sidumist kasutaja alla tehtud kaart võetakse üle.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE staff_id = %d OR ( staff_id IS NULL AND user_id = %d ) ORDER BY ( staff_id IS NULL ), id LIMIT 1", (int) $staff['id'], $user ? (int) $user->ID : 0 ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE staff_id IS NULL AND user_id = %d ORDER BY id LIMIT 1", (int) $user->ID ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$profile = self::row_out( $row ?: null );
		if ( '' === $profile['first_name'] && '' === $profile['last_name'] ) {
			[ $profile['first_name'], $profile['last_name'] ] = self::split_name( $staff ? (string) $staff['name'] : (string) $user->display_name );
		}
		if ( $user ) {
			$profile['email'] = (string) $user->user_email; // kontoga inimese e-post on tema sisselogimise aadress
		}
		$name = trim( $profile['first_name'] . ' ' . $profile['last_name'] );
		return array(
			'key'     => $staff ? 's' . (int) $staff['id'] : 'u' . (int) $user->ID,
			'staff'   => $staff,
			'user'    => $user,
			'profile' => $profile,
			'name'    => '' !== $name ? $name : ( $staff ? (string) $staff['name'] : (string) $user->display_name ),
		);
	}

	/** Praeguse kasutaja enda kaart. */
	public static function mine(): ?array {
		$uid = get_current_user_id();
		if ( ! $uid || Kiosk::is_kiosk() ) {
			return null; // ühiskontol isiklikku profiili ei ole
		}
		$sid = Roles::current_staff_id();
		return self::person( $sid ? 's' . $sid : 'u' . $uid );
	}

	public static function can_open( array $person ): bool {
		return self::allowed( current_user_can( 'sb_manage_settings' ), get_current_user_id(), $person['user'] ? (int) $person['user']->ID : 0 );
	}

	public static function photo_url( array $person ): string {
		$id = (int) $person['profile']['photo_id'];
		if ( $id ) {
			$url = wp_get_attachment_image_url( $id, 'medium' );
			if ( $url ) {
				return (string) $url;
			}
		}
		return $person['staff'] ? (string) $person['staff']['photo_url'] : '';
	}

	public static function role_label( array $person ): string {
		$u = $person['user'];
		if ( ! $u ) {
			return __( 'Juuksuriõpilane', 'sasipea-broneering' );
		}
		$role = Users::managed_role( (array) $u->roles );
		if ( $role ) {
			return Users::roles()[ $role ];
		}
		if ( in_array( 'administrator', (array) $u->roles, true ) ) {
			return __( 'Administraator', 'sasipea-broneering' );
		}
		return user_can( $u, 'sb_manage_bookings' ) ? __( 'Juhendaja', 'sasipea-broneering' ) : __( 'Juuksuriõpilane', 'sasipea-broneering' );
	}

	/** @return array{0:string,1:string} [ klass, tekst ] */
	private static function account_state( ?\WP_User $u ): array {
		if ( ! $u ) {
			return array( 'is-none', __( 'Konto puudub', 'sasipea-broneering' ) );
		}
		if ( Users::is_disabled( (int) $u->ID ) ) {
			return array( 'is-off', __( 'Peatatud', 'sasipea-broneering' ) );
		}
		if ( get_user_meta( $u->ID, Users::NO_INVITE, true ) ) {
			return array( 'is-wait', __( 'Kutse saatmata', 'sasipea-broneering' ) );
		}
		$invited = (int) get_user_meta( $u->ID, Users::INVITED, true );
		if ( $invited ) {
			/* translators: %s: date */
			return array( 'is-wait', sprintf( __( 'Kutse saadetud %s', 'sasipea-broneering' ), wp_date( 'd.m.Y', $invited, Settings::tz() ) ) );
		}
		return array( 'is-on', __( 'Aktiivne', 'sasipea-broneering' ) );
	}

	/**
	 * Palgalehed kuude kaupa, uuemad eespool. Jooksev kuu on alati sees, varasemad ainult siis, kui seal midagi on.
	 *
	 * @param bool $with_pay kas näidata tasu teenustelt ja müügilt (juuksuriõpilasele ainult siis, kui seadetes lubatud)
	 * @return list<array{ym:string, title:string, summary:?array, extra:array, total:int}>
	 */
	public static function payslips( array $person, bool $with_pay, int $months = 12 ): array {
		$staff = $person['staff'];
		$uid   = $person['user'] ? (int) $person['user']->ID : 0;
		$first = ( new \DateTimeImmutable( 'first day of this month', Settings::tz() ) )->setTime( 0, 0 );
		$out   = array();
		for ( $i = 0; $i < $months; $i++ ) {
			$d       = $first->modify( "-$i month" );
			$ym      = $d->format( 'Y-m' );
			$summary = null;
			if ( $staff && $with_pay ) {
				$data    = Repo::payroll_data( $ym )[ (int) $staff['id'] ] ?? array( 'services' => array(), 'sales' => array() );
				$summary = Payroll::summarize( $staff['pay'], array_map( 'intval', array_column( $data['services'], 'price_cents' ) ), $data['sales'] );
			}
			$extra = array();
			if ( $uid ) {
				try {
					$extra = self::clean_extra( apply_filters( 'sasipea_pay_extra', array(), $uid, $ym ) );
				} catch ( \Throwable $e ) {
					$extra = array(); // teise plugina viga ei tohi kaarti maha võtta
				}
			}
			$busy = $extra || ( $summary && ( $summary['total_turnover'] || $summary['total_pay'] || $summary['service']['count'] ) );
			if ( 0 === $i || $busy ) {
				$out[] = array(
					'ym'      => $ym,
					'title'   => ucfirst( Format::months()[ (int) $d->format( 'n' ) ] ) . ' ' . $d->format( 'Y' ),
					'summary' => $summary,
					'extra'   => $extra,
					'total'   => self::slip_total( $summary, $extra ),
				);
			}
		}
		return $out;
	}

	/* ================= Vaated ================= */

	private static function css(): void {
		echo '<style>
.sb-prof{max-width:1040px}
.sb-prof-head{display:flex;gap:18px;align-items:center;margin:6px 0 20px;flex-wrap:wrap}
.sb-prof-photo{width:84px;height:84px;border-radius:50%;object-fit:cover;background:#f1efe9;display:flex;align-items:center;justify-content:center;font-size:32px;font-weight:600;color:#6b6457;flex:none}
.sb-prof-head h1{margin:0 0 4px}
.sb-prof-sub{margin:0;color:#5c5f66}
.sb-prof-state{display:inline-block;padding:2px 10px;border-radius:999px;white-space:nowrap;font-size:13px;font-weight:600;vertical-align:middle}
.sb-prof-state.is-on{background:#e3f4ea;color:#0f5c30}.sb-prof-state.is-off{background:#fbe9e9;color:#8a1f1f}.sb-prof-state.is-wait{background:#fcf3e6;color:#6b4300}.sb-prof-state.is-none{background:#eef0f2;color:#3c434a}
.sb-prof-body{display:grid;grid-template-columns:230px minmax(0,1fr);gap:26px;align-items:start}
.sb-prof-tabs{display:flex;flex-direction:column;gap:2px;margin:10px 0 0;padding:0;list-style:none}
.sb-prof-tabs a{display:block;padding:10px 14px;border-radius:10px;text-decoration:none;color:inherit}
.sb-prof-tabs a:hover{background:rgba(0,0,0,.04)}
.sb-prof-tabs a.is-current{background:#1d1d1f;color:#fff;font-weight:600}
.sb-prof .form-table input[type=text],.sb-prof .form-table input[type=tel],.sb-prof .form-table input[type=email],.sb-prof .form-table textarea{width:100%;max-width:420px}
.sb-prof .sb-prof-ro{color:#5c5f66}
.sb-prof td.num,.sb-prof th.num{text-align:right;white-space:nowrap}
.sb-prof-slip-sub{display:block;font-size:12px;color:#5c5f66}
.sb-prof-list td{vertical-align:middle}
.sb-prof-list .sb-prof-photo{width:40px;height:40px;font-size:16px;display:inline-flex;vertical-align:middle;margin-right:10px}
.sb-prof-list a.sb-prof-name{font-weight:600;text-decoration:none}
.sb-prof-chip{display:inline-block;padding:2px 10px;margin:1px 2px 1px 0;border-radius:999px;background:#f1efe9;color:#3c3a34;font-size:13px;white-space:nowrap}
.sb-prof-h2{margin:30px 0 8px;padding-top:18px;border-top:1px solid #e3e1da;font-size:17px}
.sb-prof-pane>.sb-prof-h2:first-child{margin-top:0;padding-top:0;border-top:0}
.sb-prof-ext form{margin:0 0 10px}
.sb-prof-list .widefat{margin-top:10px}.sb-prof-list .widefat td:first-child{min-width:210px}.sb-prof-add{margin-left:10px;vertical-align:middle}.sb-prof fieldset{border:0;padding:0;margin:0}
.sb-kiosk{margin-top:36px;padding-top:8px;border-top:1px solid #dcdcde}.sb-kiosk h3{margin-top:22px}
@media (max-width:820px){.sb-prof-body{grid-template-columns:minmax(0,1fr);gap:8px}.sb-prof-tabs{flex-direction:row;overflow-x:auto;gap:6px;padding-bottom:6px;margin-top:0}.sb-prof-tabs a{white-space:nowrap;background:rgba(0,0,0,.04)}}
</style>';
	}

	private static function avatar( array $person ): string {
		$url = self::photo_url( $person );
		if ( '' !== $url ) {
			return '<img class="sb-prof-photo" src="' . esc_url( $url ) . '" alt="" width="84" height="84">';
		}
		return '<span class="sb-prof-photo" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $person['name'], 0, 1 ) ) ) . '</span>';
	}

	/** Vaade "Minu profiil". */
	public static function page_mine(): void {
		$person = self::mine();
		if ( ! $person ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Minu profiil', 'sasipea-broneering' ) . '</h1><p>' . esc_html__( 'Profiili ei leitud.', 'sasipea-broneering' ) . '</p></div>';
			return;
		}
		self::card( $person, 'sb-profile' );
	}

	/**
	 * Rollide märgid nimekirjas: juuksuriõpilane, töölaua roll ja teiste pluginate rollid.
	 *
	 * @param string[] $extra teiste pluginate sildid
	 * @return string[]
	 */
	public static function role_chips( array $person, array $extra = array() ): array {
		$out = array();
		if ( $person['staff'] ) {
			$out[] = __( 'Juuksuriõpilane', 'sasipea-broneering' );
		}
		$u = $person['user'];
		if ( $u ) {
			$role = Users::managed_role( (array) $u->roles );
			if ( in_array( 'administrator', (array) $u->roles, true ) ) {
				$out[] = __( 'Administraator', 'sasipea-broneering' );
			} elseif ( $role && Roles::PRAKTIKANT !== $role ) {
				$out[] = Users::roles()[ $role ];
			} elseif ( ! $role && user_can( $u, 'sb_manage_bookings' ) ) {
				$out[] = __( 'Juhendaja', 'sasipea-broneering' );
			}
		}
		return array_values( array_unique( array_merge( $out, $extra ) ) );
	}

	/** Teiste Sasipea pluginate inimesed (nt lisatööde töötajad). Teise plugina viga ei tohi lehte maha võtta. */
	private static function ext_people(): array {
		try {
			return self::clean_people( apply_filters( 'sasipea_people', array() ) );
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/** Teiste pluginate rollid, mida saab uuele meeskonnaliikmele kohe anda: võti => nimi. */
	private static function ext_roles(): array {
		try {
			$rows = apply_filters( 'sasipea_person_roles', array() );
		} catch ( \Throwable $e ) {
			return array();
		}
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $k => $label ) {
			if ( is_string( $label ) && '' !== trim( $label ) && '' !== sanitize_key( (string) $k ) ) {
				$out[ sanitize_key( (string) $k ) ] = trim( $label );
			}
		}
		return $out;
	}

	/** Teated, mis tulevad teise plugina vormist tagasi (sasipea_ok / sasipea_viga) või kutse saatmisest. */
	private static function notices(): void {
		Admin::notice();
		// phpcs:disable WordPress.Security.NonceVerification
		if ( isset( $_GET['sb_invited'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Kutse saadetud.', 'sasipea-broneering' ) . '</p></div>';
		}
		foreach ( array( 'sasipea_ok' => 'notice-success is-dismissible', 'sasipea_viga' => 'notice-error' ) as $k => $cls ) {
			if ( isset( $_GET[ $k ] ) && is_string( $_GET[ $k ] ) && '' !== $_GET[ $k ] ) {
				echo '<div class="notice ' . esc_attr( $cls ) . '"><p>' . esc_html( mb_substr( sanitize_text_field( wp_unslash( $_GET[ $k ] ) ), 0, 300 ) ) . '</p></div>';
			}
		}
		// phpcs:enable
	}

	/** Vaade "Meeskond" (omanik): kõik inimesed ühes nimekirjas või ühe inimese kaart. */
	public static function page_people(): void {
		if ( ! current_user_can( 'sb_manage_settings' ) ) {
			wp_die( esc_html__( 'Sul pole selleks õigust.', 'sasipea-broneering' ), 403 );
		}
		$key = isset( $_GET['p'] ) ? sanitize_key( wp_unslash( $_GET['p'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' !== $key ) {
			$person = self::person( $key );
			if ( $person ) {
				self::card( $person, 'sb-people&p=' . $person['key'] );
				return;
			}
		}
		self::css();
		echo '<div class="wrap sb-prof sb-prof-list"><h1 class="wp-heading-inline">' . esc_html__( 'Meeskond', 'sasipea-broneering' ) . '</h1> <a class="button sb-prof-add" href="#sb-lisa">' . esc_html__( 'Lisa meeskonnaliige', 'sasipea-broneering' ) . '</a><hr class="wp-header-end">';
		self::notices();
		echo '<p>' . esc_html__( 'Kõik inimesed ühes kohas: juuksuriõpilased, juhendajad, omanikud ja lisatööde tegijad. Ava kaart, et muuta põhiandmeid, rolle ja kontot, broneerimise seadeid ning näha palga andmeid ja palgalehti.', 'sasipea-broneering' ) . '</p>';

		$people = array();
		$seen   = array();
		foreach ( Repo::staff_list( false ) as $s ) {
			$p = self::person( 's' . $s['id'] );
			if ( $p ) {
				$people[] = $p;
				if ( $p['user'] ) {
					$seen[ (int) $p['user']->ID ] = true;
				}
			}
		}
		$accounts = get_users(
			array(
				'role__in' => array_merge( array_keys( Users::roles() ), array( 'administrator' ), Roles::juhendaja_roles() ),
				'orderby'  => 'display_name',
				'number'   => 500,
			)
		);
		foreach ( $accounts as $u ) {
			if ( isset( $seen[ (int) $u->ID ] ) ) {
				continue;
			}
			$p = self::person( 'u' . (int) $u->ID );
			if ( $p ) {
				$people[]             = $p;
				$seen[ (int) $u->ID ] = true;
			}
		}
		// Teiste pluginate inimesed: sama konto läheb samale reale, ülejäänud lisatakse nimekirja lõppu.
		$labels = array();
		$loose  = array();
		foreach ( self::ext_people() as $x ) {
			$uid = $x['user_id'];
			if ( $uid && ! isset( $seen[ $uid ] ) ) {
				$p = self::person( 'u' . $uid );
				if ( $p ) {
					$people[]     = $p;
					$seen[ $uid ] = true;
				}
			}
			if ( $uid && isset( $seen[ $uid ] ) ) {
				$labels[ $uid ][] = $x['label'] . ( $x['active'] ? '' : ' (' . __( 'mitteaktiivne', 'sasipea-broneering' ) . ')' );
			} else {
				$loose[] = $x;
			}
		}

		$chip = static fn( string $t ): string => '<span class="sb-prof-chip">' . esc_html( $t ) . '</span>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Nimi', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Rollid', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Telefon', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'E-post', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Konto', 'sasipea-broneering' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $people as $p ) {
			$url          = Admin::url( 'sb-people&p=' . $p['key'] );
			[ $cls, $st ] = self::account_state( $p['user'] );
			$chips        = self::role_chips( $p, $p['user'] ? ( $labels[ (int) $p['user']->ID ] ?? array() ) : array() );
			$off          = $p['staff'] && ! $p['staff']['active'] ? ' <em>(' . esc_html__( 'ei ole broneeritav', 'sasipea-broneering' ) . ')</em>' : '';
			echo '<tr><td>' . self::avatar( $p ) . '<a class="sb-prof-name" href="' . esc_url( $url ) . '">' . esc_html( $p['name'] ) . '</a>' . $off . '</td><td>' . implode( ' ', array_map( $chip, $chips ) ) . '</td><td>' . esc_html( $p['profile']['phone'] ) . '</td><td>' . esc_html( $p['profile']['email'] ) . '</td><td><span class="sb-prof-state ' . esc_attr( $cls ) . '">' . esc_html( $st ) . '</span></td><td><a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html__( 'Ava kaart', 'sasipea-broneering' ) . '</a></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- avatar(), $chip ja $off on escape'itud.
		}
		foreach ( $loose as $x ) {
			// Inimene, kellel ei ole veel kontot: tema andmed on teise plugina lehel.
			$none = self::account_state( null );
			echo '<tr><td><span class="sb-prof-photo" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $x['name'], 0, 1 ) ) ) . '</span><strong>' . esc_html( $x['name'] ) . '</strong></td><td>' . $chip( $x['label'] . ( $x['active'] ? '' : ' (' . __( 'mitteaktiivne', 'sasipea-broneering' ) . ')' ) ) . '</td><td></td><td>' . esc_html( $x['email'] ) . '</td><td><span class="sb-prof-state ' . esc_attr( $none[0] ) . '">' . esc_html( $none[1] ) . '</span></td><td>' . ( '' !== $x['url'] ? '<a class="button button-small" href="' . esc_url( $x['url'] ) . '">' . esc_html__( 'Ava', 'sasipea-broneering' ) . '</a>' : '' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $chip escape'ib.
		}
		echo '</tbody></table>';

		self::add_form();
		Kiosk::section();
		echo '</div>';
	}

	private static function add_form(): void {
		echo '<h2 id="sb-lisa" class="sb-prof-h2">' . esc_html__( 'Lisa meeskonnaliige', 'sasipea-broneering' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" autocomplete="off">';
		wp_nonce_field( 'sb_profile_add' );
		echo '<input type="hidden" name="action" value="sb_profile_add"><table class="form-table"><tbody>';
		echo '<tr><th><label for="sb-add-name">' . esc_html__( 'Nimi', 'sasipea-broneering' ) . '</label></th><td><input id="sb-add-name" name="name" type="text" required maxlength="190" placeholder="' . esc_attr__( 'Ees- ja perekonnanimi', 'sasipea-broneering' ) . '"></td></tr>';
		echo '<tr><th><label for="sb-add-email">' . esc_html__( 'E-post', 'sasipea-broneering' ) . '</label></th><td><input id="sb-add-email" name="email" type="email" maxlength="190"><p class="description">' . esc_html__( 'Sellega logib ta sisse. Võib jääda tühjaks ainult siis, kui lisad juuksuriõpilase ilma kontota.', 'sasipea-broneering' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Rollid', 'sasipea-broneering' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Rollid', 'sasipea-broneering' ) . '</legend>';
		$box = static function ( string $name, string $label, string $desc, string $value = '1' ): void {
			echo '<p><label><input type="checkbox" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"> <strong>' . esc_html( $label ) . '</strong></label>' . ( '' !== $desc ? '<br><span class="description">' . esc_html( $desc ) . '</span>' : '' ) . '</p>';
		};
		$box( 'is_staff', __( 'Juuksuriõpilane', 'sasipea-broneering' ), __( 'Kliendid saavad tema juurde aega broneerida. Lisatakse mitteaktiivsena: taseme, teenused ja tasumäärad sead kaardil ja märgid ta siis aktiivseks.', 'sasipea-broneering' ) );
		$box( 'is_juhendaja', __( 'Juhendaja', 'sasipea-broneering' ), __( 'Näeb kõiki broneeringuid, kassat, kliente ja töögraafikut.', 'sasipea-broneering' ) );
		$box( 'is_omanik', __( 'Omanik', 'sasipea-broneering' ), __( 'Kõik õigused: ka seaded, meeskond, tasud ja palgalehed.', 'sasipea-broneering' ) );
		$box( 'is_sotsiaal', __( 'Sotsiaalmeedia', 'sasipea-broneering' ), __( 'Näeb ainult vaadet Sotsiaalmeedia: postituste kalender, piltide ja videote üleslaadimine. Broneeringuid, kassat ega kliente ei näe.', 'sasipea-broneering' ) );
		foreach ( self::ext_roles() as $k => $label ) {
			$box( 'ext[]', $label, '', $k );
		}
		echo '</fieldset></td></tr>';
		echo '<tr><th>' . esc_html__( 'Konto', 'sasipea-broneering' ) . '</th><td><p><label><input type="checkbox" name="account" value="1" checked> ' . esc_html__( 'Loo sisselogimise konto', 'sasipea-broneering' ) . '</label></p><p><label><input type="checkbox" name="invite" value="1"> ' . esc_html__( 'Saada kutse e-kiri kohe', 'sasipea-broneering' ) . '</label></p><p class="description">' . esc_html__( 'Ilma linnukeseta kirja välja ei lähe. Kutse saad saata ka hiljem inimese kaardilt.', 'sasipea-broneering' ) . '</p></td></tr>';
		echo '</tbody></table><p class="submit"><button class="button button-primary" type="submit">' . esc_html__( 'Lisa meeskonnaliige', 'sasipea-broneering' ) . '</button></p></form>';
	}

	/** Ühe inimese kaart. $page on Admin::url() võti, kuhu vahelehed ja salvestamine tagasi viivad. */
	private static function card( array $person, string $page ): void {
		if ( ! self::can_open( $person ) ) {
			wp_die( esc_html__( 'Sul pole selleks õigust.', 'sasipea-broneering' ), 403 );
		}
		$owner = current_user_can( 'sb_manage_settings' );
		$self  = $person['user'] && (int) $person['user']->ID === get_current_user_id();
		$list  = str_starts_with( $page, 'sb-people' );
		$names = self::tabs();
		$tabs  = self::card_tabs( $owner && $list, (bool) $person['staff'] );
		$tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'pohiandmed'; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'konto' === $tab ) {
			$tab = 'rollid'; // vana nimi (kuni 0.26)
		}
		if ( ! in_array( $tab, $tabs, true ) ) {
			$tab = 'pohiandmed';
		}
		$pr           = $person['profile'];
		[ $cls, $st ] = self::account_state( $person['user'] );
		$job          = '' !== $pr['job_title'] ? $pr['job_title'] : self::role_label( $person );

		self::css();
		echo '<div class="wrap sb-prof">';
		if ( $list ) {
			echo '<p><a href="' . esc_url( Admin::url( 'sb-people' ) ) . '">‹ ' . esc_html__( 'Kogu meeskond', 'sasipea-broneering' ) . '</a></p>';
		}
		echo '<div class="sb-prof-head">' . self::avatar( $person ) . '<div><h1>' . esc_html( $list ? $person['name'] : __( 'Minu profiil', 'sasipea-broneering' ) ) . '</h1><p class="sb-prof-sub">' . esc_html( ( $list ? '' : $person['name'] . ' · ' ) . $job ) . ' <span class="sb-prof-state ' . esc_attr( $cls ) . '">' . esc_html( $st ) . '</span></p></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- avatar() escape'ib ise.
		self::notices();

		echo '<div class="sb-prof-body"><ul class="sb-prof-tabs">';
		foreach ( $tabs as $k ) {
			$label = 'rollid' === $k && ! ( $owner && $list ) ? __( 'Konto', 'sasipea-broneering' ) : $names[ $k ];
			echo '<li><a href="' . esc_url( Admin::url( $page . '&tab=' . $k ) ) . '"' . ( $k === $tab ? ' class="is-current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a></li>';
		}
		echo '</ul><div class="sb-prof-pane">';
		switch ( $tab ) {
			case 'rollid':
				if ( $owner && $list ) {
					self::tab_roles( $person, $page );
				} else {
					self::tab_account( $person, $self );
				}
				break;
			case 'broneerimine':
				self::tab_booking( $person );
				break;
			case 'broneeringud':
				self::tab_bookings( $person );
				break;
			case 'palk':
				self::tab_pay( $person, $owner, $page );
				break;
			case 'palgalehed':
				self::tab_slips( $person, $owner );
				break;
			default:
				self::tab_basic( $person, $owner, $page );
		}
		echo '</div></div></div>';
	}

	private static function tab_basic( array $person, bool $owner, string $page ): void {
		$pr  = $person['profile'];
		$row = static function ( string $id, string $label, string $html, string $desc = '' ): void {
			echo '<tr><th><label for="sb-pf-' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>' . $html . ( '' !== $desc ? '<p class="description">' . esc_html( $desc ) . '</p>' : '' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $html on allpool escape'itud.
		};
		$in = static fn( string $id, string $value, string $type = 'text', string $extra = '' ): string => '<input id="sb-pf-' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" type="' . esc_attr( $type ) . '" value="' . esc_attr( $value ) . '" ' . $extra . '>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data" autocomplete="off">';
		wp_nonce_field( 'sb_profile_save' );
		echo '<input type="hidden" name="action" value="sb_profile_save"><input type="hidden" name="p" value="' . esc_attr( $person['key'] ) . '"><input type="hidden" name="back" value="' . esc_attr( $page ) . '">';
		echo '<table class="form-table"><tbody>';
		$row( 'first_name', __( 'Eesnimi', 'sasipea-broneering' ), $in( 'first_name', $pr['first_name'], 'text', 'required maxlength="100"' ), $person['staff'] ? __( 'Klientidele näidatakse broneerimisel ainult eesnime.', 'sasipea-broneering' ) : '' );
		$row( 'last_name', __( 'Perekonnanimi', 'sasipea-broneering' ), $in( 'last_name', $pr['last_name'], 'text', 'maxlength="100"' ) );
		$row( 'phone', __( 'Telefon', 'sasipea-broneering' ), $in( 'phone', $pr['phone'], 'tel', 'maxlength="40"' ) );
		$row( 'birthday', __( 'Sünnipäev', 'sasipea-broneering' ), $in( 'birthday', $pr['birthday'], 'date' ) );
		if ( $person['user'] ) {
			$row( 'email', __( 'E-post', 'sasipea-broneering' ), '<span id="sb-pf-email" class="sb-prof-ro">' . esc_html( $pr['email'] ) . '</span>', $owner ? __( 'See on sisselogimise aadress. Muuda seda vahelehel Rollid ja konto.', 'sasipea-broneering' ) : __( 'See on sisselogimise aadress. Seda saab muuta salongi omanik.', 'sasipea-broneering' ) );
		} elseif ( $owner ) {
			$row( 'email', __( 'E-post', 'sasipea-broneering' ), $in( 'email', $pr['email'], 'email', 'maxlength="190"' ) );
		}
		$row( 'address', __( 'Aadress', 'sasipea-broneering' ), $in( 'address', $pr['address'], 'text', 'maxlength="255"' ) );
		$row( 'id_code', __( 'Isikukood', 'sasipea-broneering' ), $in( 'id_code', $pr['id_code'], 'text', 'maxlength="20" inputmode="numeric"' ), __( 'Näed ainult sina ja salongi omanik.', 'sasipea-broneering' ) );
		$row( 'iban', __( 'Pangakonto', 'sasipea-broneering' ), $in( 'iban', $pr['iban'], 'text', 'maxlength="42" autocapitalize="characters" placeholder="EE…"' ), __( 'Konto number (IBAN), kuhu tasu kantakse. Näed ainult sina ja salongi omanik.', 'sasipea-broneering' ) );
		if ( $owner ) {
			$row( 'job_title', __( 'Amet', 'sasipea-broneering' ), $in( 'job_title', $pr['job_title'], 'text', 'maxlength="100" list="sb-pf-jobs" placeholder="' . esc_attr( self::role_label( $person ) ) . '"' ) . '<datalist id="sb-pf-jobs"><option value="' . esc_attr__( 'Juuksuriõpilane', 'sasipea-broneering' ) . '"><option value="' . esc_attr__( 'Juhendaja', 'sasipea-broneering' ) . '"><option value="' . esc_attr__( 'Administraator', 'sasipea-broneering' ) . '"></datalist>' );
			echo '<tr><th>' . esc_html__( 'Tööleping', 'sasipea-broneering' ) . '</th><td><label>' . esc_html__( 'alates', 'sasipea-broneering' ) . ' <input name="contract_from" type="date" value="' . esc_attr( $pr['contract_from'] ) . '"></label> &nbsp; <label>' . esc_html__( 'kuni', 'sasipea-broneering' ) . ' <input name="contract_to" type="date" value="' . esc_attr( $pr['contract_to'] ) . '"></label><p class="description">' . esc_html__( 'Tähtajatu lepingu puhul jäta lõpp tühjaks.', 'sasipea-broneering' ) . '</p></td></tr>';
			$row( 'notes', __( 'Lisainfo', 'sasipea-broneering' ), '<textarea id="sb-pf-notes" name="notes" rows="4" maxlength="2000">' . esc_textarea( $pr['notes'] ) . '</textarea>', __( 'Näeb ainult omanik.', 'sasipea-broneering' ) );
		} else {
			if ( '' !== $pr['job_title'] ) {
				echo '<tr><th>' . esc_html__( 'Amet', 'sasipea-broneering' ) . '</th><td class="sb-prof-ro">' . esc_html( $pr['job_title'] ) . '</td></tr>';
			}
			if ( '' !== $pr['contract_from'] || '' !== $pr['contract_to'] ) {
				echo '<tr><th>' . esc_html__( 'Tööleping', 'sasipea-broneering' ) . '</th><td class="sb-prof-ro">' . esc_html( self::contract_label( $pr ) ) . '</td></tr>';
			}
		}
		$has = '' !== self::photo_url( $person );
		echo '<tr><th><label for="sb-pf-photo">' . esc_html__( 'Pilt', 'sasipea-broneering' ) . '</label></th><td><input id="sb-pf-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp">';
		if ( $has ) {
			echo '<p><label><input type="checkbox" name="photo_remove" value="1"> ' . esc_html__( 'Eemalda praegune pilt', 'sasipea-broneering' ) . '</label></p>';
		}
		echo '<p class="description">' . esc_html( $person['staff'] ? __( 'JPG, PNG või WebP, kuni 8 MB. Pilti näevad ka kliendid broneerimisel.', 'sasipea-broneering' ) : __( 'JPG, PNG või WebP, kuni 8 MB.', 'sasipea-broneering' ) ) . '</p></td></tr>';
		echo '</tbody></table><p class="submit"><button class="button button-primary" type="submit">' . esc_html__( 'Salvesta', 'sasipea-broneering' ) . '</button></p></form>';
	}

	private static function date_label( string $ymd ): string {
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', $ymd );
		return $d ? $d->format( 'd.m.Y' ) : '';
	}

	private static function contract_label( array $pr ): string {
		if ( '' === $pr['contract_from'] && '' === $pr['contract_to'] ) {
			return __( 'sisestamata', 'sasipea-broneering' );
		}
		$from = '' !== $pr['contract_from'] ? self::date_label( $pr['contract_from'] ) : '…';
		return $from . ' – ' . ( '' !== $pr['contract_to'] ? self::date_label( $pr['contract_to'] ) : __( 'tähtajatu', 'sasipea-broneering' ) );
	}

	/** Enda konto andmed (ainult vaatamiseks; parooli muudab lehel Minu konto). */
	private static function tab_account( array $person, bool $self ): void {
		$u = $person['user'];
		if ( ! $u ) {
			echo '<p>' . esc_html__( 'Kasutajakontot ei ole.', 'sasipea-broneering' ) . '</p>';
			return;
		}
		[ $cls, $st ] = self::account_state( $u );
		echo '<table class="form-table"><tbody>';
		echo '<tr><th>' . esc_html__( 'Kasutajanimi', 'sasipea-broneering' ) . '</th><td>' . esc_html( $u->user_login ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'E-post', 'sasipea-broneering' ) . '</th><td>' . esc_html( $u->user_email ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Roll', 'sasipea-broneering' ) . '</th><td>' . esc_html( implode( ', ', self::role_chips( $person ) ) ?: self::role_label( $person ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Seis', 'sasipea-broneering' ) . '</th><td><span class="sb-prof-state ' . esc_attr( $cls ) . '">' . esc_html( $st ) . '</span></td></tr>';
		echo '</tbody></table>';
		if ( $self && Admin::$front ) {
			echo '<p><a class="button" href="' . esc_url( Dashboard::url( 'konto' ) ) . '">' . esc_html__( 'Muuda parooli', 'sasipea-broneering' ) . '</a></p>';
		}
	}

	/** Vormi algus töölaua konto toimingutele (Users::handle_*); pärast salvestamist tullakse samale kaardile tagasi. */
	private static function account_form( string $action, array $person, array $hidden = array() ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 8px 8px 0">';
		wp_nonce_field( $action );
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="back_p" value="' . esc_attr( $person['key'] ) . '">';
		foreach ( $hidden as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $v ) . '">';
		}
	}

	/** Rolli valik: juuksuriõpilase rolli saab ainult see, kes on broneeritav. */
	private static function role_select( bool $has_staff, string $current, bool $locked = false ): string {
		$out = '<select id="sb-acc-role" name="role"' . ( $locked ? ' disabled' : '' ) . '>';
		foreach ( Users::roles() as $r => $label ) {
			if ( Roles::PRAKTIKANT === $r && ! $has_staff && $r !== $current ) {
				continue;
			}
			$out .= '<option value="' . esc_attr( $r ) . '"' . selected( $r, $current, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $out . '</select>' . ( $locked ? '<input type="hidden" name="role" value="' . esc_attr( $current ) . '">' : '' );
	}

	/** Omaniku vaade: kõik rollid ja konto ühel lehel. */
	private static function tab_roles( array $person, string $page ): void {
		$u     = $person['user'];
		$staff = $person['staff'];
		$sid   = $staff ? (int) $staff['id'] : 0;
		$me    = get_current_user_id();

		// --- Juuksuriõpilane ---
		echo '<h2 class="sb-prof-h2">' . esc_html__( 'Juuksuriõpilane', 'sasipea-broneering' ) . '</h2>';
		if ( $staff ) {
			$terms = Admin::terms_label( Pricing::terms( $staff, (array) Settings::get()['levels'] ) );
			echo '<p><span class="sb-prof-state ' . ( $staff['active'] ? 'is-on' : 'is-off' ) . '">' . esc_html( $staff['active'] ? __( 'Broneeritav', 'sasipea-broneering' ) : __( 'Ei ole broneeritav', 'sasipea-broneering' ) ) . '</span> ' . esc_html( $terms ) . '</p>';
			if ( ! $staff['active'] ) {
				echo '<p class="description">' . esc_html__( 'Kliendid teda broneerimisel veel ei näe. Vaata tase, teenused ja tasumäärad üle ning märgi ta seal aktiivseks.', 'sasipea-broneering' ) . '</p>';
			}
			echo '<p><a class="button" href="' . esc_url( Admin::url( $page . '&tab=broneerimine' ) ) . '">' . esc_html__( 'Tase, teenused, tasumäärad ja nädalapõhi', 'sasipea-broneering' ) . '</a></p>';
		} else {
			echo '<p>' . esc_html__( 'Ei ole juuksuriõpilane: kliendid tema juurde aega broneerida ei saa.', 'sasipea-broneering' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'sb_profile_staff' );
			echo '<input type="hidden" name="action" value="sb_profile_staff"><input type="hidden" name="p" value="' . esc_attr( $person['key'] ) . '"><button class="button" type="submit">' . esc_html__( 'Tee juuksuriõpilaseks', 'sasipea-broneering' ) . '</button><p class="description">' . esc_html__( 'Ta lisatakse mitteaktiivsena: kliendid näevad teda alles siis, kui oled seaded üle vaadanud ja märkinud ta aktiivseks.', 'sasipea-broneering' ) . '</p></form>';
		}

		// --- Töölaua konto ---
		echo '<h2 class="sb-prof-h2">' . esc_html__( 'Töölaua konto', 'sasipea-broneering' ) . '</h2>';
		$invite_box = '<p><label><input type="checkbox" name="invite" value="1"> ' . esc_html__( 'Saada kutse e-kiri kohe', 'sasipea-broneering' ) . '</label></p>';
		if ( ! $u ) {
			echo '<p>' . esc_html__( 'Kontot ei ole, seega ta sisse logida ega oma profiili muuta ei saa.', 'sasipea-broneering' ) . '</p>';
			self::account_form( 'sb_user_save', $person, array( 'id' => 0, 'name' => $person['name'], 'staff_id' => $sid ) );
			echo '<table class="form-table"><tbody><tr><th><label for="sb-acc-email">' . esc_html__( 'E-post', 'sasipea-broneering' ) . '</label></th><td><input id="sb-acc-email" name="email" type="email" required maxlength="190" value="' . esc_attr( $person['profile']['email'] ) . '"></td></tr>';
			echo '<tr><th><label for="sb-acc-role">' . esc_html__( 'Roll', 'sasipea-broneering' ) . '</label></th><td>' . self::role_select( (bool) $staff, Roles::PRAKTIKANT ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<tr><th>' . esc_html__( 'Kutse', 'sasipea-broneering' ) . '</th><td>' . $invite_box . '<p class="description">' . esc_html__( 'Ilma linnukeseta kirja välja ei lähe. Kutse saad saata ka hiljem siit samast.', 'sasipea-broneering' ) . '</p></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '</tbody></table><p><button class="button button-primary" type="submit">' . esc_html__( 'Loo konto', 'sasipea-broneering' ) . '</button></p></form>';
		} elseif ( in_array( 'administrator', (array) $u->roles, true ) ) {
			echo '<p>' . esc_html( sprintf( /* translators: %s: e-mail */ __( 'Administraator (%s). Seda kontot hallatakse WordPressis.', 'sasipea-broneering' ), $u->user_email ) ) . '</p>';
		} elseif ( null === Users::managed_role( (array) $u->roles ) ) {
			// Konto on olemas teise plugina kaudu (nt lisatööde töötaja); salongi töölauale saab ligipääsu juurde anda.
			echo '<p>' . esc_html( sprintf( /* translators: %s: e-mail */ __( 'Konto on olemas (%s), aga salongi töölauale ligipääsu ei ole.', 'sasipea-broneering' ), $u->user_email ) ) . '</p>';
			self::account_form( 'sb_user_save', $person, array( 'id' => 0, 'name' => $person['name'], 'email' => $u->user_email, 'staff_id' => $sid ) );
			echo '<p><label for="sb-acc-role">' . esc_html__( 'Roll', 'sasipea-broneering' ) . '</label> ' . self::role_select( (bool) $staff, $staff ? Roles::PRAKTIKANT : Roles::JUHENDAJA ) . ' <button class="button" type="submit">' . esc_html__( 'Anna ligipääs töölauale', 'sasipea-broneering' ) . '</button></p><p class="description">' . esc_html__( 'Ta logib sisse sama e-posti ja parooliga nagu seni.', 'sasipea-broneering' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
		} else {
			$uid          = (int) $u->ID;
			$off          = Users::is_disabled( $uid );
			[ $cls, $st ] = self::account_state( $u );
			$never        = (bool) get_user_meta( $uid, Users::NO_INVITE, true );
			self::account_form( 'sb_user_save', $person, array( 'id' => $uid, 'name' => $u->display_name, 'staff_id' => $sid ) );
			echo '<table class="form-table"><tbody><tr><th>' . esc_html__( 'Kasutajanimi', 'sasipea-broneering' ) . '</th><td>' . esc_html( $u->user_login ) . ' <span class="sb-prof-state ' . esc_attr( $cls ) . '">' . esc_html( $st ) . '</span></td></tr>';
			echo '<tr><th><label for="sb-acc-email">' . esc_html__( 'E-post', 'sasipea-broneering' ) . '</label></th><td><input id="sb-acc-email" name="email" type="email" required maxlength="190" value="' . esc_attr( $u->user_email ) . '"><p class="description">' . esc_html__( 'Sisselogimise aadress.', 'sasipea-broneering' ) . '</p></td></tr>';
			echo '<tr><th><label for="sb-acc-role">' . esc_html__( 'Roll', 'sasipea-broneering' ) . '</label></th><td>' . self::role_select( (bool) $staff, (string) Users::managed_role( (array) $u->roles ), $uid === $me ) . ( $uid === $me ? '<p class="description">' . esc_html__( 'Enda rolli muuta ei saa.', 'sasipea-broneering' ) . '</p>' : '' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '</tbody></table><p><button class="button button-primary" type="submit">' . esc_html__( 'Salvesta konto', 'sasipea-broneering' ) . '</button></p></form><div>';
			if ( ! $off ) {
				self::account_form( 'sb_user_invite', $person, array( 'id' => $uid ) );
				echo '<button class="button" type="submit">' . esc_html( $never ? __( 'Saada kutse', 'sasipea-broneering' ) : __( 'Saada parooli seadmise link', 'sasipea-broneering' ) ) . '</button></form>';
			}
			if ( $uid !== $me ) {
				self::account_form( 'sb_user_toggle', $person, array( 'id' => $uid ) );
				echo '<button class="button" type="submit">' . esc_html( $off ? __( 'Taasta konto', 'sasipea-broneering' ) : __( 'Peata konto', 'sasipea-broneering' ) ) . '</button></form>';
			}
			echo '</div><p class="description">' . esc_html__( 'Kutse on e-kiri lingiga, kust ta seab endale parooli (link kehtib 24 tundi). Peatatud konto ei saa sisse logida, andmed jäävad alles.', 'sasipea-broneering' ) . '</p>';
		}

		// --- Teiste Sasipea pluginate jaotised (nt Lisatööd) ---
		if ( $u ) {
			try {
				$sections = self::clean_sections(
					apply_filters(
						'sasipea_person_sections',
						array(),
						array(
							'user_id' => (int) $u->ID,
							'name'    => $person['name'],
							'email'   => (string) $u->user_email,
							'return'  => Admin::url( $page . '&tab=rollid' ),
						)
					)
				);
			} catch ( \Throwable $e ) {
				$sections = array();
			}
			foreach ( $sections as $s ) {
				echo '<h2 class="sb-prof-h2">' . esc_html( $s['title'] ) . '</h2><div class="sb-prof-ext">' . $s['html'] . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- teise Sasipea plugina enda vorm, mille see ise escape'ib.
			}
		}
	}

	/** Broneerimise seaded (ainult omanik): tase, soodustus, tasumäärad, nädalapõhi, teenused. */
	private static function tab_booking( array $person ): void {
		if ( ! $person['staff'] || ! current_user_can( 'sb_manage_settings' ) ) {
			return;
		}
		echo '<p class="description">' . esc_html__( 'Nime ja pilti muudad vahelehel Põhiandmed, kontot vahelehel Rollid ja konto.', 'sasipea-broneering' ) . '</p>';
		Admin::staff_form( $person['staff'] );
	}

	private static function tab_bookings( array $person ): void {
		if ( ! $person['staff'] ) {
			echo '<p>' . esc_html__( 'Sellel inimesel ei ole broneeritavat graafikut, seega broneeringuid pole.', 'sasipea-broneering' ) . '</p>';
			return;
		}
		$now  = time();
		$sid  = (int) $person['staff']['id'];
		$rows = array_values( array_filter( Repo::bookings_between( $now, $now + 90 * DAY_IN_SECONDS ), static fn( $b ) => (int) $b['staff_id'] === $sid && 'booked' === $b['status'] ) );
		/* translators: %d: number of bookings */
		echo '<p>' . esc_html( sprintf( _n( 'Järgmise 90 päeva sees on %d broneering.', 'Järgmise 90 päeva sees on %d broneeringut.', count( $rows ), 'sasipea-broneering' ), count( $rows ) ) ) . '</p>';
		if ( ! $rows ) {
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Kuupäev', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Kell', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Teenus', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Klient', 'sasipea-broneering' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $b ) {
			$s = Format::local( $b['start_utc'] );
			$e = Format::local( $b['end_utc'] );
			echo '<tr><td>' . esc_html( Format::days()[ (int) $s->format( 'N' ) ] . ', ' . $s->format( 'd.m.Y' ) ) . '</td><td>' . esc_html( $s->format( 'H:i' ) . '–' . $e->format( 'H:i' ) ) . '</td><td>' . esc_html( (string) $b['service_name'] ) . '</td><td>' . esc_html( trim( $b['first_name'] . ' ' . $b['last_name'] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/** Kas vaataja näeb selle inimese tasu teenustelt ja müügilt. */
	private static function sees_pay( bool $owner ): bool {
		return $owner || ! empty( Settings::get()['trainee_view']['pay'] );
	}

	private static function tab_pay( array $person, bool $owner, string $page ): void {
		$pr = $person['profile'];
		echo '<table class="form-table"><tbody>';
		echo '<tr><th>' . esc_html__( 'Pangakonto', 'sasipea-broneering' ) . '</th><td>' . ( '' !== $pr['iban'] ? esc_html( trim( chunk_split( $pr['iban'], 4, ' ' ) ) ) : '<span class="sb-prof-ro">' . esc_html__( 'sisestamata', 'sasipea-broneering' ) . '</span>' ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Isikukood', 'sasipea-broneering' ) . '</th><td>' . ( '' !== $pr['id_code'] ? esc_html( $pr['id_code'] ) : '<span class="sb-prof-ro">' . esc_html__( 'sisestamata', 'sasipea-broneering' ) . '</span>' ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Tööleping', 'sasipea-broneering' ) . '</th><td>' . esc_html( self::contract_label( $pr ) ) . '</td></tr>';
		if ( $person['staff'] && self::sees_pay( $owner ) ) {
			$pay   = $person['staff']['pay'];
			$lines = array(
				__( 'Teenustelt', 'sasipea-broneering' )        => Admin::rate_label( $pay['service'], __( 'teenus', 'sasipea-broneering' ) ),
				__( 'Materjali müügilt', 'sasipea-broneering' ) => Admin::rate_label( $pay['material'], __( 'rida', 'sasipea-broneering' ) ),
				__( 'Toodete müügilt', 'sasipea-broneering' )   => Admin::rate_label( $pay['product'], __( 'tk', 'sasipea-broneering' ) ),
			);
			echo '<tr><th>' . esc_html__( 'Tasumäärad', 'sasipea-broneering' ) . '</th><td>';
			foreach ( $lines as $label => $val ) {
				echo '<p>' . esc_html( $label ) . ': <strong>' . esc_html( $val ) . '</strong></p>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table><p><a class="button" href="' . esc_url( Admin::url( $page . '&tab=pohiandmed' ) ) . '">' . esc_html__( 'Muuda pangakontot ja isikukoodi', 'sasipea-broneering' ) . '</a> ';
		if ( $owner && $person['staff'] ) {
			echo '<a class="button" href="' . esc_url( Admin::url( 'sb-people&p=s' . (int) $person['staff']['id'] . '&tab=broneerimine' ) ) . '">' . esc_html__( 'Muuda tasumäärasid', 'sasipea-broneering' ) . '</a>';
		}
		echo '</p>';
	}

	private static function tab_slips( array $person, bool $owner ): void {
		$with_pay = self::sees_pay( $owner );
		$slips    = self::payslips( $person, $with_pay );
		$m        = static fn( int $c ): string => esc_html( Settings::money( $c ) );
		$has_x    = (bool) array_filter( array_column( $slips, 'extra' ) );
		$has_s    = $person['staff'] && $with_pay;
		// Kuu rea link viib Tasude lehele, kus on näha iga teenus ja müük eraldi.
		$detail = $has_s && ( $owner || Roles::current_staff_id() === (int) $person['staff']['id'] );

		echo '<p class="description">' . esc_html__( 'Kuu kokkuvõte süsteemi andmetest: tasu teenustelt (broneeringud staatusega "Kohal"), materjali ja toodete müügilt ning kinnitatud lisatasu lisatöödest. See on brutosumma, makse siin ei arvutata.', 'sasipea-broneering' ) . '</p>';
		if ( $person['staff'] && ! $with_pay ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'Tasu teenustelt ja müügilt näed siin siis, kui salongi omanik on selle seadetes lubanud.', 'sasipea-broneering' ) . '</p></div>';
		}
		if ( ! $has_s && ! $has_x ) {
			echo '<p>' . esc_html__( 'Palgalehti veel ei ole.', 'sasipea-broneering' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Kuu', 'sasipea-broneering' ) . '</th>';
		if ( $has_s ) {
			echo '<th class="num">' . esc_html__( 'Teenustelt', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Materjalilt', 'sasipea-broneering' ) . '</th><th class="num">' . esc_html__( 'Toodetelt', 'sasipea-broneering' ) . '</th>';
		}
		if ( $has_x ) {
			echo '<th class="num">' . esc_html__( 'Lisatööd', 'sasipea-broneering' ) . '</th>';
		}
		echo '<th class="num">' . esc_html__( 'Kokku', 'sasipea-broneering' ) . '</th>' . ( $detail ? '<th></th>' : '' ) . '</tr></thead><tbody>';
		foreach ( $slips as $s ) {
			echo '<tr><td><strong>' . esc_html( $s['title'] ) . '</strong></td>';
			if ( $has_s ) {
				$x = $s['summary'];
				/* translators: %d: number of services */
				echo '<td class="num">' . $m( $x['service']['pay'] ) . '<span class="sb-prof-slip-sub">' . esc_html( sprintf( _n( '%d teenus', '%d teenust', $x['service']['count'], 'sasipea-broneering' ), $x['service']['count'] ) ) . ' · ' . $m( $x['service']['turnover'] ) . '</span></td>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $m escape'ib.
				echo '<td class="num">' . $m( $x['material']['pay'] ) . '</td><td class="num">' . $m( $x['product']['pay'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			if ( $has_x ) {
				echo '<td class="num">';
				foreach ( $s['extra'] as $l ) {
					echo $m( $l['cents'] ) . '<span class="sb-prof-slip-sub">' . esc_html( $l['label'] . ( '' !== $l['note'] ? ' · ' . $l['note'] : '' ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
				}
				echo $s['extra'] ? '' : '–';
				echo '</td>';
			}
			echo '<td class="num"><strong>' . $m( $s['total'] ) . '</strong></td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			if ( $detail ) {
				echo '<td><a class="button button-small" href="' . esc_url( Admin::url( 'sb-pay&month=' . $s['ym'] ) ) . '">' . esc_html__( 'Vaata ridu', 'sasipea-broneering' ) . '</a></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/* ================= Salvestamine ================= */

	/** Juuksuriõpilase rea kustutamine, kui meeskonnaliikme lisamine pooleli jäi. */
	private static function drop_staff( int $id ): void {
		global $wpdb;
		$wpdb->delete( Install::table( 'staff_services' ), array( 'staff_id' => $id ) );
		$wpdb->delete( Install::table( 'schedules' ), array( 'staff_id' => $id ) );
		$wpdb->delete( Install::table( 'staff' ), array( 'id' => $id ) );
	}

	/**
	 * Mis rolli uus konto saab. Puhas funktsioon.
	 *
	 * @return string roll või '' (kontot ei looda)
	 */
	public static function new_role( bool $staff, bool $juhendaja, bool $omanik, bool $account, bool $sotsiaal = false ): string {
		if ( $omanik ) {
			return Roles::OMANIK;
		}
		if ( $juhendaja ) {
			return Roles::JUHENDAJA;
		}
		if ( $staff && $account ) {
			return Roles::PRAKTIKANT;
		}
		// Sotsiaalmeedia roll on neile, kellel suuremat rolli pole (omanik näeb vaadet niigi).
		return $sotsiaal && ! $staff ? Roles::SOTSIAAL : '';
	}

	/** "Lisa meeskonnaliige": ühe vormiga juuksuriõpilane, töölaua konto ja teiste pluginate rollid. */
	public static function handle_add(): void {
		Admin::guard( 'sb_manage_settings', 'sb_profile_add' );
		$fail = static function ( string $msg ): void {
			Admin::back( 'sb-people', array( 'sb_saved' => null, 'sb_error' => $msg ) );
		};
		$name     = sanitize_text_field( Admin::post( 'name' ) );
		$email    = sanitize_email( Admin::post( 'email' ) );
		$is_staff = (bool) Admin::post( 'is_staff' );
		$role     = self::new_role( $is_staff, (bool) Admin::post( 'is_juhendaja' ), (bool) Admin::post( 'is_omanik' ), (bool) Admin::post( 'account' ) && '' !== $email, (bool) Admin::post( 'is_sotsiaal' ) );
		$ext      = array_values( array_intersect( array_keys( self::ext_roles() ), array_map( 'sanitize_key', (array) wp_unslash( $_POST['ext'] ?? array() ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- guard() kontrollis; väärtused puhastatakse.
		if ( '' === $name ) {
			$fail( __( 'Sisesta nimi.', 'sasipea-broneering' ) );
		}
		if ( ! $is_staff && '' === $role && ! $ext ) {
			$fail( __( 'Vali vähemalt üks roll.', 'sasipea-broneering' ) );
		}
		if ( ( '' !== $role || $ext ) && ! is_email( $email ) ) {
			$fail( __( 'Konto loomiseks sisesta korrektne e-posti aadress.', 'sasipea-broneering' ) );
		}
		if ( '' !== Admin::post( 'email' ) && ! is_email( $email ) ) {
			$fail( __( 'E-posti aadress ei ole korrektne.', 'sasipea-broneering' ) );
		}

		$sid = 0;
		$uid = 0;
		if ( $is_staff ) {
			$sid = Admin::create_staff( $name, null, false ); // kliendid näevad teda alles siis, kui omanik on seaded üle vaadanud
			if ( ! $sid ) {
				$fail( __( 'Juuksuriõpilase lisamine ebaõnnestus.', 'sasipea-broneering' ) );
			}
		}
		$invited = null;
		if ( '' !== $role ) {
			$res = Users::save_account( 0, $name, $email, $role, $sid, (bool) Admin::post( 'invite' ) );
			if ( '' !== $res['error'] ) {
				if ( $sid ) {
					self::drop_staff( $sid );
				}
				$fail( $res['error'] );
			}
			$uid     = (int) $res['id'];
			$invited = $res['invited'];
		} elseif ( $sid && '' !== $email ) {
			// Kontota juuksuriõpilane: e-post jääb kaardile, et konto saaks hiljem ühe nupuga luua.
			self::store_email( $sid, $name, $email );
		}
		$notes = array();
		if ( $ext ) {
			try {
				$r = apply_filters(
					'sasipea_person_add',
					array( 'user_id' => $uid, 'error' => '' ),
					array( 'name' => $name, 'email' => $email, 'user_id' => $uid, 'roles' => $ext )
				);
			} catch ( \Throwable $e ) {
				$r = array( 'error' => __( 'Teise plugina rolli lisamine ebaõnnestus.', 'sasipea-broneering' ) );
			}
			if ( is_array( $r ) ) {
				$uid = $uid ?: max( 0, (int) ( $r['user_id'] ?? 0 ) );
				if ( ! empty( $r['error'] ) && is_string( $r['error'] ) ) {
					$notes[] = sanitize_text_field( $r['error'] );
				}
			}
		}
		if ( false === $invited ) {
			$notes[] = __( 'Konto on loodud, aga kutse saatmine e-postiga ebaõnnestus. Proovi kaardilt nupuga "Saada kutse".', 'sasipea-broneering' );
		}
		$page = $sid ? 'sb-people&p=s' . $sid . '&tab=rollid' : ( $uid ? 'sb-people&p=u' . $uid . '&tab=rollid' : 'sb-people' );
		$args = array();
		if ( $notes ) {
			$args['sb_error'] = implode( ' ', $notes );
		}
		if ( true === $invited ) {
			$args['sb_invited'] = 1;
		}
		if ( ! $sid && ! $uid && $notes ) {
			$args['sb_saved'] = null;
		}
		Admin::back( $page, $args );
	}

	/** Kontota juuksuriõpilase e-post profiili (kaart tekib esimesel salvestamisel). */
	private static function store_email( int $staff_id, string $name, string $email ): void {
		global $wpdb;
		[ $first, $last ] = self::split_name( $name );
		$now              = gmdate( 'Y-m-d H:i:s' );
		$wpdb->insert(
			Install::table( 'profiles' ),
			array(
				'staff_id'   => $staff_id,
				'first_name' => $first,
				'last_name'  => $last,
				'email'      => $email,
				'updated_at' => $now,
			)
		);
	}

	/** Olemasolev konto (juhendaja, omanik, lisatööde töötaja) saab ka juuksuriõpilaseks. */
	public static function handle_make_staff(): void {
		Admin::guard( 'sb_manage_settings', 'sb_profile_staff' );
		$person = self::person( sanitize_key( Admin::post( 'p' ) ) );
		if ( ! $person || ! $person['user'] ) {
			Admin::back( 'sb-people', array( 'sb_saved' => null, 'sb_error' => __( 'Inimest ei leitud.', 'sasipea-broneering' ) ) );
		}
		if ( $person['staff'] ) {
			Admin::back( 'sb-people&p=' . $person['key'] . '&tab=broneerimine', array( 'sb_saved' => null ) );
		}
		$u   = $person['user'];
		$sid = Admin::create_staff( $person['name'], (int) $u->ID, false );
		if ( ! $sid ) {
			Admin::back( 'sb-people&p=' . $person['key'] . '&tab=rollid', array( 'sb_saved' => null, 'sb_error' => __( 'Juuksuriõpilase lisamine ebaõnnestus.', 'sasipea-broneering' ) ) );
		}
		// Profiilikaart (kui on) liigub juuksuriõpilase rea alla, et andmed ei läheks kaotsi: person() võtab selle ise üle.
		Admin::back( 'sb-people&p=s' . $sid . '&tab=broneerimine' );
	}

	public static function handle_save(): void {
		global $wpdb;
		if ( ! is_user_logged_in() || Kiosk::is_kiosk() ) {
			wp_die( esc_html__( 'Sul pole selleks õigust.', 'sasipea-broneering' ), 403 );
		}
		check_admin_referer( 'sb_profile_save' );
		$person = self::person( sanitize_key( Admin::post( 'p' ) ) );
		if ( ! $person || ! self::can_open( $person ) ) {
			wp_die( esc_html__( 'Sul pole selleks õigust.', 'sasipea-broneering' ), 403 );
		}
		$owner = current_user_can( 'sb_manage_settings' );
		// Tagasi samale kaardile: omanik töötajate nimekirja kaudu, muidu enda profiili.
		$back   = $owner && str_starts_with( Admin::post( 'back' ), 'sb-people' ) ? 'sb-people&p=' . $person['key'] : 'sb-profile';
		$errors = array();
		$old    = $person['profile'];
		$data   = array();

		$data['first_name'] = mb_substr( Admin::post( 'first_name' ), 0, 100 );
		$data['last_name']  = mb_substr( Admin::post( 'last_name' ), 0, 100 );
		if ( '' === $data['first_name'] ) {
			$data['first_name'] = $old['first_name'];
			$errors[]           = __( 'Eesnimi ei saa olla tühi.', 'sasipea-broneering' );
		}
		$data['phone']   = mb_substr( (string) preg_replace( '/[^0-9+ ()-]/', '', Admin::post( 'phone' ) ), 0, 40 );
		$data['address'] = mb_substr( Admin::post( 'address' ), 0, 255 );

		$dates = array( 'birthday' => __( 'Sünnipäev', 'sasipea-broneering' ) );
		if ( $owner ) {
			$dates['contract_from'] = __( 'Töölepingu algus', 'sasipea-broneering' );
			$dates['contract_to']   = __( 'Töölepingu lõpp', 'sasipea-broneering' );
		}
		foreach ( $dates as $k => $label ) {
			$d = self::clean_date( Admin::post( $k ) );
			if ( null === $d ) {
				/* translators: %s: field name */
				$errors[] = sprintf( __( '%s: kuupäev ei ole korrektne ja jäi muutmata.', 'sasipea-broneering' ), $label );
				$d        = $old[ $k ];
			}
			$data[ $k ] = '' !== $d ? $d : null;
		}
		if ( $owner && $data['contract_from'] && $data['contract_to'] && $data['contract_to'] < $data['contract_from'] ) {
			$errors[]            = __( 'Töölepingu lõpp ei saa olla enne algust; lõpp jäi muutmata.', 'sasipea-broneering' );
			$data['contract_to'] = '' !== $old['contract_to'] && $old['contract_to'] >= $data['contract_from'] ? $old['contract_to'] : null;
		}

		$code = trim( Admin::post( 'id_code' ) );
		if ( '' !== $code && ! self::valid_id_code( $code ) ) {
			$errors[] = __( 'Isikukood ei ole korrektne ja jäi muutmata. Kontrolli numbreid.', 'sasipea-broneering' );
			$code     = $old['id_code'];
		}
		$data['id_code'] = $code;

		$iban = self::norm_iban( Admin::post( 'iban' ) );
		if ( '' !== $iban && ! self::valid_iban( $iban ) ) {
			$errors[] = __( 'Pangakonto number (IBAN) ei ole korrektne ja jäi muutmata. Eesti konto algab tähtedega EE ja on 20 märki pikk.', 'sasipea-broneering' );
			$iban     = $old['iban'];
		}
		$data['iban'] = $iban;

		if ( $owner ) {
			$data['job_title'] = mb_substr( Admin::post( 'job_title' ), 0, 100 );
			$data['notes']     = mb_substr( isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '', 0, 2000 );
			if ( ! $person['user'] ) {
				$email = sanitize_email( Admin::post( 'email' ) );
				if ( '' !== Admin::post( 'email' ) && ! is_email( $email ) ) {
					$errors[] = __( 'E-posti aadress ei ole korrektne ja jäi muutmata.', 'sasipea-broneering' );
					$email    = $old['email'];
				}
				$data['email'] = $email;
			}
		}

		// Pilt: uus fail asendab vana, linnuke eemaldab.
		$photo_id  = (int) $old['photo_id'];
		$photo_url = null; // null = juuksuriõpilase pildi aadressi ei muudeta
		if ( ! empty( $_FILES['photo']['name'] ) ) {
			$new = self::upload_photo();
			if ( is_wp_error( $new ) ) {
				$errors[] = $new->get_error_message();
			} else {
				if ( $photo_id ) {
					wp_delete_attachment( $photo_id, true );
				}
				$photo_id  = $new;
				$photo_url = (string) wp_get_attachment_image_url( $new, 'medium' );
			}
		} elseif ( Admin::post( 'photo_remove' ) ) {
			if ( $photo_id ) {
				wp_delete_attachment( $photo_id, true );
			}
			$photo_id  = 0;
			$photo_url = '';
		}
		$data['photo_id'] = $photo_id ?: null;

		$data['staff_id']   = $person['staff'] ? (int) $person['staff']['id'] : null;
		$data['user_id']    = $person['user'] ? (int) $person['user']->ID : null;
		$data['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		$data['updated_by'] = get_current_user_id();
		$t                  = Install::table( 'profiles' );
		if ( $old['id'] ) {
			$wpdb->update( $t, $data, array( 'id' => (int) $old['id'] ) );
		} else {
			$wpdb->insert( $t, $data );
		}

		// Nimi käib kaasas: päevaplaan ja töölaud näitavad sama nime, mis kaardil.
		$full = trim( $data['first_name'] . ' ' . $data['last_name'] );
		if ( $person['staff'] ) {
			$upd = array( 'name' => $full );
			if ( null !== $photo_url ) {
				$upd['photo_url'] = $photo_url;
			}
			$wpdb->update( Install::table( 'staff' ), $upd, array( 'id' => (int) $person['staff']['id'] ) );
		}
		if ( $person['user'] && ( $person['user']->display_name !== $full || $person['user']->first_name !== $data['first_name'] || $person['user']->last_name !== $data['last_name'] ) ) {
			wp_update_user(
				array(
					'ID'           => (int) $person['user']->ID,
					'first_name'   => $data['first_name'],
					'last_name'    => $data['last_name'],
					'display_name' => $full,
				)
			);
		}

		Admin::back( $back, $errors ? array( 'sb_error' => implode( ' ', $errors ) ) : array() );
	}

	/** @return int|\WP_Error manuse id */
	private static function upload_photo() {
		$f = $_FILES['photo']; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- kontrollitud handle_save()'is; faili kontrollib wp_handle_upload.
		if ( ! empty( $f['error'] ) || empty( $f['tmp_name'] ) ) {
			return new \WP_Error( 'sb_photo', __( 'Pildi üleslaadimine ebaõnnestus. Proovi uuesti või vali väiksem pilt.', 'sasipea-broneering' ) );
		}
		if ( (int) $f['size'] > self::PHOTO_MAX ) {
			return new \WP_Error( 'sb_photo', __( 'Pilt on liiga suur (üle 8 MB).', 'sasipea-broneering' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$id = media_handle_upload(
			'photo',
			0,
			array(),
			array(
				'test_form' => false,
				'mimes'     => array(
					'jpg|jpeg' => 'image/jpeg',
					'png'      => 'image/png',
					'webp'     => 'image/webp',
				),
			)
		);
		if ( is_wp_error( $id ) ) {
			return new \WP_Error( 'sb_photo', __( 'Seda faili ei saa pildina kasutada. Sobivad JPG, PNG ja WebP.', 'sasipea-broneering' ) );
		}
		return (int) $id;
	}
}
