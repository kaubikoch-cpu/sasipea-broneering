<?php
namespace SL;

defined( 'ABSPATH' ) || exit;

/** Rakenduse leht (vaikimisi /tood/): sisselogimine, vaated ja vormide töötlus. Aadress tuleb WordPressi seadetest. */
final class App {

	public static function init(): void {
		add_action( 'init', array( self::class, 'route' ), 20 );
		add_filter( 'login_redirect', array( self::class, 'login_redirect' ), 30, 3 );
		add_filter( 'show_admin_bar', array( self::class, 'admin_bar' ) );
		add_action( 'admin_menu', array( self::class, 'admin_menu' ) );
		add_action( 'admin_init', array( self::class, 'keep_out_of_admin' ) );
		add_filter( 'sasipea_apps', array( self::class, 'register_app' ) );
		add_filter( 'sasipea_staff_roles', array( self::class, 'staff_roles' ) );
		add_filter( 'sasipea_home_entries', array( self::class, 'home_entry' ) );
		add_filter( 'sasipea_pay_extra', array( self::class, 'pay_extra' ), 10, 3 );
		add_filter( 'sasipea_people', array( self::class, 'people' ) );
		add_filter( 'sasipea_person_roles', array( self::class, 'person_roles' ) );
		add_filter( 'sasipea_person_sections', array( self::class, 'person_sections' ), 10, 2 );
		add_filter( 'sasipea_person_add', array( self::class, 'person_add' ), 10, 2 );
		add_filter( 'sasipea_social_url', array( self::class, 'social_url' ) );
	}

	/* ---------- ühine meeskonna vaade teise Sasipea pluginaga ----------
	 * Nõrk sidumine nagu vahetajal: see plugin annab filtritesse oma töötajad ja oma jaotise inimese kaardile.
	 * Kes filtreid ei kutsu, see midagi ei saa; vaade Töötajad siin töötab edasi ka üksi.
	 */

	/** Kus on vaade Sotsiaalmeedia (vanad lingid broneerimisplugina töölaualt suunatakse siia). */
	public static function social_url( $url ) {
		return self::url( 'sotsiaalmeedia' );
	}

	/** Lisatööde töötajad ühisesse nimekirja (ainult adminile). */
	public static function people( $rows ) {
		$rows = is_array( $rows ) ? $rows : array();
		if ( ! Access::is_admin() ) {
			return $rows;
		}
		foreach ( Repo::employees() as $e ) {
			$rows[] = array(
				'user_id' => (int) $e['user_id'],
				'name'    => (string) $e['name'],
				'email'   => (string) $e['email'],
				'label'   => 'Lisatööd',
				'active'  => (bool) $e['active'],
				'url'     => self::url( 'tootajad', array( 'id' => (int) $e['id'] ) ),
			);
		}
		return $rows;
	}

	/** Roll, mille saab uuele meeskonnaliikmele kohe anda. */
	public static function person_roles( $roles ) {
		$roles = is_array( $roles ) ? $roles : array();
		if ( Access::is_admin() ) {
			$roles['lisatood'] = 'Lisatööde töötaja (tunnid ja lisatasu)';
		}
		return $roles;
	}

	/** Töötaja rida selle kasutaja kohta (ka mitteaktiivne). */
	public static function employee_of( int $user_id, string $email = '' ): ?array {
		global $wpdb;
		$t = Install::t( 'employees' );
		$r = $user_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE user_id = %d ORDER BY active DESC, id ASC LIMIT 1", $user_id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $r && is_email( $email ) ) {
			$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE user_id IS NULL AND email = %s ORDER BY active DESC, id ASC LIMIT 1", $email ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return $r ?: null;
	}

	/**
	 * Jaotis "Lisatööd" inimese kaardil teises pluginas: lisa töötajaks, aktiivsus, tunnihind, kutse.
	 * Vormid postitavad siia (/tood/) ja tulevad väljaga sl_return kaardile tagasi.
	 *
	 * @param mixed $sections
	 * @param mixed $ctx user_id, name, email, return
	 */
	public static function person_sections( $sections, $ctx = array() ) {
		$sections = is_array( $sections ) ? $sections : array();
		$ctx      = is_array( $ctx ) ? $ctx : array();
		$uid      = (int) ( $ctx['user_id'] ?? 0 );
		$ret      = is_string( $ctx['return'] ?? null ) ? $ctx['return'] : '';
		if ( ! Access::is_admin() || $uid < 1 || '' === $ret ) {
			return $sections;
		}
		$user = get_userdata( $uid );
		if ( ! $user ) {
			return $sections;
		}
		$emp        = self::employee_of( $uid, (string) $user->user_email );
		$sections[] = array(
			'title' => 'Lisatööd',
			'html'  => Views::person_section( $emp, $uid, $ret ),
		);
		return $sections;
	}

	/** Lisa kasutaja lisatööde töötajaks (või seo olemasolev rida kontoga). Kutset ei saadeta. */
	private static function add_employee( int $user_id, string $name, string $email ): int {
		global $wpdb;
		$emp = self::employee_of( $user_id, $email );
		if ( $emp ) {
			$wpdb->update( Install::t( 'employees' ), array( 'user_id' => $user_id ?: null, 'active' => 1 ), array( 'id' => (int) $emp['id'] ) );
			return (int) $emp['id'];
		}
		$wpdb->insert(
			Install::t( 'employees' ),
			array(
				'name'       => $name,
				'email'      => $email,
				'user_id'    => $user_id ?: null,
				'color'      => 7,
				'active'     => 1,
				'created_at' => Calc::now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/** Konto ilma kutseta: parooli seab inimene ise kutse lingilt, kui admin kutse saadab. */
	private static function make_user( string $name, string $email ) {
		$login = sanitize_user( strtok( $email, '@' ), true );
		$base  = $login ?: 'tootaja';
		$login = $base;
		$i     = 1;
		while ( username_exists( $login ) ) {
			$login = $base . ( ++$i );
		}
		$id = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'display_name' => $name,
				'first_name'   => $name,
				'user_pass'    => wp_generate_password( 32 ),
				'role'         => Install::ROLE,
			)
		);
		if ( ! is_wp_error( $id ) ) {
			update_user_meta( (int) $id, 'sl_nopass', 1 ); // kutse kirjas peab olema parooli seadmise link
		}
		return $id;
	}

	/**
	 * Uus meeskonnaliige teise plugina vormist, kui seal märgiti roll "lisatood".
	 *
	 * @param mixed $result [ user_id, error ]
	 * @param mixed $args   name, email, user_id, roles
	 */
	public static function person_add( $result, $args = array() ) {
		$result = is_array( $result ) ? $result : array( 'user_id' => 0, 'error' => '' );
		$args   = is_array( $args ) ? $args : array();
		if ( ! Access::is_admin() || ! in_array( 'lisatood', (array) ( $args['roles'] ?? array() ), true ) ) {
			return $result;
		}
		$name  = sanitize_text_field( (string) ( $args['name'] ?? '' ) );
		$email = sanitize_email( (string) ( $args['email'] ?? '' ) );
		$uid   = (int) ( $args['user_id'] ?? 0 );
		if ( '' === $name || ! is_email( $email ) ) {
			$result['error'] = 'Lisatööde töötaja lisamiseks on vaja nime ja e-posti.';
			return $result;
		}
		if ( ! $uid ) {
			$u = get_user_by( 'email', $email );
			if ( $u ) {
				$uid = (int) $u->ID;
			} else {
				$new = self::make_user( $name, $email );
				if ( is_wp_error( $new ) ) {
					$result['error'] = 'Lisatööde kontot ei saanud luua: ' . $new->get_error_message();
					return $result;
				}
				$uid = (int) $new;
			}
		}
		if ( ! self::add_employee( $uid, $name, $email ) ) {
			$result['error'] = 'Lisatööde töötaja lisamine ebaõnnestus.';
			return $result;
		}
		$result['user_id'] = $uid;
		return $result;
	}

	/**
	 * Kuu kinnitatud lisatasu ühe kasutaja kohta teise Sasipea plugina palgalehele (nõrk sidumine:
	 * kes filtrit ei kutsu, see midagi ei saa). Kes rida näha tohib, otsustab kutsuja.
	 *
	 * @param mixed $lines
	 * @param mixed $user_id
	 * @param mixed $month 'Y-m'
	 */
	public static function pay_extra( $lines, $user_id = 0, $month = '' ) {
		global $wpdb;
		$lines   = is_array( $lines ) ? $lines : array();
		$user_id = (int) $user_id;
		$month   = (string) $month;
		if ( $user_id < 1 || ! Calc::valid_month( $month ) ) {
			return $lines;
		}
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Install::t( 'employees' ) . ' WHERE user_id = %d ORDER BY active DESC, id ASC LIMIT 1', $user_id ) );
		if ( ! $id ) {
			return $lines;
		}
		$sum = Calc::summarize( Repo::entries( array( 'employee_id' => $id, 'month' => $month, 'status' => array( Calc::CONFIRMED ) ) ), Repo::rates() )[ $id ] ?? null;
		if ( ! $sum || ! $sum['minutes'] ) {
			return $lines;
		}
		$lines[] = array(
			'label' => 'Lisatasu',
			'cents' => (int) $sum['bonus_cents'],
			'note'  => Calc::hours( (int) $sum['minutes'] ) . ' h' . ( $sum['no_rate_minutes'] ? ', osal tundidel puudub tunnihind' : '' ),
		);
		return $lines;
	}

	/** Sisselogimise kaart broneerimisplugina avalehel (avalik; ligipääsu kontrollib /tood/ ise). */
	public static function home_entry( $entries ) {
		$entries             = is_array( $entries ) ? $entries : array();
		$entries['lisatood'] = array(
			'title'  => 'Töötaja',
			'text'   => 'Lisatööd, tunnid ja lisatasu arvestus.',
			'url'    => self::base(),
			'button' => 'Logi sisse',
			'order'  => 30,
		);
		return $entries;
	}

	/* ---------- ühine vahetaja teiste Sasipea pluginatega ----------
	 * Nõrk sidumine: iga plugin lisab filtrisse `sasipea_apps` enda rea (label, url, order) ainult siis,
	 * kui praegusel kasutajal on sinna ligipääs. Teise plugina koodi otse ei kutsuta, nii et see plugin
	 * töötab ka siis, kui teine on välja lülitatud või katki.
	 */

	public static function register_app( $apps ) {
		$apps = is_array( $apps ) ? $apps : array();
		if ( is_user_logged_in() && Access::can_use() ) {
			$apps['lisatood'] = array(
				'label' => 'Lisatööd',
				'url'   => self::base(),
				'order' => 20,
			);
		}
		return $apps;
	}

	public static function staff_roles( $roles ) {
		$roles   = is_array( $roles ) ? $roles : array();
		$roles[] = Install::ROLE;
		return array_values( array_unique( $roles ) );
	}

	/** Rakendused, kuhu praegune kasutaja pääseb. Teise plugina viga ei tohi seda lehte maha võtta. */
	public static function apps(): array {
		try {
			return Calc::clean_apps( apply_filters( 'sasipea_apps', array() ) );
		} catch ( \Throwable $e ) {
			return Calc::clean_apps( self::register_app( array() ) );
		}
	}

	public static function slug(): string {
		$slug = sanitize_title( (string) get_option( 'sl_slug', '' ) );
		return '' !== $slug ? $slug : 'tood';
	}

	public static function base(): string {
		return '' !== (string) get_option( 'permalink_structure' ) ? home_url( '/' . self::slug() . '/' ) : add_query_arg( 'sl_tood', 1, home_url( '/' ) );
	}

	public static function url( string $view = '', array $args = array() ): string {
		if ( '' !== $view && 'avaleht' !== $view ) {
			$args = array( 'v' => $view ) + $args;
		}
		return $args ? add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), self::base() ) : self::base();
	}

	private static function is_app_request(): bool {
		if ( ! empty( $_GET['sl_tood'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return true;
		}
		$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' );
		$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $home && str_starts_with( $path, $home ) ) {
			$path = trim( substr( $path, strlen( $home ) ), '/' );
		}
		if ( str_starts_with( $path, 'index.php/' ) ) {
			$path = substr( $path, 10 );
		}
		return $path === self::slug();
	}

	public static function login_redirect( $to, $requested, $user ) {
		if ( $user instanceof \WP_User && Repo::employee_by_user( (int) $user->ID ) && ! user_can( $user, 'manage_options' ) && ! user_can( $user, 'sl_manage' )
			&& array( Install::ROLE ) === array_values( (array) $user->roles ) ) {
			return self::url();
		}
		return $to;
	}

	/** Ainult töötaja rolliga inimene WordPressi töölauda ei näe: suuname ta oma lehele. */
	public static function keep_out_of_admin(): void {
		global $pagenow;
		if ( wp_doing_ajax() || 'admin-post.php' === $pagenow ) {
			return;
		}
		$u = wp_get_current_user();
		if ( ! $u->exists() || user_can( $u, 'manage_options' ) || user_can( $u, 'sl_manage' ) ) {
			return;
		}
		if ( Calc::roles_only_employee( (array) $u->roles, Install::ROLE ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
	}

	public static function admin_bar( $show ) {
		$u = wp_get_current_user();
		if ( ! $u->exists() || user_can( $u, 'manage_options' ) ) {
			return $show;
		}
		// Töötaja, kes on ühtlasi nt salongi juhendaja, ei näe samuti WP admin-riba.
		try {
			$staff = (array) apply_filters( 'sasipea_staff_roles', array( 'sb_praktikant', 'sb_juhendaja', 'sb_omanik' ) );
		} catch ( \Throwable $e ) {
			$staff = array( Install::ROLE );
		}
		return Calc::roles_staff_only( (array) $u->roles, array_map( 'strval', $staff ), Install::ROLE ) ? false : $show;
	}

	public static function admin_menu(): void {
		add_menu_page(
			'Lisatööd',
			'Lisatööd',
			'sl_manage',
			'sasipea-lisatood',
			static function (): void {
				echo '<div class="wrap"><h1>Sasipea Lisatööd</h1><p>Lisatööde ja lisatasu arvestus on eraldi lehel:</p><p><a class="button button-primary" href="' . esc_url( self::url() ) . '">Ava Lisatööd</a></p></div>';
			},
			'dashicons-clock',
			58
		);
	}

	/* ---------- teated ---------- */

	/** Suurim korraga saadetav maht baitides (PHP post_max_size; 0 = piiramata -> väga suur). */
	public static function post_limit(): int {
		$v = wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );
		return $v > 0 ? (int) $v : PHP_INT_MAX;
	}

	public static function flash( string $msg, string $type = 'ok' ): void {
		$uid = get_current_user_id();
		$all = (array) get_transient( 'sl_flash_' . $uid );
		$all = array_filter( $all );
		$all[] = array( $type, $msg );
		set_transient( 'sl_flash_' . $uid, $all, 120 );
	}

	public static function take_flash(): array {
		$uid = get_current_user_id();
		$all = array_filter( (array) get_transient( 'sl_flash_' . $uid ) );
		if ( $all ) {
			delete_transient( 'sl_flash_' . $uid );
		}
		return $all;
	}

	private static function back( string $view = '', array $args = array() ): void {
		// Vorm tuli teise Sasipea plugina inimese kaardilt: teade läheb sinna kaasa ja minnakse tagasi.
		$ret = isset( $_POST['sl_return'] ) && is_string( $_POST['sl_return'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['sl_return'] ) ), '' ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- ainult ümbersuunamise siht, kontrollitakse wp_validate_redirect'iga.
		if ( '' !== $ret ) {
			$ok  = array();
			$err = array();
			foreach ( self::take_flash() as $f ) {
				if ( 'err' === $f[0] ) {
					$err[] = (string) $f[1];
				} else {
					$ok[] = (string) $f[1];
				}
			}
			$ret = remove_query_arg( array( 'sasipea_ok', 'sasipea_viga', 'sb_saved', 'sb_error', 'sb_invited' ), $ret );
			wp_safe_redirect( add_query_arg( $err ? array( 'sasipea_viga' => rawurlencode( implode( ' ', $err ) ) ) : array( 'sasipea_ok' => rawurlencode( implode( ' ', $ok ) ?: 'Salvestatud.' ) ), $ret ) );
			exit;
		}
		wp_safe_redirect( self::url( $view, $args ) );
		exit;
	}

	/* ---------- marsruut ---------- */

	public static function route(): void {
		if ( ! self::is_app_request() ) {
			return;
		}
		nocache_headers();
		// Lehte ei saa võõra lehe raami sisse panna ega otsingumootorisse; tööandmed ei lähe aadressiga kaasa.
		if ( ! headers_sent() ) {
			header( 'X-Frame-Options: SAMEORIGIN' );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Referrer-Policy: same-origin' );
			header( 'X-Robots-Tag: noindex, nofollow' );
		}
		$view = isset( $_GET['v'] ) ? sanitize_key( wp_unslash( $_GET['v'] ) ) : 'avaleht'; // phpcs:ignore WordPress.Security.NonceVerification

		if ( 'manifest' === $view ) {
			self::manifest();
		}
		if ( ! is_user_logged_in() ) {
			$err = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ? self::handle_login() : '';
			Views::login( $err );
			exit;
		}
		if ( ! Access::can_use() ) {
			Views::login( 'Sellel kontol pole töötajate vaatele ligipääsu. Palu adminil sind töötajana lisada.', true, self::apps() );
			exit;
		}
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			self::handle_post();
		}
		if ( 'csv' === $view ) {
			Csv::send();
		}
		Views::page( $view );
		exit;
	}

	private static function manifest(): void {
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		echo wp_json_encode(
			array(
				'name'             => 'Sasipea tööd',
				'short_name'       => 'Tööd',
				'start_url'        => self::base(),
				'scope'            => self::base(),
				'display'          => 'standalone',
				'background_color' => '#ffffff',
				'theme_color'      => '#ffffff',
				'lang'             => 'et',
				'icons'            => array(
					array( 'src' => SL_URL . 'assets/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png' ),
					array( 'src' => SL_URL . 'assets/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png' ),
				),
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		exit;
	}

	private static function handle_login(): string {
		if ( ! isset( $_POST['sl_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sl_nonce'] ) ), 'sl_login' ) ) {
			return 'Leht aegus. Proovi uuesti.';
		}
		$ip    = 'sl_try_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
		$tries = (int) get_transient( $ip );
		if ( $tries >= 10 ) {
			return 'Liiga palju katseid. Proovi kümne minuti pärast uuesti.';
		}
		$user = wp_signon(
			array(
				'user_login'    => sanitize_text_field( wp_unslash( (string) ( $_POST['log'] ?? '' ) ) ),
				'user_password' => (string) wp_unslash( $_POST['pwd'] ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				'remember'      => true,
			),
			is_ssl()
		);
		if ( is_wp_error( $user ) ) {
			set_transient( $ip, $tries + 1, 10 * MINUTE_IN_SECONDS );
			return 'E-post või parool ei klapi.';
		}
		delete_transient( $ip );
		wp_safe_redirect( self::url() );
		exit;
	}

	private static function p( string $key ): string {
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? trim( (string) wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore
	}

	private static function need_admin(): void {
		if ( ! Access::is_admin() ) {
			self::flash( 'Selleks on vaja admini õigusi.', 'err' );
			self::back();
		}
	}

	private static function handle_post(): void {
		// 0.6.3: serveri piirist suurem üleslaadimine jõuab siia tühjana; ütleme seda selgelt.
		if ( empty( $_POST ) && empty( $_FILES ) && (int) ( $_SERVER['CONTENT_LENGTH'] ?? 0 ) > 0 ) { // phpcs:ignore WordPress.Security.NonceVerification
			/* translators: 1: sent size, 2: server limit */
			self::flash( sprintf( 'Fail on serveri jaoks liiga suur (saatsid %1$s, korraga mahub kuni %2$s). Midagi ei salvestatud. Proovi väiksema failiga või laadi failid ühekaupa.', size_format( (int) $_SERVER['CONTENT_LENGTH'] ), size_format( self::post_limit() ) ), 'err' );
			$ref = wp_get_referer();
			$to  = $ref ? $ref : self::base();
			if ( headers_sent() ) {
				// PHP hoiatus on juba väljas: puhastame ekraani ja suuname brauseris.
				echo '<style>body{visibility:hidden}</style><script>location.replace(' . wp_json_encode( esc_url_raw( $to ) ) . ');</script><noscript><meta http-equiv="refresh" content="0;url=' . esc_url( $to ) . '"></noscript>';
				exit;
			}
			wp_safe_redirect( $to );
			exit;
		}
		if ( ! isset( $_POST['sl_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sl_nonce'] ) ), 'sl_action' ) ) {
			self::flash( 'Leht aegus. Proovi uuesti.', 'err' );
			self::back();
		}
		global $wpdb;
		$do    = sanitize_key( self::p( 'sl_do' ) );
		$admin = Access::is_admin();

		if ( Social::handle( $do ) ) {
			self::back( 'sotsiaalmeedia' );
		}

		switch ( $do ) {
			case 'entry_save':
				$id               = (int) self::p( 'id' );
				list( $err, $new ) = Service::save( wp_unslash( $_POST ), $id ); // phpcs:ignore
				if ( $err ) {
					self::flash( $err, 'err' );
					set_transient( 'sl_form_' . get_current_user_id(), wp_unslash( $_POST ), 120 ); // phpcs:ignore
					self::back( 'kanne', $id ? array( 'id' => $id ) : array() );
				}
				self::flash( $admin ? 'Kanne salvestatud.' : 'Kanne salvestatud ja saadetud kinnitamiseks.' );
				self::back( $admin ? ( sanitize_key( self::p( 'tagasi' ) ) ?: 'kanded' ) : ( 'graafik' === self::p( 'tagasi' ) ? 'graafik' : '' ), 'graafik' === self::p( 'tagasi' ) ? array( 'kuu' => substr( self::p( 'work_date' ), 0, 7 ) ) : array() );
				break;

			case 'entry_done':
				$e  = Repo::entry( (int) self::p( 'id' ) );
				$me = Access::employee();
				if ( $e && $me && (int) $e['employee_id'] === (int) $me['id'] && Calc::PLANNED === $e['status'] ) {
					list( $err ) = Service::save( $e, (int) $e['id'] );
					self::flash( $err ?: 'Märgitud tehtuks. Ootab kinnitust.', $err ? 'err' : 'ok' );
				}
				self::back();
				break;

			case 'entry_delete':
				$err = Service::delete( (int) self::p( 'id' ) );
				self::flash( $err ?: 'Kanne kustutatud.', $err ? 'err' : 'ok' );
				self::back( $admin ? 'kanded' : '' );
				break;

			case 'status':
				self::need_admin();
				$ids = isset( $_POST['ids'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['ids'] ) ) : array(); // phpcs:ignore
				$to  = sanitize_key( self::p( 'to' ) );
				if ( ! $ids ) {
					self::flash( 'Vali vähemalt üks kanne.', 'err' );
				} elseif ( isset( Calc::STATUSES[ $to ] ) ) {
					list( $n, $errs ) = Service::set_status( $ids, $to, self::p( 'reason' ) );
					$verb             = array( Calc::CONFIRMED => 'Kinnitatud', Calc::REJECTED => 'Tagasi lükatud', Calc::PENDING => 'Saadetud tagasi ootele', Calc::PLANNED => 'Märgitud planeerituks' )[ $to ];
					if ( $n ) {
						self::flash( $verb . ': ' . $n . ( 1 === $n ? ' kanne.' : ' kannet.' ) );
					}
					foreach ( $errs as $e ) {
						self::flash( $e, 'err' );
					}
				}
				self::back( self::p( 'tagasi' ) ?: 'ootel' );
				break;

			case 'month_lock':
			case 'month_unlock':
				self::need_admin();
				$m   = self::p( 'kuu' );
				$err = Service::lock_month( $m, 'month_lock' === $do );
				self::flash( $err ?: ( 'month_lock' === $do ? 'Kuu on märgitud Saloninfrasse sisestatuks ja lukus.' : 'Lukk on maha võetud.' ), $err ? 'err' : 'ok' );
				self::back( 'kokkuvote', array( 'kuu' => $m ) );
				break;

			case 'emp_save':
				self::need_admin();
				$id    = (int) self::p( 'id' );
				$name  = sanitize_text_field( self::p( 'name' ) );
				$email = sanitize_email( self::p( 'email' ) );
				if ( '' === $name ) {
					self::flash( 'Nimi on puudu.', 'err' );
					self::back( 'tootajad' );
				}
				$row = array(
					'name'   => $name,
					'email'  => $email,
					'color'  => max( 1, min( 11, (int) self::p( 'color' ) ) ),
					'active' => '' !== self::p( 'active' ) ? 1 : 0,
					'social' => '' !== self::p( 'social' ) ? 1 : 0,
				);
				$u   = $email ? get_user_by( 'email', $email ) : false;
				if ( $u ) {
					$row['user_id'] = (int) $u->ID;
				}
				if ( $id ) {
					$wpdb->update( Install::t( 'employees' ), $row, array( 'id' => $id ) );
					Sync::touch( array_map( static fn( $e ) => (int) $e['id'], Repo::entries( array( 'employee_id' => $id, 'from' => Calc::today() ) ) ) );
				} else {
					$row['created_at'] = Calc::now();
					$wpdb->insert( Install::t( 'employees' ), $row );
				}
				self::flash( 'Töötaja salvestatud.' );
				self::back( 'tootajad' );
				break;

			case 'emp_social':
				self::need_admin();
				$emp = self::employee_of( (int) self::p( 'user_id' ) );
				if ( $emp ) {
					$on = 'on' === self::p( 'mode' ) ? 1 : 0;
					$wpdb->update( Install::t( 'employees' ), array( 'social' => $on ), array( 'id' => (int) $emp['id'] ) );
					self::flash( $on ? 'Sotsiaalmeedia vaade on talle nüüd nähtav.' : 'Sotsiaalmeedia vaade on tal nüüd peidetud.' );
				}
				self::back( 'tootajad' );
				break;

			case 'emp_quick':
				// Inimese kaardilt (teine plugin): lisa kasutaja töötajaks või muuda aktiivsust.
				self::need_admin();
				$user = get_userdata( (int) self::p( 'user_id' ) );
				if ( ! $user ) {
					self::flash( 'Kasutajat ei leitud.', 'err' );
					self::back( 'tootajad' );
				}
				$emp = self::employee_of( (int) $user->ID, (string) $user->user_email );
				if ( 'off' === self::p( 'mode' ) ) {
					if ( $emp ) {
						$wpdb->update( Install::t( 'employees' ), array( 'active' => 0 ), array( 'id' => (int) $emp['id'] ) );
						self::flash( 'Lisatööde töötaja on nüüd mitteaktiivne. Varasemad kanded jäävad alles.' );
					}
				} else {
					$id = self::add_employee( (int) $user->ID, (string) $user->display_name, (string) $user->user_email );
					if ( $id && ! array_intersect( (array) $user->roles, array( 'administrator', Install::ROLE ) ) ) {
						$user->add_role( Install::ROLE );
					}
					self::flash( $id ? 'Lisatud lisatööde töötajaks. Määra talle ka tunnihind.' : 'Lisamine ebaõnnestus.', $id ? 'ok' : 'err' );
				}
				self::back( 'tootajad' );
				break;

			case 'emp_invite':
				self::need_admin();
				$err = self::invite( (int) self::p( 'id' ) );
				self::flash( $err ?: 'Kutse saadetud.', $err ? 'err' : 'ok' );
				self::back( 'tootajad' );
				break;

			case 'rate_add':
				self::need_admin();
				$emp   = (int) self::p( 'employee_id' );
				$cents = Calc::parse_eur( self::p( 'rate' ) );
				$from  = self::p( 'valid_from' );
				if ( ! Repo::employee( $emp ) || null === $cents || ! Calc::valid_date( $from ) ) {
					self::flash( 'Sisesta tunnihind (nt 12,50) ja kehtivuse alguskuupäev.', 'err' );
				} else {
					$wpdb->delete( Install::t( 'rates' ), array( 'employee_id' => $emp, 'valid_from' => $from ) );
					$wpdb->insert(
						Install::t( 'rates' ),
						array(
							'employee_id' => $emp,
							'rate_cents'  => $cents,
							'valid_from'  => $from,
							'created_by'  => get_current_user_id(),
							'created_at'  => Calc::now(),
						)
					);
					Repo::log( 0, 'tunnihind', array( 'töötaja' => array( '', (string) Repo::employee( $emp )['name'] ), 'hind' => array( '', Calc::eur( $cents ) ), 'alates' => array( '', $from ) ) );
					self::flash( 'Tunnihind salvestatud. See kehtib kannetele alates ' . gmdate( 'd.m.Y', strtotime( $from ) ) . '.' );
				}
				self::back( 'tootajad', array( 'id' => $emp ) );
				break;

			case 'rate_delete':
				self::need_admin();
				$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Install::t( 'rates' ) . ' WHERE id = %d', (int) self::p( 'id' ) ), ARRAY_A );
				if ( $r ) {
					$wpdb->delete( Install::t( 'rates' ), array( 'id' => (int) $r['id'] ) );
					Repo::log( 0, 'tunnihind kustutatud', array( 'hind' => array( Calc::eur( (int) $r['rate_cents'] ), '' ), 'alates' => array( (string) $r['valid_from'], '' ) ) );
					self::flash( 'Tunnihind kustutatud.' );
				}
				self::back( 'tootajad', array( 'id' => (int) ( $r['employee_id'] ?? 0 ) ) );
				break;

			case 'type_save':
				self::need_admin();
				$names = isset( $_POST['name'] ) ? (array) wp_unslash( $_POST['name'] ) : array(); // phpcs:ignore
				foreach ( $names as $tid => $name ) {
					$name = sanitize_text_field( (string) $name );
					$row  = array(
						'name'   => $name,
						'sort'   => (int) ( $_POST['sort'][ $tid ] ?? 0 ), // phpcs:ignore
						'active' => empty( $_POST['active'][ $tid ] ) ? 0 : 1, // phpcs:ignore
					);
					if ( 'new' === (string) $tid ) {
						if ( '' !== $name ) {
							$row['active'] = 1;
							$wpdb->insert( Install::t( 'types' ), $row );
						}
					} elseif ( '' !== $name ) {
						$wpdb->update( Install::t( 'types' ), $row, array( 'id' => (int) $tid ) );
					}
				}
				self::flash( 'Tööliigid salvestatud.' );
				self::back( 'liigid' );
				break;

			case 'settings_save':
				self::need_admin();
				$old_id = Google::calendar_id();
				update_option( 'sl_gcal_id', sanitize_text_field( self::p( 'gcal_id' ) ), false );
				$key = self::p( 'gcal_key' );
				if ( '' !== $key ) {
					$j = json_decode( $key, true );
					if ( is_array( $j ) && ! empty( $j['client_email'] ) && ! empty( $j['private_key'] ) ) {
						update_option( 'sl_gcal_key', (string) wp_json_encode( $j ), false );
					} else {
						self::flash( 'Teenuskonto võti ei ole õige JSON. Kleebi kogu allalaaditud faili sisu.', 'err' );
					}
				}
				if ( '' !== self::p( 'gcal_key_remove' ) ) {
					delete_option( 'sl_gcal_key' );
				}
				$cals = array();
				foreach ( (array) ( $_POST['cal'] ?? array() ) as $c ) { // phpcs:ignore
					$c = (array) wp_unslash( $c );
					if ( '' === trim( (string) ( $c['name'] ?? '' ) ) ) {
						continue;
					}
					$cals[] = array(
						'name'       => sanitize_text_field( (string) $c['name'] ),
						'id'         => sanitize_text_field( (string) ( $c['id'] ?? '' ) ),
						'color'      => sanitize_hex_color( (string) ( $c['color'] ?? '' ) ) ?: '#c9a24b',
						'staff_edit' => empty( $c['staff_edit'] ) ? 0 : 1,
					);
				}
				update_option( 'sl_plan_cals', $cals, false );
				Plan::bust();
				if ( $old_id !== Google::calendar_id() && '' !== $old_id ) {
					Sync::resend_all();
					self::flash( 'Kalender vahetus: kõik kanded saadetakse uude kalendrisse. Vanast kalendrist sündmusi ei kustutata.' );
				}
				self::flash( 'Seaded salvestatud.' );
				self::back( 'seaded' );
				break;

			case 'gcal_test':
				self::need_admin();
				$ids = array_merge( array( array( 'name' => 'Töötajate kalender', 'id' => Google::calendar_id() ) ), Plan::calendars( true ) );
				foreach ( $ids as $c ) {
					if ( '' === $c['id'] ) {
						self::flash( $c['name'] . ': kalendri ID on sisestamata.', 'err' );
						continue;
					}
					$res = Google::request( 'GET', Google::events_path( $c['id'] ), null, array( 'maxResults' => 1 ) );
					self::flash( $c['name'] . ': ' . ( is_wp_error( $res ) ? $res->get_error_message() : 'ühendus töötab.' ), is_wp_error( $res ) ? 'err' : 'ok' );
				}
				self::back( 'seaded' );
				break;

			case 'sync_retry':
				self::need_admin();
				$n = Sync::run( true );
				$h = Sync::health();
				self::flash( 'Kalendrisse saadetud: ' . $n . '. Ootel või veaga: ' . ( $h['errors'] + $h['waiting'] ) . '.', $h['errors'] ? 'err' : 'ok' );
				self::back( self::p( 'tagasi' ) ?: 'seaded' );
				break;

			case 'sync_resend':
				self::need_admin();
				Sync::resend_all();
				Sync::run( true );
				self::flash( 'Kõik kanded saadetakse kalendrisse uuesti. Suurema hulga puhul võtab see mõne minuti.' );
				self::back( 'seaded' );
				break;

			case 'plan_save':
				$err = Plan::save( (int) self::p( 'cal' ), sanitize_text_field( self::p( 'event_id' ) ), wp_unslash( $_POST ) ); // phpcs:ignore
				self::flash( $err ?: 'Sündmus salvestatud Google\'i kalendrisse.', $err ? 'err' : 'ok' );
				self::back( 'plaan', array( 'a' => substr( self::p( 'start' ), 0, 4 ) ?: gmdate( 'Y' ), 'k' => (int) substr( self::p( 'start' ), 5, 2 ) ) );
				break;

			case 'plan_delete':
				$err = Plan::delete( (int) self::p( 'cal' ), sanitize_text_field( self::p( 'event_id' ) ) );
				self::flash( $err ?: 'Sündmus kustutatud.', $err ? 'err' : 'ok' );
				self::back( 'plaan', array( 'a' => (int) self::p( 'a' ), 'k' => (int) self::p( 'k' ) ) );
				break;
		}
		self::back();
	}

	/** Loo töötajale konto (või seo olemasolev) ja saada kutse. Vajutab admin, mitte süsteem ise. */
	private static function invite( int $emp_id ): ?string {
		global $wpdb;
		$emp = Repo::employee( $emp_id );
		if ( ! $emp || ! is_email( $emp['email'] ) ) {
			return 'Töötajal puudub korrektne e-posti aadress.';
		}
		$user = get_user_by( 'email', $emp['email'] );
		$new  = false;
		if ( ! $user ) {
			$login = sanitize_user( strtok( $emp['email'], '@' ), true );
			$base  = $login ?: 'tootaja';
			$i     = 1;
			while ( username_exists( $login ) ) {
				$login = $base . ( ++$i );
			}
			$uid = wp_insert_user(
				array(
					'user_login'   => $login,
					'user_email'   => $emp['email'],
					'display_name' => $emp['name'],
					'first_name'   => $emp['name'],
					'user_pass'    => wp_generate_password( 32 ),
					'role'         => Install::ROLE,
				)
			);
			if ( is_wp_error( $uid ) ) {
				return 'Kontot ei saanud luua: ' . $uid->get_error_message();
			}
			$user = get_user_by( 'id', $uid );
			$new  = true;
		}
		if ( get_user_meta( (int) $user->ID, 'sl_nopass', true ) ) {
			$new = true; // konto loodi ilma kutseta, parooli tal veel ei ole
		}
		$wpdb->update( Install::t( 'employees' ), array( 'user_id' => (int) $user->ID, 'invited_at' => Calc::now() ), array( 'id' => $emp_id ) );

		$lines = array( 'Tere, ' . $emp['name'] . '!', '', 'Sulle on loodud ligipääs Sasipea lisatööde arvestusele. Seal saad kirja panna tehtud tööd ja näha oma lisatasu.', '' );
		if ( $new ) {
			$key = get_password_reset_key( $user );
			if ( is_wp_error( $key ) ) {
				return 'Kutse linki ei saanud luua: ' . $key->get_error_message();
			}
			$lines[] = 'Sea endale parool siin (link kehtib ühe päeva):';
			$lines[] = network_site_url( 'wp-login.php?action=rp&key=' . $key . '&login=' . rawurlencode( $user->user_login ), 'login' );
			$lines[] = '';
			$lines[] = 'Pärast parooli seadmist logi sisse siin:';
		} else {
			$lines[] = 'Logi sisse oma olemasoleva e-posti ja parooliga:';
		}
		$lines[] = self::url();
		$lines[] = '';
		$lines[] = 'Telefonis saad lehe lisada avaekraanile, siis avaneb see nagu äpp.';
		if ( ! wp_mail( $emp['email'], 'Sasipea: ligipääs lisatööde arvestusele', implode( "\n", $lines ) ) ) {
			return 'Konto on olemas, aga kirja saatmine ebaõnnestus. Proovi uuesti.';
		}
		delete_user_meta( (int) $user->ID, 'sl_nopass' );
		return null;
	}
}
