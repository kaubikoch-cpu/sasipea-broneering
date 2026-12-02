<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

/**
 * Tervisekontroll: kord ööpäevas vaatab plugin ise üle, kas kõik vajalik töötab, ja saadab kirja
 * ainult siis, kui midagi on valesti (ja ühe kirja, kui viga on kadunud). Töölaua avalehel näeb
 * omanik rohelist või punast märki.
 *
 * Kontrollitakse: taustatöö (meeldetuletused), saatmata meeldetuletused, kirjade saatmise vead,
 * veebipoe ühendus, andmebaasi versioon, teavituste aadress. Teised pluginad saavad oma kontrolli
 * lisada filtriga `sasipea_health_checks` (nt muude tööde kalender).
 *
 * Kui taustatöö ise seisab, ei käivitu ka öine kontroll; siis tehakse kontroll omaniku töölaua
 * avamisel (ilma võrgupäringuteta) ja kiri läheb sealt.
 */
final class Health {

	public const OPTION     = 'sb_health';
	public const BEAT       = 'sb_health_beat';
	public const MAIL       = 'sb_health_mail';
	public const BEAT_MAX   = 2 * HOUR_IN_SECONDS;
	public const STALE      = 26 * HOUR_IN_SECONDS;
	public const MAIL_EVERY = 23 * HOUR_IN_SECONDS;
	public const SHOP_OLD   = 3 * DAY_IN_SECONDS;

	public static function init(): void {
		add_action( 'sb_cron_reminders', array( self::class, 'beat' ), 1 );
		add_action( 'sb_cron_daily', array( self::class, 'daily' ), 99 );
		add_action( 'wp_mail_failed', array( self::class, 'mail_failed' ) );
		add_action( 'admin_post_sb_health_run', array( self::class, 'handle_run' ) );
	}

	/** Taustatöö jättis jälje: iga 15 minuti järel. */
	public static function beat(): void {
		update_option( self::BEAT, time(), false );
	}

	public static function daily(): void {
		self::run( true );
	}

	/** Kirja saatmine ebaõnnestus: loeme viimase ööpäeva vead kokku. */
	public static function mail_failed( $error ): void {
		$m   = self::mail_state( get_option( self::MAIL ), time() );
		$msg = $error instanceof \WP_Error ? $error->get_error_message() : '';
		update_option(
			self::MAIL,
			array(
				'n'    => $m['n'] + 1,
				'last' => time(),
				'err'  => mb_substr( wp_strip_all_tags( (string) $msg ), 0, 200 ),
			),
			false
		);
	}

	/**
	 * Viimase ööpäeva kirjavead; vanemad unustatakse. Puhas funktsioon (testitav).
	 *
	 * @return array{n:int,last:int,err:string}
	 */
	public static function mail_state( $raw, int $now ): array {
		$m = is_array( $raw ) ? $raw : array();
		if ( empty( $m['last'] ) || $now - (int) $m['last'] > DAY_IN_SECONDS ) {
			return array( 'n' => 0, 'last' => 0, 'err' => '' );
		}
		return array( 'n' => (int) ( $m['n'] ?? 0 ), 'last' => (int) $m['last'], 'err' => (string) ( $m['err'] ?? '' ) );
	}

	/**
	 * Hindab kogutud faktid kontrollide nimekirjaks. Puhas funktsioon (testitav).
	 *
	 * @param array{beat:int,since:int,overdue:int,mail:array,db_ok:bool,notify_ok:bool,shop:array} $f
	 * @return list<array{key:string,label:string,status:string,msg:string}>
	 */
	public static function evaluate( array $f, int $now ): array {
		$out = array();
		$add = static function ( string $key, string $label, string $status, string $msg ) use ( &$out ): void {
			$out[] = compact( 'key', 'label', 'status', 'msg' );
		};

		$last = max( (int) $f['beat'], (int) $f['since'] );
		if ( $now - $last > self::BEAT_MAX ) {
			$hours = (int) floor( ( $now - $last ) / HOUR_IN_SECONDS );
			/* translators: %d: hours */
			$add( 'cron', __( 'Taustatöö', 'sasipea-broneering' ), 'fail', sprintf( __( 'Taustatöö pole käinud %d tundi. Meeldetuletused ja edasi lükatud kirjad ei lähe välja. Kontrolli majutuse cron-tööd.', 'sasipea-broneering' ), $hours ) );
		} else {
			$add( 'cron', __( 'Taustatöö', 'sasipea-broneering' ), 'ok', __( 'Käib iga 15 minuti järel.', 'sasipea-broneering' ) );
		}

		if ( (int) $f['overdue'] > 0 ) {
			/* translators: %d: count */
			$add( 'reminders', __( 'Meeldetuletused', 'sasipea-broneering' ), 'fail', sprintf( __( 'Saatmata meeldetuletusi: %d (broneering algab vähem kui 23 tunni pärast).', 'sasipea-broneering' ), (int) $f['overdue'] ) );
		} else {
			$add( 'reminders', __( 'Meeldetuletused', 'sasipea-broneering' ), 'ok', __( 'Kõik õigel ajal saadetud.', 'sasipea-broneering' ) );
		}

		$mail = $f['mail'];
		if ( (int) $mail['n'] > 0 ) {
			/* translators: 1: count, 2: error message */
			$add( 'mail', __( 'E-kirjad', 'sasipea-broneering' ), 'fail', trim( sprintf( __( 'Viimase ööpäeva jooksul ebaõnnestus %1$d kirja saatmine. %2$s', 'sasipea-broneering' ), (int) $mail['n'], (string) $mail['err'] ) ) );
		} else {
			$add( 'mail', __( 'E-kirjad', 'sasipea-broneering' ), 'ok', __( 'Viimase ööpäeva jooksul saatmise vigu ei olnud.', 'sasipea-broneering' ) );
		}
		if ( empty( $f['notify_ok'] ) ) {
			$add( 'notify', __( 'Teavituste aadress', 'sasipea-broneering' ), 'warn', __( 'Seadetes puudub korrektne teavituste e-posti aadress, uue broneeringu teated ei jõua kohale.', 'sasipea-broneering' ) );
		}

		if ( empty( $f['db_ok'] ) ) {
			$add( 'db', __( 'Andmebaas', 'sasipea-broneering' ), 'fail', __( 'Andmebaasi versioon ei vasta pluginale. Lülita plugin korraks välja ja sisse.', 'sasipea-broneering' ) );
		} else {
			$add( 'db', __( 'Andmebaas', 'sasipea-broneering' ), 'ok', __( 'Tabelid on plugina versiooniga kooskõlas.', 'sasipea-broneering' ) );
		}

		$shop = $f['shop'];
		if ( ! empty( $shop['enabled'] ) ) {
			if ( '' !== (string) ( $shop['error'] ?? '' ) ) {
				/* translators: %s: error message */
				$add( 'shop', __( 'Veebipood', 'sasipea-broneering' ), 'fail', sprintf( __( 'Ühendus veebipoega ei tööta: %s', 'sasipea-broneering' ), (string) $shop['error'] ) );
			} elseif ( $now - (int) ( $shop['index'] ?? 0 ) > self::SHOP_OLD ) {
				$add( 'shop', __( 'Veebipood', 'sasipea-broneering' ), 'warn', __( 'Tootenimekirja pole üle kolme päeva uuendatud; triipkoodi otsing võib olla vananenud.', 'sasipea-broneering' ) );
			} else {
				$add( 'shop', __( 'Veebipood', 'sasipea-broneering' ), 'ok', __( 'Ühendus töötab ja tootenimekiri on värske.', 'sasipea-broneering' ) );
			}
		}
		return $out;
	}

	/** Teiste pluginate kontrollid: ainult korrektse kujuga read, vigane sisend ei võta lehte maha. */
	public static function clean_extra( $rows ): array {
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			if ( ! is_array( $r ) || empty( $r['key'] ) || empty( $r['label'] ) || ! in_array( $r['status'] ?? '', array( 'ok', 'warn', 'fail' ), true ) ) {
				continue;
			}
			$out[] = array(
				'key'    => preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $r['key'] ) ),
				'label'  => mb_substr( wp_strip_all_tags( (string) $r['label'] ), 0, 60 ),
				'status' => (string) $r['status'],
				'msg'    => mb_substr( wp_strip_all_tags( (string) ( $r['msg'] ?? '' ) ), 0, 300 ),
			);
		}
		return $out;
	}

	/** @return list<array> probleemsed kontrollid */
	public static function problems( array $checks ): array {
		return array_values( array_filter( $checks, static fn( $c ) => 'ok' !== $c['status'] ) );
	}

	public static function signature( array $checks ): string {
		$p = array_map( static fn( $c ) => $c['key'] . ':' . $c['status'], self::problems( $checks ) );
		sort( $p );
		return implode( ',', $p );
	}

	/**
	 * Kas ja milline kiri saata: 'problem', 'recovered' või ''. Puhas funktsioon (testitav).
	 * Sama vea kohta tuleb kiri kõige rohkem kord ööpäevas; uus viga annab kirja kohe.
	 */
	public static function mail_kind( string $sig, string $mailed_sig, int $mailed_at, int $now ): string {
		if ( '' === $sig ) {
			return '' !== $mailed_sig ? 'recovered' : '';
		}
		if ( $sig !== $mailed_sig || $now - $mailed_at >= self::MAIL_EVERY ) {
			return 'problem';
		}
		return '';
	}

	/** Loeb faktid kokku. Võrgupäring (veebipoe proov) tehakse ainult siis, kui $network on tõene. */
	private static function facts( bool $network, array $prev ): array {
		global $wpdb;
		$now = time();
		$set = Settings::get();
		$t   = Install::table( 'bookings' );
		// Meeldetuletus läheb 24 h enne; kui 23 h enne on ikka saatmata, on midagi katki.
		$overdue = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM $t WHERE status = 'booked' AND reminder_sent_at IS NULL AND start_utc > %s AND start_utc <= %s AND created_at <= DATE_SUB(start_utc, INTERVAL 24 HOUR)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				Repo::utc( $now ),
				Repo::utc( $now + 23 * HOUR_IN_SECONDS )
			)
		);
		$shop = array( 'enabled' => Integrations\Woo::enabled(), 'error' => '', 'index' => 0 );
		if ( $shop['enabled'] ) {
			$shop['index'] = (int) Integrations\Woo::index()['time'];
			if ( $network ) {
				$res           = Integrations\Woo::test();
				$shop['error'] = is_wp_error( $res ) ? mb_substr( wp_strip_all_tags( $res->get_error_message() ), 0, 200 ) : '';
			} else {
				$shop['error'] = (string) ( $prev['shop_error'] ?? '' );
			}
		}
		return array(
			'beat'      => (int) get_option( self::BEAT, 0 ),
			'since'     => (int) ( $prev['since'] ?? $now ),
			'overdue'   => $overdue,
			'mail'      => self::mail_state( get_option( self::MAIL ), $now ),
			'db_ok'     => get_option( 'sb_db_version' ) === SB_DB_VERSION,
			'notify_ok' => (bool) is_email( $set['notify_email'] ),
			'shop'      => $shop,
		);
	}

	/** Teeb kontrolli, salvestab tulemuse ja saadab vajadusel kirja. */
	public static function run( bool $network ): array {
		$now    = time();
		$prev   = get_option( self::OPTION );
		$prev   = is_array( $prev ) ? $prev : array();
		$facts  = self::facts( $network, $prev );
		$checks = self::evaluate( $facts, $now );
		try {
			$checks = array_merge( $checks, self::clean_extra( apply_filters( 'sasipea_health_checks', array() ) ) );
		} catch ( \Throwable $e ) {
			unset( $e ); // teise plugina viga ei tohi kontrolli katkestada
		}
		$sig   = self::signature( $checks );
		$state = array(
			'time'       => $now,
			'since'      => $facts['since'],
			'checks'     => $checks,
			'shop_error' => $facts['shop']['error'],
			'mailed_sig' => (string) ( $prev['mailed_sig'] ?? '' ),
			'mailed_at'  => (int) ( $prev['mailed_at'] ?? 0 ),
		);
		$kind = self::mail_kind( $sig, $state['mailed_sig'], $state['mailed_at'], $now );
		if ( '' !== $kind ) {
			// Märgime enne saatmist: kui kiri ise ebaõnnestub, ei tohi see tekitada kirjade tulva.
			$state['mailed_sig'] = $sig;
			$state['mailed_at']  = $now;
		}
		update_option( self::OPTION, $state, false );
		if ( '' !== $kind ) {
			self::send( $kind, $checks );
		}
		return $state;
	}

	/** Viimane tulemus; kui öine kontroll on vahele jäänud (taustatöö seisab), tehakse kohe uus ilma võrguta. */
	public static function current(): array {
		$s = get_option( self::OPTION );
		if ( ! is_array( $s ) || empty( $s['time'] ) || time() - (int) $s['time'] > self::STALE ) {
			$s = self::run( false );
		}
		return $s;
	}

	private static function send( string $kind, array $checks ): void {
		$set = Settings::get();
		$to  = array_values( array_unique( array_filter( array( $set['notify_email'], get_option( 'admin_email' ) ), 'is_email' ) ) );
		if ( ! $to ) {
			return;
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( 'recovered' === $kind ) {
			/* translators: %s: site host */
			$subj = sprintf( __( 'Korras: %s broneerimissüsteem töötab jälle', 'sasipea-broneering' ), $host );
			$body = '<p>' . esc_html__( 'Varem teatatud probleemid on kadunud. Kõik kontrollid on korras.', 'sasipea-broneering' ) . '</p>';
		} else {
			/* translators: %s: site host */
			$subj = sprintf( __( 'Vajab tähelepanu: %s broneerimissüsteem', 'sasipea-broneering' ), $host );
			$body = '<p>' . esc_html__( 'Igapäevane tervisekontroll leidis midagi, mis ei tööta nii nagu vaja:', 'sasipea-broneering' ) . '</p><ul>';
			foreach ( self::problems( $checks ) as $c ) {
				$body .= '<li><strong>' . esc_html( $c['label'] ) . ':</strong> ' . esc_html( $c['msg'] ) . '</li>';
			}
			$body .= '</ul><p>' . esc_html__( 'Kiri tuleb kord ööpäevas seni, kuni viga püsib. Täpsem seis on töölaua avalehel:', 'sasipea-broneering' ) . ' <a href="' . esc_url( Dashboard::url( 'avaleht' ) ) . '">' . esc_html( Dashboard::url( 'avaleht' ) ) . '</a></p>';
		}
		wp_mail( $to, $subj, $body, array( 'Content-Type: text/html; charset=UTF-8', sprintf( 'From: %s <%s>', $set['from_name'], $set['from_email'] ) ) );
	}

	public static function handle_run(): void {
		Admin::guard( 'sb_manage_settings', 'sb_health_run' );
		self::run( true );
		wp_safe_redirect( Dashboard::url( 'avaleht' ) . '&sb_health=1#sbd-health' );
		exit;
	}

	/** Märk töölaua avalehel (ainult omanikule ja administraatorile). */
	public static function render(): void {
		if ( ! current_user_can( 'sb_manage_settings' ) || Kiosk::is_kiosk() ) {
			return;
		}
		$s      = self::current();
		$checks = (array) $s['checks'];
		$bad    = self::problems( $checks );
		$fail   = (bool) array_filter( $bad, static fn( $c ) => 'fail' === $c['status'] );
		$tone   = ! $bad ? 'ok' : ( $fail ? 'fail' : 'warn' );
		/* translators: %d: count */
		$title = ! $bad ? __( 'Süsteem töötab', 'sasipea-broneering' ) : sprintf( _n( 'Vajab tähelepanu: %d asi', 'Vajab tähelepanu: %d asja', count( $bad ), 'sasipea-broneering' ), count( $bad ) );
		$when  = wp_date( 'd.m H:i', (int) $s['time'] );
		$mark  = array( 'ok' => '✓', 'warn' => '!', 'fail' => '✕' );

		echo '<details id="sbd-health" class="sbd-health is-' . esc_attr( $tone ) . '"' . ( $bad ? ' open' : '' ) . '>';
		/* translators: %s: date and time */
		echo '<summary><span class="sbd-health-dot" aria-hidden="true"></span><strong>' . esc_html( $title ) . '</strong> <span class="sbd-health-when">' . esc_html( sprintf( __( 'kontrollitud %s', 'sasipea-broneering' ), $when ) ) . '</span></summary>';
		echo '<ul class="sbd-health-list">';
		foreach ( $checks as $c ) {
			echo '<li class="is-' . esc_attr( $c['status'] ) . '"><span class="sbd-health-mark" aria-hidden="true">' . esc_html( $mark[ $c['status'] ] ?? '' ) . '</span><span><strong>' . esc_html( $c['label'] ) . '</strong> ' . esc_html( $c['msg'] ) . '</span></li>';
		}
		echo '</ul>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sb_health_run" />';
		wp_nonce_field( 'sb_health_run' );
		echo '<button type="submit" class="button">' . esc_html__( 'Kontrolli kohe', 'sasipea-broneering' ) . '</button> <span class="sbd-health-when">' . esc_html__( 'Kontroll käib ise igal ööl. Vea korral tuleb kiri teavituste aadressile.', 'sasipea-broneering' ) . '</span></form>';
		echo '</details>';
	}
}
