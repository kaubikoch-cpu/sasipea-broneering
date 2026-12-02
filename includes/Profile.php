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
		add_action( 'admin_post_sb_profile_save', array( self::class, 'handle_save' ) );
	}

	/** @return array<string,string> */
	public static function tabs(): array {
		return array(
			'pohiandmed'  => __( 'Põhiandmed', 'sasipea-broneering' ),
			'konto'       => __( 'Kasutajakonto', 'sasipea-broneering' ),
			'broneeringud' => __( 'Aktiivsed broneeringud', 'sasipea-broneering' ),
			'palk'        => __( 'Palga andmed', 'sasipea-broneering' ),
			'palgalehed'  => __( 'Palgalehed', 'sasipea-broneering' ),
		);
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
		return $u instanceof \WP_User && $u->exists() && ( user_can( $u, 'sb_view_own' ) || user_can( $u, 'sb_manage_bookings' ) || user_can( $u, 'sb_manage_settings' ) );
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
.sb-prof-links{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 0 auto}
@media (max-width:820px){.sb-prof-body{grid-template-columns:minmax(0,1fr);gap:8px}.sb-prof-tabs{flex-direction:row;overflow-x:auto;gap:6px;padding-bottom:6px;margin-top:0}.sb-prof-tabs a{white-space:nowrap;background:rgba(0,0,0,.04)}.sb-prof-links{margin-left:0}}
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

	/** Vaade "Töötajad" (omanik): nimekiri või ühe inimese kaart. */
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
		echo '<div class="wrap sb-prof sb-prof-list"><h1>' . esc_html__( 'Töötajad', 'sasipea-broneering' ) . '</h1>';
		Admin::notice();
		echo '<p>' . esc_html__( 'Kõik juuksuriõpilased, juhendajad ja omanikud ühes kohas. Ava kaart, et näha põhiandmeid, kontot, broneeringuid, palga andmeid ja palgalehti.', 'sasipea-broneering' ) . '</p>';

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
				$people[] = $p;
			}
		}

		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Nimi', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Amet', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Telefon', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'E-post', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Konto', 'sasipea-broneering' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $people as $p ) {
			$url          = Admin::url( 'sb-people&p=' . $p['key'] );
			[ $cls, $st ] = self::account_state( $p['user'] );
			$job          = '' !== $p['profile']['job_title'] ? $p['profile']['job_title'] : self::role_label( $p );
			$off          = $p['staff'] && ! $p['staff']['active'] ? ' <em>(' . esc_html__( 'mitteaktiivne', 'sasipea-broneering' ) . ')</em>' : '';
			echo '<tr><td>' . self::avatar( $p ) . '<a class="sb-prof-name" href="' . esc_url( $url ) . '">' . esc_html( $p['name'] ) . '</a>' . $off . '</td><td>' . esc_html( $job ) . '</td><td>' . esc_html( $p['profile']['phone'] ) . '</td><td>' . esc_html( $p['profile']['email'] ) . '</td><td><span class="sb-prof-state ' . esc_attr( $cls ) . '">' . esc_html( $st ) . '</span></td><td><a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html__( 'Ava kaart', 'sasipea-broneering' ) . '</a></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- avatar() ja $off on escape'itud.
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Uue juuksuriõpilase lisad lehel Juuksuriõpilased, juhendaja või omaniku konto lehel Kasutajad. Kaart tekib siia ise.', 'sasipea-broneering' ) . '</p></div>';
	}

	/** Ühe inimese kaart. $page on Admin::url() võti, kuhu vahelehed ja salvestamine tagasi viivad. */
	private static function card( array $person, string $page ): void {
		if ( ! self::can_open( $person ) ) {
			wp_die( esc_html__( 'Sul pole selleks õigust.', 'sasipea-broneering' ), 403 );
		}
		$owner = current_user_can( 'sb_manage_settings' );
		$self  = $person['user'] && (int) $person['user']->ID === get_current_user_id();
		$list  = str_starts_with( $page, 'sb-people' );
		$tabs  = self::tabs();
		$tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'pohiandmed'; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'pohiandmed';
		}
		$pr           = $person['profile'];
		[ $cls, $st ] = self::account_state( $person['user'] );
		$job          = '' !== $pr['job_title'] ? $pr['job_title'] : self::role_label( $person );

		self::css();
		echo '<div class="wrap sb-prof">';
		if ( $list ) {
			echo '<p><a href="' . esc_url( Admin::url( 'sb-people' ) ) . '">‹ ' . esc_html__( 'Kõik töötajad', 'sasipea-broneering' ) . '</a></p>';
		}
		echo '<div class="sb-prof-head">' . self::avatar( $person ) . '<div><h1>' . esc_html( $list ? $person['name'] : __( 'Minu profiil', 'sasipea-broneering' ) ) . '</h1><p class="sb-prof-sub">' . esc_html( ( $list ? '' : $person['name'] . ' · ' ) . $job ) . ' <span class="sb-prof-state ' . esc_attr( $cls ) . '">' . esc_html( $st ) . '</span></p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- avatar() escape'ib ise.
		if ( $owner && $person['staff'] ) {
			echo '<p class="sb-prof-links"><a class="button" href="' . esc_url( Admin::url( 'sb-staff&edit=' . (int) $person['staff']['id'] ) ) . '">' . esc_html__( 'Broneerimise seaded', 'sasipea-broneering' ) . '</a></p>';
		}
		echo '</div>';
		Admin::notice();

		echo '<div class="sb-prof-body"><ul class="sb-prof-tabs">';
		foreach ( $tabs as $k => $label ) {
			echo '<li><a href="' . esc_url( Admin::url( $page . '&tab=' . $k ) ) . '"' . ( $k === $tab ? ' class="is-current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a></li>';
		}
		echo '</ul><div class="sb-prof-pane">';
		switch ( $tab ) {
			case 'konto':
				self::tab_account( $person, $owner, $self );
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
			$row( 'email', __( 'E-post', 'sasipea-broneering' ), '<span id="sb-pf-email" class="sb-prof-ro">' . esc_html( $pr['email'] ) . '</span>', __( 'See on sisselogimise aadress. Seda saab muuta omanik lehel Kasutajad.', 'sasipea-broneering' ) );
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

	private static function tab_account( array $person, bool $owner, bool $self ): void {
		$u = $person['user'];
		echo '<table class="form-table"><tbody>';
		if ( ! $u ) {
			echo '<tr><th>' . esc_html__( 'Konto', 'sasipea-broneering' ) . '</th><td>' . esc_html__( 'Sellel inimesel ei ole veel kasutajakontot, seega ta sisse logida ega oma profiili muuta ei saa.', 'sasipea-broneering' ) . '</td></tr></tbody></table>';
			if ( $owner ) {
				$args = array(
					'uus_nimi'  => rawurlencode( $person['name'] ),
					'uus_email' => rawurlencode( $person['profile']['email'] ),
					'uus_staff' => (int) $person['staff']['id'],
				);
				echo '<p><a class="button button-primary" href="' . esc_url( add_query_arg( $args, Admin::url( 'sb-users' ) ) . '#sb-u-form' ) . '">' . esc_html__( 'Loo kasutajakonto', 'sasipea-broneering' ) . '</a></p><p class="description">' . esc_html__( 'Avaneb konto loomise vorm, kus nimi ja e-post on juba täidetud. Kutse e-kiri läheb välja alles siis, kui vajutad seal "Loo konto ja saada kutse".', 'sasipea-broneering' ) . '</p>';
			}
			return;
		}
		[ $cls, $st ] = self::account_state( $u );
		echo '<tr><th>' . esc_html__( 'Kasutajanimi', 'sasipea-broneering' ) . '</th><td>' . esc_html( $u->user_login ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'E-post', 'sasipea-broneering' ) . '</th><td>' . esc_html( $u->user_email ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Roll', 'sasipea-broneering' ) . '</th><td>' . esc_html( self::role_label( $person ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Seis', 'sasipea-broneering' ) . '</th><td><span class="sb-prof-state ' . esc_attr( $cls ) . '">' . esc_html( $st ) . '</span></td></tr>';
		echo '</tbody></table><p>';
		if ( $self && Admin::$front ) {
			echo '<a class="button" href="' . esc_url( Dashboard::url( 'konto' ) ) . '">' . esc_html__( 'Muuda parooli', 'sasipea-broneering' ) . '</a> ';
		}
		if ( $owner && null !== Users::managed_role( (array) $u->roles ) ) {
			echo '<a class="button" href="' . esc_url( Admin::url( 'sb-users&edit=' . (int) $u->ID ) . '#sb-u-form' ) . '">' . esc_html__( 'Halda kontot (roll, e-post, kutse)', 'sasipea-broneering' ) . '</a>';
		}
		echo '</p>';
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
			echo '<a class="button" href="' . esc_url( Admin::url( 'sb-staff&edit=' . (int) $person['staff']['id'] ) ) . '">' . esc_html__( 'Muuda tasumäärasid', 'sasipea-broneering' ) . '</a>';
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

		echo '<p class="description">' . esc_html__( 'Kuu kokkuvõte süsteemi andmetest: tasu teenustelt (broneeringud staatusega "Kohal"), materjali ja toodete müügilt ning kinnitatud lisatasu muudest töödest. See on brutosumma, makse siin ei arvutata.', 'sasipea-broneering' ) . '</p>';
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
			echo '<th class="num">' . esc_html__( 'Muud tööd', 'sasipea-broneering' ) . '</th>';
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
