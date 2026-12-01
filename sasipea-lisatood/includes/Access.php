<?php
namespace SL;

defined( 'ABSPATH' ) || exit;

final class Access {

	private static ?array $emp  = null;
	private static bool $loaded = false;

	public static function is_admin(): bool {
		return is_user_logged_in() && ( current_user_can( 'manage_options' ) || current_user_can( 'sl_manage' ) );
	}

	/** Praeguse kasutajaga seotud aktiivne töötaja. */
	public static function employee(): ?array {
		if ( ! self::$loaded ) {
			self::$loaded = true;
			$uid          = get_current_user_id();
			self::$emp    = $uid ? Repo::employee_by_user( $uid ) : null;
		}
		return self::$emp;
	}

	public static function can_use(): bool {
		return self::is_admin() || null !== self::employee();
	}

	public static function actor_name(): string {
		$u = wp_get_current_user();
		return $u->exists() ? (string) $u->display_name : 'süsteem';
	}
}
