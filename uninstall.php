<?php
/**
 * Plugina kustutamisel andmeid EI eemaldata, et broneeringud kogemata kaduma ei läheks.
 * Andmete täielikuks eemaldamiseks lisa wp-config.php faili:
 *   define( 'SB_REMOVE_DATA_ON_UNINSTALL', true );
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'sb_cron_reminders' );
wp_clear_scheduled_hook( 'sb_cron_daily' );
wp_clear_scheduled_hook( 'sb_mail_flush' );

if ( defined( 'SB_REMOVE_DATA_ON_UNINSTALL' ) && SB_REMOVE_DATA_ON_UNINSTALL ) {
	global $wpdb;
	foreach ( array( 'categories', 'services', 'staff', 'staff_services', 'schedules', 'schedule_exceptions', 'blocks', 'clients', 'bookings', 'consents', 'booking_log', 'products', 'sales', 'payments', 'cash_days', 'cash_moves', 'giftcards', 'giftcard_uses', 'giftcard_remote', 'colors', 'color_moves', 'salon_items', 'salon_stock', 'salon_stock_moves', 'inventory_lines', 'profiles', 'mail_log' ) as $t ) {
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'sb_' . $t ); // phpcs:ignore
	}
	delete_option( 'sb_settings' );
	delete_option( 'sb_db_version' );
	delete_option( 'sb_months' );
	delete_option( 'sb_months_saved' );
	delete_option( 'sb_woo_index' );
	delete_option( 'sb_kiosk' );
	delete_option( 'sb_kiosk_devices' );
	delete_option( 'sb_health' );
	delete_option( 'sb_health_beat' );
	delete_option( 'sb_health_mail' );
	delete_option( 'sb_pending_moves' );
	delete_option( 'sb_mail_log_since' );
	remove_role( 'sb_salong' );
	remove_role( 'sb_praktikant' );
	remove_role( 'sb_juhendaja' );
	remove_role( 'sb_omanik' );
}
