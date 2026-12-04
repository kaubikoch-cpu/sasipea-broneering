<?php
/**
 * Plugin Name:       Sasipea Lisatööd
 * Description:       Töötajate lisatööde ja lisatasu arvestus, Google'i kalendri sünk, aastaplaani kalendrid ja sotsiaalmeedia postituste kalender. Töötab broneerimispluginast sõltumatult.
 * Version:           0.6.2
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Author:            Sasipea
 * Text Domain:       sasipea-lisatood
 * License:           GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'SL_VERSION', '0.6.2' );
define( 'SL_DB_VERSION', '3' );
define( 'SL_FILE', __FILE__ );
define( 'SL_DIR', plugin_dir_path( __FILE__ ) );
define( 'SL_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( string $class ): void {
		if ( ! str_starts_with( $class, 'SL\\' ) ) {
			return;
		}
		$file = SL_DIR . 'includes/' . str_replace( '\\', '/', substr( $class, 3 ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'SL\\Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SL\\Sync', 'unschedule' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		SL\Install::maybe_upgrade();
		SL\Sync::init();
		SL\Meta::init();
		SL\App::init();
	}
);
