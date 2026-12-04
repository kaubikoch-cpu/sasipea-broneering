<?php
/**
 * Plugin Name: Sasipea pop-up vormid
 * Description: Avab aeg.sasipea.ee vormid (modelliks registreerumine, broneerimine) sellel lehel pop-up aknas. Broneerimisnupud, mis viisid Saloninfrasse, viivad uude broneerimissüsteemi. Eemaldamiseks kustuta see fail kaustast wp-content/mu-plugins.
 * Version: 1.1.0
 */

defined( 'ABSPATH' ) || exit;

// Vana broneerimislink => uus. Tühi massiiv jätab lingid puutumata (siis töötab ainult modelli ankeet).
const SASIPEA_POPUP_LINKS = array(
	'https://online.saloninfra.ee/Sasipea-Akadeemia' => 'https://aeg.sasipea.ee/broneeri/',
);

add_action(
	'wp_footer',
	static function (): void {
		echo '<script src="https://aeg.sasipea.ee/wp-content/plugins/sasipea-broneering/assets/js/embed.js" async></script>' . "\n"; // phpcs:ignore WordPress.WP.EnqueuedResources -- teise lehe skript, versiooni haldab aeg.sasipea.ee.
	},
	99
);

// Lingid vahetatakse valmis lehe HTML-is, nii et lehtede sisu (Elementor) jääb muutmata ja faili kustutades on kõik endine.
add_action(
	'template_redirect',
	static function (): void {
		if ( ! SASIPEA_POPUP_LINKS || is_feed() || is_admin() || isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		ob_start(
			static function ( string $html ): string {
				$from = array();
				$to   = array();
				foreach ( SASIPEA_POPUP_LINKS as $old => $new ) {
					$from[] = $old;
					$to[]   = $new;
					$from[] = str_replace( '/', '\/', $old ); // JSON-is (nt Elementori seaded)
					$to[]   = str_replace( '/', '\/', $new );
				}
				return str_replace( $from, $to, $html );
			}
		);
	},
	1
);
