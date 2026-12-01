<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

/**
 * [sasipea_broneering] – avalik broneerimisvorm (ja ?halda=TOKEN korral broneeringu haldus).
 * [sasipea_broneeri_nupp] – nupp, mis avab sama vormi lehe peal pop-up aknas.
 * [sasipea_praktikant] – sisseloginud juuksuriõpilase enda graafik.
 */
final class Shortcode {

	public static function init(): void {
		add_shortcode( 'sasipea_broneering', array( self::class, 'render' ) );
		add_shortcode( 'sasipea_broneeri_nupp', array( self::class, 'render_button' ) );
		add_shortcode( 'sasipea_praktikant', array( self::class, 'render_staff' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'register' ) );
	}

	public static function register(): void {
		wp_register_style( 'sb-booking', SB_URL . 'assets/css/booking.css', array(), SB_VERSION );
		wp_register_script( 'sb-booking', SB_URL . 'assets/js/booking.js', array(), SB_VERSION, true );
		wp_register_style( 'sb-planner', SB_URL . 'assets/css/planner.css', array(), SB_VERSION );
		wp_register_script( 'sb-planner', SB_URL . 'assets/js/planner.js', array(), SB_VERSION, true );
	}

	/** Vormi juurelement koos seadistusega; JavaScript ehitab sisu. */
	private static function app(): string {
		wp_enqueue_style( 'sb-booking' );
		wp_enqueue_script( 'sb-booking' );
		$set    = Settings::get();
		$token  = isset( $_GET['halda'] ) ? sanitize_key( wp_unslash( $_GET['halda'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- token on ise volitus.
		$config = array(
			'rest'        => esc_url_raw( rest_url( Rest\PublicController::NS . '/' ) ),
			'manageToken' => preg_match( '/^[a-f0-9]{64}$/', $token ) ? $token : '',
			'privacyUrl'  => str_starts_with( $set['privacy_url'], 'http' ) ? $set['privacy_url'] : home_url( $set['privacy_url'] ),
			'consents'    => $set['consent_texts'],
			'phone'       => $set['salon_phone'],
			'bookUrl'     => Settings::booking_url(),
			'email'       => is_email( (string) $set['from_email'] ) ? (string) $set['from_email'] : '',
			// Kuud, mille töögraafik on koostatud. null = piirangut pole (kehtib nädalapõhi).
			'months'      => empty( $set['require_month'] ) ? null : self::open_months(),
		);
		return '<div class="sb-app" data-sb-config="' . esc_attr( wp_json_encode( $config ) ) . '">'
			. '<noscript>' . esc_html__( 'Broneerimiseks luba brauseris JavaScript või helista meile.', 'sasipea-broneering' ) . '</noscript>'
			. '<p class="sb-loading">' . esc_html__( 'Laen…', 'sasipea-broneering' ) . '</p></div>';
	}

	/** Lehel on korraga üks vorm: kas otse lehe sees või pop-up aknas. */
	private static bool $rendered = false;

	public static function render(): string {
		if ( self::$rendered ) {
			return '';
		}
		self::$rendered = true;
		return self::app();
	}

	/**
	 * Nupp "Broneeri aeg", mis avab vormi lehe peal pop-up aknas.
	 * [sasipea_broneeri_nupp tekst="Broneeri aeg" klass="minu-nupp"]. Tühi tekst="" jätab nupu ära (akna avab link aadressiga #broneeri).
	 * Akna avab ka iga link samal lehel, mille aadress lõpeb #broneeri.
	 */
	public static function render_button( $atts ): string {
		$atts = shortcode_atts( array( 'tekst' => __( 'Broneeri aeg', 'sasipea-broneering' ), 'klass' => '' ), $atts, 'sasipea_broneeri_nupp' );
		$out  = '';
		if ( '' !== trim( (string) $atts['tekst'] ) ) {
			$class = '' !== $atts['klass'] ? implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', trim( (string) $atts['klass'] ) ) ) ) : 'sb-open-btn';
			// Link viib broneerimislehele, kui JavaScript puudub; muidu avab akna.
			$out .= '<a class="' . esc_attr( $class ) . '" href="' . esc_url( Settings::booking_url() ) . '" data-sb-open role="button">' . esc_html( $atts['tekst'] ) . '</a>';
		}
		if ( self::$rendered ) {
			return $out; // aken (või lehesisene vorm) on juba olemas, lisandub ainult nupp
		}
		self::$rendered = true;
		$set  = Settings::get();
		$foot = array_filter( array( 'Sasipea Akadeemia', (string) $set['salon_address'] ) );
		$tel  = preg_replace( '/[^\d+]/', '', (string) $set['salon_phone'] );
		return $out
			. '<dialog class="sb-modal" aria-labelledby="sb-modal-title">'
			. '<div class="sb-modal-head"><div>'
			. '<p class="sb-eyebrow">' . esc_html__( 'Sasipea Akadeemia · õppesalong', 'sasipea-broneering' ) . '</p>'
			. '<p class="sb-modal-title" id="sb-modal-title">' . esc_html__( 'Aja broneerimine', 'sasipea-broneering' ) . '</p>'
			. '</div><button type="button" class="sb-modal-close" aria-label="' . esc_attr__( 'Sulge', 'sasipea-broneering' ) . '">&times;</button></div>'
			. '<div class="sb-modal-body">' . self::app() . '</div>'
			. '<p class="sb-modal-foot">' . esc_html( implode( ', ', $foot ) )
			. ( $tel ? ' · <a href="tel:' . esc_attr( $tel ) . '">' . esc_html( (string) $set['salon_phone'] ) . '</a>' : '' ) . '</p>'
			. '</dialog>';
	}

	/** Koostatud töögraafikuga kuud alates jooksvast kuust, kasvavas järjekorras. */
	public static function open_months(): array {
		$now = wp_date( 'Y-m', null, Settings::tz() );
		$out = array_values( array_filter( Repo::months(), static fn( $m ) => preg_match( '/^\d{4}-\d{2}$/', $m ) && $m >= $now ) );
		sort( $out );
		return $out;
	}

	public static function render_staff(): string {
		if ( ! is_user_logged_in() ) {
			return '<p>' . sprintf(
				/* translators: %s: login link */
				esc_html__( 'Graafiku nägemiseks %s.', 'sasipea-broneering' ),
				'<a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'logi sisse', 'sasipea-broneering' ) . '</a>'
			) . '</p>';
		}
		if ( ! current_user_can( 'sb_view_own' ) && ! current_user_can( 'sb_manage_bookings' ) ) {
			return '<p>' . esc_html__( 'Sul pole õigust seda lehte vaadata.', 'sasipea-broneering' ) . '</p>';
		}
		Admin::enqueue_planner( false );
		return '<div id="sb-planner" class="sb-planner-front"></div>';
	}
}
