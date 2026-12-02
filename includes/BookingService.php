<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

/**
 * Broneeringu loomine ja muutmine. Kõik kirjutused käivad salongi ühise luku all
 * (GET_LOCK) ja transaktsioonis ning aja vabadust kontrollitakse vahetult enne
 * salvestamist uuesti. Nii ei teki topeltbroneeringut ka siis, kui kaks klienti
 * vajutavad samal hetkel "Broneeri".
 */
final class BookingService {

	private static function lock_name(): string {
		global $wpdb;
		return 'sb_booking_' . $wpdb->prefix;
	}

	/**
	 * @template T
	 * @param callable():T $fn
	 * @return T|\WP_Error
	 */
	public static function locked( callable $fn ) {
		global $wpdb;
		$got = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', self::lock_name() ) );
		if ( 1 !== $got ) {
			return new \WP_Error( 'sb_busy', __( 'Süsteem on hetkel hõivatud. Proovi mõne sekundi pärast uuesti.', 'sasipea-broneering' ), array( 'status' => 503 ) );
		}
		$wpdb->query( 'START TRANSACTION' );
		try {
			$result = $fn();
			if ( is_wp_error( $result ) ) {
				$wpdb->query( 'ROLLBACK' );
			} else {
				$wpdb->query( 'COMMIT' );
			}
			return $result;
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'sb_error', __( 'Salvestamine ebaõnnestus.', 'sasipea-broneering' ), array( 'status' => 500 ) );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name() ) );
		}
	}

	public static function local_date( int $ts ): string {
		return ( new \DateTimeImmutable( '@' . $ts ) )->setTimezone( Settings::tz() )->format( 'Y-m-d' );
	}

	/**
	 * Valib vaba juuksuriõpilase või kontrollib, et soovitud juuksuriõpilane on vaba.
	 *
	 * @return int|\WP_Error
	 */
	public static function pick_staff( array $service, int $staff_id, int $start, int $exclude = 0, bool $admin = false, ?int $duration = null ) {
		$date = self::local_date( $start );
		if ( $staff_id ) {
			if ( ! $admin && array_diff( Repo::ids_of( $service ), Repo::staff_service_ids( $staff_id ) ) ) {
				return new \WP_Error( 'sb_staff', __( 'See juuksuriõpilane seda teenust ei tee.', 'sasipea-broneering' ), array( 'status' => 400 ) );
			}
			$ids = array( $staff_id );
		} else {
			$ids = null;
		}
		$input = Repo::availability_input( $service, $ids, $date, $exclude, $admin, $duration );
		$free  = Availability::free_staff( $input, $start );
		if ( ! $free ) {
			return new \WP_Error( 'sb_taken', __( 'Kahjuks see aeg ei ole enam vaba. Palun vali uus aeg.', 'sasipea-broneering' ), array( 'status' => 409 ) );
		}
		if ( $staff_id ) {
			return $staff_id;
		}
		// "Ükskõik kes": see, kellel on sel päeval kõige vähem broneeringuid.
		[ $from, $to ] = Repo::day_bounds( $date );
		$count         = array_fill_keys( $free, 0 );
		foreach ( Repo::bookings_between( $from, $to, $exclude ) as $b ) {
			if ( isset( $count[ (int) $b['staff_id'] ] ) ) {
				++$count[ (int) $b['staff_id'] ];
			}
		}
		asort( $count );
		return (int) array_key_first( $count );
	}

	/**
	 * @param array $in service_id, staff_id, start (ts), client[], comment, consents[], source
	 * @return array{booking: array, token: string}|\WP_Error
	 */
	public static function create( array $in ) {
		// service_id võib olla üks id või mitu ("3,7"): mitme teenuse kestus ja hind liidetakse.
		$service = Repo::combo( $in['service_id'] );
		if ( ! $service || ( $service['hidden'] && 'online' === $in['source'] ) ) {
			return new \WP_Error( 'sb_service', __( 'Teenust ei leitud.', 'sasipea-broneering' ), array( 'status' => 400 ) );
		}
		$admin = 'online' !== $in['source'];

		$result = self::locked(
			function () use ( $in, $service, $admin ) {
				global $wpdb;
				$start = (int) $in['start'];
				$fixed = $admin && (int) $in['staff_id'] > 0 && Repo::staff( (int) $in['staff_id'] );
				$staff = $fixed ? (int) $in['staff_id'] : self::pick_staff( $service, (int) $in['staff_id'], $start, 0, $admin );
				if ( is_wp_error( $staff ) ) {
					return $staff;
				}
				// Kestus ja hind sõltuvad juuksuriõpilase tasemest (lisaaeg, soodustus).
				$terms     = Repo::service_terms( $service, Repo::staff( (int) $staff ) );
				if ( $fixed ) {
					// Töötaja valis juuksuriõpilase ise: üle tööaja võib kinnitusega minna, teise broneeringuga kattuda ei saa.
					$fit = self::admin_fit( $service, (int) $staff, $start, 0, $terms['duration'], $in );
					if ( is_wp_error( $fit ) ) {
						return $fit;
					}
					$terms['duration'] = (int) $fit;
				}
				$client_id = Repo::upsert_client( $in['client'] );
				$token     = bin2hex( random_bytes( 32 ) );
				$now       = Repo::utc( time() );
				$ok        = $wpdb->insert(
					Install::table( 'bookings' ),
					array(
						'client_id'   => $client_id,
						'staff_id'    => $staff,
						'service_id'  => $service['id'],
						'service_ids' => count( $service['ids'] ) > 1 ? implode( ',', $service['ids'] ) : null,
						'service_label' => count( $service['ids'] ) > 1 ? mb_substr( $service['name'], 0, 255 ) : null,
						'start_utc'   => Repo::utc( $start ),
						'end_utc'     => Repo::utc( $start + $terms['duration'] * 60 ),
						'price_cents' => $terms['price_cents'],
						'status'      => 'booked',
						'source'      => $in['source'],
						'comment'     => $in['comment'] ?? '',
						'token_hash'  => hash( 'sha256', $token ),
						'created_at'  => $now,
						'updated_at'  => $now,
					)
				);
				if ( ! $ok ) {
					throw new \RuntimeException( 'insert failed' );
				}
				$id = (int) $wpdb->insert_id;
				foreach ( (array) ( $in['consents'] ?? array() ) as $type => $granted ) {
					Repo::add_consent( $client_id, $type, (bool) $granted );
				}
				Repo::log( $id, 'created', array( 'source' => $in['source'] ) );
				return array(
					'id'        => $id,
					'token'     => $token,
					'client_id' => $client_id,
				);
			}
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! empty( $in['consents']['models'] ) ) {
			Integrations\Modellid::opt_in( $result['client_id'], $in['client'] );
		}
		$booking = Repo::booking( $result['id'] );
		// Modellide andmebaasis olevale inimesele tehtud broneering loeb temaga ühenduse võtmiseks.
		if ( ! empty( $booking['model_id'] ) ) {
			Integrations\Modellid::touch( (int) $booking['model_id'] );
		}
		do_action( 'sb_booking_created', $booking, $result['token'], array( 'by_client' => ! $admin, 'notify' => ! isset( $in['notify'] ) || $in['notify'] ) );
		return array(
			'booking' => $booking,
			'token'   => $result['token'],
		);
	}

	/**
	 * Töötaja (päevaplaan) paneb aja kindlale juuksuriõpilasele. Kui aeg ei mahu ära, tuleb selge põhjus.
	 * Üle tööaja minemise võib töötaja kinnitada ('allow_overtime') või võtta ainult selle aja, mis on
	 * saadaval ('shorten'). Teise broneeringu või kinnise ajaga kattuda ei saa.
	 *
	 * @return int|\WP_Error kestus minutites
	 */
	public static function admin_fit( array $service, int $staff, int $start, int $exclude, int $duration, array $opt ) {
		$input = Repo::availability_input( $service, array( $staff ), self::local_date( $start ), $exclude, true, $duration );
		$fit   = Availability::fit( $input, $staff, $start, $duration );
		if ( $fit['ok'] || ( 'work' === $fit['reason'] && ! empty( $opt['allow_overtime'] ) ) ) {
			return $duration;
		}
		if ( ! empty( $opt['shorten'] ) && $fit['limit'] && $fit['limit'] - $start >= 15 * 60 ) {
			return intdiv( $fit['limit'] - $start, 60 );
		}
		$hm    = static fn( int $ts ) => ( new \DateTimeImmutable( '@' . $ts ) )->setTimezone( Settings::tz() )->format( 'H:i' );
		$end   = $hm( $start + $duration * 60 );
		$limit = $fit['limit'] && $fit['limit'] - $start >= 15 * 60 ? $hm( $fit['limit'] ) : null;
		// Vaba päev: töögraafikus pole sel päeval tunde või salong on suletud. Töötaja võib aja ikka kinnitada.
		$day_off = 'work' === $fit['reason'] && ( empty( $input['staff'][ $staff ]['work'] ) || empty( $input['opening'] ) );
		if ( $day_off ) {
			$row = Repo::staff( $staff );
			/* translators: %s: student's name */
			$msg = sprintf( __( 'Ei ole tööpäev: %s ei ole töögraafiku järgi sel päeval tööl. Aja saad siiski kirja panna.', 'sasipea-broneering' ), $row ? $row['name'] : __( 'juuksuriõpilane', 'sasipea-broneering' ) );
		} elseif ( 'work' === $fit['reason'] ) {
			/* translators: 1: wanted end time, 2: end of working hours */
			$msg = $limit ? sprintf( __( 'Läheb üle tööaja: aeg kestaks kuni %1$s, tööaeg lõpeb %2$s.', 'sasipea-broneering' ), $end, $limit ) : __( 'See aeg on väljaspool juuksuriõpilase tööaega.', 'sasipea-broneering' );
		} else {
			/* translators: 1: wanted end time, 2: start of next booking */
			$msg = $limit ? sprintf( __( 'Ei mahu ära: aeg kestaks kuni %1$s, aga alates %2$s on juuksuriõpilasel järgmine broneering või kinnine aeg.', 'sasipea-broneering' ), $end, $limit ) : __( 'Sel ajal on juuksuriõpilasel juba teine broneering või kinnine aeg.', 'sasipea-broneering' );
		}
		return new \WP_Error( 'sb_overtime', $msg, array( 'status' => 409, 'reason' => $fit['reason'], 'end' => $end, 'limit' => $limit, 'can_override' => 'work' === $fit['reason'], 'day_off' => $day_off ) );
	}

	/** Broneeringu hind pärast teenuste muutmist: senine hind pluss uute ja vanade teenuste hinnavahe. */
	public static function price_after_change( int $current, int $before, int $after ): int {
		return max( 0, $current + $after - $before );
	}

	/**
	 * Muudab aega, juuksuriõpilast, teenust, staatust või kommentaari.
	 *
	 * @return array|\WP_Error uuendatud broneering
	 */
	public static function update( int $id, array $ch, bool $admin = true ) {
		$result = self::locked(
			function () use ( $id, $ch, $admin ) {
				global $wpdb;
				$b = Repo::booking( $id );
				if ( ! $b ) {
					return new \WP_Error( 'sb_404', __( 'Broneeringut ei leitud.', 'sasipea-broneering' ), array( 'status' => 404 ) );
				}
				// Teenust muutmata jääb mitme teenusega broneering kombinatsiooniks. 'service_ids' ("3,7" või massiiv)
				// määrab kõik teenused korraga (lisateenuse lisamine või eemaldamine); üksik 'service_id' asendab ühega.
				$current = Repo::booking_service( $b );
				$cur_ids = $current ? Repo::ids_of( $current ) : array( (int) $b['service_id'] );
				$new_ids = $cur_ids;
				if ( isset( $ch['service_ids'] ) ) {
					$new_ids = Repo::parse_ids( $ch['service_ids'] );
				} elseif ( isset( $ch['service_id'] ) && (int) $ch['service_id'] !== (int) $b['service_id'] ) {
					$new_ids = array( (int) $ch['service_id'] );
				}
				// Sama nimekiri, mis broneeringul kirjas (ka siis, kui mõni teenus on vahepeal kustutatud), ei ole muudatus.
				$stored  = ! empty( $b['service_ids'] ) ? Repo::parse_ids( $b['service_ids'] ) : array( (int) $b['service_id'] );
				$changed = $new_ids !== $cur_ids && $new_ids !== $stored;
				$service = $changed ? Repo::combo( $new_ids ) : $current;
				if ( ! $service ) {
					return new \WP_Error( 'sb_service', __( 'Teenust ei leitud.', 'sasipea-broneering' ), array( 'status' => 400 ) );
				}
				$service_id = (int) $service['id'];
				// Kassas lisatud teenus: töö on juba tehtud, aega kalendris ei muudeta ega kontrollita.
				$keep_time = ! empty( $ch['keep_time'] );
				$start  = isset( $ch['start'] ) ? (int) $ch['start'] : Repo::ts( $b['start_utc'] );
				$staff  = isset( $ch['staff_id'] ) ? (int) $ch['staff_id'] : (int) $b['staff_id'];
				$status = $ch['status'] ?? $b['status'];
				if ( ! isset( Repo::STATUSES[ $status ] ) ) {
					return new \WP_Error( 'sb_status', __( 'Vigane staatus.', 'sasipea-broneering' ), array( 'status' => 400 ) );
				}

				$moved = $start !== Repo::ts( $b['start_utc'] ) || $staff !== (int) $b['staff_id'] || ( $changed && ! $keep_time );
				// Ainult aja muutmisel jääb kestus ja hind samaks, mis kliendile lubati. Teise juuksuriõpilase
				// või teenuse korral arvutatakse need uuesti selle juuksuriõpilase taseme järgi.
				$reprice  = $staff !== (int) $b['staff_id'] || $changed;
				$terms    = Repo::service_terms( $service, Repo::staff( $staff ) );
				$duration = $reprice && ! $keep_time ? $terms['duration'] : (int) round( ( Repo::ts( $b['end_utc'] ) - Repo::ts( $b['start_utc'] ) ) / 60 );
				// Töötaja venitas aega päevaplaanis pikemaks või lühemaks: algus ja hind jäävad samaks.
				$resized = false;
				if ( $admin && isset( $ch['duration'] ) ) {
					$wanted   = max( 15, min( 720, (int) $ch['duration'] ) );
					$resized  = $wanted !== $duration;
					$duration = $wanted;
				}
				$reactivated = in_array( $status, Repo::ACTIVE, true ) && ! in_array( $b['status'], Repo::ACTIVE, true );
				if ( in_array( $status, Repo::ACTIVE, true ) && ( $moved || $resized || $reactivated ) ) {
					$ok = $admin && $staff ? self::admin_fit( $service, $staff, $start, $id, $duration, $ch ) : self::pick_staff( $service, $staff, $start, $id, $admin, $duration );
					if ( is_wp_error( $ok ) ) {
						return $ok;
					}
					if ( $admin && $staff ) {
						$duration = (int) $ok; // võib olla lühem, kui töötaja valis "ainult saadaval olev aeg"
					}
				}
				$data = array(
					'service_id' => $service_id,
					'staff_id'   => $staff,
					'start_utc'  => Repo::utc( $start ),
					'end_utc'    => Repo::utc( $start + $duration * 60 ),
					'status'     => $status,
					'updated_at' => Repo::utc( time() ),
				);
				if ( $reprice ) {
					$data['price_cents'] = $terms['price_cents'];
					// Lisateenuse lisamine või eemaldamine samal juuksuriõpilasel: hind muutub teenuste vahe võrra,
					// nii jääb alles käsitsi kokku lepitud või imporditud hind.
					if ( isset( $ch['service_ids'] ) && $current && $staff === (int) $b['staff_id'] ) {
						$before              = Repo::service_terms( $current, Repo::staff( $staff ) );
						$data['price_cents'] = self::price_after_change( (int) $b['price_cents'], $before['price_cents'], $terms['price_cents'] );
					}
				}
				if ( $changed ) {
					$many                  = count( Repo::ids_of( $service ) ) > 1;
					$data['service_ids']   = $many ? implode( ',', Repo::ids_of( $service ) ) : null;
					$data['service_label'] = $many ? mb_substr( $service['name'], 0, 255 ) : null;
				}
				if ( isset( $ch['comment'] ) ) {
					$data['comment'] = $ch['comment'];
				}
				if ( $moved ) {
					$data['reminder_sent_at'] = null;
				}
				$wpdb->update( Install::table( 'bookings' ), $data, array( 'id' => $id ) );
				$diff = array();
				foreach ( array( 'service_id', 'service_ids', 'staff_id', 'start_utc', 'end_utc', 'price_cents', 'status' ) as $k ) {
					if ( array_key_exists( $k, $data ) && (string) $data[ $k ] !== (string) $b[ $k ] ) {
						$diff[ $k ] = array( $b[ $k ], $data[ $k ] );
					}
				}
				Repo::log( $id, 'updated', $diff );
				return array(
					'old'   => $b,
					'moved' => $moved,
				);
			}
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$new = Repo::booking( $id );
		$ctx = array( 'by_client' => ! $admin, 'notify' => ! isset( $ch['notify'] ) || $ch['notify'] );
		if ( str_starts_with( $new['status'], 'cancelled' ) && ! str_starts_with( $result['old']['status'], 'cancelled' ) ) {
			do_action( 'sb_booking_cancelled', $new, $ctx );
		} elseif ( $result['moved'] && in_array( $new['status'], Repo::ACTIVE, true ) ) {
			do_action( 'sb_booking_moved', $new, $result['old'], $ctx );
		}
		return $new;
	}
}
