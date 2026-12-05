<?php
// Arvutused on puhas PHP, WordPressi pole testide jaoks vaja; failid nõuavad ainult ABSPATH konstanti.
defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/' );
defined( 'MINUTE_IN_SECONDS' ) || define( 'MINUTE_IN_SECONDS', 60 );
defined( 'HOUR_IN_SECONDS' ) || define( 'HOUR_IN_SECONDS', 3600 );
defined( 'DAY_IN_SECONDS' ) || define( 'DAY_IN_SECONDS', 86400 );
require dirname( __DIR__ ) . '/includes/Availability.php';
require dirname( __DIR__ ) . '/includes/Pricing.php';
require dirname( __DIR__ ) . '/includes/Payroll.php';
require dirname( __DIR__ ) . '/includes/Vat.php';
require dirname( __DIR__ ) . '/includes/Integrations/Woo.php';
require dirname( __DIR__ ) . '/includes/Integrations/Modellid.php';
require dirname( __DIR__ ) . '/includes/Integrations/GiftApi.php';
// Kassa veateated ja summade vormindus: tõlkefunktsioon tagastab testis algse teksti.
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = '' ) { // phpcs:ignore
		return $text;
	}
}
require dirname( __DIR__ ) . '/includes/Settings.php';
require dirname( __DIR__ ) . '/includes/Kassa.php';
require dirname( __DIR__ ) . '/includes/Giftcards.php';
require dirname( __DIR__ ) . '/includes/Repo.php';
require dirname( __DIR__ ) . '/includes/Roles.php';
require dirname( __DIR__ ) . '/includes/Kiosk.php';
require dirname( __DIR__ ) . '/includes/Mailer.php';
require dirname( __DIR__ ) . '/includes/Users.php';
require dirname( __DIR__ ) . '/includes/Dashboard.php';
require dirname( __DIR__ ) . '/includes/Colors.php';
require dirname( __DIR__ ) . '/includes/SalonItems.php';
require dirname( __DIR__ ) . '/includes/Stock.php';
require dirname( __DIR__ ) . '/includes/Inventory.php';
require dirname( __DIR__ ) . '/includes/Security.php';
require dirname( __DIR__ ) . '/includes/Hardening.php';
require dirname( __DIR__ ) . '/includes/Health.php';
require dirname( __DIR__ ) . '/includes/Site.php';
require dirname( __DIR__ ) . '/includes/Embed.php';
require dirname( __DIR__ ) . '/includes/Format.php';
require dirname( __DIR__ ) . '/includes/Admin.php';
require dirname( __DIR__ ) . '/includes/Profile.php';
require dirname( __DIR__ ) . '/includes/BookingService.php';
$autoload = dirname( __DIR__ ) . '/vendor/autoload.php';
if ( is_readable( $autoload ) ) {
	require $autoload;
}
