<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

/**
 * Lehe üldine turvakate. Broneerimisleht on avalik ja WordPressi enda sisselogimisleht (wp-login.php)
 * jääb töölaua kõrval alles, seepärast kaitstakse ka seda:
 *
 *  - parooli äraarvamise piirang kehtib igal sisselogimise teel (töölaud, /tood/, wp-login.php, XML-RPC);
 *  - XML-RPC on välja lülitatud (seda kasutavad peamiselt paroolide proovijad);
 *  - kasutajanimesid ei saa väljastpoolt küsida (REST, ?author=1, sisukaart, sisselogimise veateade);
 *  - rakenduseparoole saab teha ainult lehe administraator;
 *  - brauserile antakse kaasa turvapäised.
 *
 * Kõik peale sisselogimise piirangu saab välja lülitada: add_filter( 'sb_harden_site', '__return_false' );
 */
final class Hardening {

	public const LOGIN_MAX    = 20;
	public const LOGIN_WINDOW = 10 * MINUTE_IN_SECONDS;

	public static function init(): void {
		// Parooli äraarvamise piirang on alati sees: töölaua sisselogimine toetub samale loendurile.
		add_action( 'wp_login_failed', array( self::class, 'count_failure' ), 10, 2 );
		add_filter( 'authenticate', array( self::class, 'throttle' ), 200 );
		if ( ! apply_filters( 'sb_harden_site', true ) ) {
			return;
		}
		add_filter( 'wp_login_errors', array( self::class, 'vague_error' ) );

		add_filter( 'xmlrpc_enabled', '__return_false' );
		add_filter( 'xmlrpc_methods', '__return_empty_array' );
		add_filter( 'wp_headers', array( self::class, 'headers' ) );
		remove_action( 'wp_head', 'wp_generator' );

		add_filter( 'rest_endpoints', array( self::class, 'hide_user_endpoints' ) );
		add_action( 'template_redirect', array( self::class, 'block_author_scan' ), 1 );
		add_filter( 'wp_sitemaps_add_provider', array( self::class, 'no_user_sitemap' ), 10, 2 );
		add_filter( 'wp_is_application_passwords_available_for_user', array( self::class, 'app_passwords' ), 20, 2 );
	}

	/* ---------- Sisselogimine ---------- */

	/** Ebaõnnestunud katse läheb kirja; piirangu enda keeldumist ei loeta, muidu ei saaks lukk kunagi lahti. */
	public static function count_failure( $username, $error = null ): void {
		if ( $error instanceof \WP_Error && 'sb_rate' === $error->get_error_code() ) {
			return;
		}
		Security::hit( 'login', self::LOGIN_WINDOW );
	}

	/** Liiga palju valesid paroole samalt aadressilt: ka õige parooliga ei saa enne sisse, kui aeg on möödas. */
	public static function throttle( $user ) {
		if ( Security::limited( 'login', self::LOGIN_MAX ) ) {
			return new \WP_Error( 'sb_rate', __( 'Liiga palju katseid. Proovi kümne minuti pärast uuesti.', 'sasipea-broneering' ) );
		}
		return $user;
	}

	/** wp-login.php ei ütle, kas viga oli kasutajanimes või paroolis. */
	public static function vague_error( $errors ) {
		if ( $errors instanceof \WP_Error && array_intersect( $errors->get_error_codes(), array( 'invalid_username', 'invalid_email', 'incorrect_password' ) ) ) {
			return new \WP_Error( 'sb_login', __( 'Vale kasutajanimi või parool.', 'sasipea-broneering' ) );
		}
		return $errors;
	}

	/* ---------- Kasutajanimede varjamine ---------- */

	/** Marsruudid, mis näitavad kasutajate nimekirja. Puhas funktsioon (testitav). */
	public static function is_user_route( string $route ): bool {
		return 1 === preg_match( '#^/wp/v2/users(/|$)#', $route );
	}

	public static function hide_user_endpoints( $endpoints ) {
		if ( ! is_array( $endpoints ) || is_user_logged_in() ) {
			return $endpoints;
		}
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( self::is_user_route( (string) $route ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	/** /?author=1 suunaks muidu aadressile, kus on kasutajanimi sees. */
	public static function block_author_scan(): void {
		if ( is_user_logged_in() || ! ( isset( $_GET['author'] ) || is_author() ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		wp_safe_redirect( home_url( '/' ), 302 );
		exit;
	}

	public static function no_user_sitemap( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}

	/** Rakenduseparool möödub sisselogimise aknast; salongi kontodel pole seda vaja. */
	public static function app_passwords( $available, $user ) {
		return $available && $user instanceof \WP_User && user_can( $user, 'manage_options' );
	}

	/* ---------- Päised ---------- */

	/**
	 * Lisab turvapäised, olemasolevaid üle kirjutamata. Puhas funktsioon (testitav).
	 *
	 * @param array<string,string> $headers
	 * @return array<string,string>
	 */
	public static function with_headers( array $headers, bool $ssl ): array {
		$add = array(
			'X-Content-Type-Options' => 'nosniff',
			'Referrer-Policy'        => 'strict-origin-when-cross-origin',
		);
		if ( $ssl ) {
			// Brauser jätab meelde, et leht käib ainult üle HTTPS-i (30 päeva).
			$add['Strict-Transport-Security'] = 'max-age=2592000';
		}
		$have = array_change_key_case( $headers, CASE_LOWER );
		foreach ( $add as $k => $v ) {
			if ( ! isset( $have[ strtolower( $k ) ] ) ) {
				$headers[ $k ] = $v;
			}
		}
		return $headers;
	}

	public static function headers( $headers ) {
		return self::with_headers( is_array( $headers ) ? $headers : array(), is_ssl() );
	}
}
