<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

/**
 * Vormid teise kodulehe sees (nt sasipeaakadeemia.ee): broneerimine ja modelliks registreerumine
 * avanevad seal pop-up aknas, andmed jõuavad siia.
 *
 * Teisele lehele lisatakse üks rida:
 *   <script src="https://SEE-LEHT/wp-content/plugins/sasipea-broneering/assets/js/embed.js" async></script>
 * Skript avab akna, mille sees on raam (iframe) aadressiga /?sb_embed=broneeri või /?sb_embed=modell.
 * Raami leht on ilma päise ja jaluseta. Küpsiseid vorm ei vaja, seega töötab see ka brauserites,
 * mis kolmanda osapoole küpsised keelavad. Raami lubatakse ainult seadetes nimetatud lehtedel.
 */
final class Embed {

	public const KINDS = array( 'broneeri', 'modell' );

	public static function init(): void {
		// Enne lehe raami (Site, 5) ja modellivormi töötlust (10).
		add_action( 'template_redirect', array( self::class, 'maybe_render' ), 4 );
	}

	/** Seadete tekst (üks leht rea kohta) puhasteks aadressideks: "https://domeen". Vigased read jäävad välja. */
	public static function origins( string $raw ): array {
		$out = array();
		foreach ( preg_split( '/[\s,]+/', strtolower( trim( $raw ) ) ) as $line ) {
			if ( '' === $line ) {
				continue;
			}
			$scheme = 'https';
			if ( preg_match( '#^(https?)://#', $line, $m ) ) {
				$scheme = $m[1];
				$line   = substr( $line, strlen( $m[0] ) );
			}
			$host = explode( '/', $line, 2 )[0];
			if ( ! preg_match( '/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}(:\d{1,5})?$/', $host ) && ! preg_match( '/^localhost(:\d{1,5})?$/', $host ) ) {
				continue;
			}
			$out[] = $scheme . '://' . $host;
			// www ja ilma: mõlemad kehtivad, et seade ei sõltuks sellest, kumba kuju leht kasutab.
			if ( ! str_starts_with( $host, 'localhost' ) ) {
				$out[] = $scheme . '://' . ( str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** Päise Content-Security-Policy väärtus: kes tohib vormi oma lehe sees näidata. */
	public static function frame_ancestors( string $raw ): string {
		return trim( "frame-ancestors 'self' " . implode( ' ', self::origins( $raw ) ) );
	}

	/** Rida, mille teise lehe haldur oma lehele lisab. */
	public static function script_tag(): string {
		return '<script src="' . esc_url( SB_URL . 'assets/js/embed.js' ) . '" async></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources -- näidis kopeerimiseks.
	}

	public static function maybe_render(): void {
		$kind = isset( $_GET['sb_embed'] ) ? sanitize_key( wp_unslash( $_GET['sb_embed'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- avalik vaade.
		if ( ! in_array( $kind, self::KINDS, true ) ) {
			return;
		}
		if ( 'modell' === $kind ) {
			if ( ! function_exists( 'sam_render_public_form' ) ) {
				return; // modellide osa on ootel (vana plugin sees)
			}
			sam_register_assets();
			sam_handle_public_form(); // õnnestumisel suunab tagasi siia (?sam=ok)
			$title = __( 'Tule modelliks', 'sasipea-broneering' );
			$body  = '<p class="sbe-lead">' . esc_html__( 'Otsime modelle juuksuriõpilaste praktilisteks töödeks. Jäta oma andmed ja võtame sinuga ühendust, kui meil on sulle sobiv teenus ja aeg.', 'sasipea-broneering' ) . '</p>'
				. sam_render_public_form();
		} else {
			Shortcode::register();
			$title = __( 'Aja broneerimine', 'sasipea-broneering' );
			$body  = Shortcode::render();
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header_remove( 'X-Frame-Options' );
		header( 'Content-Security-Policy: ' . self::frame_ancestors( (string) Settings::get()['embed_origins'] ) );

		echo '<!doctype html><html lang="et"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
		echo '<meta name="robots" content="noindex, nofollow"><title>' . esc_html( $title ) . '</title>';
		echo '<style>html,body{margin:0;background:#fff;color:#2b2622;font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}'
			. 'body{padding:18px 20px 28px}.sbe-lead{margin:0 0 18px;color:#5d554c}'
			. '@media(max-width:520px){body{padding:14px 14px 24px}}</style>';
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		wp_dequeue_style( 'admin-bar' );
		wp_dequeue_script( 'admin-bar' );
		wp_print_styles();
		echo '</head><body class="sbe sbe-' . esc_attr( $kind ) . '">';
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- kokku pandud escape'itud osadest.
		wp_print_scripts();
		// Lingid (privaatsuspoliitika, broneeringu haldus) avanevad uuel vahelehel, mitte väikeses raamis.
		echo '<script>document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest("a[href]");if(!a)return;var h=a.getAttribute("href")||"";if(h.charAt(0)==="#"||/^(tel|mailto):/i.test(h))return;a.target="_blank";a.rel="noopener";},true);if(/[?&]sam=ok/.test(location.search)&&window.parent!==window){window.parent.postMessage({sasipea:"done"},"*");}</script>';
		echo '</body></html>';
		exit;
	}
}
