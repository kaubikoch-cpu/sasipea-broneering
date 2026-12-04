<?php
namespace SL;

defined( 'ABSPATH' ) || exit;

/**
 * Sotsiaalmeedia: postituste kalender (Instagram, Facebook) ja nimekiri piltidest, mida on vaja teha.
 *
 * - Postitus on rida tabelis sl_social_posts: konto (nt Fuente), kuupäev, olek, teema, tekst, story pealkiri,
 *   albumi link (nt Fuente SharePoint), vihje, millist pilti kasutada, ja siia üles laaditud failid (meediateegi id-d).
 * - Iga konto juurde käib "ühine lõpp" (lingid ja teemaviited), mis lisatakse kopeerimisel teksti lõppu.
 * - Tabel sl_social_tasks on "Pildid ja videod": mida on vaja pildistada või filmida, tähtaeg ja linnuke "Tehtud".
 * - Plugin ise Instagrami ega Facebooki ei postita: siit kopeeritakse tekst ja laaditakse pildid alla.
 */
final class Social {

	public const OPTION = 'sl_social';

	/** Ühe faili ülempiir (pilt 25 MB, video 300 MB); serveri enda piir võib olla väiksem. */
	private const IMAGE_MAX = 41943040;
	private const WEB_MAX_PX  = 2048;
	private const WEB_QUALITY = 85;
	private const VIDEO_MAX = 314572800;

	private const MIMES = array(
		'jpg|jpeg' => 'image/jpeg',
		'png'      => 'image/png',
		'webp'     => 'image/webp',
		'gif'      => 'image/gif',
		'mp4|m4v'  => 'video/mp4',
		'mov|qt'   => 'video/quicktime',
	);

	private const ACTIONS = array( 'save', 'delete', 'status', 'media_delete', 'task_save', 'task_toggle', 'task_delete', 'accounts', 'import', 'publish', 'meta_app', 'meta_map', 'meta_off' );

	/** Kes vaadet näeb ja muudab: admin ja töötaja, kellele admin on andnud linnukese "Sotsiaalmeedia". */
	public static function can(): bool {
		if ( Access::is_admin() ) {
			return true;
		}
		$e = Access::employee();
		return null !== $e && ! empty( $e['social'] );
	}

	/** Vormi töötlus: App::handle_post() on nonce'i juba kontrollinud. true, kui tegevus oli selle vaate oma. */
	public static function handle( string $do ): bool {
		if ( ! str_starts_with( $do, 'social_' ) || ! in_array( substr( $do, 7 ), self::ACTIONS, true ) ) {
			return false;
		}
		if ( ! self::can() ) {
			App::flash( 'Sotsiaalmeedia vaatele pole sul ligipääsu.', 'err' );
			wp_safe_redirect( App::url() );
			exit;
		}
		call_user_func( array( self::class, 'handle_' . substr( $do, 7 ) ) );
		return true;
	}

	private static function t( string $n ): string {
		return Install::t( $n );
	}

	/** Vormi tekstiväli (nonce on kontrollitud App::handle_post()'is). */
	private static function p( string $k ): string {
		return isset( $_POST[ $k ] ) && is_scalar( $_POST[ $k ] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST[ $k ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	}

	/* ================= Puhtad abifunktsioonid (testitavad) ================= */

	/**
	 * Olekud samas järjekorras, nagu postitus liigub. tone = värv kalendris.
	 *
	 * @return array<string, array{label:string, tone:string}>
	 */
	public static function statuses(): array {
		return array(
			'uus'        => array(
				'label' => __( 'Kinnitamata', 'sasipea-lisatood' ),
				'tone'  => 'gray',
			),
			'kinnitatud' => array(
				'label' => __( 'Kinnitatud', 'sasipea-lisatood' ),
				'tone'  => 'amber',
			),
			'ajastatud'  => array(
				'label' => __( 'Ajastatud', 'sasipea-lisatood' ),
				'tone'  => 'blue',
			),
			'avaldatud'  => array(
				'label' => __( 'Avaldatud', 'sasipea-lisatood' ),
				'tone'  => 'green',
			),
		);
	}

	/** Olek tabelist või vormist ("Avaldatud", "ajastatud", "Kinnitamata") -> võti. Tundmatu on "uus". */
	public static function norm_status( string $s ): string {
		$s = mb_strtolower( trim( $s ) );
		if ( in_array( $s, array( 'uus', 'kinnitatud', 'ajastatud', 'avaldatud' ), true ) ) {
			return $s;
		}
		$map = array(
			'kinnitamata' => 'uus',
			'mustand'     => 'uus',
			'planeeritud' => 'kinnitatud',
			'üles laetud' => 'avaldatud',
			'üles laaditud' => 'avaldatud',
			'postitatud'  => 'avaldatud',
			'tehtud'      => 'avaldatud',
		);
		return $map[ $s ] ?? 'uus';
	}

	/** "2026-12-04", "4.12.2026", "04.12.26" või "4/12/2026" -> "2026-12-04"; vigane -> null. */
	public static function parse_date( string $s ): ?string {
		$s = trim( $s );
		if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m ) ) {
			[ $y, $mo, $d ] = array( (int) $m[1], (int) $m[2], (int) $m[3] );
		} elseif ( preg_match( '/^(\d{1,2})[.\/](\d{1,2})[.\/](\d{2}|\d{4})$/', $s, $m ) ) {
			[ $d, $mo, $y ] = array( (int) $m[1], (int) $m[2], (int) $m[3] );
			$y              = $y < 100 ? 2000 + $y : $y;
		} else {
			return null;
		}
		if ( $y < 2000 || $y > 2100 || ! checkdate( $mo, $d, $y ) ) {
			return null;
		}
		return sprintf( '%04d-%02d-%02d', $y, $mo, $d );
	}

	/** "2026-12" -> kehtiv kuu; vigane -> $fallback. */
	public static function norm_month( string $ym, string $fallback ): string {
		return preg_match( '/^(20\d{2})-(0[1-9]|1[0-2])$/', $ym ) ? $ym : $fallback;
	}

	public static function shift_month( string $ym, int $by ): string {
		$n = (int) substr( $ym, 0, 4 ) * 12 + (int) substr( $ym, 5, 2 ) - 1 + $by;
		return sprintf( '%04d-%02d', intdiv( $n, 12 ), $n % 12 + 1 );
	}

	/**
	 * Kuu kalender nädalate kaupa, nädal algab esmaspäevaga. Naaberkuude päevad on kaasas (in = false).
	 *
	 * @return list<list<array{date:string, in:bool}>>
	 */
	public static function month_weeks( string $ym ): array {
		$first = new \DateTimeImmutable( $ym . '-01' );
		$start = $first->modify( '-' . ( (int) $first->format( 'N' ) - 1 ) . ' days' );
		$last  = $first->modify( 'last day of this month' );
		$weeks = array();
		$day   = $start;
		while ( $day <= $last ) {
			$week = array();
			for ( $i = 0; $i < 7; $i++ ) {
				$week[] = array(
					'date' => $day->format( 'Y-m-d' ),
					'in'   => $day->format( 'Y-m' ) === $ym,
				);
				$day    = $day->modify( '+1 day' );
			}
			$weeks[] = $week;
		}
		return $weeks;
	}

	public static function month_label( string $ym ): string {
		$names = array( 'Jaanuar', 'Veebruar', 'Märts', 'Aprill', 'Mai', 'Juuni', 'Juuli', 'August', 'September', 'Oktoober', 'November', 'Detsember' );
		return $names[ (int) substr( $ym, 5, 2 ) - 1 ] . ' ' . substr( $ym, 0, 4 );
	}

	/** "2026-12-04" -> "R 4.12"; aastaga "R 4.12.2026". */
	public static function day_label( string $date, bool $year = false ): string {
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
		if ( ! $d ) {
			return '';
		}
		$wd = array( 'E', 'T', 'K', 'N', 'R', 'L', 'P' );
		return $wd[ (int) $d->format( 'N' ) - 1 ] . ' ' . $d->format( $year ? 'j.m.Y' : 'j.m' );
	}

	/** Postituse tekst koos konto ühise lõpuga (lingid ja teemaviited). */
	public static function compose( string $body, string $footer ): string {
		$body   = trim( str_replace( "\r\n", "\n", $body ) );
		$footer = trim( str_replace( "\r\n", "\n", $footer ) );
		if ( '' === $footer || ( '' !== $body && str_contains( $body, $footer ) ) ) {
			return $body;
		}
		return '' === $body ? $footer : $body . "\n\n" . $footer;
	}

	/** Kuupäev on möödas, aga postitus pole avaldatud. */
	public static function is_late( string $date, string $status, string $today ): bool {
		return 'avaldatud' !== $status && $date < $today;
	}

	/** CSV eraldaja esimese rea järgi (koma, semikoolon või tabulaator). */
	public static function detect_delim( string $line ): string {
		$best = ',';
		$max  = 0;
		foreach ( array( ',', ';', "\t" ) as $d ) {
			$n = substr_count( $line, $d );
			if ( $n > $max ) {
				$max  = $n;
				$best = $d;
			}
		}
		return $best;
	}

	/**
	 * Tabeli päis -> veeru nimi andmebaasis. Tunneb Fuente kalendri lehti "Postitused" ja "Pildid ja videod".
	 *
	 * @param list<string> $header
	 * @return array{type:string, cols:array<int,string>} type on "post", "task" või "" (tundmatu tabel)
	 */
	public static function map_header( array $header ): array {
		$norm = array_map( static fn( $h ) => mb_strtolower( trim( (string) preg_replace( '/^\xEF\xBB\xBF/', '', (string) $h ) ) ), $header );
		$task = in_array( 'tähtaeg', $norm, true );
		$cols = array();
		foreach ( $norm as $i => $h ) {
			$col = '';
			if ( $task ) {
				if ( 'tähtaeg' === $h ) {
					$col = 'due_date';
				} elseif ( str_starts_with( $h, 'postituse kuup' ) ) {
					$col = 'post_date';
				} elseif ( 'postitus' === $h || 'teema' === $h ) {
					$col = 'title';
				} elseif ( 'vajalikkus' === $h ) {
					$col = 'need';
				} elseif ( str_starts_with( $h, 'mida' ) ) {
					$col = 'todo';
				} elseif ( 'formaat' === $h ) {
					$col = 'format';
				} elseif ( 'tehtud' === $h ) {
					$col = 'done';
				}
			} elseif ( 'kuupäev' === $h ) {
				$col = 'post_date';
			} elseif ( 'olek' === $h ) {
				$col = 'status';
			} elseif ( 'teema' === $h ) {
				$col = 'topic';
			} elseif ( str_starts_with( $h, 'postituse tekst' ) || 'tekst' === $h ) {
				$col = 'body';
			} elseif ( str_starts_with( $h, 'album' ) || 'link' === $h ) {
				$col = 'album_url';
			} elseif ( str_starts_with( $h, 'pilt' ) ) {
				$col = 'image_ref';
			} elseif ( str_starts_with( $h, 'story' ) ) {
				$col = 'story';
			} elseif ( str_starts_with( $h, 'märkus' ) ) {
				$col = 'note';
			}
			if ( '' !== $col ) {
				$cols[ $i ] = $col;
			}
		}
		$type = '';
		if ( $task && in_array( 'title', $cols, true ) ) {
			$type = 'task';
		} elseif ( ! $task && in_array( 'post_date', $cols, true ) && in_array( 'topic', $cols, true ) ) {
			$type = 'post';
		}
		return compact( 'type', 'cols' );
	}

	/**
	 * Üks tabeli rida -> salvestatav kirje; null, kui real pole kuupäeva (postitus) või pealkirja.
	 *
	 * @param array{type:string, cols:array<int,string>} $map
	 * @param list<string|null>                          $row
	 */
	public static function map_row( array $map, array $row ): ?array {
		$out = array();
		foreach ( $map['cols'] as $i => $col ) {
			$out[ $col ] = trim( (string) ( $row[ $i ] ?? '' ) );
		}
		if ( 'task' === $map['type'] ) {
			if ( '' === ( $out['title'] ?? '' ) ) {
				return null;
			}
			$out['due_date']  = self::parse_date( $out['due_date'] ?? '' );
			$out['post_date'] = self::parse_date( $out['post_date'] ?? '' );
			$out['need']      = str_starts_with( mb_strtolower( $out['need'] ?? '' ), 'kindlasti' ) ? 'must' : 'nice';
			$out['done']      = in_array( mb_strtolower( $out['done'] ?? '' ), array( '1', 'true', 'jah', 'x', 'tehtud' ), true ) ? 1 : 0;
			return $out;
		}
		$date = self::parse_date( $out['post_date'] ?? '' );
		if ( null === $date || '' === ( $out['topic'] ?? '' ) ) {
			return null;
		}
		$out['post_date'] = $date;
		$out['status']    = self::norm_status( $out['status'] ?? '' );
		if ( isset( $out['album_url'] ) && ! preg_match( '#^https?://#i', $out['album_url'] ) ) {
			$out['album_url'] = '';
		}
		return $out;
	}

	/** "12,5,,7" -> [12, 5, 7] */
	public static function ids( string $csv ): array {
		return array_values( array_unique( array_filter( array_map( 'intval', explode( ',', $csv ) ) ) ) );
	}

	/* ================= Kontod ja ühine lõpp ================= */

	/** @return array<string, array{name:string, footer:string}> */
	public static function accounts(): array {
		$opt = get_option( self::OPTION );
		$acc = is_array( $opt ) && ! empty( $opt['accounts'] ) && is_array( $opt['accounts'] ) ? $opt['accounts'] : array();
		$out = array();
		foreach ( $acc as $key => $a ) {
			if ( is_array( $a ) && '' !== trim( (string) ( $a['name'] ?? '' ) ) ) {
				$out[ sanitize_key( (string) $key ) ] = array(
					'name'   => (string) $a['name'],
					'footer' => (string) ( $a['footer'] ?? '' ),
				);
			}
		}
		if ( ! $out ) {
			$out = array(
				'fuente'    => array(
					'name'   => 'Fuente',
					'footer' => '',
				),
				'sasipea'   => array(
					'name'   => 'Sasipea',
					'footer' => '',
				),
				'akadeemia' => array(
					'name'   => 'Akadeemia',
					'footer' => '',
				),
			);
		}
		return $out;
	}

	/* ================= Andmed ================= */

	/**
	 * Aasta postitused aastaplaani jaoks, kontode kaupa (ainult kontod, millel sel aastal postitusi on).
	 *
	 * @return array<string, array{name:string, color:string, events:list<array>}>
	 */
	public static function plan_events( int $year ): array {
		$colors   = array( '#8e6bbf', '#d9822b', '#2f9e8f', '#c2557a', '#5b7fd1', '#7a8b3a', '#b0603c', '#4f8fa8' );
		$accounts = self::accounts();
		$can      = self::can();
		$out      = array();
		$n        = 0;
		foreach ( $accounts as $key => $a ) {
			$out[ $key ] = array( 'name' => $a['name'], 'color' => $colors[ $n++ % count( $colors ) ], 'events' => array() );
		}
		foreach ( self::posts_between( $year . '-01-01', $year . '-12-31', '' ) as $p ) {
			if ( ! isset( $out[ $p['account'] ] ) ) {
				continue;
			}
			$st                             = self::statuses()[ self::norm_status( (string) $p['status'] ) ];
			$out[ $p['account'] ]['events'][] = array(
				'id'         => 'p' . (int) $p['id'],
				'title'      => (string) $p['topic'],
				'start'      => (string) $p['post_date'],
				'end'        => (string) $p['post_date'],
				'start_time' => (string) ( $p['post_time'] ?? '' ),
				'end_time'   => '',
				'desc'       => $st['label'],
				'recurring'  => false,
				'url'        => $can ? App::url( 'sotsiaalmeedia', array( 'postitus' => (int) $p['id'] ) ) : '',
			);
		}
		return array_filter( $out, static fn( $a ) => (bool) $a['events'] );
	}

	private static function post_row( int $id ): ?array {
		global $wpdb;
		$r = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'social_posts' ) . ' WHERE id = %d', $id ), ARRAY_A ) : null;
		return $r ?: null;
	}

	/** @return list<array> */
	private static function posts_between( string $from, string $to, string $account ): array {
		global $wpdb;
		$sql = $wpdb->prepare( 'SELECT * FROM ' . self::t( 'social_posts' ) . ' WHERE post_date BETWEEN %s AND %s', $from, $to );
		if ( '' !== $account ) {
			$sql .= $wpdb->prepare( ' AND account = %s', $account );
		}
		return $wpdb->get_results( $sql . ' ORDER BY post_date, id', ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL -- osad on prepare()'iga koostatud.
	}

	/** Tegemata postitused: hilinenud ja järgmised. @return list<array> */
	private static function queue( string $account, int $limit ): array {
		global $wpdb;
		$sql = 'SELECT * FROM ' . self::t( 'social_posts' ) . " WHERE status <> 'avaldatud'";
		if ( '' !== $account ) {
			$sql .= $wpdb->prepare( ' AND account = %s', $account );
		}
		return $wpdb->get_results( $sql . ' ORDER BY post_date, id LIMIT ' . $limit, ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/** @return list<array> */
	private static function tasks( string $account ): array {
		global $wpdb;
		$sql = 'SELECT * FROM ' . self::t( 'social_tasks' );
		if ( '' !== $account ) {
			$sql .= $wpdb->prepare( ' WHERE account = %s', $account );
		}
		return $wpdb->get_results( $sql . ' ORDER BY done, due_date IS NULL, due_date, id', ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/* ================= Vaade ================= */

	private static function today(): string {
		return wp_date( 'Y-m-d' );
	}

	/** Vaate aadress koos kuu ja kontoga. */
	private static function link( array $args = array() ): string {
		$keep = array();
		foreach ( array( 'kuu', 'konto' ) as $k ) {
			if ( isset( $_GET[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				$keep[ $k ] = sanitize_text_field( wp_unslash( $_GET[ $k ] ) ); // phpcs:ignore WordPress.Security.NonceVerification
			}
		}
		$args = array_filter( array_merge( $keep, $args ), static fn( $v ) => null !== $v && '' !== $v );
		return add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), App::url( 'sotsiaalmeedia' ) );
	}

	private static function hidden( string $action ): void {
		echo '<input type="hidden" name="sl_do" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( 'sl_action', 'sl_nonce', false );
		foreach ( array( 'kuu', 'konto' ) as $k ) {
			if ( isset( $_GET[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				echo '<input type="hidden" name="back_' . esc_attr( $k ) . '" value="' . esc_attr( sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) ) . '">'; // phpcs:ignore WordPress.Security.NonceVerification
			}
		}
	}

	private static function badge( string $status ): string {
		$s = self::statuses()[ $status ] ?? self::statuses()['uus'];
		return '<span class="sb-so-badge is-' . esc_attr( $s['tone'] ) . '">' . esc_html( $s['label'] ) . '</span>';
	}

	public static function page(): void {
		if ( ! self::can() ) {
			return;
		}
		// Tagasi Facebooki sisselogimisest (vaate sisu on veel puhvris, seega saab ümber suunata).
		if ( isset( $_GET['meta'] ) && Access::is_admin() ) { // phpcs:ignore WordPress.Security.NonceVerification -- kontrollib oauth_return() state'i järgi.
			if ( isset( $_GET['code'], $_GET['state'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				$err = Meta::oauth_return( sanitize_text_field( wp_unslash( (string) $_GET['code'] ) ), sanitize_text_field( wp_unslash( (string) $_GET['state'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
				App::flash( $err ?: 'Facebook on ühendatud. Vali nüüd allpool iga konto juurde õige leht.', $err ? 'err' : 'ok' );
			} else {
				App::flash( 'Facebookiga ühendamine jäi pooleli.', 'err' );
			}
			wp_safe_redirect( App::url( 'sotsiaalmeedia' ) . '#meta' );
			exit;
		}
		echo '<link rel="stylesheet" href="' . esc_url( SL_URL . 'assets/social.css?v=' . SL_VERSION ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources -- leht joonistatakse ilma wp_head-ita.
		echo '<div class="sb-social">';
		$open = isset( $_GET['postitus'] ) ? sanitize_key( wp_unslash( $_GET['postitus'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'uus' === $open ) {
			self::page_post( null );
		} elseif ( '' !== $open && self::post_row( (int) $open ) ) {
			self::page_post( self::post_row( (int) $open ) );
		} else {
			self::page_calendar();
		}
		echo '</div>';
		self::script();
	}

	private static function page_calendar(): void {
		$today    = self::today();
		$accounts = self::accounts();
		$account  = isset( $_GET['konto'] ) ? sanitize_key( wp_unslash( $_GET['konto'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$account  = isset( $accounts[ $account ] ) ? $account : '';
		$ym       = self::norm_month( isset( $_GET['kuu'] ) ? sanitize_text_field( wp_unslash( $_GET['kuu'] ) ) : '', substr( $today, 0, 7 ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$weeks    = self::month_weeks( $ym );
		$posts    = self::posts_between( $weeks[0][0]['date'], $weeks[ count( $weeks ) - 1 ][6]['date'], $account );
		$by_day   = array();
		$counts   = array_fill_keys( array_keys( self::statuses() ), 0 );
		foreach ( $posts as $p ) {
			$by_day[ $p['post_date'] ][] = $p;
			if ( str_starts_with( $p['post_date'], $ym ) ) {
				++$counts[ self::norm_status( $p['status'] ) ];
			}
		}

		echo '<div class="sb-so-head"><h1>' . esc_html__( 'Sotsiaalmeedia', 'sasipea-lisatood' ) . '</h1>';
		echo '<a class="sl-btn sl-primary" href="' . esc_url( self::link( array( 'postitus' => 'uus' ) ) ) . '">' . esc_html__( 'Lisa postitus', 'sasipea-lisatood' ) . '</a></div>';

		// Konto valik.
		echo '<nav class="sb-so-tabs" aria-label="' . esc_attr__( 'Konto', 'sasipea-lisatood' ) . '">';
		echo '<a href="' . esc_url( self::link( array( 'konto' => null ) ) ) . '"' . ( '' === $account ? ' class="is-current" aria-current="true"' : '' ) . '>' . esc_html__( 'Kõik kontod', 'sasipea-lisatood' ) . '</a>';
		foreach ( $accounts as $key => $a ) {
			echo '<a href="' . esc_url( self::link( array( 'konto' => $key ) ) ) . '"' . ( $key === $account ? ' class="is-current" aria-current="true"' : '' ) . '>' . esc_html( $a['name'] ) . '</a>';
		}
		echo '</nav>';

		// Järgmisena üles laadida: hilinenud ja lähimad tegemata postitused.
		$queue = self::queue( $account, 6 );
		echo '<section class="sb-so-next" aria-label="' . esc_attr__( 'Järgmisena üles laadida', 'sasipea-lisatood' ) . '"><h2>' . esc_html__( 'Järgmisena üles laadida', 'sasipea-lisatood' ) . '</h2>';
		if ( ! $queue ) {
			echo '<p class="sb-so-empty">' . esc_html__( 'Kõik postitused on avaldatud. Lisa uus postitus või impordi tabel lehe lõpus.', 'sasipea-lisatood' ) . '</p>';
		} else {
			echo '<div class="sb-so-cards">';
			foreach ( $queue as $p ) {
				$late  = self::is_late( $p['post_date'], $p['status'], $today );
				$media = count( self::ids( (string) $p['media'] ) );
				echo '<a class="sb-so-card' . ( $late ? ' is-late' : '' ) . ( $p['post_date'] === $today ? ' is-today' : '' ) . '" href="' . esc_url( self::link( array( 'postitus' => $p['id'] ) ) ) . '">';
				echo '<span class="sb-so-card-date">' . esc_html( $p['post_date'] === $today ? __( 'Täna', 'sasipea-lisatood' ) : self::day_label( $p['post_date'] ) ) . ( $late ? ' · ' . esc_html__( 'hilinenud', 'sasipea-lisatood' ) : '' ) . '</span>';
				echo '<strong>' . esc_html( $p['topic'] ) . '</strong>';
				echo '<span class="sb-so-card-meta">' . self::badge( self::norm_status( $p['status'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- badge() escape'ib ise.
				if ( '' === $account ) {
					echo '<span>' . esc_html( $accounts[ $p['account'] ]['name'] ?? $p['account'] ) . '</span>';
				}
				if ( $media ) {
					/* translators: %d: number of files */
					echo '<span>' . esc_html( sprintf( _n( '%d fail', '%d faili', $media, 'sasipea-lisatood' ), $media ) ) . '</span>';
				} elseif ( '' !== (string) $p['album_url'] ) {
					echo '<span>' . esc_html__( 'albumi link', 'sasipea-lisatood' ) . '</span>';
				} elseif ( '' !== (string) $p['image_ref'] ) {
					echo '<span>' . esc_html__( 'pilt albumist', 'sasipea-lisatood' ) . '</span>';
				} else {
					echo '<span class="sb-so-miss">' . esc_html__( 'pilt puudu', 'sasipea-lisatood' ) . '</span>';
				}
				if ( 'error' === ( $p['pub_state'] ?? '' ) ) {
					echo '<span class="sb-so-miss">' . esc_html__( 'postitamine ebaõnnestus', 'sasipea-lisatood' ) . '</span>';
				} elseif ( '' !== (string) ( $p['post_time'] ?? '' ) ) {
					echo '<span>' . esc_html( 'kell ' . $p['post_time'] ) . '</span>';
				}
				echo '</span></a>';
			}
			echo '</div>';
		}
		echo '</section>';

		// Kuu kalender.
		echo '<div class="sb-so-monthbar"><a class="sl-btn" href="' . esc_url( self::link( array( 'kuu' => self::shift_month( $ym, -1 ) ) ) ) . '" aria-label="' . esc_attr__( 'Eelmine kuu', 'sasipea-lisatood' ) . '">‹</a>';
		echo '<h2>' . esc_html( self::month_label( $ym ) ) . '</h2>';
		echo '<a class="sl-btn" href="' . esc_url( self::link( array( 'kuu' => self::shift_month( $ym, 1 ) ) ) ) . '" aria-label="' . esc_attr__( 'Järgmine kuu', 'sasipea-lisatood' ) . '">›</a>';
		if ( substr( $today, 0, 7 ) !== $ym ) {
			echo '<a class="sl-btn" href="' . esc_url( self::link( array( 'kuu' => null ) ) ) . '">' . esc_html__( 'Täna', 'sasipea-lisatood' ) . '</a>';
		}
		echo '<span class="sb-so-legend">';
		foreach ( self::statuses() as $key => $s ) {
			echo '<span class="sb-so-badge is-' . esc_attr( $s['tone'] ) . '">' . esc_html( $s['label'] . ' ' . $counts[ $key ] ) . '</span>';
		}
		echo '</span></div>';

		echo '<div class="sb-so-cal" role="table" aria-label="' . esc_attr( self::month_label( $ym ) ) . '"><div class="sb-so-wd" role="row">';
		foreach ( array( 'E', 'T', 'K', 'N', 'R', 'L', 'P' ) as $wd ) {
			echo '<span role="columnheader">' . esc_html( $wd ) . '</span>';
		}
		echo '</div>';
		foreach ( $weeks as $week ) {
			echo '<div class="sb-so-week" role="row">';
			foreach ( $week as $day ) {
				$list = $by_day[ $day['date'] ] ?? array();
				$cls  = ( $day['in'] ? '' : ' is-out' ) . ( $day['date'] === $today ? ' is-today' : '' ) . ( $list ? ' has-posts' : '' );
				echo '<div class="sb-so-day' . esc_attr( $cls ) . '" role="cell"><div class="sb-so-daynum"><span>' . esc_html( (string) (int) substr( $day['date'], 8, 2 ) ) . '<small> ' . esc_html( self::day_label( $day['date'] ) ) . '</small></span>';
				echo '<a class="sb-so-add" href="' . esc_url( self::link( array( 'postitus' => 'uus', 'kp' => $day['date'] ) ) ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: date */ __( 'Lisa postitus: %s', 'sasipea-lisatood' ), self::day_label( $day['date'] ) ) ) . '">+</a></div>';
				foreach ( $list as $p ) {
					$st   = self::norm_status( $p['status'] );
					$late = self::is_late( $p['post_date'], $st, $today );
					echo '<a class="sb-so-chip is-' . esc_attr( self::statuses()[ $st ]['tone'] ) . ( $late ? ' is-late' : '' ) . '" href="' . esc_url( self::link( array( 'postitus' => $p['id'] ) ) ) . '" title="' . esc_attr( self::statuses()[ $st ]['label'] . ( $late ? ' · ' . __( 'hilinenud', 'sasipea-lisatood' ) : '' ) ) . '">';
					echo '<span class="sb-so-chip-t">' . esc_html( $p['topic'] ) . '</span><small>' . esc_html( ( '' === $account ? ( $accounts[ $p['account'] ]['name'] ?? $p['account'] ) . ' · ' : '' ) . self::statuses()[ $st ]['label'] ) . '</small></a>';
				}
				echo '</div>';
			}
			echo '</div>';
		}
		echo '</div>';

		self::section_tasks( $account, $accounts, $today );
		self::section_setup( $account, $accounts );
	}

	/* ---------- Pildid ja videod ---------- */

	private static function section_tasks( string $account, array $accounts, string $today ): void {
		$tasks = self::tasks( $account );
		$edit  = isset( $_GET['ulesanne'] ) ? (int) $_GET['ulesanne'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$url   = esc_url( App::base() );
		echo '<h2 id="pildid">' . esc_html__( 'Pildid ja videod', 'sasipea-lisatood' ) . '</h2>';
		echo '<p class="sl-muted">' . esc_html__( 'Mida on vaja pildistada või filmida ja mis ajaks. Kui materjal on olemas, märgi rida tehtuks.', 'sasipea-lisatood' ) . '</p>';
		$current = null;
		if ( $tasks ) {
			echo '<ul class="sb-so-tasks">';
			foreach ( $tasks as $t ) {
				if ( (int) $t['id'] === $edit ) {
					$current = $t;
				}
				$late = ! $t['done'] && $t['due_date'] && $t['due_date'] < $today;
				echo '<li class="' . ( $t['done'] ? 'is-done' : '' ) . ( $late ? ' is-late' : '' ) . '">';
				echo '<form method="post" action="' . $url . '">'; // phpcs:ignore WordPress.Security.EscapeOutput -- esc_url() ülal.
				self::hidden( 'social_task_toggle' );
				echo '<input type="hidden" name="id" value="' . (int) $t['id'] . '"><button type="submit" class="sb-so-check" aria-pressed="' . ( $t['done'] ? 'true' : 'false' ) . '" aria-label="' . esc_attr( $t['done'] ? __( 'Märgi tegemata', 'sasipea-lisatood' ) : __( 'Märgi tehtuks', 'sasipea-lisatood' ) ) . '">' . ( $t['done'] ? '✓' : '' ) . '</button></form>';
				echo '<div class="sb-so-task"><strong>' . esc_html( $t['title'] ) . '</strong> ';
				echo '<span class="sb-so-badge is-' . ( 'must' === $t['need'] ? 'amber' : 'gray' ) . '">' . esc_html( 'must' === $t['need'] ? __( 'Kindlasti', 'sasipea-lisatood' ) : __( 'Hea, kui jõuab', 'sasipea-lisatood' ) ) . '</span>';
				if ( '' === $account ) {
					echo ' <span class="sb-so-muted">' . esc_html( $accounts[ $t['account'] ]['name'] ?? $t['account'] ) . '</span>';
				}
				if ( '' !== (string) $t['todo'] ) {
					echo '<p>' . esc_html( $t['todo'] ) . '</p>';
				}
				$meta = array();
				if ( $t['due_date'] ) {
					$meta[] = ( $late ? __( 'Tähtaeg möödas', 'sasipea-lisatood' ) : __( 'Tähtaeg', 'sasipea-lisatood' ) ) . ' ' . self::day_label( $t['due_date'], true );
				}
				if ( $t['post_date'] ) {
					$meta[] = __( 'postitus', 'sasipea-lisatood' ) . ' ' . self::day_label( $t['post_date'] );
				}
				if ( '' !== (string) $t['format'] ) {
					$meta[] = $t['format'];
				}
				echo '<small>' . esc_html( implode( ' · ', $meta ) ) . '</small></div>';
				echo '<a class="sl-btn sl-small" href="' . esc_url( self::link( array( 'ulesanne' => $t['id'] ) ) . '#pildid-vorm' ) . '">' . esc_html__( 'Muuda', 'sasipea-lisatood' ) . '</a></li>';
			}
			echo '</ul>';
		}

		echo '<details class="sb-so-box" id="pildid-vorm"' . ( $current ? ' open' : '' ) . '><summary>' . esc_html( $current ? __( 'Muuda rida', 'sasipea-lisatood' ) : __( 'Lisa rida', 'sasipea-lisatood' ) ) . '</summary>';
		echo '<form method="post" action="' . $url . '" class="sb-so-form">'; // phpcs:ignore WordPress.Security.EscapeOutput
		self::hidden( 'social_task_save' );
		echo '<input type="hidden" name="id" value="' . (int) ( $current['id'] ?? 0 ) . '">';
		echo '<label class="is-wide">' . esc_html__( 'Postitus või teema', 'sasipea-lisatood' ) . '<input type="text" name="title" required maxlength="190" value="' . esc_attr( $current['title'] ?? '' ) . '"></label>';
		self::field_account( $accounts, $current['account'] ?? $account );
		echo '<label>' . esc_html__( 'Tähtaeg', 'sasipea-lisatood' ) . '<input type="date" name="due_date" value="' . esc_attr( $current['due_date'] ?? '' ) . '"></label>';
		echo '<label>' . esc_html__( 'Postituse kuupäev', 'sasipea-lisatood' ) . '<input type="date" name="post_date" value="' . esc_attr( $current['post_date'] ?? '' ) . '"></label>';
		echo '<label>' . esc_html__( 'Vajalikkus', 'sasipea-lisatood' ) . '<select name="need"><option value="must"' . selected( $current['need'] ?? 'must', 'must', false ) . '>' . esc_html__( 'Kindlasti', 'sasipea-lisatood' ) . '</option><option value="nice"' . selected( $current['need'] ?? '', 'nice', false ) . '>' . esc_html__( 'Hea, kui jõuab', 'sasipea-lisatood' ) . '</option></select></label>';
		echo '<label>' . esc_html__( 'Formaat', 'sasipea-lisatood' ) . '<input type="text" name="format" maxlength="190" placeholder="' . esc_attr__( 'nt video 9:16, fotod 4:5', 'sasipea-lisatood' ) . '" value="' . esc_attr( $current['format'] ?? '' ) . '"></label>';
		echo '<label class="is-wide">' . esc_html__( 'Mida teha', 'sasipea-lisatood' ) . '<textarea name="todo" rows="3">' . esc_textarea( $current['todo'] ?? '' ) . '</textarea></label>';
		echo '<p class="is-wide"><button type="submit" class="sl-btn sl-primary">' . esc_html__( 'Salvesta', 'sasipea-lisatood' ) . '</button>';
		if ( $current ) {
			echo ' <a class="sl-btn" href="' . esc_url( self::link() . '#pildid' ) . '">' . esc_html__( 'Loobu', 'sasipea-lisatood' ) . '</a>';
		}
		echo '</p></form>';
		if ( $current ) {
			echo '<form method="post" action="' . $url . '" onsubmit="return confirm(\'' . esc_js( __( 'Kustutan selle rea?', 'sasipea-lisatood' ) ) . '\')">'; // phpcs:ignore WordPress.Security.EscapeOutput
			self::hidden( 'social_task_delete' );
			echo '<input type="hidden" name="id" value="' . (int) $current['id'] . '"><button type="submit" class="sl-link sb-so-del">' . esc_html__( 'Kustuta rida', 'sasipea-lisatood' ) . '</button></form>';
		}
		echo '</details>';
	}

	private static function field_account( array $accounts, string $value ): void {
		echo '<label>' . esc_html__( 'Konto', 'sasipea-lisatood' ) . '<select name="account">';
		foreach ( $accounts as $key => $a ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $value, $key, false ) . '>' . esc_html( $a['name'] ) . '</option>';
		}
		echo '</select></label>';
	}

	/* ---------- Seadistus: kontod, ühine lõpp, import ---------- */

	private static function section_setup( string $account, array $accounts ): void {
		$url = esc_url( App::base() );
		echo '<h2>' . esc_html__( 'Seadistus', 'sasipea-lisatood' ) . '</h2>';
		echo '<details class="sb-so-box"><summary>' . esc_html__( 'Kontod ja ühine lõpp', 'sasipea-lisatood' ) . '</summary>';
		echo '<p class="sl-muted">' . esc_html__( 'Ühine lõpp (lingid ja teemaviited) lisatakse selle konto iga postituse teksti lõppu, kui vajutad „Kopeeri tekst“. Muuda seda siin ühe korra.', 'sasipea-lisatood' ) . '</p>';
		echo '<form method="post" action="' . $url . '" class="sb-so-accounts">'; // phpcs:ignore WordPress.Security.EscapeOutput
		self::hidden( 'social_accounts' );
		$i = 0;
		foreach ( array_merge( $accounts, array( '' => array( 'name' => '', 'footer' => '' ) ) ) as $key => $a ) {
			echo '<fieldset><input type="hidden" name="acc[' . (int) $i . '][key]" value="' . esc_attr( (string) $key ) . '">';
			echo '<label>' . esc_html( '' === $key ? __( 'Uus konto', 'sasipea-lisatood' ) : __( 'Konto nimi', 'sasipea-lisatood' ) ) . '<input type="text" name="acc[' . (int) $i . '][name]" maxlength="40" value="' . esc_attr( $a['name'] ) . '"></label>';
			echo '<label>' . esc_html__( 'Ühine lõpp', 'sasipea-lisatood' ) . '<textarea name="acc[' . (int) $i . '][footer]" rows="3">' . esc_textarea( $a['footer'] ) . '</textarea></label></fieldset>';
			++$i;
		}
		echo '<p class="sl-muted">' . esc_html__( 'Konto eemaldamiseks jäta nimi tühjaks. Selle konto postitused jäävad alles.', 'sasipea-lisatood' ) . '</p>';
		echo '<p><button type="submit" class="sl-btn sl-primary">' . esc_html__( 'Salvesta kontod', 'sasipea-lisatood' ) . '</button></p></form></details>';

		echo '<details class="sb-so-box"><summary>' . esc_html__( 'Impordi tabelist (CSV)', 'sasipea-lisatood' ) . '</summary>';
		echo '<p class="sl-muted">' . esc_html__( 'Laadi postituste kalender alla CSV-failina ja vali see siin. Veerud: Kuupäev, Olek, Teema, Postituse tekst, Pilt, Story pealkiri, Märkus (lisaks võib olla Album). Tabel päisega Tähtaeg, Postituse kuupäev, Postitus, Vajalikkus, Mida teha, Formaat läheb nimekirja „Pildid ja videod“. Juba olemas olevaid ridu (sama konto, kuupäev ja teema) teist korda ei lisata.', 'sasipea-lisatood' ) . '</p>';
		echo '<form method="post" action="' . $url . '" enctype="multipart/form-data" class="sb-so-form">'; // phpcs:ignore WordPress.Security.EscapeOutput
		self::hidden( 'social_import' );
		self::field_account( $accounts, $account );
		echo '<label>' . esc_html__( 'CSV-fail', 'sasipea-lisatood' ) . '<input type="file" name="csv" data-sl-max="2097152" accept=".csv,text/csv" required></label>';
		echo '<p class="is-wide"><button type="submit" class="sl-btn sl-primary">' . esc_html__( 'Impordi', 'sasipea-lisatood' ) . '</button></p></form></details>';
		if ( Access::is_admin() ) {
			self::section_meta( $accounts );
		}
	}

	/* ---------- Automaatne postitamine ---------- */

	/** Postituse kaardil: kas ja millal postitus ise üles läheb. */
	private static function box_publish( array $p, string $caption, int $files ): void {
		$link = Meta::link( (string) $p['account'] );
		if ( '' === $link['page'] ) {
			return; // konto pole ühendatud: kõik käib käsitsi nagu enne
		}
		$where = implode( ' ja ', array_filter( array( $link['ig'] ? 'Instagram' : '', $link['fb'] ? 'Facebook' : '' ) ) );
		$state = (string) ( $p['pub_state'] ?? '' );
		echo '<section class="sb-so-box sb-so-auto"><h2>' . esc_html__( 'Automaatne postitamine', 'sasipea-lisatood' ) . '</h2>';
		if ( 'done' === $state ) {
			echo '<p><span class="sb-so-badge is-green">' . esc_html__( 'Postitatud', 'sasipea-lisatood' ) . '</span> ' . esc_html( implode( ' ja ', array_filter( array( '' !== (string) $p['pub_ig'] ? 'Instagram' : '', '' !== (string) $p['pub_fb'] ? 'Facebook' : '' ) ) ) ) . '</p>';
			echo '</section>';
			return;
		}
		$miss = Meta::missing( $p, $link, $files, $caption );
		if ( 'working' === $state || 'lock' === $state ) {
			echo '<p><span class="sb-so-badge is-blue">' . esc_html__( 'Postitamine käib', 'sasipea-lisatood' ) . '</span> ' . esc_html__( 'Meta töötleb faili, see võtab paar minutit.', 'sasipea-lisatood' ) . '</p>';
		} elseif ( 'error' === $state ) {
			echo '<p><span class="sb-so-badge is-red">' . esc_html__( 'Ei õnnestunud', 'sasipea-lisatood' ) . '</span></p><p class="sb-so-miss">' . esc_html( (string) $p['pub_error'] ) . '</p>';
			if ( '' !== (string) $p['pub_ig'] && $link['fb'] && '' === (string) $p['pub_fb'] ) {
				echo '<p class="sl-muted">' . esc_html__( 'Instagramis on postitus juba üleval; uuesti proovides läheb ainult Facebooki.', 'sasipea-lisatood' ) . '</p>';
			}
		} elseif ( $miss ) {
			echo '<p>' . esc_html( sprintf( 'Läheb ise üles (%s), kui:', $where ) ) . '</p><ul class="sb-so-need">';
			foreach ( $miss as $m ) {
				echo '<li>' . esc_html( $m ) . '</li>';
			}
			echo '</ul>';
		} elseif ( ! $link['auto'] ) {
			echo '<p>' . esc_html__( 'Selle konto automaatne postitamine on välja lülitatud. Nupust saab postitada kohe.', 'sasipea-lisatood' ) . '</p>';
		} else {
			$due = Meta::due( (string) $p['post_date'], (string) $p['post_time'], wp_date( 'Y-m-d H:i' ) );
			if ( 'stale' === $due ) {
				echo '<p class="sb-so-miss">' . esc_html__( 'Planeeritud aeg on ammu möödas, seega ise see enam üles ei lähe. Muuda kuupäeva või postita nupust kohe.', 'sasipea-lisatood' ) . '</p>';
			} else {
				echo '<p><span class="sb-so-badge is-blue">' . esc_html__( 'Ajastatud', 'sasipea-lisatood' ) . '</span> ' . esc_html( sprintf( 'Läheb ise üles %1$s kell %2$s (%3$s).', self::day_label( (string) $p['post_date'], true ), (string) $p['post_time'], $where ) ) . '</p>';
			}
		}
		if ( 'working' !== $state && 'lock' !== $state && ! array_diff( $miss, array( 'olek peab olema „Kinnitatud“ või „Ajastatud“', 'kellaaeg on määramata' ) ) ) {
			echo '<form method="post" action="' . esc_url( App::base() ) . '" onsubmit="return confirm(\'' . esc_js( sprintf( 'Postitan selle kohe (%s)? Seda ei saa siit tagasi võtta.', $where ) ) . '\')">';
			self::hidden( 'social_publish' );
			echo '<input type="hidden" name="id" value="' . (int) $p['id'] . '"><button type="submit" class="sl-btn">' . esc_html( 'error' === $state ? __( 'Proovi uuesti', 'sasipea-lisatood' ) : __( 'Postita kohe', 'sasipea-lisatood' ) ) . '</button></form>';
		}
		echo '</section>';
	}

	/** Seadistus (ainult admin): Meta rakendus, Facebookiga ühendamine ja kontode sidumine lehtedega. */
	private static function section_meta( array $accounts ): void {
		$s   = Meta::settings();
		$url = esc_url( App::base() );
		echo '<details class="sb-so-box" id="meta"' . ( isset( $_GET['meta_ava'] ) || $s['pages'] ? ' open' : '' ) . '><summary>' . esc_html__( 'Automaatne postitamine (Instagram ja Facebook)', 'sasipea-lisatood' ) . '</summary>'; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<p class="sl-muted">' . esc_html__( 'Kui konto on ühendatud, läheb postitus planeeritud kellaajal ise üles: olek peab olema „Kinnitatud“ või „Ajastatud“, kellaaeg määratud ja pilt või video siia üles laaditud. Pärast seda märgitakse postitus avaldatuks.', 'sasipea-lisatood' ) . '</p>';

		echo '<h3>1. ' . esc_html__( 'Meta rakendus', 'sasipea-lisatood' ) . '</h3>';
		echo '<form method="post" action="' . $url . '" class="sb-so-form" autocomplete="off">'; // phpcs:ignore WordPress.Security.EscapeOutput
		self::hidden( 'social_meta_app' );
		echo '<label>App ID<input type="text" name="app_id" inputmode="numeric" value="' . esc_attr( $s['app_id'] ) . '"></label>';
		echo '<label>App Secret<input type="password" name="app_secret" autocomplete="new-password" placeholder="' . esc_attr( '' !== $s['app_secret'] ? 'salvestatud, muutmiseks kirjuta uus' : '' ) . '"></label>';
		echo '<p class="is-wide sl-muted">' . esc_html__( 'Meta rakenduse seadetes (Facebook Login → Valid OAuth Redirect URIs) lisa see aadress:', 'sasipea-lisatood' ) . ' <code>' . esc_html( Meta::redirect_uri() ) . '</code></p>';
		echo '<p class="is-wide"><button type="submit" class="sl-btn sl-primary">' . esc_html__( 'Salvesta', 'sasipea-lisatood' ) . '</button></p></form>';

		echo '<h3>2. ' . esc_html__( 'Ühenda Facebookiga', 'sasipea-lisatood' ) . '</h3>';
		$connect = Meta::connect_url();
		if ( '' === $connect ) {
			echo '<p class="sl-muted">' . esc_html__( 'Salvesta enne App ID ja App Secret.', 'sasipea-lisatood' ) . '</p>';
		} else {
			echo '<p><a class="sl-btn' . ( $s['pages'] ? '' : ' sl-primary' ) . '" href="' . esc_url( $connect ) . '">' . esc_html( $s['pages'] ? __( 'Ühenda uuesti', 'sasipea-lisatood' ) : __( 'Ühenda Facebookiga', 'sasipea-lisatood' ) ) . '</a></p>';
		}
		if ( ! $s['pages'] ) {
			echo '</details>';
			return;
		}
		echo '<ul class="sb-so-pages">';
		foreach ( $s['pages'] as $pg ) {
			echo '<li><strong>' . esc_html( (string) $pg['name'] ) . '</strong> <span class="sl-muted">' . esc_html( '' !== (string) $pg['ig_id'] ? 'Instagram: @' . $pg['ig_name'] : 'Instagrami ärikontot pole seotud' ) . '</span></li>';
		}
		echo '</ul>';

		echo '<h3>3. ' . esc_html__( 'Millisele lehele iga konto postitab', 'sasipea-lisatood' ) . '</h3>';
		echo '<form method="post" action="' . $url . '" class="sb-so-map">'; // phpcs:ignore WordPress.Security.EscapeOutput
		self::hidden( 'social_meta_map' );
		foreach ( $accounts as $key => $a ) {
			$m = is_array( $s['map'][ $key ] ?? null ) ? $s['map'][ $key ] : array();
			echo '<fieldset><legend>' . esc_html( $a['name'] ) . '</legend><label>' . esc_html__( 'Facebooki leht', 'sasipea-lisatood' ) . '<select name="map[' . esc_attr( $key ) . '][page]"><option value="">' . esc_html__( 'ei ole ühendatud', 'sasipea-lisatood' ) . '</option>';
			foreach ( $s['pages'] as $pid => $pg ) {
				echo '<option value="' . esc_attr( (string) $pid ) . '"' . selected( (string) ( $m['page'] ?? '' ), (string) $pid, false ) . '>' . esc_html( (string) $pg['name'] . ( '' !== (string) $pg['ig_id'] ? ' (@' . $pg['ig_name'] . ')' : '' ) ) . '</option>';
			}
			echo '</select></label>';
			foreach ( array( 'ig' => 'Instagram', 'fb' => 'Facebook', 'auto' => 'Postita ise planeeritud ajal' ) as $k => $label ) {
				echo '<label class="sl-check"><input type="checkbox" name="map[' . esc_attr( $key ) . '][' . esc_attr( $k ) . ']" value="1"' . checked( ! empty( $m[ $k ] ), true, false ) . '> ' . esc_html( $label ) . '</label>';
			}
			echo '</fieldset>';
		}
		echo '<p><button type="submit" class="sl-btn sl-primary">' . esc_html__( 'Salvesta ühendused', 'sasipea-lisatood' ) . '</button></p></form>';
		echo '<form method="post" action="' . $url . '" onsubmit="return confirm(\'' . esc_js( __( 'Katkestan ühenduse Facebookiga? Automaatne postitamine lõpeb, postitused jäävad alles.', 'sasipea-lisatood' ) ) . '\')">'; // phpcs:ignore WordPress.Security.EscapeOutput
		self::hidden( 'social_meta_off' );
		echo '<button type="submit" class="sl-link sb-so-del">' . esc_html__( 'Katkesta ühendus', 'sasipea-lisatood' ) . '</button></form>';
		echo '</details>';
	}

	private static function need_admin(): void {
		if ( ! Access::is_admin() ) {
			self::fail( 'Selleks on vaja admini õigusi.' );
		}
	}

	private static function handle_publish(): void {
		$id  = (int) self::p( 'id' );
		$res = Meta::publish( $id, true );
		if ( 'done' === $res ) {
			self::back( array( 'postitus' => $id ), 'Postitatud.' );
		}
		if ( 'working' === $res ) {
			self::back( array( 'postitus' => $id ), 'Postitamine käib: Meta töötleb faili, vaata paari minuti pärast uuesti.' );
		}
		self::fail( $res, array( 'postitus' => $id ) );
	}

	private static function handle_meta_app(): void {
		self::need_admin();
		$s           = Meta::settings();
		$s['app_id'] = preg_replace( '/\D/', '', self::p( 'app_id' ) );
		$secret      = isset( $_POST['app_secret'] ) && is_string( $_POST['app_secret'] ) ? trim( wp_unslash( $_POST['app_secret'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- võti salvestatakse muutmata.
		if ( '' !== $secret ) {
			$s['app_secret'] = preg_replace( '/[^A-Za-z0-9]/', '', $secret );
		}
		Meta::save_settings( $s );
		wp_safe_redirect( App::url( 'sotsiaalmeedia' ) . '#meta' );
		App::flash( 'Meta rakenduse andmed salvestatud.' );
		exit;
	}

	private static function handle_meta_map(): void {
		self::need_admin();
		$s    = Meta::settings();
		$rows = isset( $_POST['map'] ) && is_array( $_POST['map'] ) ? wp_unslash( $_POST['map'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		$map  = array();
		foreach ( self::accounts() as $key => $a ) {
			$r    = is_array( $rows[ $key ] ?? null ) ? $rows[ $key ] : array();
			$page = preg_replace( '/\D/', '', (string) ( $r['page'] ?? '' ) );
			if ( '' === $page || ! isset( $s['pages'][ $page ] ) ) {
				continue;
			}
			$map[ $key ] = array(
				'page' => $page,
				'ig'   => ! empty( $r['ig'] ) && '' !== (string) $s['pages'][ $page ]['ig_id'],
				'fb'   => ! empty( $r['fb'] ),
				'auto' => ! empty( $r['auto'] ),
			);
		}
		$s['map'] = $map;
		Meta::save_settings( $s );
		App::flash( 'Ühendused salvestatud.' );
		wp_safe_redirect( App::url( 'sotsiaalmeedia' ) . '#meta' );
		exit;
	}

	private static function handle_meta_off(): void {
		self::need_admin();
		$s          = Meta::settings();
		$s['pages'] = array();
		$s['map']   = array();
		Meta::save_settings( $s );
		App::flash( 'Ühendus Facebookiga on katkestatud.' );
		wp_safe_redirect( App::url( 'sotsiaalmeedia' ) . '#meta' );
		exit;
	}

	/* ---------- Postituse kaart ---------- */

	private static function page_post( ?array $p ): void {
		$accounts = self::accounts();
		$today    = self::today();
		$url      = esc_url( App::base() );
		$new      = null === $p;
		$konto    = isset( $_GET['konto'] ) ? sanitize_key( wp_unslash( $_GET['konto'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$kp       = self::parse_date( isset( $_GET['kp'] ) ? sanitize_text_field( wp_unslash( $_GET['kp'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( $new ) {
			$p = array(
				'id'        => 0,
				'account'   => isset( $accounts[ $konto ] ) ? $konto : (string) array_key_first( $accounts ),
				'post_date' => $kp ?? $today,
				'post_time' => '',
				'status'    => 'uus',
				'topic'     => '',
				'body'      => '',
				'story'     => '',
				'album_url' => '',
				'image_ref' => '',
				'note'      => '',
				'media'     => '',
			);
		}
		$status = self::norm_status( (string) $p['status'] );
		$footer = $accounts[ $p['account'] ]['footer'] ?? '';
		$full   = self::compose( (string) $p['body'], $footer );
		$media  = self::ids( (string) $p['media'] );

		echo '<p class="sb-so-back"><a href="' . esc_url( self::link( array( 'kuu' => $new ? null : substr( (string) $p['post_date'], 0, 7 ) ) ) ) . '">← ' . esc_html__( 'Kalender', 'sasipea-lisatood' ) . '</a></p>';
		echo '<div class="sb-so-head"><h1>' . esc_html( $new ? __( 'Uus postitus', 'sasipea-lisatood' ) : $p['topic'] ) . '</h1>';
		if ( ! $new ) {
			echo '<span>' . self::badge( $status ) . ( self::is_late( $p['post_date'], $status, $today ) ? ' <span class="sb-so-badge is-red">' . esc_html__( 'Hilinenud', 'sasipea-lisatood' ) . '</span>' : '' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div>';

		echo '<div class="sb-so-cols">';

		// Vasak pool: andmed.
		echo '<form method="post" action="' . $url . '" enctype="multipart/form-data" class="sb-so-form sb-so-edit">'; // phpcs:ignore WordPress.Security.EscapeOutput
		self::hidden( 'social_save' );
		echo '<input type="hidden" name="id" value="' . (int) $p['id'] . '">';
		echo '<label>' . esc_html__( 'Kuupäev', 'sasipea-lisatood' ) . '<input type="date" name="post_date" required value="' . esc_attr( $p['post_date'] ) . '"></label>';
		echo '<label>' . esc_html__( 'Kellaaeg', 'sasipea-lisatood' ) . '<input type="time" name="post_time" value="' . esc_attr( (string) ( $p['post_time'] ?? '' ) ) . '"></label>';
		self::field_account( $accounts, (string) $p['account'] );
		echo '<label>' . esc_html__( 'Olek', 'sasipea-lisatood' ) . '<select name="status">';
		foreach ( self::statuses() as $key => $s ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $status, $key, false ) . '>' . esc_html( $s['label'] ) . '</option>';
		}
		echo '</select></label>';
		echo '<label class="is-wide">' . esc_html__( 'Teema', 'sasipea-lisatood' ) . '<input type="text" name="topic" required maxlength="190" value="' . esc_attr( $p['topic'] ) . '"></label>';
		echo '<label class="is-wide">' . esc_html__( 'Postituse tekst (Instagram ja Facebook)', 'sasipea-lisatood' ) . '<textarea name="body" rows="11">' . esc_textarea( $p['body'] ) . '</textarea><small>' . esc_html__( 'Ühist lõppu (lingid ja teemaviited) siia ei kirjuta, see lisatakse kopeerimisel ise.', 'sasipea-lisatood' ) . '</small></label>';
		echo '<label class="is-wide">' . esc_html__( 'Story pealkiri', 'sasipea-lisatood' ) . '<input type="text" name="story" maxlength="190" value="' . esc_attr( $p['story'] ) . '"></label>';
		echo '<label class="is-wide">' . esc_html__( 'Albumi link', 'sasipea-lisatood' ) . '<input type="url" name="album_url" maxlength="1000" placeholder="https://" value="' . esc_attr( $p['album_url'] ) . '"><small>' . esc_html__( 'Kaust või album, kus pildid asuvad (nt Fuente SharePoint, Google Drive).', 'sasipea-lisatood' ) . '</small></label>';
		echo '<label class="is-wide">' . esc_html__( 'Milline pilt', 'sasipea-lisatood' ) . '<input type="text" name="image_ref" maxlength="500" placeholder="' . esc_attr__( 'nt 1. Product Photos › Moisture_Shampoo_250ml_1', 'sasipea-lisatood' ) . '" value="' . esc_attr( $p['image_ref'] ) . '"></label>';
		/* translators: %s: max upload size */
		echo '<label class="is-wide">' . esc_html__( 'Laadi pildid või video siia üles', 'sasipea-lisatood' ) . '<input type="file" name="media[]" multiple data-sl-max="' . esc_attr( (string) wp_max_upload_size() ) . '" data-sl-total="' . esc_attr( (string) min( App::post_limit(), 2000000000 ) ) . '" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/quicktime"><small>' . esc_html( sprintf( __( 'Võid valida mitu faili korraga (JPG, PNG, WebP, GIF, MP4, MOV). Ühe korraga kuni %s. Suured pildid tehakse ise veebisuuruses JPG-ks.', 'sasipea-lisatood' ), size_format( wp_max_upload_size() ) ) ) . '</small></label>';
		echo '<label class="is-wide">' . esc_html__( 'Märkus', 'sasipea-lisatood' ) . '<textarea name="note" rows="2">' . esc_textarea( $p['note'] ) . '</textarea></label>';
		echo '<p class="is-wide"><button type="submit" class="sl-btn sl-primary">' . esc_html__( 'Salvesta', 'sasipea-lisatood' ) . '</button></p></form>';

		// Parem pool: kõik, mida on üleslaadimiseks vaja.
		echo '<aside class="sb-so-side">';
		if ( ! $new ) {
			echo '<section class="sb-so-box"><h2>' . esc_html__( 'Üleslaadimiseks', 'sasipea-lisatood' ) . '</h2>';
			echo '<p class="sb-so-when">' . esc_html( self::day_label( $p['post_date'], true ) . ( '' !== (string) ( $p['post_time'] ?? '' ) ? ' kell ' . $p['post_time'] : '' ) ) . ' · ' . esc_html( $accounts[ $p['account'] ]['name'] ?? $p['account'] ) . '</p>';
			echo '<div class="sb-so-text" id="sb-so-full">' . esc_html( $full ) . '</div>';
			echo '<p class="sb-so-actions"><button type="button" class="sl-btn sl-primary" data-sb-copy="sb-so-full">' . esc_html__( 'Kopeeri tekst', 'sasipea-lisatood' ) . '</button>';
			if ( '' !== (string) $p['story'] ) {
				echo '<button type="button" class="sl-btn" data-sb-copy="sb-so-story">' . esc_html__( 'Kopeeri story pealkiri', 'sasipea-lisatood' ) . '</button>';
			}
			echo '<span class="sb-so-copied" role="status" aria-live="polite"></span></p>';
			if ( '' !== (string) $p['story'] ) {
				echo '<p class="sb-so-muted">' . esc_html__( 'Story:', 'sasipea-lisatood' ) . ' <span id="sb-so-story">' . esc_html( $p['story'] ) . '</span></p>';
			}
			if ( '' === $footer ) {
				echo '<p class="sl-muted">' . esc_html__( 'Sellel kontol pole ühist lõppu. Lisa see kalendri lehe lõpus (Seadistus).', 'sasipea-lisatood' ) . '</p>';
			}
			echo '</section>';

			self::box_publish( $p, $full, count( $media ) );

			echo '<section class="sb-so-box"><h2>' . esc_html__( 'Pildid', 'sasipea-lisatood' ) . '</h2>';
			if ( '' !== (string) $p['album_url'] ) {
				echo '<p><a class="sl-btn" href="' . esc_url( $p['album_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Ava album', 'sasipea-lisatood' ) . ' ↗</a></p>';
			}
			if ( '' !== (string) $p['image_ref'] ) {
				echo '<p class="sb-so-muted">' . esc_html( $p['image_ref'] ) . '</p>';
			}
			if ( $media ) {
				echo '<ul class="sb-so-media">';
				foreach ( $media as $mid ) {
					$src = wp_get_attachment_url( $mid );
					if ( ! $src ) {
						continue;
					}
					$is_img = wp_attachment_is_image( $mid );
					$thumb  = $is_img ? ( wp_get_attachment_image_url( $mid, 'medium' ) ?: $src ) : '';
					$name   = wp_basename( $src );
					echo '<li>' . ( $is_img ? '<a href="' . esc_url( $src ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $thumb ) . '" alt="' . esc_attr( $name ) . '" loading="lazy"></a>' : '<video src="' . esc_url( $src ) . '" controls preload="metadata"></video>' );
					echo '<div><a class="sl-btn sl-small" href="' . esc_url( $src ) . '" download="' . esc_attr( $name ) . '">' . esc_html__( 'Laadi alla', 'sasipea-lisatood' ) . '</a>';
					echo '<form method="post" action="' . $url . '" onsubmit="return confirm(\'' . esc_js( __( 'Eemaldan selle faili?', 'sasipea-lisatood' ) ) . '\')">'; // phpcs:ignore WordPress.Security.EscapeOutput
					self::hidden( 'social_media_delete' );
					echo '<input type="hidden" name="id" value="' . (int) $p['id'] . '"><input type="hidden" name="media" value="' . (int) $mid . '"><button type="submit" class="sl-link sb-so-del">' . esc_html__( 'Eemalda', 'sasipea-lisatood' ) . '</button></form></div></li>';
				}
				echo '</ul>';
			} elseif ( '' === (string) $p['album_url'] && '' === (string) $p['image_ref'] ) {
				echo '<p class="sb-so-miss">' . esc_html__( 'Pilti pole veel lisatud. Lisa albumi link või laadi failid üles vasakul.', 'sasipea-lisatood' ) . '</p>';
			}
			echo '</section>';

			echo '<section class="sb-so-box"><h2>' . esc_html__( 'Olek', 'sasipea-lisatood' ) . '</h2><form method="post" action="' . $url . '" class="sb-so-status">'; // phpcs:ignore WordPress.Security.EscapeOutput
			self::hidden( 'social_status' );
			echo '<input type="hidden" name="id" value="' . (int) $p['id'] . '">';
			foreach ( self::statuses() as $key => $s ) {
				echo '<button type="submit" name="status" value="' . esc_attr( $key ) . '" class="sb-so-badge is-' . esc_attr( $s['tone'] ) . ( $key === $status ? ' is-current' : '' ) . '"' . ( $key === $status ? ' aria-current="true"' : '' ) . '>' . esc_html( $s['label'] ) . '</button>';
			}
			echo '</form>';
			if ( ! empty( $p['published_at'] ) ) {
				echo '<p class="sb-so-muted">' . esc_html( sprintf( /* translators: %s: date and time */ __( 'Avaldatuks märgitud %s', 'sasipea-lisatood' ), wp_date( 'j.m.Y H:i', (int) strtotime( $p['published_at'] . ' UTC' ) ) ) ) . '</p>';
			}
			echo '</section>';

			echo '<form method="post" action="' . $url . '" onsubmit="return confirm(\'' . esc_js( __( 'Kustutan selle postituse koos siia üles laaditud failidega?', 'sasipea-lisatood' ) ) . '\')">'; // phpcs:ignore WordPress.Security.EscapeOutput
			self::hidden( 'social_delete' );
			echo '<input type="hidden" name="id" value="' . (int) $p['id'] . '"><button type="submit" class="sl-link sb-so-del">' . esc_html__( 'Kustuta postitus', 'sasipea-lisatood' ) . '</button></form>';
		} else {
			echo '<section class="sb-so-box"><p>' . esc_html__( 'Pärast salvestamist näed siin valmis teksti koos ühise lõpuga, kopeerimise nuppe ja üles laaditud pilte.', 'sasipea-lisatood' ) . '</p></section>';
		}
		echo '</aside></div>';
	}

	private static function script(): void {
		$done = esc_js( __( 'Kopeeritud', 'sasipea-lisatood' ) );
		$fail = esc_js( __( 'Kopeerimine ei õnnestunud, märgi tekst käsitsi.', 'sasipea-lisatood' ) );
		echo "<script>(function(){document.querySelectorAll('[data-sb-copy]').forEach(function(b){b.addEventListener('click',function(){var el=document.getElementById(b.getAttribute('data-sb-copy')),out=document.querySelector('.sb-so-copied');if(!el)return;var t=el.textContent;function ok(){if(out)out.textContent='{$done}';setTimeout(function(){if(out)out.textContent='';},2500);}function old(){var a=document.createElement('textarea');a.value=t;a.style.position='fixed';a.style.opacity='0';document.body.appendChild(a);a.select();var r=false;try{r=document.execCommand('copy');}catch(e){}document.body.removeChild(a);if(r){ok();}else if(out){out.textContent='{$fail}';}}if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(t).then(ok,old);}else{old();}});});})();</script>"; // phpcs:ignore WordPress.Security.EscapeOutput -- esc_js() ülal.
	}

	/* ================= Salvestamine ================= */

	/** Tagasi vaatesse koos teatega; kuu ja konto tulevad vormi peidetud väljadest. */
	private static function back( array $args = array(), string $ok = 'Salvestatud.', string $err = '' ): void {
		foreach ( array( 'kuu', 'konto' ) as $k ) {
			$v = self::p( 'back_' . $k );
			if ( '' !== $v && ! array_key_exists( $k, $args ) ) {
				$args[ $k ] = 'kuu' === $k ? self::norm_month( $v, '' ) : sanitize_key( $v );
			}
		}
		if ( '' !== $err ) {
			App::flash( $err, 'err' );
		} elseif ( '' !== $ok ) {
			App::flash( $ok );
		}
		wp_safe_redirect( App::url( 'sotsiaalmeedia', array_filter( $args, static fn( $v ) => null !== $v && '' !== $v ) ) );
		exit;
	}

	private static function fail( string $msg, array $args = array() ): void {
		self::back( $args, '', $msg );
	}

	private static function post_account(): string {
		$accounts = self::accounts();
		$a        = sanitize_key( self::p( 'account' ) );
		return isset( $accounts[ $a ] ) ? $a : (string) array_key_first( $accounts );
	}

	private static function textarea( string $k ): string {
		return isset( $_POST[ $k ] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST[ $k ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- kontrollitud guard()'is.
	}

	private static function handle_save(): void {
		global $wpdb;
		$id   = (int) self::p( 'id' );
		$old  = $id ? self::post_row( $id ) : null;
		$date = self::parse_date( self::p( 'post_date' ) );
		$data = array(
			'account'    => self::post_account(),
			'post_date'  => $date,
			'post_time'  => Meta::norm_time( self::p( 'post_time' ) ),
			'status'     => self::norm_status( self::p( 'status' ) ),
			'topic'      => mb_substr( self::p( 'topic' ), 0, 190 ),
			'body'       => self::textarea( 'body' ),
			'story'      => mb_substr( self::p( 'story' ), 0, 190 ),
			'album_url'  => mb_substr( esc_url_raw( self::p( 'album_url' ), array( 'http', 'https' ) ), 0, 1000 ),
			'image_ref'  => mb_substr( self::p( 'image_ref' ), 0, 500 ),
			'note'       => self::textarea( 'note' ),
			'updated_at' => current_time( 'mysql', true ),
		);
		if ( ( $id && ! $old ) || null === $date || '' === $data['topic'] ) {
			self::fail( __( 'Postitusel peab olema kuupäev ja teema.', 'sasipea-lisatood' ), array( 'postitus' => $old ? $id : 'uus' ) );
		}
		if ( 'avaldatud' === $data['status'] && ( ! $old || 'avaldatud' !== $old['status'] ) ) {
			$data['published_at'] = current_time( 'mysql', true );
		} elseif ( 'avaldatud' !== $data['status'] ) {
			$data['published_at'] = null;
		}

		[ $new_media, $errors ] = self::upload_media();
		$data['media']          = implode( ',', array_merge( self::ids( (string) ( $old['media'] ?? '' ) ), $new_media ) );

		if ( $old ) {
			// Pärast parandamist proovitakse ebaõnnestunud automaatset postitamist uuesti.
			if ( 'error' === ( $old['pub_state'] ?? '' ) ) {
				$data['pub_state'] = '';
				$data['pub_tries'] = 0;
			}
			$wpdb->update( self::t( 'social_posts' ), $data, array( 'id' => $id ) );
		} else {
			$data['created_at'] = $data['updated_at'];
			$data['created_by'] = get_current_user_id();
			$wpdb->insert( self::t( 'social_posts' ), $data );
			$id = (int) $wpdb->insert_id;
		}
		self::back( array( 'postitus' => $id ), 'Salvestatud.', implode( ' ', $errors ) );
	}

	/**
	 * Laeb vormi failid meediateeki.
	 *
	 * @return array{0: list<int>, 1: list<string>} manuste id-d ja veateated
	 */
	private static function upload_media(): array {
		$ids    = array();
		$errors = array();
		$files  = $_FILES['media'] ?? null; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- kontrollitud handle_save()'is; faili kontrollib wp_handle_upload.
		if ( ! is_array( $files ) || ! is_array( $files['name'] ?? null ) ) {
			return array( $ids, $errors );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		foreach ( $files['name'] as $i => $name ) {
			if ( UPLOAD_ERR_NO_FILE === (int) $files['error'][ $i ] || '' === (string) $name ) {
				continue;
			}
			$label = sanitize_file_name( (string) $name );
			$video = str_starts_with( (string) $files['type'][ $i ], 'video/' );
			if ( ! empty( $files['error'][ $i ] ) || empty( $files['tmp_name'][ $i ] ) ) {
				/* translators: %s: file name */
				$errors[] = sprintf( __( 'Faili %s üleslaadimine ebaõnnestus (võib olla serveri jaoks liiga suur).', 'sasipea-lisatood' ), $label );
				continue;
			}
			if ( (int) $files['size'][ $i ] > ( $video ? self::VIDEO_MAX : self::IMAGE_MAX ) ) {
				/* translators: %s: file name */
				$errors[] = sprintf( __( 'Fail %s on liiga suur.', 'sasipea-lisatood' ), $label );
				continue;
			}
			// 0.6.3: pildid tehakse üleslaadimisel veebisuuruses JPG-ks (Instagram võtab ainult JPG-d).
			$web = $video ? '' : self::web_image( (string) $files['tmp_name'][ $i ] );
			if ( '' !== $web ) {
				$aid = media_handle_sideload(
					array(
						'name'     => pathinfo( $label, PATHINFO_FILENAME ) . '.jpg',
						'tmp_name' => $web,
					),
					0
				);
				if ( is_wp_error( $aid ) ) {
					wp_delete_file( $web );
					/* translators: %s: file name */
					$errors[] = sprintf( __( 'Faili %s ei saanud salvestada.', 'sasipea-lisatood' ), $label );
					continue;
				}
				update_post_meta( (int) $aid, '_sl_social', 1 );
				$ids[] = (int) $aid;
				continue;
			}
			$_FILES['sl_social_one'] = array(
				'name'     => $files['name'][ $i ],
				'type'     => $files['type'][ $i ],
				'tmp_name' => $files['tmp_name'][ $i ],
				'error'    => $files['error'][ $i ],
				'size'     => $files['size'][ $i ],
			);
			$aid                     = media_handle_upload(
				'sl_social_one',
				0,
				array(),
				array(
					'test_form' => false,
					'mimes'     => self::MIMES,
				)
			);
			if ( is_wp_error( $aid ) ) {
				/* translators: %s: file name */
				$errors[] = sprintf( __( 'Faili %s ei saa kasutada. Sobivad JPG, PNG, WebP, GIF, MP4 ja MOV.', 'sasipea-lisatood' ), $label );
				continue;
			}
			update_post_meta( (int) $aid, '_sl_social', 1 );
			$ids[] = (int) $aid;
		}
		unset( $_FILES['sl_social_one'] );
		return array( $ids, $errors );
	}

	/**
	 * Teeb üleslaaditud pildist veebisuuruses JPG (pikem külg kuni WEB_MAX_PX, läbipaistev taust valgeks,
	 * telefoni pööramine arvesse). GIF ja tundmatu fail jäävad puutumata.
	 *
	 * @return string ajutise JPG-faili tee või '' kui pilti ei töödeldud
	 */
	public static function web_image( string $tmp ): string {
		$info = @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- vigane fail läheb tavalisse kontrolli.
		$mime = is_array( $info ) ? (string) $info['mime'] : '';
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return '';
		}
		$editor = wp_get_image_editor( $tmp );
		if ( is_wp_error( $editor ) ) {
			return '';
		}
		if ( 'image/jpeg' === $mime && method_exists( $editor, 'maybe_exif_rotate' ) ) {
			$editor->maybe_exif_rotate();
		}
		$size = $editor->get_size();
		if ( max( (int) $size['width'], (int) $size['height'] ) > self::WEB_MAX_PX ) {
			$editor->resize( self::WEB_MAX_PX, self::WEB_MAX_PX, false );
		}
		$editor->set_quality( self::WEB_QUALITY );
		$out = wp_tempnam( 'sl-social' );
		if ( 'image/jpeg' === $mime ) {
			$saved = $editor->save( $out . '.jpg', 'image/jpeg' );
			wp_delete_file( $out );
			return is_wp_error( $saved ) ? '' : (string) $saved['path'];
		}
		// PNG/WebP: läbipaistev taust valgeks, muidu jääb see JPG-s mustaks.
		$saved = $editor->save( $out . '.png', 'image/png' );
		wp_delete_file( $out );
		if ( is_wp_error( $saved ) ) {
			return '';
		}
		$png = (string) $saved['path'];
		$jpg = $out . '.jpg';
		$ok  = false;
		if ( function_exists( 'imagecreatefrompng' ) ) {
			$src = @imagecreatefrompng( $png ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( $src ) {
				$w   = imagesx( $src );
				$h   = imagesy( $src );
				$dst = imagecreatetruecolor( $w, $h );
				imagefill( $dst, 0, 0, imagecolorallocate( $dst, 255, 255, 255 ) );
				imagecopy( $dst, $src, 0, 0, 0, 0, $w, $h );
				$ok = imagejpeg( $dst, $jpg, self::WEB_QUALITY );
				imagedestroy( $src );
				imagedestroy( $dst );
			}
		}
		if ( ! $ok ) {
			$again = wp_get_image_editor( $png );
			if ( ! is_wp_error( $again ) ) {
				$again->set_quality( self::WEB_QUALITY );
				$ok = ! is_wp_error( $again->save( $jpg, 'image/jpeg' ) );
			}
		}
		wp_delete_file( $png );
		return $ok ? $jpg : '';
	}

	private static function handle_status(): void {
		global $wpdb;
		$p = self::post_row( (int) self::p( 'id' ) );
		if ( ! $p ) {
			self::fail( __( 'Postitust ei leitud.', 'sasipea-lisatood' ) );
		}
		$status = self::norm_status( self::p( 'status' ) );
		$data   = array(
			'status'     => $status,
			'updated_at' => current_time( 'mysql', true ),
		);
		if ( 'avaldatud' === $status && 'avaldatud' !== $p['status'] ) {
			$data['published_at'] = current_time( 'mysql', true );
		} elseif ( 'avaldatud' !== $status ) {
			$data['published_at'] = null;
		}
		$wpdb->update( self::t( 'social_posts' ), $data, array( 'id' => (int) $p['id'] ) );
		self::back( array( 'postitus' => (int) $p['id'] ) );
	}

	/** Kustutab meediateegist ainult faili, mis laaditi üles siit vaatest. */
	private static function drop_attachment( int $mid ): void {
		if ( $mid && ( get_post_meta( $mid, '_sl_social', true ) || get_post_meta( $mid, '_sb_social', true ) ) ) {
			wp_delete_attachment( $mid, true );
		}
	}

	private static function handle_media_delete(): void {
		global $wpdb;
		$p   = self::post_row( (int) self::p( 'id' ) );
		$mid = (int) self::p( 'media' );
		$ids = $p ? self::ids( (string) $p['media'] ) : array();
		if ( ! $p || ! in_array( $mid, $ids, true ) ) {
			self::fail( __( 'Faili ei leitud.', 'sasipea-lisatood' ), $p ? array( 'postitus' => (int) $p['id'] ) : array() );
		}
		$wpdb->update( self::t( 'social_posts' ), array( 'media' => implode( ',', array_diff( $ids, array( $mid ) ) ) ), array( 'id' => (int) $p['id'] ) );
		self::drop_attachment( $mid );
		self::back( array( 'postitus' => (int) $p['id'] ) );
	}

	private static function handle_delete(): void {
		global $wpdb;
		$p = self::post_row( (int) self::p( 'id' ) );
		if ( $p ) {
			foreach ( self::ids( (string) $p['media'] ) as $mid ) {
				self::drop_attachment( $mid );
			}
			$wpdb->delete( self::t( 'social_posts' ), array( 'id' => (int) $p['id'] ) );
		}
		self::back( array( 'kuu' => $p ? substr( (string) $p['post_date'], 0, 7 ) : '' ), 'Kustutatud.' );
	}

	private static function handle_task_save(): void {
		global $wpdb;
		$id   = (int) self::p( 'id' );
		$data = array(
			'account'   => self::post_account(),
			'title'     => mb_substr( self::p( 'title' ), 0, 190 ),
			'due_date'  => self::parse_date( self::p( 'due_date' ) ),
			'post_date' => self::parse_date( self::p( 'post_date' ) ),
			'need'      => 'nice' === self::p( 'need' ) ? 'nice' : 'must',
			'todo'      => self::textarea( 'todo' ),
			'format'    => mb_substr( self::p( 'format' ), 0, 190 ),
		);
		if ( '' === $data['title'] ) {
			self::fail( __( 'Kirjuta, millise postituse või teema jaoks pilti vaja on.', 'sasipea-lisatood' ) );
		}
		if ( $id ) {
			$wpdb->update( self::t( 'social_tasks' ), $data, array( 'id' => $id ) );
		} else {
			$data['created_at'] = current_time( 'mysql', true );
			$wpdb->insert( self::t( 'social_tasks' ), $data );
		}
		self::back();
	}

	private static function handle_task_toggle(): void {
		global $wpdb;
		$id = (int) self::p( 'id' );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'social_tasks' ) . ' SET done = 1 - done, done_at = %s WHERE id = %d', current_time( 'mysql', true ), $id ) );
		self::back();
	}

	private static function handle_task_delete(): void {
		global $wpdb;
		$wpdb->delete( self::t( 'social_tasks' ), array( 'id' => (int) self::p( 'id' ) ) );
		self::back( array(), 'Kustutatud.' );
	}

	private static function handle_accounts(): void {
		$rows = isset( $_POST['acc'] ) && is_array( $_POST['acc'] ) ? wp_unslash( $_POST['acc'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- väljad puhastatakse allpool.
		$out  = array();
		foreach ( $rows as $r ) {
			$name = is_array( $r ) ? mb_substr( trim( sanitize_text_field( (string) ( $r['name'] ?? '' ) ) ), 0, 40 ) : '';
			if ( '' === $name ) {
				continue;
			}
			$key = sanitize_key( (string) ( $r['key'] ?? '' ) );
			if ( '' === $key ) {
				$key = substr( sanitize_key( sanitize_title( $name ) ), 0, 40 );
			}
			if ( '' === $key || isset( $out[ $key ] ) ) {
				continue;
			}
			$out[ $key ] = array(
				'name'   => $name,
				'footer' => trim( sanitize_textarea_field( (string) ( $r['footer'] ?? '' ) ) ),
			);
		}
		if ( ! $out ) {
			self::fail( __( 'Vähemalt üks konto peab alles jääma.', 'sasipea-lisatood' ) );
		}
		update_option( self::OPTION, array( 'accounts' => $out ), false );
		self::back();
	}

	private static function handle_import(): void {
		global $wpdb;
		$account = self::post_account();
		$f       = $_FILES['csv'] ?? null; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- loetakse ainult tekstina.
		if ( ! is_array( $f ) || ! empty( $f['error'] ) || empty( $f['tmp_name'] ) || ! is_uploaded_file( $f['tmp_name'] ) || (int) $f['size'] > 2097152 ) {
			self::fail( __( 'CSV-faili ei saanud lugeda (kuni 2 MB).', 'sasipea-lisatood' ) );
		}
		$h = fopen( $f['tmp_name'], 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $h ) {
			self::fail( __( 'CSV-faili ei saanud lugeda (kuni 2 MB).', 'sasipea-lisatood' ) );
		}
		$delim  = self::detect_delim( (string) fgets( $h ) );
		rewind( $h );
		$header = fgetcsv( $h, 0, $delim, '"', '' );
		$map    = self::map_header( is_array( $header ) ? $header : array() );
		if ( '' === $map['type'] ) {
			fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			self::fail( __( 'Tabeli päist ei tuntud ära. Esimesel real peavad olema veergude nimed, nt Kuupäev ja Teema.', 'sasipea-lisatood' ) );
		}
		$added   = 0;
		$skipped = 0;
		$now     = current_time( 'mysql', true );
		$n       = 0;
		while ( false !== ( $row = fgetcsv( $h, 0, $delim, '"', '' ) ) && $n < 2000 ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
			++$n;
			if ( array( null ) === $row ) {
				continue;
			}
			$r = self::map_row( $map, $row );
			if ( ! $r ) {
				++$skipped;
				continue;
			}
			if ( 'task' === $map['type'] ) {
				if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'social_tasks' ) . ' WHERE account = %s AND title = %s', $account, mb_substr( $r['title'], 0, 190 ) ) ) ) {
					++$skipped;
					continue;
				}
				$wpdb->insert(
					self::t( 'social_tasks' ),
					array(
						'account'    => $account,
						'title'      => mb_substr( sanitize_text_field( $r['title'] ), 0, 190 ),
						'due_date'   => $r['due_date'],
						'post_date'  => $r['post_date'],
						'need'       => $r['need'],
						'todo'       => sanitize_textarea_field( $r['todo'] ?? '' ),
						'format'     => mb_substr( sanitize_text_field( $r['format'] ?? '' ), 0, 190 ),
						'done'       => $r['done'],
						'created_at' => $now,
					)
				);
			} else {
				$topic = mb_substr( sanitize_text_field( $r['topic'] ), 0, 190 );
				if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'social_posts' ) . ' WHERE account = %s AND post_date = %s AND topic = %s', $account, $r['post_date'], $topic ) ) ) {
					++$skipped;
					continue;
				}
				$wpdb->insert(
					self::t( 'social_posts' ),
					array(
						'account'      => $account,
						'post_date'    => $r['post_date'],
						'status'       => $r['status'],
						'topic'        => $topic,
						'body'         => sanitize_textarea_field( $r['body'] ?? '' ),
						'story'        => mb_substr( sanitize_text_field( $r['story'] ?? '' ), 0, 190 ),
						'album_url'    => mb_substr( esc_url_raw( $r['album_url'] ?? '', array( 'http', 'https' ) ), 0, 1000 ),
						'image_ref'    => mb_substr( sanitize_text_field( $r['image_ref'] ?? '' ), 0, 500 ),
						'note'         => sanitize_textarea_field( $r['note'] ?? '' ),
						'media'        => '',
						'published_at' => 'avaldatud' === $r['status'] ? $now : null,
						'created_at'   => $now,
						'updated_at'   => $now,
						'created_by'   => get_current_user_id(),
					)
				);
			}
			++$added;
		}
		fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		self::back( array(), sprintf( 'Tabelist lisatud %1$d rida, vahele jäetud %2$d (juba olemas või ilma kuupäevata).', $added, $skipped ) );
	}
}
