<?php
namespace SB\Rest;

use SB\BookingService;
use SB\Format;
use SB\Install;
use SB\Mailer;
use SB\Repo;
use SB\Roles;
use SB\Security;
use SB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Päevaplaani REST API. Nõuab sisselogimist ja REST nonce'i (WordPressi cookie auth).
 */
final class AdminController {

	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	public static function can_view(): bool {
		return current_user_can( 'sb_manage_bookings' ) || current_user_can( 'sb_view_own' );
	}

	public static function can_manage(): bool {
		return current_user_can( 'sb_manage_bookings' );
	}

	/** Tühistatud broneeringu päris kustutamine: ainult administraator ja salongi omanik. */
	public static function can_delete(): bool {
		return current_user_can( 'sb_manage_settings' ) && ! \SB\Kiosk::is_kiosk();
	}

	public static function routes(): void {
		$ns = PublicController::NS;
		register_rest_route(
			$ns,
			'/admin/day',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'day' ),
				'permission_callback' => array( self::class, 'can_view' ),
				'args'                => array(
					'date' => array( 'required' => true, 'type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$' ),
					'days' => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 7 ),
				),
			)
		);
		// Juuksuriõpilane valib ise oma värvi; juhendaja võib muuta kõigi omi.
		register_rest_route(
			$ns,
			'/admin/staff/(?P<id>\d+)/color',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'staff_color' ),
				'permission_callback' => array( self::class, 'can_view' ),
			)
		);
		register_rest_route( $ns, '/admin/bookings', array( 'methods' => 'POST', 'callback' => array( self::class, 'create' ), 'permission_callback' => array( self::class, 'can_manage' ) ) );
		register_rest_route(
			$ns,
			'/admin/bookings/(?P<id>\d+)',
			array(
				array( 'methods' => 'GET', 'callback' => array( self::class, 'get' ), 'permission_callback' => array( self::class, 'can_view' ) ),
				array( 'methods' => 'PATCH', 'callback' => array( self::class, 'update' ), 'permission_callback' => array( self::class, 'can_manage' ) ),
				array( 'methods' => 'DELETE', 'callback' => array( self::class, 'delete' ), 'permission_callback' => array( self::class, 'can_delete' ) ),
			)
		);
		register_rest_route(
			$ns,
			'/admin/bookings/(?P<id>\d+)/mail',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'mail_resend' ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => array( 'kind' => array( 'required' => true, 'type' => 'string', 'enum' => array( 'confirm', 'reminder' ) ) ),
			)
		);
		register_rest_route( $ns, '/admin/sales', array( 'methods' => 'POST', 'callback' => array( self::class, 'sale_create' ), 'permission_callback' => array( self::class, 'can_manage' ) ) );
		register_rest_route( $ns, '/admin/sales/(?P<id>\d+)', array( 'methods' => 'DELETE', 'callback' => array( self::class, 'sale_delete' ), 'permission_callback' => array( self::class, 'can_manage' ) ) );
		register_rest_route(
			$ns,
			'/admin/shop-search',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'shop_search' ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => array( 'q' => array( 'type' => 'string', 'required' => true ) ),
			)
		);
		// Kinkekaardi koodi kontroll kassas: jääk ja kehtivus.
		register_rest_route( $ns, '/admin/giftcard', array( 'methods' => 'GET', 'callback' => array( self::class, 'giftcard' ), 'permission_callback' => array( self::class, 'can_manage' ), 'args' => array( 'code' => array( 'type' => 'string', 'required' => true ) ) ) );
		// Värvikulu broneeringule: värvikood ja grammid, arvatakse värvilaost maha.
		register_rest_route( $ns, '/admin/tickets/(?P<id>\d+)/colors', array( 'methods' => 'GET', 'callback' => array( self::class, 'ticket_colors' ), 'permission_callback' => array( self::class, 'can_manage' ) ) );
		register_rest_route( $ns, '/admin/color-uses', array( 'methods' => 'POST', 'callback' => array( self::class, 'color_use_create' ), 'permission_callback' => array( self::class, 'can_manage' ) ) );
		register_rest_route(
			$ns,
			'/admin/color-uses/(?P<id>\d+)',
			array(
				array( 'methods' => 'DELETE', 'callback' => array( self::class, 'color_use_delete' ), 'permission_callback' => array( self::class, 'can_manage' ) ),
				array( 'methods' => 'PATCH', 'callback' => array( self::class, 'color_use_update' ), 'permission_callback' => array( self::class, 'can_manage' ) ),
			)
		);
		register_rest_route( $ns, '/admin/blocks', array( 'methods' => 'POST', 'callback' => array( self::class, 'block_create' ), 'permission_callback' => array( self::class, 'can_manage' ) ) );
		register_rest_route( $ns, '/admin/blocks/(?P<id>\d+)', array( 'methods' => 'DELETE', 'callback' => array( self::class, 'block_delete' ), 'permission_callback' => array( self::class, 'can_manage' ) ) );
		register_rest_route( $ns, '/admin/models', array( 'methods' => 'GET', 'callback' => array( self::class, 'models' ), 'permission_callback' => array( self::class, 'can_manage' ) ) );
		register_rest_route(
			$ns,
			'/admin/clients',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'clients' ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => array( 'q' => array( 'type' => 'string', 'required' => true ) ),
			)
		);
	}

	/** Päevaplaan ei vaja tasumäärasid ega konto id-d: neid brauserisse ei saadeta (näeks ka juuksuriõpilane ja salongi arvuti). */
	public static function staff_public( array $staff ): array {
		unset( $staff['pay'], $staff['user_id'] );
		return $staff;
	}

	/** Juuksuriõpilane näeb ainult enda veergu. */
	private static function visible_staff(): array {
		$all = array_map( array( self::class, 'staff_public' ), Repo::staff_list( true ) );
		if ( self::can_manage() ) {
			return $all;
		}
		if ( self::trainee_may( 'others' ) ) {
			return $all;
		}
		$own = Roles::current_staff_id();
		return array_values( array_filter( $all, fn( $s ) => $s['id'] === $own ) );
	}

	/** Kas juhendaja on lubanud juuksuriõpilasel seda näha (Seaded → Juuksuriõpilase vaade). */
	private static function trainee_may( string $what ): bool {
		return ! empty( Settings::get()['trainee_view'][ $what ] );
	}

	/** Broneering juuksuriõpilase pilgu läbi: ainult see, mis on lubatud. Võõra broneeringu klienti ei näidata. */
	private static function booking_for_trainee( array $b ): array {
		$own = (int) $b['staff_id'] === Roles::current_staff_id();
		$out = self::booking_out( $b, $own && self::trainee_may( 'details' ) );
		if ( ! $own ) {
			$out['client'] = '';
			$out['phone']  = '';
			$out['price']  = '';
			return $out;
		}
		if ( ! self::trainee_may( 'phone' ) ) {
			$out['phone'] = '';
		}
		if ( ! self::trainee_may( 'price' ) ) {
			$out['price'] = '';
		}
		unset( $out['client_id'], $out['model_id'], $out['model_url'] );
		return $out;
	}

	public static function booking_out( array $b, bool $full = true ): array {
		$s = Format::local( $b['start_utc'] );
		$e = Format::local( $b['end_utc'] );
		$out = array(
			'id'           => (int) $b['id'],
			'staff_id'     => (int) $b['staff_id'],
			'service_id'   => (int) $b['service_id'],
			'service_ids'  => ! empty( $b['service_ids'] ) ? Repo::parse_ids( $b['service_ids'] ) : array( (int) $b['service_id'] ),
			'service'      => $b['service_name'],
			'start'        => Repo::ts( $b['start_utc'] ),
			'end'          => Repo::ts( $b['end_utc'] ),
			'date'         => $s->format( 'Y-m-d' ),
			'start_min'    => (int) $s->format( 'G' ) * 60 + (int) $s->format( 'i' ),
			'end_min'      => (int) $e->format( 'G' ) * 60 + (int) $e->format( 'i' ),
			'time'         => $s->format( 'H:i' ) . '–' . $e->format( 'H:i' ),
			'status'       => $b['status'],
			'status_label' => Repo::STATUSES[ $b['status'] ] ?? $b['status'],
			'client'       => trim( $b['first_name'] . ' ' . $b['last_name'] ),
			'phone'        => $b['phone'],
			'price'        => Settings::money( (int) $b['price_cents'] ),
			'material'     => (bool) $b['material_extra'],
			'source'       => $b['source'],
		);
		if ( $full ) {
			$out['email']     = $b['email'];
			$out['comment']   = (string) $b['comment'];
			$out['client_id'] = (int) $b['client_id'];
			$out['model_id']  = $b['model_id'] ? (int) $b['model_id'] : null;
			$out['model_url'] = $b['model_id'] ? (string) \SB\Integrations\Modellid::model_url( (int) $b['model_id'] ) : '';
		}
		return $out;
	}

	public static function staff_color( \WP_REST_Request $req ) {
		$id = (int) $req['id'];
		if ( ! self::can_manage() && Roles::current_staff_id() !== $id ) {
			return new \WP_Error( 'sb_forbidden', __( 'Muuta saad ainult enda värvi.', 'sasipea-broneering' ), array( 'status' => 403 ) );
		}
		$p = (array) $req->get_json_params();
		if ( ! Repo::set_staff_color( $id, sanitize_text_field( (string) ( $p['color'] ?? '' ) ) ) ) {
			return new \WP_Error( 'sb_color', __( 'Seda värvi ei saa valida.', 'sasipea-broneering' ), array( 'status' => 400 ) );
		}
		return array( 'ok' => true );
	}

	public static function day( \WP_REST_Request $req ) {
		$date  = (string) $req['date'];
		if ( ! Security::valid_date( $date ) ) {
			return new \WP_Error( 'sb_invalid', __( 'Vigane kuupäev.', 'sasipea-broneering' ), array( 'status' => 400 ) );
		}
		$days  = (int) $req['days'];
		$staff = self::visible_staff();
		$ids   = array_column( $staff, 'id' );
		$first = new \DateTimeImmutable( $date, Settings::tz() );
		$out   = array(
			'date'     => $date,
			'staff'    => $staff,
			'step'     => (int) Settings::get()['slot_step'],
			'statuses' => Repo::STATUSES,
			'days'     => array(),
			'can_manage' => self::can_manage(),
			'my_staff'   => Roles::current_staff_id(),
		);
		for ( $i = 0; $i < $days; $i++ ) {
			$d             = $first->modify( "+$i day" )->format( 'Y-m-d' );
			[ $from, $to ] = Repo::day_bounds( $d );
			$work          = array();
			foreach ( $ids as $sid ) {
				$work[ $sid ] = Repo::staff_view_ranges( $sid, $d );
			}
			$bookings = array();
			$rows     = array_values( array_filter( Repo::bookings_between( $from, $to, 0, false ), fn( $b ) => in_array( (int) $b['staff_id'], $ids, true ) ) );
			$paid     = \SB\Kassa::paid_booking_ids( array_column( $rows, 'id' ) );
			$failed   = self::can_manage() ? Mailer::failed_ids( array_column( $rows, 'id' ) ) : array();
			foreach ( $rows as $b ) {
				$item         = self::can_manage() ? self::booking_out( $b ) : self::booking_for_trainee( $b );
				$item['paid'] = in_array( (int) $b['id'], $paid, true ); // arve tehtud ja makstud
				$item['mail_fail'] = in_array( (int) $b['id'], $failed, true ); // kliendi kirja saatmine ebaõnnestus
				$bookings[]   = $item;
			}
			$blocks = array();
			foreach ( Repo::blocks_between( $from, $to ) as $bl ) {
				if ( $bl['staff_id'] && ! in_array( (int) $bl['staff_id'], $ids, true ) ) {
					continue;
				}
				$s        = Format::local( $bl['start_utc'] );
				$e        = Format::local( $bl['end_utc'] );
				$blocks[] = array(
					'id'        => (int) $bl['id'],
					'staff_id'  => $bl['staff_id'] ? (int) $bl['staff_id'] : null,
					'start_min' => $s->format( 'Y-m-d' ) < $d ? 0 : (int) $s->format( 'G' ) * 60 + (int) $s->format( 'i' ),
					'end_min'   => $e->format( 'Y-m-d' ) > $d ? 1440 : (int) $e->format( 'G' ) * 60 + (int) $e->format( 'i' ),
					'reason'    => (string) $bl['reason'],
				);
			}
			$out['days'][] = array(
				'date'     => $d,
				'label'    => Format::date_long( new \DateTimeImmutable( $d, Settings::tz() ) ),
				'opening'  => Repo::opening_for( $d ),
				// Kuu on salvestatud, aga klientidele veel avalikuks tegemata.
				'draft'    => ! empty( Settings::get()['require_month'] ) && Repo::month_saved( substr( $d, 0, 7 ) ) && ! Repo::month_ready( substr( $d, 0, 7 ) ),
				'work'     => $work,
				'bookings' => $bookings,
				'blocks'   => $blocks,
			);
		}
		if ( self::can_manage() ) {
			$out['services'] = Repo::catalog( true );
			// Valikud broneeringu juurde materjali ja toodete märkimiseks.
			$out['sale_items'] = array( 'material' => array(), 'product' => array(), 'shop' => \SB\Integrations\Woo::enabled() );
			foreach ( (array) Settings::get()['materials'] as $m ) {
				$out['sale_items']['material'][] = array( 'key' => 'material:' . $m['id'], 'name' => $m['name'] . ' (' . Settings::money( (int) $m['cents_per_g'] ) . '/g)' );
			}
			foreach ( Repo::products() as $p ) {
				$out['sale_items']['product'][] = array( 'key' => 'product:' . $p['id'], 'name' => $p['name'] . ' (' . $p['price_label'] . ')' );
			}
		}
		return $out;
	}

	public static function get( \WP_REST_Request $req ) {
		$b = Repo::booking( (int) $req['id'] );
		if ( ! $b ) {
			return new \WP_Error( 'sb_404', 'Not found', array( 'status' => 404 ) );
		}
		if ( ! self::can_manage() && (int) $b['staff_id'] !== Roles::current_staff_id() && ! self::trainee_may( 'others' ) ) {
			return new \WP_Error( 'sb_forbidden', 'Forbidden', array( 'status' => 403 ) );
		}
		$out            = self::can_manage() ? self::booking_out( $b, true ) : self::booking_for_trainee( $b );
		$out['history'] = array();
		if ( self::can_manage() ) {
			$out          = array_merge( $out, self::color_state( $b ) );
			$out['mails'] = Mailer::status_for( $b );
			$out['can_mail'] = is_email( $b['email'] ) && in_array( $b['status'], Repo::ACTIVE, true ) && Repo::ts( $b['start_utc'] ) > time();
			foreach ( array_slice( Repo::client_history( (int) $b['client_id'] ), 0, 10 ) as $h ) {
				$out['history'][] = array(
					'date'    => Format::local( $h['start_utc'] )->format( 'd.m.Y H:i' ),
					'service' => $h['service_name'],
					'staff'   => $h['staff_name'],
					'status'  => Repo::STATUSES[ $h['status'] ] ?? $h['status'],
				);
			}
		}
		return $out;
	}

	/** Töötaja saadab kinnituse või meeldetuletuse uuesti; vastuseks kirjade uus seis. */
	public static function mail_resend( \WP_REST_Request $req ) {
		$b = Repo::booking( (int) $req['id'] );
		if ( ! $b ) {
			return new \WP_Error( 'sb_404', 'Not found', array( 'status' => 404 ) );
		}
		$res = Mailer::resend( $b, (string) $req['kind'] );
		$b   = Repo::booking( (int) $req['id'] );
		return array(
			'ok'    => true === $res,
			'error' => is_wp_error( $res ) ? $res->get_error_message() : '',
			'mails' => Mailer::status_for( $b ),
		);
	}

	/** "Y-m-d" + "HH:MM" kohalikus ajas -> ajatempel. */
	private static function local_ts( string $date, string $time ): int {
		return ( new \DateTimeImmutable( $date . ' ' . $time, Settings::tz() ) )->getTimestamp();
	}

	private static function start_from( \WP_REST_Request $req ): ?int {
		if ( $req->get_param( 'start' ) ) {
			return (int) $req->get_param( 'start' );
		}
		$date = (string) $req->get_param( 'date' );
		$time = (string) $req->get_param( 'time' );
		if ( Security::valid_date( $date ) && preg_match( '/^([01]?\d|2[0-3]):[0-5]\d$/', $time ) ) {
			return self::local_ts( $date, $time );
		}
		return null;
	}

	public static function create( \WP_REST_Request $req ) {
		$start = self::start_from( $req );
		if ( ! $start ) {
			return new \WP_Error( 'sb_invalid', __( 'Vali aeg.', 'sasipea-broneering' ), array( 'status' => 400 ) );
		}
		$client = array(
			'first_name' => sanitize_text_field( (string) $req->get_param( 'first_name' ) ),
			'last_name'  => sanitize_text_field( (string) $req->get_param( 'last_name' ) ),
			'phone'      => Security::clean_phone( sanitize_text_field( (string) $req->get_param( 'phone' ) ) ),
			'email'      => sanitize_email( (string) $req->get_param( 'email' ) ),
		);
		if ( '' === $client['first_name'] ) {
			return new \WP_Error( 'sb_invalid', __( 'Sisesta kliendi nimi.', 'sasipea-broneering' ), array( 'status' => 400 ) );
		}
		$res = BookingService::create(
			array(
				'service_id' => null !== $req->get_param( 'service_ids' ) ? Repo::parse_ids( $req->get_param( 'service_ids' ) ) : (int) $req->get_param( 'service_id' ),
				'staff_id'   => (int) $req->get_param( 'staff_id' ),
				'start'      => $start,
				'client'     => $client,
				'comment'    => sanitize_textarea_field( (string) $req->get_param( 'comment' ) ),
				'consents'   => array(),
				'source'     => 'admin',
				'notify'     => self::wants_notify( $req ),
				'allow_overtime' => rest_sanitize_boolean( $req->get_param( 'allow_overtime' ) ),
				'shorten'        => rest_sanitize_boolean( $req->get_param( 'shorten' ) ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return self::booking_out( $res['booking'] );
	}

	/** Töötaja saab kliendi e-kirja ära jätta (linnuke broneeringu aknas); vaikimisi saadetakse. */
	private static function wants_notify( \WP_REST_Request $req ): bool {
		$v = $req->get_param( 'notify' );
		return null === $v || filter_var( $v, FILTER_VALIDATE_BOOLEAN );
	}

	public static function update( \WP_REST_Request $req ) {
		$ch    = array();
		$start = self::start_from( $req );
		if ( $start ) {
			$ch['start'] = $start;
		}
		foreach ( array( 'staff_id', 'service_id' ) as $k ) {
			if ( null !== $req->get_param( $k ) ) {
				$ch[ $k ] = (int) $req->get_param( $k );
			}
		}
		if ( null !== $req->get_param( 'duration' ) ) {
			$ch['duration'] = (int) $req->get_param( 'duration' );
		}
		if ( null !== $req->get_param( 'service_ids' ) ) {
			$ch['service_ids'] = Repo::parse_ids( $req->get_param( 'service_ids' ) );
		}
		if ( null !== $req->get_param( 'status' ) ) {
			$ch['status'] = sanitize_key( (string) $req->get_param( 'status' ) );
		}
		if ( null !== $req->get_param( 'comment' ) ) {
			$ch['comment'] = sanitize_textarea_field( (string) $req->get_param( 'comment' ) );
		}
		$ch['notify']         = self::wants_notify( $req );
		$ch['allow_overtime'] = rest_sanitize_boolean( $req->get_param( 'allow_overtime' ) );
		$ch['shorten']        = rest_sanitize_boolean( $req->get_param( 'shorten' ) );
		$res = BookingService::update( (int) $req['id'], $ch, true );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return self::booking_out( $res );
	}

	public static function delete( \WP_REST_Request $req ) {
		$res = Repo::delete_booking( (int) $req['id'] );
		return is_wp_error( $res ) ? $res : array( 'deleted' => true );
	}

	public static function block_create( \WP_REST_Request $req ) {
		global $wpdb;
		$date = (string) $req->get_param( 'date' );
		$from = (string) $req->get_param( 'from' );
		$to   = (string) $req->get_param( 'to' );
		$hm      = '/^([01]?\d|2[0-3]):[0-5]\d$/';
		$to_date = (string) ( $req->get_param( 'to_date' ) ?: $date );
		if ( ! Security::valid_date( $date ) || ! Security::valid_date( $to_date ) || ! preg_match( $hm, $from ) || ! preg_match( $hm, $to ) ) {
			return new \WP_Error( 'sb_invalid', __( 'Vigane aeg.', 'sasipea-broneering' ), array( 'status' => 400 ) );
		}
		$s       = self::local_ts( $date, $from );
		$e       = self::local_ts( $to_date, $to );
		if ( $e <= $s ) {
			return new \WP_Error( 'sb_invalid', __( 'Lõpp peab olema pärast algust.', 'sasipea-broneering' ), array( 'status' => 400 ) );
		}
		$staff = (int) $req->get_param( 'staff_id' );
		$wpdb->insert(
			Install::table( 'blocks' ),
			array(
				'staff_id'   => $staff ?: null,
				'start_utc'  => Repo::utc( $s ),
				'end_utc'    => Repo::utc( $e ),
				'reason'     => sanitize_text_field( (string) $req->get_param( 'reason' ) ),
				'created_by' => get_current_user_id(),
			)
		);
		return array( 'id' => (int) $wpdb->insert_id );
	}

	/** Materjal (grammid) või toode (tükid) broneeringu juurde. Müük läheb broneeringu juuksuriõpilase arvele. */
	public static function sale_create( \WP_REST_Request $req ) {
		$b = Repo::booking( (int) $req->get_param( 'booking_id' ) );
		if ( ! $b ) {
			return new \WP_Error( 'sb_404', __( 'Broneeringut ei leitud.', 'sasipea-broneering' ), array( 'status' => 404 ) );
		}
		$qty = (float) str_replace( ',', '.', (string) $req->get_param( 'qty' ) );
		$id  = Repo::add_sale( (int) $b['staff_id'], (int) $b['id'], sanitize_text_field( (string) $req->get_param( 'item' ) ), $qty, Repo::ts( $b['start_utc'] ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return array( 'sales' => Repo::sales_for_booking( (int) $b['id'] ) );
	}

	/**
	 * Müügirea eemaldamine päevaplaanist. Makstud arve rida ja Tasude lehel lisatud eraldi müüki saab
	 * eemaldada ainult omanik (nagu Kassas ja Tasude lehel); muidu saaks kviitungit tagantjärele muuta.
	 */
	public static function sale_delete( \WP_REST_Request $req ) {
		$lock = Repo::sale_lock( (int) $req['id'] );
		if ( null === $lock ) {
			return new \WP_Error( 'sb_404', __( 'Rida ei leitud.', 'sasipea-broneering' ), array( 'status' => 404 ) );
		}
		if ( '' !== $lock && ! self::can_delete() ) {
			return new \WP_Error(
				'sb_forbidden',
				'paid' === $lock ? __( 'Arve on juba makstud. Makstud arve rida saab eemaldada ainult omanik.', 'sasipea-broneering' ) : __( 'Selle müügirea saab eemaldada ainult omanik Tasude lehel.', 'sasipea-broneering' ),
				array( 'status' => 403 )
			);
		}
		$res = Repo::delete_sale( (int) $req['id'] );
		return is_wp_error( $res ) ? $res : array( 'deleted' => true );
	}

	/** Broneeringu värviosa: märgitud värvid, kliendi eelmine retsept ja arve read. */
	private static function color_state( array $b ): array {
		$prev = '';
		foreach ( \SB\Colors::client_formulas( (int) $b['client_id'] ) as $f ) {
			if ( $f['booking_id'] !== (int) $b['id'] ) {
				$prev = $f['date'] . ': ' . $f['text'];
				break;
			}
		}
		return array(
			'color_uses'   => \SB\Colors::uses_for_booking( (int) $b['id'] ),
			'last_formula' => $prev,
			'sales'        => Repo::sales_for_booking( (int) $b['id'] ),
			'colors'       => \SB\Colors::picker_with_shop(),
			'notice'       => implode( ' ', \SB\Colors::$notes ),
			'notice_bad'   => \SB\Colors::$failed,
		);
	}

	/** Broneeringuta arve (kassa) värviosa. */
	private static function ticket_color_state( int $payment_id ): array {
		return array(
			'id'           => 0,
			'color_uses'   => $payment_id ? \SB\Colors::uses_for_ticket( $payment_id ) : array(),
			'last_formula' => '',
			'sales'        => array(),
			'colors'       => \SB\Colors::picker_with_shop(),
			'notice'       => implode( ' ', \SB\Colors::$notes ),
			'notice_bad'   => \SB\Colors::$failed,
		);
	}

	/** Maksmata arve ilma broneeringuta või viga. */
	private static function open_ticket( int $id ) {
		$t = \SB\Kassa::ticket( $id );
		if ( ! $t || $t['booking_id'] ) {
			return new \WP_Error( 'sb_404', __( 'Arvet ei leitud.', 'sasipea-broneering' ), array( 'status' => 404 ) );
		}
		if ( 'open' !== $t['status'] ) {
			return new \WP_Error( 'sb_paid', __( 'Arve on juba makstud, ridu enam lisada ei saa.', 'sasipea-broneering' ), array( 'status' => 409 ) );
		}
		return $t;
	}

	public static function ticket_colors( \WP_REST_Request $req ) {
		$t = self::open_ticket( (int) $req['id'] );
		return is_wp_error( $t ) ? $t : self::ticket_color_state( (int) $t['id'] );
	}

	public static function color_use_create( \WP_REST_Request $req ) {
		$ticket = null;
		if ( (int) $req->get_param( 'payment_id' ) ) {
			$ticket = self::open_ticket( (int) $req->get_param( 'payment_id' ) );
			if ( is_wp_error( $ticket ) ) {
				return $ticket;
			}
		}
		$b = $ticket ? null : Repo::booking( (int) $req->get_param( 'booking_id' ) );
		if ( ! $ticket && ! $b ) {
			return new \WP_Error( 'sb_404', __( 'Broneeringut ei leitud.', 'sasipea-broneering' ), array( 'status' => 404 ) );
		}
		$add   = static fn( int $cid, float $g ) => $ticket ? \SB\Colors::add_use_ticket( $ticket, $cid, $g ) : \SB\Colors::add_use( $b, $cid, $g );
		$state = static fn() => $ticket ? self::ticket_color_state( (int) $ticket['id'] ) : self::color_state( $b );
		$g = \SB\Colors::parse_grams( (string) $req->get_param( 'grams' ) );
		if ( null === $g ) {
			return new \WP_Error( 'sb_invalid', __( 'Sisesta grammid numbrina, nt 30 või 25,5.', 'sasipea-broneering' ), array( 'status' => 400 ) );
		}
		// Vesinik samas segus: kontrollitakse enne, et värv ei läheks kirja ilma vesinikuta.
		$ox_key = (string) $req->get_param( 'ox_id' );
		$ox_id  = '' !== $ox_key && '0' !== $ox_key ? \SB\Colors::resolve( $ox_key ) : 0;
		$ox_g   = null;
		if ( '' !== $ox_key && '0' !== $ox_key ) {
			$ox   = \SB\Colors::get( $ox_id );
			$ox_g = \SB\Colors::parse_grams( (string) $req->get_param( 'ox_grams' ) );
			if ( ! $ox || ! $ox['is_ox'] || null === $ox_g ) {
				return new \WP_Error( 'sb_invalid', __( 'Vali vesinik ja sisesta selle grammid või vali "ilma vesinikuta".', 'sasipea-broneering' ), array( 'status' => 400 ) );
			}
		}
		$id = $add( \SB\Colors::resolve( (string) $req->get_param( 'color_id' ) ), $g );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( $ox_id ) {
			$ox_res = $add( $ox_id, (float) $ox_g );
			if ( $ticket && is_wp_error( $ox_res ) ) {
				return $ox_res;
			}
		}
		return $state();
	}

	public static function color_use_update( \WP_REST_Request $req ) {
		$g = \SB\Colors::parse_grams( (string) $req->get_param( 'grams' ) );
		if ( null === $g ) {
			return new \WP_Error( 'sb_invalid', __( 'Sisesta grammid numbrina, nt 30 või 25,5.', 'sasipea-broneering' ), array( 'status' => 400 ) );
		}
		$bid = \SB\Colors::update_use( (int) $req['id'], $g );
		if ( is_wp_error( $bid ) ) {
			return $bid;
		}
		return $bid ? self::color_state( Repo::booking( $bid ) ) : self::ticket_color_state( 0 );
	}

	public static function color_use_delete( \WP_REST_Request $req ) {
		$bid = \SB\Colors::delete_use( (int) $req['id'] );
		$b   = $bid ? Repo::booking( $bid ) : null;
		return $b ? self::color_state( $b ) : self::ticket_color_state( 0 );
	}

	/** Toote otsing veebipoest nime, tootekoodi või triipkoodi järgi. */
	public static function shop_search( \WP_REST_Request $req ) {
		return \SB\Integrations\Woo::search( sanitize_text_field( (string) $req['q'] ) );
	}

	public static function giftcard( \WP_REST_Request $req ) {
		return \SB\Giftcards::lookup( sanitize_text_field( (string) $req['code'] ) );
	}

	public static function block_delete( \WP_REST_Request $req ) {
		global $wpdb;
		$wpdb->delete( Install::table( 'blocks' ), array( 'id' => (int) $req['id'] ) );
		return array( 'deleted' => true );
	}

	/** Modellid andmebaasist: teenusele sobivad (või kõik), nime järgi otsitavad. Ainult juhendajale ja omanikule. */
	public static function models( \WP_REST_Request $req ) {
		$terms   = \SB\Integrations\Modellid::service_terms();
		$matched = array();
		$service = Repo::service( (int) $req['service_id'] );
		if ( $service && ! rest_sanitize_boolean( $req['all'] ) ) {
			$cat = '';
			foreach ( Repo::catalog( true ) as $c ) {
				if ( $c['id'] === $service['category_id'] ) {
					$cat = $c['name'];
				}
			}
			$matched = \SB\Integrations\Modellid::match_terms( $terms, $service['name'] . ' ' . $cat );
		}
		return array(
			'active' => \SB\Integrations\Modellid::active(),
			'filter' => array_values( array_intersect_key( $terms, array_flip( $matched ) ) ),
			'models' => \SB\Integrations\Modellid::search( sanitize_text_field( (string) $req['q'] ), $matched ),
		);
	}

	public static function clients( \WP_REST_Request $req ) {
		$q = sanitize_text_field( (string) $req['q'] );
		if ( mb_strlen( $q ) < 2 ) {
			return array();
		}
		return array_map(
			fn( $c ) => array(
				'id'         => (int) $c['id'],
				'first_name' => $c['first_name'],
				'last_name'  => $c['last_name'],
				'phone'      => $c['phone'],
				'email'      => $c['email'],
			),
			Repo::search_clients( $q, 10 )
		);
	}
}
