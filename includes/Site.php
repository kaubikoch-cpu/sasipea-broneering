<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

/**
 * Lehe oma raam (seade "site_frame"): avaleht broneerimisnupu ja sisselogimise kohtadega ning
 * sama päis ja jalus kõigil WordPressi lehtedel (nt /broneeri/). Teema kujundust ei kasutata,
 * nii et kogu leht on sama näoga mis broneerimisvorm.
 *
 * Teised Sasipea pluginad lisavad oma sisselogimise kaardi filtriga `sasipea_home_entries`:
 * võti => array( title, text, url, button, order ). Kaart on avalik, ligipääsu kontrollib sihtleht ise.
 */
final class Site {

	public static function init(): void {
		add_action( 'template_redirect', array( self::class, 'maybe_render' ), 5 );
	}

	public static function enabled(): bool {
		return ! empty( Settings::get()['site_frame'] );
	}

	public static function maybe_render(): void {
		if ( ! self::enabled() || is_feed() || is_embed() || is_preview() || is_customize_preview() ) {
			return;
		}
		if ( is_front_page() || is_home() ) {
			self::render( '', self::home(), 'home' );
			exit;
		}
		if ( is_page() ) {
			$post = get_queried_object();
			if ( ! $post instanceof \WP_Post || post_password_required( $post ) ) {
				return;
			}
			// Lühikoodide stiilid ja skriptid registreeritakse muidu alles teema päises.
			Shortcode::register();
			if ( function_exists( 'sam_register_assets' ) ) {
				sam_register_assets();
			}
			$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- sama, mida teeb the_post().
			setup_postdata( $post );
			$content = (string) apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPressi enda filter.
			$is_form = has_shortcode( $post->post_content, 'sasipea_broneering' );
			$title   = get_the_title( $post );
			$body    = '<section class="sbs-page' . ( $is_form ? ' sbs-page-form' : '' ) . '"><div class="sbs-wrap' . ( $is_form ? '' : ' sbs-narrow' ) . '">'
				. ( $is_form ? '' : '<h1>' . esc_html( $title ) . '</h1>' )
				. '<div class="sbs-content">' . $content . '</div></div></section>';
			self::render( $title, $body, $is_form ? 'book' : 'page' );
			exit;
		}
	}

	/* ---------- avaleht ---------- */

	/** Sisselogimise kaardid: juuksuriõpilane, juhendaja ja teiste pluginate omad. */
	public static function entries(): array {
		$url     = Dashboard::url();
		$entries = array(
			'opilane'   => array(
				'title'  => __( 'Juuksuriõpilane', 'sasipea-broneering' ),
				'text'   => __( 'Sinu päevaplaan, broneeringud ja töögraafik.', 'sasipea-broneering' ),
				'url'    => $url,
				'button' => __( 'Logi sisse', 'sasipea-broneering' ),
				'order'  => 10,
			),
			'juhendaja' => array(
				'title'  => __( 'Juhendaja', 'sasipea-broneering' ),
				'text'   => __( 'Salongi päevaplaan, kassa, töögraafik ja kliendid.', 'sasipea-broneering' ),
				'url'    => $url,
				'button' => __( 'Logi sisse', 'sasipea-broneering' ),
				'order'  => 20,
			),
		);
		try {
			$entries = apply_filters( 'sasipea_home_entries', $entries );
		} catch ( \Throwable $e ) {
			unset( $e ); // teise plugina viga ei tohi avalehte maha võtta
		}
		return self::clean_entries( $entries );
	}

	/** Puhasta ja järjesta kaardid; vigased read jäetakse välja. */
	public static function clean_entries( $entries ): array {
		$out = array();
		foreach ( is_array( $entries ) ? $entries : array() as $key => $e ) {
			if ( ! is_array( $e ) || ! is_string( $e['title'] ?? null ) || ! is_string( $e['url'] ?? null ) || '' === trim( $e['title'] ) || '' === trim( $e['url'] ) ) {
				continue;
			}
			$out[ (string) $key ] = array(
				'title'  => trim( $e['title'] ),
				'text'   => is_string( $e['text'] ?? null ) ? trim( $e['text'] ) : '',
				'url'    => trim( $e['url'] ),
				'button' => is_string( $e['button'] ?? null ) && '' !== trim( $e['button'] ) ? trim( $e['button'] ) : 'Logi sisse',
				'order'  => is_numeric( $e['order'] ?? null ) ? (int) $e['order'] : 100,
			);
		}
		uasort( $out, static fn( $a, $b ) => $a['order'] <=> $b['order'] );
		return $out;
	}

	/**
	 * Lahtiolekuajad ridadena, järjestikused sama ajaga päevad koos:
	 * [ [ 'T, N', '12:00–19:00' ], [ 'K, R', '10:00–16:00' ] ]. Suletud päevi ei näidata.
	 */
	public static function hours_lines( array $opening ): array {
		$names  = array( 1 => 'E', 2 => 'T', 3 => 'K', 4 => 'N', 5 => 'R', 6 => 'L', 7 => 'P' );
		$groups = array(); // aeg => päevad
		foreach ( $names as $n => $label ) {
			$parts = array();
			foreach ( (array) ( $opening[ (string) $n ] ?? $opening[ $n ] ?? array() ) as $r ) {
				if ( is_array( $r ) && isset( $r[0], $r[1] ) ) {
					$parts[] = $r[0] . '–' . $r[1];
				}
			}
			if ( $parts ) {
				$groups[ implode( ', ', $parts ) ][] = $n;
			}
		}
		$out = array();
		foreach ( $groups as $time => $days ) {
			$consecutive = count( $days ) > 2 && end( $days ) - $days[0] === count( $days ) - 1;
			$label       = $consecutive ? $names[ $days[0] ] . '–' . $names[ end( $days ) ] : implode( ', ', array_map( static fn( $d ) => $names[ $d ], $days ) );
			$out[]       = array( $label, (string) $time );
		}
		return $out;
	}

	private static function home(): string {
		$set  = Settings::get();
		$book = Settings::booking_url();
		$tel  = preg_replace( '/[^\d+]/', '', (string) $set['salon_phone'] );

		$h  = '<section class="sbs-hero"><div class="sbs-wrap">';
		$h .= '<p class="sbs-eyebrow">' . esc_html__( 'Sasipea Akadeemia · õppesalong', 'sasipea-broneering' ) . '</p>';
		$h .= '<h1>' . esc_html__( 'Broneeri aeg õppesalongi', 'sasipea-broneering' ) . '</h1>';
		$h .= '<p class="sbs-lead">' . esc_html__( 'Tööd teevad juuksuriõpilased juhendaja käe all. Vali teenus, juuksuriõpilane ja sobiv aeg, kinnituse saadame e-postile.', 'sasipea-broneering' ) . '</p>';
		$h .= '<p class="sbs-cta"><a class="sbs-btn" href="' . esc_url( $book ) . '">' . esc_html__( 'Broneeri aeg', 'sasipea-broneering' ) . '</a></p>';
		$h .= '<p class="sbs-hint">' . esc_html__( 'Broneeringut saad muuta ja tühistada kinnituskirjas oleva lingi kaudu.', 'sasipea-broneering' ) . '</p>';
		$h .= '</div></section>';

		// Kontakt ja lahtiolekuajad.
		$facts = array();
		if ( '' !== trim( (string) $set['salon_address'] ) ) {
			$facts[] = array( __( 'Asukoht', 'sasipea-broneering' ), esc_html( $set['salon_address'] ) );
		}
		$hours = self::hours_lines( (array) $set['opening_hours'] );
		if ( $hours ) {
			$facts[] = array( __( 'Avatud', 'sasipea-broneering' ), implode( '<br>', array_map( static fn( $l ) => esc_html( $l[0] . ' ' . $l[1] ), $hours ) ) );
		}
		$contact = array();
		if ( $tel ) {
			$contact[] = '<a href="tel:' . esc_attr( $tel ) . '">' . esc_html( $set['salon_phone'] ) . '</a>';
		}
		if ( is_email( (string) $set['from_email'] ) ) {
			$contact[] = '<a href="mailto:' . esc_attr( $set['from_email'] ) . '">' . esc_html( $set['from_email'] ) . '</a>';
		}
		if ( $contact ) {
			$facts[] = array( __( 'Kontakt', 'sasipea-broneering' ), implode( '<br>', $contact ) );
		}
		if ( $facts ) {
			$h .= '<section class="sbs-facts"><div class="sbs-wrap"><dl>';
			foreach ( $facts as $f ) {
				$h .= '<div><dt>' . esc_html( $f[0] ) . '</dt><dd>' . $f[1] . '</dd></div>';
			}
			$h .= '</dl></div></section>';
		}

		return $h;
	}

	/** Töölauad, kuhu sisseloginud kasutaja pääseb (sama nimekiri mis töölaua vahetajas). */
	private static function apps(): array {
		if ( ! is_user_logged_in() ) {
			return array();
		}
		try {
			return Dashboard::clean_apps( apply_filters( 'sasipea_apps', array() ) );
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/** Sisseloginud kasutaja töölaudade kaardid pop-up aknas. */
	private static function app_cards( array $apps ): string {
		$texts = array(
			'broneering' => __( 'Päevaplaan, broneeringud, kassa ja töögraafik.', 'sasipea-broneering' ),
			'lisatood'   => __( 'Muud tööd, tunnid ja lisatasu arvestus.', 'sasipea-broneering' ),
		);
		$h     = '<ul class="sbs-cards">';
		foreach ( $apps as $key => $a ) {
			$h .= '<li class="sbs-card sbs-card-' . esc_attr( sanitize_html_class( (string) $key ) ) . '"><h3>' . esc_html( $a['label'] ) . '</h3>'
				. ( isset( $texts[ $key ] ) ? '<p>' . esc_html( $texts[ $key ] ) . '</p>' : '' )
				. '<a class="sbs-btn sbs-btn-line" href="' . esc_url( $a['url'] ) . '">' . esc_html__( 'Ava', 'sasipea-broneering' )
				. '<span class="sbs-visually-hidden">: ' . esc_html( $a['label'] ) . '</span></a></li>';
		}
		return $h . '</ul>';
	}

	/** Sisselogimise kaardid nimekirjana (pop-up aknas). */
	private static function cards(): string {
		$in = is_user_logged_in();
		$h  = '<ul class="sbs-cards">';
		foreach ( self::entries() as $key => $e ) {
			$h .= '<li class="sbs-card sbs-card-' . esc_attr( sanitize_html_class( $key ) ) . '"><h3>' . esc_html( $e['title'] ) . '</h3>'
				. ( '' !== $e['text'] ? '<p>' . esc_html( $e['text'] ) . '</p>' : '' )
				. '<a class="sbs-btn sbs-btn-line" href="' . esc_url( $e['url'] ) . '">' . esc_html( $in ? __( 'Ava', 'sasipea-broneering' ) : $e['button'] )
				. '<span class="sbs-visually-hidden">: ' . esc_html( $e['title'] ) . '</span></a></li>';
		}
		return $h . '</ul>';
	}

	/**
	 * Pop-up aken, mis avaneb päise ja jaluse lingist igal lehel. Sisselogimata külastajale rolli valik,
	 * sisseloginule tema töölauad. Ilma JavaScriptita viib link otse töölauale (või selle sisselogimise lehele).
	 */
	private static function login_dialog(): string {
		$apps = self::apps();
		$user = is_user_logged_in() ? wp_get_current_user() : null;
		$h    = '<dialog class="sbs-modal" id="sbs-login" aria-labelledby="sbs-login-title"><div class="sbs-modal-head"><div>';
		/* translators: %s: user display name */
		$h .= '<p class="sbs-eyebrow">' . esc_html( $user ? sprintf( __( 'Sisse logitud: %s', 'sasipea-broneering' ), $user->display_name ) : __( 'Õpilasele ja töötajale', 'sasipea-broneering' ) ) . '</p>';
		$h .= '<h2 id="sbs-login-title">' . esc_html( $apps ? __( 'Töölaud', 'sasipea-broneering' ) : __( 'Sisselogimine', 'sasipea-broneering' ) ) . '</h2>';
		$h .= '</div><button type="button" class="sbs-modal-close" aria-label="' . esc_attr__( 'Sulge', 'sasipea-broneering' ) . '">&times;</button></div>';
		$h .= '<div class="sbs-modal-body">';
		if ( $apps ) {
			$h .= '<p class="sbs-muted">' . esc_html__( 'Vali, kuhu soovid minna.', 'sasipea-broneering' ) . '</p>' . self::app_cards( $apps );
		} elseif ( $user ) {
			$h .= '<p class="sbs-muted">' . esc_html__( 'Sellel kontol pole töölauale ligipääsu. Palu omanikul või juhendajal sulle õigused anda.', 'sasipea-broneering' ) . '</p>';
		} else {
			$h .= Kiosk::login_form( 'sbs-kiosk' ) . '<p class="sbs-muted">' . esc_html__( 'Vali, kes sa oled, ja logi sisse.', 'sasipea-broneering' ) . '</p>' . self::cards();
			$h .= '<p class="sbs-muted sbs-small">' . esc_html__( 'Konto saad juhendajalt e-kirjaga tulnud kutsega.', 'sasipea-broneering' )
				. ' <a href="' . esc_url( wp_lostpassword_url( Dashboard::url() ) ) . '">' . esc_html__( 'Unustasid parooli?', 'sasipea-broneering' ) . '</a></p>';
		}
		if ( $user ) {
			$h .= '<p class="sbs-muted sbs-small sbs-modal-links">';
			if ( current_user_can( 'manage_options' ) ) {
				$h .= '<a href="' . esc_url( admin_url() ) . '">' . esc_html__( 'WordPressi töölaud', 'sasipea-broneering' ) . '</a>';
			}
			$h .= '<a href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">' . esc_html__( 'Logi välja', 'sasipea-broneering' ) . '</a></p>';
		}
		$h .= '</div></dialog>';
		$h .= '<script>(function(){var d=document.getElementById("sbs-login");if(!d||!d.showModal)return;'
			. 'document.addEventListener("click",function(e){var a=e.target.closest?e.target.closest("[data-sbs-login]"):null;if(a){e.preventDefault();d.showModal();return;}'
			. 'if(e.target===d||(e.target.closest&&e.target.closest(".sbs-modal-close")))d.close();});})();</script>';
		return $h;
	}

	/* ---------- raam ---------- */

	private static function render( string $title, string $body, string $kind ): void {
		$set   = Settings::get();
		$name  = (string) $set['from_name'];
		$book  = Settings::booking_url();
		$home  = home_url( '/' );
		$tel   = preg_replace( '/[^\d+]/', '', (string) $set['salon_phone'] );
		$priv  = str_starts_with( (string) $set['privacy_url'], 'http' ) ? (string) $set['privacy_url'] : home_url( (string) $set['privacy_url'] );
		$web   = trim( (string) $set['salon_web'] );
		$apps  = self::apps();
		$login = $apps ? reset( $apps )['url'] : Dashboard::url();
		$label = $apps ? __( 'Töölaud', 'sasipea-broneering' ) : __( 'Sisselogimine', 'sasipea-broneering' );

		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		if ( is_user_logged_in() ) {
			nocache_headers();
		}

		echo '<!doctype html><html lang="et"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
		if ( ! get_option( 'blog_public' ) ) {
			echo '<meta name="robots" content="noindex, nofollow">';
		}
		echo '<title>' . esc_html( '' !== $title ? $title . ' · ' . $name : $name . ' · ' . __( 'aja broneerimine', 'sasipea-broneering' ) ) . '</title>';
		if ( 'home' === $kind ) {
			echo '<meta name="description" content="' . esc_attr__( 'Broneeri aeg Sasipea Akadeemia õppesalongi. Tööd teevad juuksuriõpilased juhendaja käe all.', 'sasipea-broneering' ) . '">';
		}
		$icon = get_site_icon_url( 64 );
		if ( $icon ) {
			echo '<link rel="icon" href="' . esc_url( $icon ) . '">';
		}
		echo '<link rel="stylesheet" href="' . esc_url( SB_URL . 'assets/css/site.css?ver=' . SB_VERSION ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources -- oma leht ilma teemata.
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		wp_dequeue_style( 'admin-bar' ); // sisseloginud adminile lisatud haldusriba failid: riba ennast siin ei ole
		wp_dequeue_script( 'admin-bar' );
		wp_print_styles(); // lehe sisus kasutatud lühikoodide stiilid
		echo '</head><body class="sbs sbs-' . esc_attr( $kind ) . '">';
		echo '<a class="sbs-skip" href="#sisu">' . esc_html__( 'Liigu sisu juurde', 'sasipea-broneering' ) . '</a>';

		echo '<header class="sbs-top"><div class="sbs-wrap">';
		echo '<a class="sbs-brand" href="' . esc_url( $home ) . '">' . esc_html( $name ) . '<small>' . esc_html__( 'Õppesalong', 'sasipea-broneering' ) . '</small></a>';
		echo '<nav aria-label="' . esc_attr__( 'Peamenüü', 'sasipea-broneering' ) . '">';
		echo '<a class="sbs-nav-link" data-sbs-login href="' . esc_url( $login ) . '">' . esc_html( $label ) . '</a>';
		if ( 'book' !== $kind ) {
			echo '<a class="sbs-btn sbs-btn-small" href="' . esc_url( $book ) . '">' . esc_html__( 'Broneeri aeg', 'sasipea-broneering' ) . '</a>';
		}
		echo '</nav></div></header>';

		echo '<main id="sisu">' . $body . '</main>'; // phpcs:ignore WordPress.Security.EscapeOutput -- kokku pandud escape'itud osadest ja the_content väljundist.

		echo '<footer class="sbs-foot"><div class="sbs-wrap"><p><strong>' . esc_html( $name ) . '</strong>';
		if ( '' !== trim( (string) $set['salon_address'] ) ) {
			echo '<span>' . esc_html( $set['salon_address'] ) . '</span>';
		}
		if ( $tel ) {
			echo '<a href="tel:' . esc_attr( $tel ) . '">' . esc_html( $set['salon_phone'] ) . '</a>';
		}
		echo '</p><p>';
		if ( '' !== $web ) {
			echo '<a href="' . esc_url( str_starts_with( $web, 'http' ) ? $web : 'https://' . $web ) . '">' . esc_html( preg_replace( '#^https?://#', '', $web ) ) . '</a>';
		}
		echo '<a href="' . esc_url( $priv ) . '">' . esc_html__( 'Privaatsuspoliitika', 'sasipea-broneering' ) . '</a>';
		echo '<a data-sbs-login href="' . esc_url( $login ) . '">' . esc_html( $label ) . '</a>';
		echo '</p></div></footer>';
		echo self::login_dialog(); // phpcs:ignore WordPress.Security.EscapeOutput -- kokku pandud escape'itud osadest.
		wp_print_scripts(); // lühikoodide skriptid (nt broneerimisvorm)
		echo '</body></html>';
	}
}
