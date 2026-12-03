<?php
/**
 * Plugin Name: Sasipea pop-up vormid
 * Description: Lisab lehele skripti, mis avab aeg.sasipea.ee vormid (modelliks registreerumine, broneerimine) pop-up aknas. Eemaldamiseks kustuta see fail kaustast wp-content/mu-plugins.
 * Version: 1.0.0
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_footer',
	static function (): void {
		echo '<script src="https://aeg.sasipea.ee/wp-content/plugins/sasipea-broneering/assets/js/embed.js" async></script>' . "\n"; // phpcs:ignore WordPress.WP.EnqueuedResources -- teise lehe skript, versiooni haldab aeg.sasipea.ee.
	},
	99
);
