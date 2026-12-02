<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

/**
 * Salongi arvuti ühiskonto: klientide teenindamiseks (päevaplaan, broneeringud, kassa, kliendid,
 * värviladu), ilma et keegi peaks isikliku kontoga sees olema.
 *
 *  - Kontol ei ole parooli, mida keegi teaks: sisse saab ainult arvutist, mille omanik on lubanud
 *    (seadme küpsis), ja PIN-koodiga.
 *  - Pärast pikemat pausi logitakse konto välja ja PIN-i küsitakse uuesti.
 *  - Kui omanik seadme eemaldab, lõpeb selle seanss järgmise päringuga.
 *  - Kes teenindas, tuleb broneeringu juuksuriõpilasest ja kassa "Müüja" valikust, mitte kontost.
 */
final class Kiosk {

	public const ROLE    = 'sb_salong';
	public const COOKIE  = 'sb_seade';
	public const DEVICES = 'sb_kiosk_devices';
	public const CONFIG  = 'sb_kiosk';
	public const LOGIN   = 'salongi-arvuti';

	private const MAX_FAILS  = 5;
	private const LOCK_SECS  = 600;
	private const IDLE_STEPS = array( 30, 60, 120, 240, 480 );

	public static function init(): void {
		add_action( 'init', array( self::class, 'enforce' ), 1 );
		add_filter( 'authenticate', array( self::class, 'block_password' ), 100 );
		add_filter( 'allow_password_reset', array( self::class, 'no_reset' ), 10, 2 );
		add_filter( 'wp_is_application_passwords_available_for_user', array( self::class, 'no_app_passwords' ), 10, 2 );
		add_filter( 'auth_cookie_expiration', array( self::class, 'expiration' ), 10, 2 );
		add_action( 'admin_post_sb_kiosk_login', array( self::class, 'handle_login' ) );
		add_action( 'admin_post_nopriv_sb_kiosk_login', array( self::class, 'handle_login' ) );
		foreach ( array( 'add', 'remove', 'config' ) as $a ) {
			add_action( 'admin_post_sb_kiosk_' . $a, array( self::class, 'handle_' . $a ) );
		}
	}

	/* ================= Puhtad funktsioonid (testitavad) ================= */

	/** @param string[] $roles */
	public static function is_role( array $roles ): bool {
		return in_array( self::ROLE, $roles, true ) && ! array_intersect( $roles, array( 'administrator', Roles::OMANIK ) );
	}

	public static function hash( string $secret ): string {
		return hash( 'sha256', $secret );
	}

	/**
	 * Küpsise väärtus "<id>.<saladus>" → seadme id, kui see on lubatud seadmete seas.
	 *
	 * @param array<string, array<string,mixed>> $devices
	 */
	public static function match( array $devices, string $cookie ): ?string {
		if ( 1 !== preg_match( '/^([a-f0-9]{8})\.([a-f0-9]{40})$/', $cookie, $m ) || ! isset( $devices[ $m[1] ] ) ) {
			return null;
		}
		$hash = (string) ( $devices[ $m[1] ]['hash'] ?? '' );
		return '' !== $hash && hash_equals( $hash, self::hash( $m[2] ) ) ? $m[1] : null;
	}

	/** PIN: 4 kuni 6 numbrit, mitte ühest numbrist ega 1234. */
	public static function pin_ok( string $pin ): bool {
		return 1 === preg_match( '/^\d{4,6}$/', $pin ) && 1 !== preg_match( '/^(\d)\1+$/', $pin ) && ! in_array( $pin, array( '1234', '12345', '123456' ), true );
	}

	/** Kas seade on pärast valesid katseid ajutiselt lukus. */
	public static function locked( array $device, int $now ): bool {
		return (int) ( $device['locked_until'] ?? 0 ) > $now;
	}

	/** Kas seanss on pausi tõttu aegunud. */
	public static function idle( array $device, int $now, int $idle_minutes ): bool {
		return $now - (int) ( $device['seen'] ?? 0 ) > $idle_minutes * 60;
	}

	/** Seadme kirje pärast valet PIN-i. */
	public static function after_fail( array $device, int $now ): array {
		$device['fails'] = (int) ( $device['fails'] ?? 0 ) + 1;
		if ( $device['fails'] >= self::MAX_FAILS ) {
			$device['fails']        = 0;
			$device['locked_until'] = $now + self::LOCK_SECS;
		}
		return $device;
	}

	/* ================= Olek ================= */

	/** @return array<string, array<string,mixed>> */
	public static function devices(): array {
		$d = get_option( self::DEVICES, array() );
		return is_array( $d ) ? $d : array();
	}

	private static function save_devices( array $d ): void {
		update_option( self::DEVICES, $d, false );
	}

	/** @return array{user_id:int, pin:string, idle:int} */
	public static function config(): array {
		$c = get_option( self::CONFIG, array() );
		$c = is_array( $c ) ? $c : array();
		return array(
			'user_id' => (int) ( $c['user_id'] ?? 0 ),
			'pin'     => (string) ( $c['pin'] ?? '' ),
			'idle'    => in_array( (int) ( $c['idle'] ?? 0 ), self::IDLE_STEPS, true ) ? (int) $c['idle'] : 120,
		);
	}

	/** Selle brauseri seadme id, kui see on lubatud salongi arvuti. */
	public static function device_id(): ?string {
		$cookie = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		return '' === $cookie ? null : self::match( self::devices(), $cookie );
	}

	/** Kas sisselogimise aknas näidata salongi arvuti valikut. */
	public static function available(): bool {
		return null !== self::device_id() && '' !== self::config()['pin'] && null !== self::user();
	}

	public static function is_kiosk( ?\WP_User $u = null ): bool {
		$u = $u ?? wp_get_current_user();
		return $u instanceof \WP_User && $u->exists() && self::is_role( (array) $u->roles );
	}

	public static function user(): ?\WP_User {
		$id = self::config()['user_id'];
		$u  = $id ? get_userdata( $id ) : null;
		return $u && self::is_role( (array) $u->roles ) ? $u : null;
	}

	/** Loob ühiskonto, kui seda veel ei ole. E-kirju ei saadeta ja parooli ei tea keegi. */
	private static function ensure_user(): ?\WP_User {
		Roles::install();
		$u = self::user();
		if ( $u ) {
			return $u;
		}
		$existing = get_user_by( 'login', self::LOGIN );
		if ( $existing && ! self::is_role( (array) $existing->roles ) ) {
			return null; // sama nimega võõras konto: seda ei puututa
		}
		$id = $existing ? (int) $existing->ID : wp_insert_user(
			array(
				'user_login'   => self::LOGIN,
				'user_pass'    => wp_generate_password( 48, true, true ),
				'display_name' => __( 'Salongi arvuti', 'sasipea-broneering' ),
				'first_name'   => __( 'Salongi arvuti', 'sasipea-broneering' ),
				'role'         => self::ROLE,
			)
		);
		if ( is_wp_error( $id ) ) {
			return null;
		}
		$c            = self::config();
		$c['user_id'] = (int) $id;
		update_option( self::CONFIG, $c, false );
		return get_userdata( (int) $id ) ?: null;
	}

	private static function set_cookie( string $value, int $expires ): void {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => $expires,
				'path'     => COOKIEPATH ?: '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	private static function logout(): void {
		wp_destroy_current_session();
		wp_clear_auth_cookie();
		wp_set_current_user( 0 );
	}

	/* ================= Filtrid ================= */

	/** Ühiskonto seanss kehtib ainult lubatud seadmes ja kuni pausi piirini. */
	public static function enforce(): void {
		if ( ! is_user_logged_in() || ! self::is_kiosk() ) {
			return;
		}
		$devices = self::devices();
		$id      = self::device_id();
		$now     = time();
		if ( null === $id || self::idle( $devices[ $id ], $now, self::config()['idle'] ) ) {
			self::logout();
			return;
		}
		// Tegevuse aeg kirja kõige rohkem kord minutis; küpsist pikendatakse kord päevas.
		if ( $now - (int) $devices[ $id ]['seen'] > 60 ) {
			if ( $now - (int) $devices[ $id ]['seen'] > DAY_IN_SECONDS / 2 && isset( $_COOKIE[ self::COOKIE ] ) ) {
				self::set_cookie( sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ), $now + YEAR_IN_SECONDS );
			}
			$devices[ $id ]['seen'] = $now;
			self::save_devices( $devices );
		}
	}

	/** Parooliga (ka WordPressi sisselogimislehelt) ühiskontosse ei saa. */
	public static function block_password( $user ) {
		if ( $user instanceof \WP_User && self::is_role( (array) $user->roles ) ) {
			return new \WP_Error( 'sb_kiosk', __( 'Selle kontoga saab sisse ainult salongi arvutist.', 'sasipea-broneering' ) );
		}
		return $user;
	}

	public static function no_reset( $allow, $user_id ) {
		$u = get_userdata( (int) $user_id );
		return $u && self::is_role( (array) $u->roles ) ? false : $allow;
	}

	public static function no_app_passwords( $available, $user ) {
		return $user instanceof \WP_User && self::is_role( (array) $user->roles ) ? false : $available;
	}

	/** Seanssi piirab paus, mitte küpsise aegumine (muidu katkeks töö keset päeva). */
	public static function expiration( $length, $user_id ) {
		$u = get_userdata( (int) $user_id );
		return $u && self::is_role( (array) $u->roles ) ? 30 * DAY_IN_SECONDS : $length;
	}

	/* ================= Sisselogimine ================= */

	/** Nupp ja PIN-i väli sisselogimise lehel ja pop-up aknas (ainult lubatud arvutis). */
	public static function login_form( string $class = 'sbd-kiosk' ): string {
		if ( ! self::available() ) {
			return '';
		}
		$dev    = self::devices()[ (string) self::device_id() ];
		$locked = self::locked( $dev, time() );
		$h      = '<form class="' . esc_attr( $class ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" autocomplete="off">';
		$h     .= '<input type="hidden" name="action" value="sb_kiosk_login">';
		$h     .= '<h2>' . esc_html__( 'Salongi arvuti', 'sasipea-broneering' ) . '</h2>';
		$h     .= '<p>' . esc_html__( 'Klientide teenindamiseks: päevaplaan, broneeringud ja kassa.', 'sasipea-broneering' ) . '</p>';
		if ( $locked ) {
			$h .= '<p class="sbd-kiosk-lock" role="alert">' . esc_html__( 'Liiga palju valesid katseid. Proovi kümne minuti pärast uuesti või logi sisse oma kontoga.', 'sasipea-broneering' ) . '</p>';
		} else {
			$h .= '<label for="sb-kiosk-pin">' . esc_html__( 'PIN-kood', 'sasipea-broneering' ) . '</label>';
			$h .= '<div class="sbd-kiosk-row"><input id="sb-kiosk-pin" type="password" name="pin" inputmode="numeric" pattern="[0-9]*" minlength="4" maxlength="6" autocomplete="off" required>';
			$h .= '<button class="button button-primary" type="submit">' . esc_html__( 'Ava', 'sasipea-broneering' ) . '</button></div>';
		}
		return $h . '</form>';
	}

	public static function handle_login(): void {
		$back = static function ( string $err ): void {
			wp_safe_redirect( add_query_arg( 'sb_kiosk', $err, Dashboard::url() ) );
			exit;
		};
		// Päringu võltsimise vastu: seadme küpsis on SameSite=Lax ja võõralt lehelt tehtud POST-iga kaasa ei tule.
		$id   = self::device_id();
		$user = self::user();
		$conf = self::config();
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || null === $id || ! $user || '' === $conf['pin'] || Users::is_disabled( (int) $user->ID ) ) {
			$back( 'seade' );
		}
		$devices = self::devices();
		$now     = time();
		if ( self::locked( $devices[ $id ], $now ) ) {
			$back( 'lukus' );
		}
		$pin = isset( $_POST['pin'] ) ? preg_replace( '/\D/', '', (string) wp_unslash( $_POST['pin'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		// Katse läheb kirja enne kontrolli: korraga saadetud päringud ei saa nii loendurist mööda proovida.
		$devices[ $id ] = self::after_fail( $devices[ $id ], $now );
		self::save_devices( $devices );
		if ( ! wp_check_password( (string) $pin, $conf['pin'] ) ) {
			$back( self::locked( $devices[ $id ], $now ) ? 'lukus' : 'pin' );
		}
		$devices                        = self::devices();
		$devices[ $id ]['locked_until'] = 0;
		$devices[ $id ]['fails']        = 0;
		$devices[ $id ]['seen']  = $now;
		$devices[ $id ]['used']  = 1;
		self::save_devices( $devices );
		if ( is_user_logged_in() ) {
			self::logout();
		}
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, true, is_ssl() );
		wp_safe_redirect( Dashboard::url( 'paevaplaan' ) );
		exit;
	}

	/** Veateade sisselogimise lehele. */
	public static function login_error(): string {
		$e = isset( $_GET['sb_kiosk'] ) ? sanitize_key( wp_unslash( $_GET['sb_kiosk'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$m = array(
			'pin'   => __( 'Vale PIN-kood.', 'sasipea-broneering' ),
			'lukus' => __( 'Liiga palju valesid katseid. Salongi arvuti konto on kümneks minutiks lukus.', 'sasipea-broneering' ),
			'seade' => __( 'See arvuti ei ole salongi arvutiks seatud. Logi sisse oma kontoga.', 'sasipea-broneering' ),
		);
		return $m[ $e ] ?? '';
	}

	/* ================= Omaniku vaade (lehe Meeskond lõpus) ================= */

	private static function form_open( string $action, string $class = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . ' autocomplete="off">';
		wp_nonce_field( 'sb_kiosk_' . $action );
		echo '<input type="hidden" name="action" value="sb_kiosk_' . esc_attr( $action ) . '">';
	}

	public static function section(): void {
		if ( ! current_user_can( 'sb_manage_settings' ) ) {
			return;
		}
		$conf    = self::config();
		$devices = self::devices();
		$here    = self::device_id();
		$has_pin = '' !== $conf['pin'];

		echo '<div class="sb-kiosk"><h2>' . esc_html__( 'Salongi arvuti', 'sasipea-broneering' ) . '</h2>';
		echo '<p>' . esc_html__( 'Ühine konto klientide teenindamiseks, et keegi ei peaks salongi arvutis oma isikliku kontoga sees olema. See konto näeb päevaplaani, broneeringuid, kassat, kliente, värviladu ja töögraafikut (ainult vaatamiseks). Tasusid, palgalehti, töötajate andmeid, kasutajaid ja seadeid see ei näe.', 'sasipea-broneering' ) . '</p>';
		echo '<p>' . esc_html__( 'Parooli sellel kontol ei ole. Sisse saab ainult siin lubatud arvutist ja PIN-koodiga.', 'sasipea-broneering' ) . '</p>';

		echo '<h3>' . esc_html__( 'PIN-kood ja paus', 'sasipea-broneering' ) . '</h3>';
		self::form_open( 'config' );
		echo '<table class="form-table"><tbody>';
		echo '<tr><th><label for="sb-k-pin">' . esc_html( $has_pin ? __( 'Uus PIN-kood', 'sasipea-broneering' ) : __( 'PIN-kood', 'sasipea-broneering' ) ) . '</label></th><td><input id="sb-k-pin" type="password" name="pin" inputmode="numeric" pattern="[0-9]*" minlength="4" maxlength="6" autocomplete="new-password"' . ( $has_pin ? '' : ' required' ) . '>';
		echo '<p class="description">' . esc_html( $has_pin ? __( 'PIN on määratud. Jäta tühjaks, kui ei soovi seda muuta. 4 kuni 6 numbrit.', 'sasipea-broneering' ) : __( '4 kuni 6 numbrit. Seda teavad töötajad, kes salongi arvutis kliente teenindavad.', 'sasipea-broneering' ) ) . '</p></td></tr>';
		echo '<tr><th><label for="sb-k-idle">' . esc_html__( 'Küsi PIN-i uuesti pärast pausi', 'sasipea-broneering' ) . '</label></th><td><select id="sb-k-idle" name="idle">';
		foreach ( self::IDLE_STEPS as $m ) {
			/* translators: %d: minutes or hours */
			$label = $m < 60 ? sprintf( __( '%d minutit', 'sasipea-broneering' ), $m ) : sprintf( _n( '%d tund', '%d tundi', (int) ( $m / 60 ), 'sasipea-broneering' ), (int) ( $m / 60 ) );
			printf( '<option value="%d"%s>%s</option>', (int) $m, selected( $m, $conf['idle'], false ), esc_html( $label ) );
		}
		echo '</select><p class="description">' . esc_html__( 'Kui arvutis pole nii kaua midagi tehtud, logitakse salongi arvuti konto välja. Hommikul küsitakse PIN-i seega alati.', 'sasipea-broneering' ) . '</p></td></tr>';
		echo '</tbody></table><p><button class="button button-primary" type="submit">' . esc_html__( 'Salvesta', 'sasipea-broneering' ) . '</button></p></form>';

		echo '<h3>' . esc_html__( 'Lubatud arvutid', 'sasipea-broneering' ) . '</h3>';
		if ( ! $devices ) {
			echo '<p>' . esc_html__( 'Ühtegi arvutit pole veel lubatud.', 'sasipea-broneering' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Arvuti', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Lubatud', 'sasipea-broneering' ) . '</th><th>' . esc_html__( 'Viimati kasutatud', 'sasipea-broneering' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $devices as $id => $d ) {
				$by = ! empty( $d['by'] ) ? get_userdata( (int) $d['by'] ) : null;
				echo '<tr><td><strong>' . esc_html( (string) $d['label'] ) . '</strong>' . ( $id === $here ? ' <span class="sb-u-state is-on">' . esc_html__( 'see arvuti', 'sasipea-broneering' ) . '</span>' : '' ) . '</td>';
				echo '<td>' . esc_html( wp_date( 'd.m.Y H:i', (int) $d['created'] ) . ( $by ? ' · ' . $by->display_name : '' ) ) . '</td>';
				echo '<td>' . esc_html( ! empty( $d['used'] ) ? wp_date( 'd.m.Y H:i', (int) $d['seen'] ) : '–' ) . '</td><td class="sb-u-actions">';
				self::form_open( 'remove', 'sb-inline' );
				echo '<input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '"><button class="button" type="submit">' . esc_html__( 'Eemalda', 'sasipea-broneering' ) . '</button></form></td></tr>';
			}
			echo '</tbody></table>';
		}
		if ( null === $here ) {
			self::form_open( 'add' );
			echo '<p><label for="sb-k-label">' . esc_html__( 'Selle arvuti nimi', 'sasipea-broneering' ) . '</label><br><input id="sb-k-label" class="regular-text" name="label" maxlength="40" required placeholder="' . esc_attr__( 'nt Kassa arvuti', 'sasipea-broneering' ) . '"></p>';
			echo '<p><button class="button button-primary" type="submit"' . disabled( $has_pin, false, false ) . '>' . esc_html__( 'Tee sellest arvutist salongi arvuti', 'sasipea-broneering' ) . '</button></p>';
			echo '<p class="description">' . esc_html( $has_pin ? __( 'Vajuta seda nuppu selles arvutis ja brauseris, mida salongis kasutatakse. Teistest seadmetest salongi arvuti kontoga sisse ei saa.', 'sasipea-broneering' ) : __( 'Määra kõigepealt PIN-kood.', 'sasipea-broneering' ) ) . '</p></form>';
		} else {
			echo '<p class="description">' . esc_html__( 'See arvuti on salongi arvuti. Kui logid välja, on sisselogimise aknas valik "Salongi arvuti".', 'sasipea-broneering' ) . '</p>';
		}
		echo '</div>';
	}

	private static function fail( string $msg ): void {
		Admin::back( 'sb-people', array( 'sb_saved' => null, 'sb_error' => $msg ) );
	}

	public static function handle_config(): void {
		Admin::guard( 'sb_manage_settings', 'sb_kiosk_config' );
		$conf = self::config();
		$pin  = isset( $_POST['pin'] ) ? trim( (string) wp_unslash( $_POST['pin'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- PIN-i kontrollib pin_ok().
		if ( '' !== $pin ) {
			if ( ! self::pin_ok( $pin ) ) {
				self::fail( __( 'PIN-kood peab olema 4 kuni 6 numbrit ega tohi olema liiga lihtne (nt 1111 või 1234).', 'sasipea-broneering' ) );
			}
			$conf['pin'] = wp_hash_password( $pin );
			// Uus PIN: kõik salongi arvuti seansid lõpevad ja valede katsete loendur nullitakse.
			$u = self::user();
			if ( $u ) {
				\WP_Session_Tokens::get_instance( $u->ID )->destroy_all();
			}
			$devices = self::devices();
			foreach ( $devices as $k => $d ) {
				$devices[ $k ]['fails']        = 0;
				$devices[ $k ]['locked_until'] = 0;
			}
			self::save_devices( $devices );
		} elseif ( '' === $conf['pin'] ) {
			self::fail( __( 'Sisesta PIN-kood.', 'sasipea-broneering' ) );
		}
		$idle         = (int) Admin::post( 'idle' );
		$conf['idle'] = in_array( $idle, self::IDLE_STEPS, true ) ? $idle : 120;
		update_option( self::CONFIG, $conf, false );
		Admin::back( 'sb-people' );
	}

	public static function handle_add(): void {
		Admin::guard( 'sb_manage_settings', 'sb_kiosk_add' );
		if ( '' === self::config()['pin'] ) {
			self::fail( __( 'Määra kõigepealt PIN-kood.', 'sasipea-broneering' ) );
		}
		if ( ! self::ensure_user() ) {
			self::fail( __( 'Salongi arvuti kontot ei õnnestunud luua.', 'sasipea-broneering' ) );
		}
		$label   = sanitize_text_field( Admin::post( 'label' ) );
		$devices = self::devices();
		if ( count( $devices ) >= 5 ) {
			self::fail( __( 'Lubatud on kuni viis arvutit. Eemalda enne mõni vana.', 'sasipea-broneering' ) );
		}
		do {
			$id = bin2hex( random_bytes( 4 ) );
		} while ( isset( $devices[ $id ] ) );
		$secret         = bin2hex( random_bytes( 20 ) );
		$devices[ $id ] = array(
			'label'        => '' !== $label ? mb_substr( $label, 0, 40 ) : __( 'Salongi arvuti', 'sasipea-broneering' ),
			'hash'         => self::hash( $secret ),
			'created'      => time(),
			'by'           => get_current_user_id(),
			'seen'         => time(),
			'used'         => 0,
			'fails'        => 0,
			'locked_until' => 0,
		);
		self::save_devices( $devices );
		self::set_cookie( $id . '.' . $secret, time() + YEAR_IN_SECONDS );
		Admin::back( 'sb-people' );
	}

	public static function handle_remove(): void {
		Admin::guard( 'sb_manage_settings', 'sb_kiosk_remove' );
		$id      = sanitize_key( Admin::post( 'id' ) );
		$devices = self::devices();
		if ( isset( $devices[ $id ] ) ) {
			if ( $id === self::device_id() ) {
				self::set_cookie( '', time() - DAY_IN_SECONDS );
			}
			unset( $devices[ $id ] );
			self::save_devices( $devices );
		}
		Admin::back( 'sb-people' );
	}
}
