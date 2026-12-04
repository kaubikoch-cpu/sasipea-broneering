<?php
namespace SL;

defined( 'ABSPATH' ) || exit;

/** Kõik vaated. Töötaja vaated küsivad andmeid alati ainult tema enda ID-ga. */
final class Views {

	private static function h( $s ): string {
		return esc_html( (string) $s );
	}

	private static function form( string $do, array $hidden = array(), string $attrs = '' ): string {
		$out = '<form method="post" action="' . esc_url( App::base() ) . '" ' . $attrs . '>' . wp_nonce_field( 'sl_action', 'sl_nonce', false, false ) . '<input type="hidden" name="sl_do" value="' . esc_attr( $do ) . '">';
		foreach ( $hidden as $k => $v ) {
			$out .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $v ) . '">';
		}
		return $out;
	}

	private static function badge( string $status ): string {
		return '<span class="sl-badge sl-b-' . esc_attr( $status ) . '">' . self::h( Calc::STATUSES[ $status ] ?? $status ) . '</span>';
	}

	private static function head( string $title ): void {
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!doctype html><html lang="et"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="robots" content="noindex,nofollow">';
		echo '<title>' . self::h( $title ) . ' · Sasipea tööd</title>';
		echo '<link rel="manifest" href="' . esc_url( App::url( 'manifest' ) ) . '"><meta name="theme-color" content="#ffffff"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="Sasipea tööd">';
		echo '<link rel="apple-touch-icon" href="' . esc_url( SL_URL . 'assets/icon-192.png' ) . '"><link rel="icon" href="' . esc_url( SL_URL . 'assets/icon-192.png' ) . '">';
		echo '<link rel="stylesheet" href="' . esc_url( SL_URL . 'assets/app.css?v=' . SL_VERSION ) . '"></head>';
	}

	private static function icon( string $name ): string {
		$paths = array(
			'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
			'coins'    => '<ellipse cx="12" cy="7" rx="8" ry="3.5"/><path d="M4 7v5c0 1.9 3.6 3.5 8 3.5s8-1.6 8-3.5V7"/><path d="M4 12v5c0 1.9 3.6 3.5 8 3.5s8-1.6 8-3.5v-5"/>',
			'gear'     => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1"/>',
			'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c.8-4 4-6 8-6s7.2 2 8 6"/>',
			'home'     => '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/>',
			'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
			'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.2-5.5 6.5-5.5s5.9 1.9 6.5 5.5"/><path d="M16 4.8a3.5 3.5 0 010 6.4M18.5 14.8c1.7.8 2.7 2.5 3 5.2"/>',
			'list'     => '<path d="M8 6h13M8 12h13M8 18h13"/><circle cx="3.5" cy="6" r="1"/><circle cx="3.5" cy="12" r="1"/><circle cx="3.5" cy="18" r="1"/>',
			'camera'   => '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
			'inbox'    => '<path d="M3 13l3-8h12l3 8v6H3z"/><path d="M3 13h5l1 3h6l1-3h5"/>',
			'plus'     => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
			'logout'   => '<path d="M9 4H5v16h4M15 8l4 4-4 4M19 12H9"/>',
			'wp'       => '<circle cx="12" cy="12" r="9"/><path d="M3.5 9h17M8 9l4 11 4-11"/>',
		);
		return '<svg class="sl-ico" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $paths[ $name ] ?? '' ) . '</svg>';
	}

	public static function login( string $error = '', bool $logged_in = false, array $apps = array() ): void {
		self::head( 'Logi sisse' );
		echo '<body class="sl-login"><main class="sl-card sl-login-card"><p class="sl-brandline">' . self::h( get_bloginfo( 'name' ) ) . '</p><h1>Lisatööd</h1><p class="sl-muted">Logi sisse, et panna kirja tehtud tööd ja näha oma lisatasu.</p>';
		if ( '' !== $error ) {
			echo '<div class="sl-note sl-err" role="alert">' . self::h( $error ) . '</div>';
		}
		if ( $logged_in ) {
			// Ligipääs on hoopis teises kohas (nt ainult salongi töölaud): näita teed sinna.
			foreach ( $apps as $a ) {
				echo '<p><a class="sl-btn sl-primary" href="' . esc_url( $a['url'] ) . '">' . self::h( $a['label'] ) . '</a></p>';
			}
			echo '<p><a class="sl-btn" href="' . esc_url( wp_logout_url( App::url() ) ) . '">Logi välja</a></p>';
		} else {
			echo '<form method="post" action="' . esc_url( App::base() ) . '">' . wp_nonce_field( 'sl_login', 'sl_nonce', false, false );
			echo '<label>E-post<input type="text" name="log" autocomplete="username" inputmode="email" required></label>';
			echo '<label>Parool<input type="password" name="pwd" autocomplete="current-password" required></label>';
			echo '<button class="sl-btn sl-primary sl-wide" type="submit">Logi sisse</button></form>';
			echo '<p class="sl-muted sl-center"><a href="' . esc_url( wp_lostpassword_url( App::url() ) ) . '">Unustasid parooli?</a></p>';
		}
		echo '</main></body></html>';
	}

	public static function page( string $view ): void {
		$admin = Access::is_admin();
		$nav   = $admin
			? array(
				'avaleht'   => 'Avaleht',
				'ootel'     => 'Ootel',
				'graafik'   => 'Töögraafik',
				'kanded'    => 'Kanded',
				'kokkuvote' => 'Kuu kokkuvõte',
				'plaan'     => 'Aastaplaan',
				'sotsiaalmeedia' => 'Sotsiaalmeedia',
				'tootajad'  => 'Töötajad',
				'liigid'    => 'Tööliigid',
				'seaded'    => 'Seaded',
				'seadistus' => 'Seadistus',
			)
			: array(
				'avaleht' => 'Avaleht',
				'graafik' => 'Töögraafik',
				'kuu'     => 'Minu kuu',
				'plaan'   => 'Aastaplaan',
			) + ( Social::can() ? array( 'sotsiaalmeedia' => 'Sotsiaalmeedia' ) : array() );
		$map   = array(
			'avaleht'   => $admin ? 'admin_home' : 'emp_home',
			'kanne'     => 'entry_form',
			'ootel'     => 'pending',
			'kanded'    => 'entries',
			'graafik'   => 'schedule',
			'kokkuvote' => 'summary',
			'kuu'       => 'my_month',
			'plaan'     => 'plan',
			'sotsiaalmeedia' => 'social',
			'tootajad'  => 'employees',
			'liigid'    => 'types',
			'seaded'    => 'settings',
			'seadistus' => 'hub',
		);
		if ( ! isset( $map[ $view ] ) || ( ! isset( $nav[ $view ] ) && 'kanne' !== $view ) ) {
			$view = 'avaleht';
		}
		ob_start();
		call_user_func( array( self::class, $map[ $view ] ) );
		$body = (string) ob_get_clean();

		self::head( $nav[ $view ] ?? 'Kanne' );
		$pending = $admin ? Repo::pending_count() : 0;
		$user    = wp_get_current_user();
		$title   = $nav[ $view ] ?? ( $admin ? 'Kanne' : 'Lisa töö' );
		// Menüü: üks rida vaate kohta, ikoon ees. Seadistuse vaated on lehel „Seadistus“ kastidena.
		$menu    = $admin
			? array( 'avaleht' => 'home', 'ootel' => 'inbox', 'graafik' => 'grid', 'kanded' => 'list', 'kokkuvote' => 'coins', 'plaan' => 'calendar', 'sotsiaalmeedia' => 'camera', 'seadistus' => 'gear' )
			: array( 'avaleht' => 'home', 'kanne' => 'plus', 'graafik' => 'grid', 'plaan' => 'calendar' ) + ( Social::can() ? array( 'sotsiaalmeedia' => 'camera' ) : array() ) + array( 'kuu' => 'coins' );
		$in_hub  = $admin && in_array( $view, array( 'tootajad', 'liigid', 'seaded' ), true );
		$active  = $in_hub ? 'seadistus' : $view;
		$labels  = $nav + array( 'kanne' => 'Lisa töö' );
		echo '<body><a class="sl-skip" href="#sl-main">Liigu sisu juurde</a>';
		echo '<header class="sl-top"><button type="button" class="sl-burger" aria-controls="sl-nav" aria-expanded="false" aria-label="Menüü"><span></span><span></span><span></span></button><span class="sl-top-title">' . self::h( $title ) . '</span></header>';
		echo '<nav id="sl-nav" class="sl-side" aria-label="Menüü"><a class="sl-brand" href="' . esc_url( App::url() ) . '">' . self::h( get_bloginfo( 'name' ) ) . '<small>Lisatööd ja lisatasu</small></a>';
		// Vahetaja: nähtav ainult siis, kui inimesel on ligipääs rohkem kui ühte kohta (nt ka salongi töölaud).
		$apps = App::apps();
		if ( count( $apps ) > 1 ) {
			echo '<div class="sl-apps" role="navigation" aria-label="Vaheta töökohta">';
			foreach ( $apps as $ak => $a ) {
				echo '<a href="' . esc_url( $a['url'] ) . '"' . ( 'lisatood' === $ak ? ' class="on" aria-current="true"' : '' ) . '>' . self::h( $a['label'] ) . '</a>';
			}
			echo '</div>';
		}
		echo '<ul class="sl-menu">';
		foreach ( $menu as $k => $ico ) {
			$n = ( 'ootel' === $k && $pending ) ? ' <span class="sl-count">' . $pending . '</span>' : '';
			echo '<li><a href="' . esc_url( App::url( $k ) ) . '"' . ( ( $k === $active && ( 'kanne' !== $k || empty( $_GET['id'] ) ) ) ? ' class="on" aria-current="page"' : '' ) . '>' . self::icon( $ico ) . '<span>' . self::h( $labels[ $k ] ) . '</span>' . $n . '</a></li>'; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.EscapeOutput -- staatiline SVG.
		}
		echo '</ul>';
		echo '<div class="sl-who"><span class="sl-avatar" aria-hidden="true">' . self::h( mb_strtoupper( mb_substr( (string) $user->display_name, 0, 1 ) ) ) . '</span><span><strong>' . self::h( $user->display_name ) . '</strong><small>' . ( $admin ? 'Admin' : 'Töötaja' ) . '</small></span><a class="sl-out" href="' . esc_url( wp_logout_url( App::url() ) ) . '" title="Logi välja" aria-label="Logi välja">' . self::icon( 'logout' ) . '</a></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- staatiline SVG.
		echo '</nav><div class="sl-shade"></div><main id="sl-main" class="sl-main">';
		foreach ( App::take_flash() as $f ) {
			echo '<div class="sl-note ' . ( 'err' === $f[0] ? 'sl-err' : 'sl-ok' ) . '" role="' . ( 'err' === $f[0] ? 'alert' : 'status' ) . '">' . self::h( $f[1] ) . '</div>';
		}
		if ( $in_hub ) {
			echo '<a class="sl-back" href="' . esc_url( App::url( 'seadistus' ) ) . '">‹ Seadistus</a>';
		}
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- vaated escape'ivad ise.
		echo '</main><script src="' . esc_url( SL_URL . 'assets/app.js?v=' . SL_VERSION ) . '"></script></body></html>';
	}

	/** Leht „Seadistus“: seadistuse vaated kastidena, et kõik oleks ühe pilguga näha. */
	public static function hub(): void {
		$tiles = array(
			array( App::url( 'tootajad' ), 'users', 'blue', 'Töötajad', 'Töötajad, tunnihinnad ja kontod' ),
			array( App::url( 'liigid' ), 'list', 'purple', 'Tööliigid', 'Mis liiki lisatöid saab kirja panna' ),
			array( App::url( 'seaded' ), 'calendar', 'green', 'Seaded', 'Google\'i kalendri ühendus ja aastaplaani kalendrid' ),
		);
		if ( current_user_can( 'manage_options' ) ) {
			// Tagasitee WordPressi ainult lehe adminile.
			$tiles[] = array( admin_url(), 'wp', 'amber', 'WordPressi töölaud', 'Lehe haldus, pluginad ja uuendused' );
		}
		echo '<h1>Seadistus</h1><div class="sl-tiles">';
		foreach ( $tiles as $t ) {
			echo '<a class="sl-tile" href="' . esc_url( $t[0] ) . '"><span class="sl-tile-ico is-' . esc_attr( $t[2] ) . '">' . self::icon( $t[1] ) . '</span><span><strong>' . self::h( $t[3] ) . '</strong><small>' . self::h( $t[4] ) . '</small></span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput -- staatiline SVG.
		}
		echo '</div>';
	}

	public static function social(): void {
		Social::page();
	}

	/* ====================== töötaja ====================== */

	private static function entry_row( array $e, array $types, array $emps = array(), bool $link = true ): string {
		$out  = '<div class="sl-entry"><div class="sl-entry-main">';
		$out .= '<div class="sl-entry-top"><strong>' . self::h( Calc::date_label( $e['work_date'] ) ) . '</strong> <span class="sl-muted">' . self::h( $e['start_time'] . '–' . $e['end_time'] ) . '</span> <span class="sl-hours">' . self::h( Calc::hours( (int) $e['minutes'] ) ) . ' h</span></div>';
		$out .= '<div>' . ( $emps ? '<strong>' . self::h( $emps[ (int) $e['employee_id'] ]['name'] ?? '?' ) . '</strong> · ' : '' ) . self::h( $types[ (int) $e['type_id'] ]['name'] ?? '' ) . ' ' . self::badge( $e['status'] ) . '</div>';
		if ( '' !== trim( (string) $e['description'] ) ) {
			$out .= '<div class="sl-desc">' . nl2br( self::h( $e['description'] ) ) . '</div>';
		}
		if ( '' !== trim( (string) $e['note'] ) ) {
			$out .= '<div class="sl-muted">Märkus: ' . nl2br( self::h( $e['note'] ) ) . '</div>';
		}
		if ( Calc::REJECTED === $e['status'] && '' !== trim( (string) $e['reject_reason'] ) ) {
			$out .= '<div class="sl-reason">Tagasi lükatud: ' . nl2br( self::h( $e['reject_reason'] ) ) . '</div>';
		}
		$out .= '</div>';
		if ( $link ) {
			$out .= '<a class="sl-btn sl-small" href="' . esc_url( App::url( 'kanne', array( 'id' => (int) $e['id'] ) ) ) . '">Ava</a>';
		}
		return $out . '</div>';
	}

	public static function emp_home(): void {
		$me    = Access::employee();
		$id    = (int) $me['id'];
		$types = Repo::types();
		$month = Calc::month_of( Calc::today() );
		$sum   = Calc::summarize( Repo::entries( array( 'employee_id' => $id, 'month' => $month ) ), Repo::rates() )[ $id ] ?? null;

		echo '<h1>Tere, ' . self::h( $me['name'] ) . '!</h1>';
		echo '<a class="sl-btn sl-primary sl-big" href="' . esc_url( App::url( 'kanne' ) ) . '">＋ Lisa töö</a>';

		$planned = Repo::entries( array( 'employee_id' => $id, 'status' => Calc::PLANNED, 'order' => 'asc' ) );
		if ( $planned ) {
			echo '<h2>Sulle pandud ülesanded</h2>';
			foreach ( $planned as $e ) {
				echo '<div class="sl-card sl-task">' . self::entry_row( $e, $types, array(), false ); // phpcs:ignore
				echo '<div class="sl-actions">' . self::form( 'entry_done', array( 'id' => $e['id'] ) ) . '<button class="sl-btn sl-primary" type="submit">✓ Tehtud</button></form>'; // phpcs:ignore
				echo '<a class="sl-btn" href="' . esc_url( App::url( 'kanne', array( 'id' => (int) $e['id'] ) ) ) . '">Muuda aega ja märgi tehtuks</a></div></div>';
			}
		}
		$rejected = Repo::entries( array( 'employee_id' => $id, 'status' => Calc::REJECTED ) );
		if ( $rejected ) {
			echo '<h2>Tagasi lükatud, vajab parandamist</h2><div class="sl-card">';
			foreach ( $rejected as $e ) {
				echo self::entry_row( $e, $types ); // phpcs:ignore
			}
			echo '</div>';
		}

		echo '<h2>' . self::h( ucfirst( Calc::month_label( $month ) ) ) . '</h2><div class="sl-stats">';
		echo '<div class="sl-stat"><span>Kinnitatud tunnid</span><strong>' . self::h( Calc::hours( (int) ( $sum['minutes'] ?? 0 ) ) ) . '</strong></div>';
		echo '<div class="sl-stat"><span>Lisatasu (bruto)</span><strong>' . self::h( Calc::eur( (int) ( $sum['bonus_cents'] ?? 0 ) ) ) . '</strong></div>';
		echo '<div class="sl-stat"><span>Ootab kinnitust</span><strong>' . self::h( Calc::hours( (int) ( $sum['pending_minutes'] ?? 0 ) ) ) . ' h</strong></div></div>';
		echo '<p><a href="' . esc_url( App::url( 'kuu' ) ) . '">Vaata kuu kokkuvõtet</a></p>';

		$recent = Repo::entries( array( 'employee_id' => $id, 'status' => array( Calc::PENDING, Calc::CONFIRMED ), 'limit' => 10 ) );
		echo '<h2>Viimased kanded</h2>';
		if ( ! $recent ) {
			echo '<p class="sl-muted">Kandeid veel pole. Vajuta "Lisa töö", et esimene kirja panna.</p>';
		} else {
			echo '<div class="sl-card">';
			foreach ( $recent as $e ) {
				echo self::entry_row( $e, $types ); // phpcs:ignore
			}
			echo '</div>';
		}
		echo '<p class="sl-muted sl-tip">Nipp: ava telefonis brauseri menüü ja vali "Lisa avaekraanile", siis avaneb see leht nagu äpp.</p>';
	}

	public static function entry_form(): void {
		$admin = Access::is_admin();
		$me    = Access::employee();
		$id    = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore
		$e     = $id ? Repo::entry( $id ) : null;
		if ( $id && ( ! $e || ( ! $admin && (int) $e['employee_id'] !== (int) $me['id'] ) ) ) {
			// Võõrast või puuduvat kannet ei näidata ega kinnitata selle olemasolu.
			echo '<div class="sl-note sl-err">Kannet ei leitud.</div>';
			return;
		}
		$types  = Repo::types();
		$locked = $e ? Repo::is_locked( (string) $e['work_date'] ) : false;
		$ro     = $e && ( $locked || ( ! $admin && Calc::CONFIRMED === $e['status'] ) );
		$saved  = get_transient( 'sl_form_' . get_current_user_id() );
		if ( is_array( $saved ) ) {
			delete_transient( 'sl_form_' . get_current_user_id() );
		}
		$val = static function ( string $k, string $default = '' ) use ( $saved, $e ): string {
			if ( is_array( $saved ) && isset( $saved[ $k ] ) && is_scalar( $saved[ $k ] ) ) {
				return (string) $saved[ $k ];
			}
			return $e ? (string) ( $e[ $k ] ?? $default ) : $default;
		};

		echo '<h1>' . ( $e ? 'Kanne' : ( $admin ? 'Lisa kanne või ülesanne' : 'Lisa töö' ) ) . '</h1>';
		if ( $e ) {
			echo '<p>' . self::badge( $e['status'] ) . '</p>'; // phpcs:ignore
			if ( Calc::REJECTED === $e['status'] ) {
				echo '<div class="sl-note sl-err"><strong>Tagasi lükatud.</strong> ' . nl2br( self::h( $e['reject_reason'] ) ) . ( $admin ? '' : '<br>Paranda kanne ja salvesta, siis läheb see uuesti kinnitamisele.' ) . '</div>';
			}
			if ( $locked ) {
				echo '<div class="sl-note sl-warn">See kuu on Saloninfrasse sisestatud ja lukus. Kannet ei saa muuta.</div>';
			} elseif ( $ro ) {
				echo '<div class="sl-note sl-ok">Kanne on kinnitatud ja lukus. Kui midagi on valesti, anna adminile teada.</div>';
			}
		}
		if ( $ro ) {
			echo '<div class="sl-card">' . self::entry_row( $e, $types, $admin ? Repo::employees() : array(), false ) . '</div>'; // phpcs:ignore
		} else {
			echo self::form( 'entry_save', array( 'id' => $id, 'tagasi' => isset( $_GET['tagasi'] ) ? sanitize_key( wp_unslash( $_GET['tagasi'] ) ) : '' ), 'class="sl-card sl-form"' ); // phpcs:ignore
			if ( $admin ) {
				echo '<label>Töötaja<select name="employee_id" required><option value="">Vali</option>';
				$pre = $val( 'employee_id', isset( $_GET['tootaja'] ) ? (string) (int) $_GET['tootaja'] : '' ); // phpcs:ignore
				foreach ( Repo::employees() as $emp ) {
					if ( $emp['active'] || (int) $emp['id'] === (int) $pre ) {
						echo '<option value="' . (int) $emp['id'] . '"' . selected( (int) $pre, (int) $emp['id'], false ) . '>' . self::h( $emp['name'] ) . '</option>';
					}
				}
				echo '</select></label>';
			}
			echo '<label>Kuupäev<input type="date" name="work_date" value="' . esc_attr( $val( 'work_date', ( isset( $_GET['kp'] ) && Calc::valid_date( (string) wp_unslash( $_GET['kp'] ) ) ) ? (string) wp_unslash( $_GET['kp'] ) : Calc::today() ) ) . '" required></label>';
			echo '<div class="sl-row"><label>Algus<input type="time" name="start_time" step="300" value="' . esc_attr( $val( 'start_time' ) ) . '" required></label>';
			echo '<label>Lõpp<input type="time" name="end_time" step="300" value="' . esc_attr( $val( 'end_time' ) ) . '" required></label></div>';
			echo '<div class="sl-chips" data-sl-dur><span class="sl-muted">Kestus:</span>';
			foreach ( array( 60 => '1 h', 120 => '2 h', 180 => '3 h', 240 => '4 h', 480 => '8 h' ) as $m => $l ) {
				echo '<button type="button" class="sl-chip" data-min="' . (int) $m . '">' . self::h( $l ) . '</button>';
			}
			echo '<output class="sl-dur" aria-live="polite"></output></div>';
			if ( $admin ) {
				$manual = ( $e && (int) $e['minutes_manual'] ) ? str_replace( ' ', '', Calc::hours( (int) $e['minutes'] ) ) : '';
				echo '<label>Kestus tundides (käsitsi)<input type="text" name="hours" inputmode="decimal" placeholder="jäta tühjaks, siis arvutatakse kellaaegadest" value="' . esc_attr( is_array( $saved ) ? (string) ( $saved['hours'] ?? '' ) : $manual ) . '"></label>';
			}
			echo '<fieldset><legend>Tööliik</legend><div class="sl-chips">';
			$cur = (int) $val( 'type_id' );
			foreach ( $types as $t ) {
				if ( ! $t['active'] && (int) $t['id'] !== $cur ) {
					continue;
				}
				echo '<label class="sl-chip-radio"><input type="radio" name="type_id" value="' . (int) $t['id'] . '"' . checked( $cur, (int) $t['id'], false ) . ' required><span>' . self::h( $t['name'] ) . '</span></label>';
			}
			echo '</div></fieldset>';
			echo '<label>Kirjeldus<textarea name="description" rows="2" placeholder="Mida tegid?">' . esc_textarea( $val( 'description' ) ) . '</textarea></label>';
			echo '<label>Märkus<textarea name="note" rows="2">' . esc_textarea( $val( 'note' ) ) . '</textarea></label>';
			if ( $admin ) {
				$st = $val( 'status', Calc::PLANNED );
				echo '<label>Staatus<select name="status">';
				foreach ( array( Calc::PLANNED => 'Planeeritud (ülesanne töötajale ette)', Calc::PENDING => 'Ootab kinnitust', Calc::CONFIRMED => 'Kinnitatud' ) as $k => $l ) {
					echo '<option value="' . esc_attr( $k ) . '"' . selected( $st, $k, false ) . '>' . self::h( $l ) . '</option>';
				}
				echo '</select></label>';
			}
			$label = $admin ? 'Salvesta' : ( ( $e && Calc::PLANNED === $e['status'] ) ? 'Märgi tehtuks' : 'Salvesta ja saada kinnitamiseks' );
			echo '<button class="sl-btn sl-primary sl-wide" type="submit">' . self::h( $label ) . '</button></form>';

			if ( $e && ( $admin || (int) $e['created_by'] === get_current_user_id() ) ) {
				echo self::form( 'entry_delete', array( 'id' => $id ), 'class="sl-del" data-sl-confirm="Kas kustutada see kanne?"' ) . '<button class="sl-btn sl-danger" type="submit">Kustuta kanne</button></form>'; // phpcs:ignore
			}
		}

		if ( $e && $admin ) {
			if ( ! $locked ) {
				echo '<div class="sl-card"><h2>Kinnitamine</h2><div class="sl-actions">';
				if ( Calc::CONFIRMED !== $e['status'] ) {
					echo self::form( 'status', array( 'ids[]' => $id, 'to' => Calc::CONFIRMED, 'tagasi' => 'ootel' ) ) . '<button class="sl-btn sl-primary" type="submit">Kinnita</button></form>'; // phpcs:ignore
				} else {
					echo self::form( 'status', array( 'ids[]' => $id, 'to' => Calc::PENDING, 'tagasi' => 'kanded' ) ) . '<button class="sl-btn" type="submit">Võta kinnitus tagasi</button></form>'; // phpcs:ignore
				}
				echo '</div>';
				if ( Calc::REJECTED !== $e['status'] ) {
					echo self::form( 'status', array( 'ids[]' => $id, 'to' => Calc::REJECTED, 'tagasi' => 'ootel' ), 'class="sl-form"' ) . '<label>Tagasilükkamise põhjus (töötaja näeb seda)<textarea name="reason" rows="2" required></textarea></label><button class="sl-btn sl-danger" type="submit">Lükka tagasi</button></form>'; // phpcs:ignore
				}
				echo '</div>';
			}
			if ( 'error' === $e['gcal_state'] ) {
				echo '<div class="sl-note sl-err">Kalendrisse kirjutamine ebaõnnestus: ' . self::h( $e['gcal_error'] ) . ' Süsteem proovib uuesti.</div>';
			}
			echo '<div class="sl-card"><h2>Muudatuste ajalugu</h2>';
			foreach ( Repo::history( $id ) as $h ) {
				$parts = array();
				foreach ( (array) json_decode( (string) $h['changes'], true ) as $f => $c ) {
					$parts[] = Service::label( (string) $f ) . ': ' . ( '' !== (string) $c[0] ? '„' . $c[0] . '" → ' : '' ) . '„' . $c[1] . '"';
				}
				echo '<div class="sl-hist"><span class="sl-muted">' . self::h( gmdate( 'd.m.Y H:i', strtotime( $h['at'] ) ) ) . '</span> <strong>' . self::h( $h['user_name'] ) . '</strong> · ' . self::h( $h['action'] ) . ( $parts ? '<br>' . self::h( implode( '; ', $parts ) ) : '' ) . '</div>';
			}
			echo '</div>';
		}
	}

	private static function month_param(): string {
		$m = isset( $_GET['kuu'] ) ? sanitize_text_field( wp_unslash( $_GET['kuu'] ) ) : ''; // phpcs:ignore
		return Calc::valid_month( $m ) ? $m : Calc::month_of( Calc::today() );
	}

	private static function month_nav( string $view, string $month, array $extra = array() ): void {
		echo '<div class="sl-monthnav"><a class="sl-btn sl-small" href="' . esc_url( App::url( $view, array( 'kuu' => Calc::month_shift( $month, -1 ) ) + $extra ) ) . '" aria-label="Eelmine kuu">‹</a><strong>' . self::h( ucfirst( Calc::month_label( $month ) ) ) . '</strong><a class="sl-btn sl-small" href="' . esc_url( App::url( $view, array( 'kuu' => Calc::month_shift( $month, 1 ) ) + $extra ) ) . '" aria-label="Järgmine kuu">›</a></div>';
	}

	private static function rates_text( array $s ): string {
		if ( ! $s['rates'] ) {
			return '–';
		}
		$r = array_keys( $s['rates'] );
		sort( $r );
		return implode( ' / ', array_map( static fn( $c ) => Calc::eur( (int) $c ), $r ) );
	}

	public static function my_month(): void {
		$me      = Access::employee();
		$id      = (int) $me['id'];
		$month   = self::month_param();
		$types   = Repo::types();
		$entries = Repo::entries( array( 'employee_id' => $id, 'month' => $month ) );
		$rates   = Repo::rates();
		$sum     = Calc::summarize( $entries, $rates )[ $id ] ?? Calc::summarize( array( array( 'employee_id' => $id, 'status' => 'x', 'minutes' => 0, 'type_id' => 0, 'work_date' => '' ) ), array() )[ $id ];
		$now     = Calc::rate_for( $rates[ $id ] ?? array(), Calc::today() );

		echo '<h1>Minu kuu</h1>';
		self::month_nav( 'kuu', $month );
		if ( Repo::lock( $month ) ) {
			echo '<div class="sl-note sl-ok">See kuu on Saloninfrasse sisestatud ja lukus.</div>';
		}
		echo '<div class="sl-stats"><div class="sl-stat"><span>Kinnitatud tunnid</span><strong>' . self::h( Calc::hours( $sum['minutes'] ) ) . '</strong></div>';
		echo '<div class="sl-stat"><span>Tunnihind</span><strong>' . self::h( $sum['rates'] ? self::rates_text( $sum ) : ( null === $now ? 'määramata' : Calc::eur( $now ) ) ) . '</strong></div>';
		echo '<div class="sl-stat"><span>Lisatasu (bruto)</span><strong>' . self::h( Calc::eur( $sum['bonus_cents'] ) ) . '</strong></div></div>';
		if ( $sum['pending_count'] ) {
			echo '<div class="sl-note sl-warn">Kinnitust ootab ' . (int) $sum['pending_count'] . ( 1 === (int) $sum['pending_count'] ? ' kanne' : ' kannet' ) . ' (' . self::h( Calc::hours( $sum['pending_minutes'] ) ) . ' h). Need lisanduvad lisatasule pärast kinnitamist.</div>';
		}
		if ( $sum['by_type'] ) {
			echo '<div class="sl-card"><h2>Tööliikide kaupa</h2><table class="sl-table">';
			foreach ( $sum['by_type'] as $tid => $min ) {
				echo '<tr><td>' . self::h( $types[ $tid ]['name'] ?? '' ) . '</td><td class="sl-num">' . self::h( Calc::hours( $min ) ) . ' h</td></tr>';
			}
			echo '</table></div>';
		}
		echo '<h2>Kanded</h2>';
		if ( ! $entries ) {
			echo '<p class="sl-muted">Sellel kuul kandeid pole.</p>';
		} else {
			echo '<div class="sl-card">';
			foreach ( $entries as $e ) {
				echo self::entry_row( $e, $types ); // phpcs:ignore
			}
			echo '</div><p><a class="sl-btn sl-small" href="' . esc_url( App::url( 'csv', array( 'kuu' => $month, 'mis' => 'kanded', '_n' => wp_create_nonce( 'sl_csv' ) ) ) ) . '">Laadi alla (CSV)</a></p>';
		}
	}

	/* ====================== admin ====================== */

	private static function sync_notice(): void {
		$h = Sync::health();
		if ( $h['errors'] ) {
			echo '<div class="sl-note sl-err"><strong>Google\'i kalender:</strong> ' . (int) $h['errors'] . ' kannet ei jõudnud kalendrisse. Kanded ise on alles ja süsteem proovib uuesti.<br><span class="sl-muted">' . self::h( $h['last'] ) . '</span>';
			echo self::form( 'sync_retry', array( 'tagasi' => 'avaleht' ) ) . '<button class="sl-btn sl-small" type="submit">Proovi kohe uuesti</button></form></div>'; // phpcs:ignore
		} elseif ( ! Google::configured() ) {
			echo '<div class="sl-note sl-warn">Google\'i kalender on seadistamata. Kanded salvestuvad ja jõuavad kalendrisse pärast seadistamist. <a href="' . esc_url( App::url( 'seaded' ) ) . '">Ava seaded</a></div>';
		}
	}

	public static function admin_home(): void {
		$pending = Repo::pending_count();
		$month   = Calc::month_of( Calc::today() );
		$sum     = Calc::summarize( Repo::entries( array( 'month' => $month ) ), Repo::rates() );
		$min     = array_sum( array_column( $sum, 'minutes' ) );
		$bonus   = array_sum( array_column( $sum, 'bonus_cents' ) );

		echo '<h1>Avaleht</h1>';
		self::sync_notice();
		echo '<a class="sl-hero' . ( $pending ? ' sl-hero-on' : '' ) . '" href="' . esc_url( App::url( 'ootel' ) ) . '"><span class="sl-hero-n">' . (int) $pending . '</span><span>' . ( 1 === $pending ? 'kanne ootab' : 'kannet ootab' ) . ' kinnitust<br><em>' . ( $pending ? 'Ava ja kinnita ›' : 'Kõik on üle vaadatud' ) . '</em></span></a>';
		echo '<div class="sl-stats"><div class="sl-stat"><span>' . self::h( ucfirst( Calc::month_label( $month ) ) ) . ': kinnitatud tunnid</span><strong>' . self::h( Calc::hours( (int) $min ) ) . '</strong></div>';
		echo '<div class="sl-stat"><span>Lisatasud kokku (bruto)</span><strong>' . self::h( Calc::eur( (int) $bonus ) ) . '</strong></div></div>';
		echo '<div class="sl-actions"><a class="sl-btn sl-primary" href="' . esc_url( App::url( 'kanne' ) ) . '">＋ Lisa kanne või ülesanne</a><a class="sl-btn" href="' . esc_url( App::url( 'kokkuvote' ) ) . '">Kuu kokkuvõte</a></div>';

		$planned = Repo::entries( array( 'status' => Calc::PLANNED, 'order' => 'asc', 'limit' => 20 ) );
		if ( $planned ) {
			$types = Repo::types();
			$emps  = Repo::employees();
			echo '<h2>Ette pandud ülesanded</h2><div class="sl-card">';
			foreach ( $planned as $e ) {
				echo self::entry_row( $e, $types, $emps ); // phpcs:ignore
			}
			echo '</div>';
		}
	}

	public static function pending(): void {
		$rows  = Repo::entries( array( 'status' => Calc::PENDING, 'order' => 'asc' ) );
		$types = Repo::types();
		$emps  = Repo::employees();
		echo '<h1>Ootab kinnitust</h1>';
		if ( ! $rows ) {
			echo '<p class="sl-muted">Ühtegi kannet ei oota kinnitust.</p>';
			return;
		}
		echo self::form( 'status', array( 'to' => Calc::CONFIRMED, 'tagasi' => 'ootel' ), 'id="sl-bulk" class="sl-bulk"' ); // phpcs:ignore
		echo '<label class="sl-check"><input type="checkbox" data-sl-all> Vali kõik</label><button class="sl-btn sl-primary" type="submit">Kinnita valitud</button></form>';
		foreach ( $rows as $e ) {
			$id     = (int) $e['id'];
			$locked = Repo::is_locked( (string) $e['work_date'] );
			echo '<div class="sl-card sl-pend"><label class="sl-check sl-pick"><input type="checkbox" form="sl-bulk" name="ids[]" value="' . $id . '"' . disabled( $locked, true, false ) . ' aria-label="Vali kanne"></label><div class="sl-pend-body">';
			echo self::entry_row( $e, $types, $emps, false ); // phpcs:ignore
			if ( $locked ) {
				echo '<div class="sl-note sl-warn">Kuu on lukus. Võta kuu kokkuvõttes lukk maha, kui tahad seda kannet veel kinnitada.</div>';
			} else {
				echo '<div class="sl-actions">' . self::form( 'status', array( 'ids[]' => $id, 'to' => Calc::CONFIRMED, 'tagasi' => 'ootel' ) ) . '<button class="sl-btn sl-primary sl-small" type="submit">Kinnita</button></form>'; // phpcs:ignore
				echo '<a class="sl-btn sl-small" href="' . esc_url( App::url( 'kanne', array( 'id' => $id, 'tagasi' => 'ootel' ) ) ) . '">Paranda</a>';
				echo '<details class="sl-reject"><summary class="sl-btn sl-small">Lükka tagasi</summary>' . self::form( 'status', array( 'ids[]' => $id, 'to' => Calc::REJECTED, 'tagasi' => 'ootel' ), 'class="sl-form"' ) . '<label>Põhjus (töötaja näeb seda)<textarea name="reason" rows="2" required></textarea></label><button class="sl-btn sl-danger sl-small" type="submit">Lükka tagasi</button></form></details></div>'; // phpcs:ignore
			}
			echo '</div></div>';
		}
	}

	public static function entries(): void {
		$month = self::month_param();
		$emp   = isset( $_GET['tootaja'] ) ? (int) $_GET['tootaja'] : 0; // phpcs:ignore
		$st    = isset( $_GET['staatus'] ) ? sanitize_key( wp_unslash( $_GET['staatus'] ) ) : ''; // phpcs:ignore
		$types = Repo::types();
		$emps  = Repo::employees();
		$f     = array( 'month' => $month );
		if ( $emp ) {
			$f['employee_id'] = $emp;
		}
		if ( isset( Calc::STATUSES[ $st ] ) ) {
			$f['status'] = $st;
		}
		$rows = Repo::entries( $f );
		echo '<h1>Kanded</h1>';
		self::month_nav( 'kanded', $month, array_filter( array( 'tootaja' => $emp, 'staatus' => $st ) ) );
		echo '<form method="get" action="' . esc_url( App::base() ) . '" class="sl-filter">';
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			echo '<input type="hidden" name="sl_tood" value="1">';
		}
		echo '<input type="hidden" name="v" value="kanded"><input type="hidden" name="kuu" value="' . esc_attr( $month ) . '"><select name="tootaja" aria-label="Töötaja"><option value="0">Kõik töötajad</option>';
		foreach ( $emps as $x ) {
			echo '<option value="' . (int) $x['id'] . '"' . selected( $emp, (int) $x['id'], false ) . '>' . self::h( $x['name'] ) . '</option>';
		}
		echo '</select><select name="staatus" aria-label="Staatus"><option value="">Kõik staatused</option>';
		foreach ( Calc::STATUSES as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $st, $k, false ) . '>' . self::h( $l ) . '</option>';
		}
		echo '</select><button class="sl-btn sl-small" type="submit">Näita</button><a class="sl-btn sl-primary sl-small" href="' . esc_url( App::url( 'kanne' ) ) . '">＋ Lisa</a></form>';
		if ( ! $rows ) {
			echo '<p class="sl-muted">Kandeid ei leitud.</p>';
			return;
		}
		echo '<div class="sl-card">';
		foreach ( $rows as $e ) {
			echo self::entry_row( $e, $types, $emps ); // phpcs:ignore
		}
		echo '</div>';
	}

	/** Töögraafik: töötajad ridades, kuupäevad veergudes (sama ülesehitus mis salongi töölaua töögraafikul). */
	public static function schedule(): void {
		$admin = Access::is_admin();
		$me    = Access::employee();
		$month = self::month_param();
		$types = Repo::types();
		$f     = array( 'month' => $month, 'order' => 'asc' );
		if ( $admin ) {
			$emps = array_filter( Repo::employees(), static fn( $e ) => (int) $e['active'] );
		} else {
			// Töötaja näeb graafikus ainult enda rida.
			$emps             = array( (int) $me['id'] => $me );
			$f['employee_id'] = (int) $me['id'];
		}
		$cells = array();
		$tot   = array();
		foreach ( Repo::entries( $f ) as $e ) {
			if ( Calc::REJECTED === $e['status'] ) {
				continue;
			}
			$cells[ (int) $e['employee_id'] ][ $e['work_date'] ][] = $e;
			$tot[ (int) $e['employee_id'] ]                      = ( $tot[ (int) $e['employee_id'] ] ?? 0 ) + (int) $e['minutes'];
			if ( ! isset( $emps[ (int) $e['employee_id'] ] ) && $admin ) {
				$emps[ (int) $e['employee_id'] ] = Repo::employee( (int) $e['employee_id'] );
			}
		}
		list( $first, $last ) = Calc::month_bounds( $month );
		$days   = (int) substr( $last, 8, 2 );
		$today  = Calc::today();
		$locked = null !== Repo::lock( $month );
		$dn     = array( 1 => 'E', 'T', 'K', 'N', 'R', 'L', 'P' );

		echo '<h1>Töögraafik</h1>';
		echo '<div class="sl-monthnav"><a class="sl-btn" href="' . esc_url( App::url( 'graafik', array( 'kuu' => Calc::month_shift( $month, -1 ) ) ) ) . '">‹ Eelmine kuu</a><strong class="sl-month">' . self::h( ucfirst( Calc::month_label( $month ) ) ) . '</strong><a class="sl-btn" href="' . esc_url( App::url( 'graafik', array( 'kuu' => Calc::month_shift( $month, 1 ) ) ) ) . '">Järgmine kuu ›</a>' . ( $locked ? ' <span class="sl-badge sl-b-confirmed">Saloninfrasse sisestatud</span>' : '' ) . '</div>';
		echo '<p class="sl-muted">' . ( $admin ? 'Lisatööde graafik töötajate kaupa. Vajuta kellaajal, et kanne avada, või plussil, et sellele päevale töö või ülesanne lisada.' : 'Sinu lisatööd päevade kaupa. Vajuta kellaajal, et kanne avada, või plussil, et sellele päevale töö lisada.' ) . '</p>';
		echo '<p class="sl-legend">' . self::badge( Calc::PLANNED ) . ' ' . self::badge( Calc::PENDING ) . ' ' . self::badge( Calc::CONFIRMED ) . '</p>'; // phpcs:ignore
		echo '<div class="sl-sched-wrap"><table class="sl-sched"><thead><tr><th class="sl-sched-name">Töötaja</th>';
		for ( $d = 1; $d <= $days; $d++ ) {
			$date = $month . '-' . sprintf( '%02d', $d );
			$wd   = (int) gmdate( 'N', strtotime( $date ) );
			echo '<th class="' . ( $wd >= 6 ? 'sl-off ' : '' ) . ( $date === $today ? 'sl-now' : '' ) . ( 1 === $wd ? ' sl-week' : '' ) . '"><span>' . self::h( $dn[ $wd ] ) . '</span>' . self::h( sprintf( '%02d.%s', $d, substr( $month, 5, 2 ) ) ) . '</th>';
		}
		echo '<th class="sl-num">Kokku</th></tr></thead><tbody>';
		foreach ( $emps as $id => $emp ) {
			echo '<tr><th class="sl-sched-name"><span class="sl-dot" style="background:' . esc_attr( Calc::COLORS[ (int) $emp['color'] ][1] ?? '#999' ) . '"></span>' . self::h( $emp['name'] ) . '</th>';
			for ( $d = 1; $d <= $days; $d++ ) {
				$date = $month . '-' . sprintf( '%02d', $d );
				$wd   = (int) gmdate( 'N', strtotime( $date ) );
				$list = $cells[ $id ][ $date ] ?? array();
				echo '<td class="' . ( $wd >= 6 ? 'sl-off ' : '' ) . ( $date === $today ? 'sl-now ' : '' ) . ( $list ? 'sl-has' : '' ) . ( 1 === $wd ? ' sl-week' : '' ) . '">';
				foreach ( $list as $e ) {
					echo '<a class="sl-shift sl-b-' . esc_attr( $e['status'] ) . '" href="' . esc_url( App::url( 'kanne', array( 'id' => (int) $e['id'], 'tagasi' => 'graafik' ) ) ) . '" title="' . esc_attr( ( $types[ (int) $e['type_id'] ]['name'] ?? '' ) . ' · ' . ( Calc::STATUSES[ $e['status'] ] ?? '' ) . ( '' !== trim( (string) $e['description'] ) ? ' · ' . $e['description'] : '' ) ) . '">' . self::h( $e['start_time'] . '–' . $e['end_time'] ) . '<small>' . self::h( $types[ (int) $e['type_id'] ]['name'] ?? '' ) . '</small></a>';
				}
				if ( ! $locked ) {
					echo '<a class="sl-add" href="' . esc_url( App::url( 'kanne', array( 'kp' => $date, 'tagasi' => 'graafik' ) + ( $admin ? array( 'tootaja' => $id ) : array() ) ) ) . '" aria-label="' . esc_attr( 'Lisa töö: ' . $emp['name'] . ', ' . Calc::date_label( $date ) ) . '">+</a>';
				}
				echo '</td>';
			}
			echo '<td class="sl-num"><strong>' . self::h( Calc::hours( $tot[ $id ] ?? 0 ) ) . ' h</strong></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function summary(): void {
		$month   = self::month_param();
		$types   = Repo::types();
		$emps    = Repo::employees();
		$entries = Repo::entries( array( 'month' => $month ) );
		$sum     = Calc::summarize( $entries, Repo::rates() );
		$lock    = Repo::lock( $month );
		$nonce   = wp_create_nonce( 'sl_csv' );

		echo '<h1>Kuu kokkuvõte</h1>';
		self::month_nav( 'kokkuvote', $month );
		if ( $lock ) {
			echo '<div class="sl-note sl-ok"><strong>Saloninfrasse sisestatud</strong> ' . self::h( gmdate( 'd.m.Y H:i', strtotime( $lock['locked_at'] ) ) ) . ', märkis ' . self::h( $lock['locked_name'] ) . '. Kuu on lukus ja kandeid ei saa muuta.</div>';
		}
		$pend = array_sum( array_column( $sum, 'pending_count' ) );
		if ( $pend ) {
			echo '<div class="sl-note sl-warn"><strong>Hoiatus:</strong> ' . (int) $pend . ( 1 === (int) $pend ? ' kanne' : ' kannet' ) . ' ootab veel kinnitust (' . self::h( Calc::hours( (int) array_sum( array_column( $sum, 'pending_minutes' ) ) ) ) . ' h). Need ei ole lisatasu sees. <a href="' . esc_url( App::url( 'kanded', array( 'kuu' => $month, 'staatus' => Calc::PENDING ) ) ) . '">Vaata</a></div>';
		}
		if ( array_sum( array_column( $sum, 'no_rate_minutes' ) ) ) {
			echo '<div class="sl-note sl-err">Osal kinnitatud kannetel ei ole kehtivat tunnihinda. Lisa tunnihind vaates <a href="' . esc_url( App::url( 'tootajad' ) ) . '">Töötajad</a>.</div>';
		}
		if ( ! $sum ) {
			echo '<p class="sl-muted">Sellel kuul kandeid pole.</p>';
		} else {
			$used = array();
			foreach ( $sum as $s ) {
				$used += $s['by_type'];
			}
			echo '<div class="sl-card sl-scroll"><table class="sl-table sl-sum"><thead><tr><th>Töötaja</th>';
			foreach ( $types as $tid => $t ) {
				if ( isset( $used[ $tid ] ) ) {
					echo '<th class="sl-num">' . self::h( $t['name'] ) . '</th>';
				}
			}
			echo '<th class="sl-num">Tunnid kokku</th><th class="sl-num">Tunnihind</th><th class="sl-num">Lisatasu (bruto)</th><th class="sl-num">Ootel</th></tr></thead><tbody>';
			$tm = 0;
			$tb = 0;
			foreach ( $emps as $id => $emp ) {
				if ( ! isset( $sum[ $id ] ) ) {
					continue;
				}
				$s   = $sum[ $id ];
				$tm += $s['minutes'];
				$tb += $s['bonus_cents'];
				echo '<tr><td><a href="' . esc_url( App::url( 'kanded', array( 'kuu' => $month, 'tootaja' => $id ) ) ) . '">' . self::h( $emp['name'] ) . '</a></td>';
				foreach ( $types as $tid => $t ) {
					if ( isset( $used[ $tid ] ) ) {
						echo '<td class="sl-num">' . ( isset( $s['by_type'][ $tid ] ) ? self::h( Calc::hours( $s['by_type'][ $tid ] ) ) : '' ) . '</td>';
					}
				}
				echo '<td class="sl-num"><strong>' . self::h( Calc::hours( $s['minutes'] ) ) . '</strong></td><td class="sl-num">' . self::h( self::rates_text( $s ) ) . ( $s['no_rate_minutes'] ? ' <span class="sl-badge sl-b-rejected">hind puudu</span>' : '' ) . '</td><td class="sl-num"><strong>' . self::h( Calc::eur( $s['bonus_cents'] ) ) . '</strong></td>';
				echo '<td class="sl-num">' . ( $s['pending_count'] ? '<span class="sl-badge sl-b-pending">' . (int) $s['pending_count'] . ' · ' . self::h( Calc::hours( $s['pending_minutes'] ) ) . ' h</span>' : '' ) . '</td></tr>';
			}
			echo '</tbody><tfoot><tr><td>Kokku</td><td colspan="' . count( $used ) . '"></td><td class="sl-num">' . self::h( Calc::hours( $tm ) ) . '</td><td></td><td class="sl-num">' . self::h( Calc::eur( $tb ) ) . '</td><td></td></tr></tfoot></table></div>';
			echo '<p class="sl-muted">Lisatasu = kinnitatud tunnid × kande kuupäeval kehtinud tunnihind. Summa on bruto, makse siin ei arvestata.</p>';
		}
		echo '<div class="sl-actions"><a class="sl-btn" href="' . esc_url( App::url( 'csv', array( 'kuu' => $month, 'mis' => 'kokku', '_n' => $nonce ) ) ) . '">CSV: kokkuvõte</a><a class="sl-btn" href="' . esc_url( App::url( 'csv', array( 'kuu' => $month, 'mis' => 'kanded', '_n' => $nonce ) ) ) . '">CSV: kanded</a>';
		if ( $lock ) {
			echo self::form( 'month_unlock', array( 'kuu' => $month ), 'data-sl-confirm="Kas võtta lukk maha? Kandeid saab siis jälle muuta."' ) . '<button class="sl-btn sl-danger" type="submit">Võta lukk maha</button></form>'; // phpcs:ignore
		} else {
			echo self::form( 'month_lock', array( 'kuu' => $month ), 'data-sl-confirm="Kas märkida ' . esc_attr( Calc::month_label( $month ) ) . ' Saloninfrasse sisestatuks? Kuu läheb lukku."' ) . '<button class="sl-btn sl-primary" type="submit">Märgi „Saloninfrasse sisestatud“</button></form>'; // phpcs:ignore
		}
		echo '</div>';
	}

	public static function employees(): void {
		$emps  = Repo::employees();
		$rates = Repo::rates();
		$edit  = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore
		echo '<h1>Töötajad</h1>';
		// Kui broneerimisplugin on sees, on kõik inimesed ühes kohas seal; see leht jääb lisatööde seadete jaoks.
		$team = (string) apply_filters( 'sasipea_people_url', '' );
		if ( '' !== $team ) {
			echo '<div class="sl-note">Kogu meeskond (juuksuriõpilased, juhendajad, kontod ja palgalehed) on ühes kohas: <a href="' . esc_url( $team ) . '">Meeskond</a>. Siin on ainult lisatööde töötajad ja nende tunnihinnad.</div>';
		}
		foreach ( $emps + array( 0 => array( 'id' => 0, 'name' => '', 'email' => '', 'color' => 7, 'active' => 1, 'social' => 0, 'user_id' => null, 'invited_at' => null ) ) as $id => $emp ) {
			$now = Calc::rate_for( $rates[ $id ] ?? array(), Calc::today() );
			echo '<details class="sl-card sl-emp"' . ( ( $edit === $id && $id ) ? ' open' : '' ) . '><summary>';
			if ( $id ) {
				echo '<span class="sl-dot" style="background:' . esc_attr( Calc::COLORS[ (int) $emp['color'] ][1] ?? '#999' ) . '"></span><strong>' . self::h( $emp['name'] ) . '</strong>' . ( $emp['active'] ? '' : ' <span class="sl-badge">mitteaktiivne</span>' ) . ' <span class="sl-muted">' . self::h( null === $now ? 'tunnihind määramata' : Calc::eur( $now ) . ' / h' ) . ' · ' . ( $emp['user_id'] ? 'konto olemas' : 'konto puudub' ) . '</span>';
			} else {
				echo '<strong>＋ Lisa töötaja</strong>';
			}
			echo '</summary>';
			echo self::form( 'emp_save', array( 'id' => $id ), 'class="sl-form"' ); // phpcs:ignore
			echo '<div class="sl-row"><label>Nimi<input type="text" name="name" value="' . esc_attr( $emp['name'] ) . '" required></label><label>E-post<input type="email" name="email" value="' . esc_attr( $emp['email'] ) . '"></label></div>';
			echo '<div class="sl-row"><label>Värv kalendris<select name="color">';
			foreach ( Calc::COLORS as $cid => $c ) {
				echo '<option value="' . (int) $cid . '"' . selected( (int) $emp['color'], $cid, false ) . '>' . self::h( $c[0] ) . '</option>';
			}
			echo '</select></label><label class="sl-check"><input type="checkbox" name="active" value="1"' . checked( (int) $emp['active'], 1, false ) . '> Aktiivne</label></div><div class="sl-row"><label class="sl-check"><input type="checkbox" name="social" value="1"' . checked( (int) ( $emp['social'] ?? 0 ), 1, false ) . '> Sotsiaalmeedia: näeb postituste kalendrit, laadib pilte üles ja muudab postitusi</label></div><button class="sl-btn sl-primary sl-small" type="submit">Salvesta</button></form>';
			if ( $id ) {
				echo '<h3>Tunnihind</h3><table class="sl-table">';
				foreach ( $rates[ $id ] ?? array() as $r ) {
					echo '<tr><td>alates ' . self::h( gmdate( 'd.m.Y', strtotime( $r['valid_from'] ) ) ) . '</td><td class="sl-num">' . self::h( Calc::eur( (int) $r['rate_cents'] ) ) . '</td><td class="sl-num">' . self::form( 'rate_delete', array( 'id' => $r['id'] ), 'data-sl-confirm="Kas kustutada see tunnihind? Selle perioodi arvestus muutub."' ) . '<button class="sl-link" type="submit">kustuta</button></form></td></tr>'; // phpcs:ignore
				}
				echo '</table>';
				echo self::form( 'rate_add', array( 'employee_id' => $id ), 'class="sl-form sl-row"' ) . '<label>Uus tunnihind (€, bruto)<input type="text" name="rate" inputmode="decimal" placeholder="12,50" required></label><label>Kehtib alates<input type="date" name="valid_from" value="' . esc_attr( Calc::today() ) . '" required></label><button class="sl-btn sl-small" type="submit">Lisa hind</button></form>'; // phpcs:ignore
				echo '<p class="sl-muted">Uus hind ei muuda varasemate kuupäevade arvestust: iga kanne arvestatakse oma kuupäeval kehtinud hinnaga.</p>';
				echo '<h3>Konto</h3><p class="sl-muted">' . ( $emp['user_id'] ? 'Konto on seotud.' : 'Kontot veel pole.' ) . ( $emp['invited_at'] ? ' Kutse saadetud ' . self::h( gmdate( 'd.m.Y H:i', strtotime( $emp['invited_at'] ) ) ) . '.' : '' ) . '</p>';
				echo self::form( 'emp_invite', array( 'id' => $id ), 'data-sl-confirm="Kas saata kutse aadressile ' . esc_attr( $emp['email'] ) . '?"' ) . '<button class="sl-btn sl-small" type="submit">' . ( $emp['user_id'] ? 'Saada kutse uuesti' : 'Loo konto ja saada kutse' ) . '</button></form>'; // phpcs:ignore
			}
			echo '</details>';
		}
	}

	/**
	 * Jaotis "Lisatööd" inimese kaardil teises Sasipea pluginas (vt App::person_sections).
	 *
	 * @param ?array $emp    töötaja rida või null, kui ta ei ole veel lisatööde töötaja
	 * @param string $return aadress, kuhu pärast salvestamist tagasi minna
	 */
	public static function person_section( ?array $emp, int $user_id, string $return ): string {
		$ret = array( 'sl_return' => $return );
		if ( ! $emp || ! (int) $emp['active'] ) {
			return '<p>' . ( $emp ? 'On lisatööde töötaja, aga mitteaktiivne: uusi kandeid teha ei saa.' : 'Ei ole lisatööde töötaja: tunde ja lisatasu talle ei arvestata.' ) . '</p>'
				. self::form( 'emp_quick', $ret + array( 'user_id' => $user_id, 'mode' => 'on' ) ) . '<button class="button" type="submit">' . ( $emp ? 'Tee uuesti aktiivseks' : 'Lisa lisatööde töötajaks' ) . '</button></form>';
		}
		$id    = (int) $emp['id'];
		$rates = Repo::rates()[ $id ] ?? array();
		$now   = Calc::rate_for( $rates, Calc::today() );
		$out   = '<p><span class="sb-prof-state is-on">Aktiivne</span> Tunnihind praegu: <strong>' . self::h( null === $now ? 'määramata' : Calc::eur( $now ) . ' / h' ) . '</strong></p>';
		if ( $rates ) {
			$out .= '<table class="widefat striped" style="max-width:420px;margin-bottom:12px"><tbody>';
			foreach ( $rates as $r ) {
				$out .= '<tr><td>alates ' . self::h( gmdate( 'd.m.Y', strtotime( $r['valid_from'] ) ) ) . '</td><td style="text-align:right">' . self::h( Calc::eur( (int) $r['rate_cents'] ) ) . '</td></tr>';
			}
			$out .= '</tbody></table>';
		}
		$out .= self::form( 'rate_add', $ret + array( 'employee_id' => $id ) ) . '<p><label>Uus tunnihind (€, bruto) <input type="text" name="rate" inputmode="decimal" placeholder="12,50" required style="width:90px"></label> <label>kehtib alates <input type="date" name="valid_from" value="' . esc_attr( Calc::today() ) . '" required></label> <button class="button" type="submit">Lisa tunnihind</button></p></form>';
		$out .= '<p class="description">Uus hind ei muuda varasemate kuupäevade arvestust.</p>';
		$out .= '<p><a class="button" href="' . esc_url( App::url( 'tootajad', array( 'id' => $id ) ) ) . '">Ava lisatööde lehel</a> ';
		$out .= '</p>';
		if ( is_email( (string) $emp['email'] ) ) {
			$out .= self::form( 'emp_invite', $ret + array( 'id' => $id ), 'onsubmit="return confirm(\'Kas saata kutse e-kiri aadressile ' . esc_attr( esc_js( (string) $emp['email'] ) ) . '?\')"' ) . '<button class="button" type="submit">Saada lisatööde kutse e-kiri</button> <span class="description">' . ( $emp['invited_at'] ? 'Viimati saadetud ' . self::h( gmdate( 'd.m.Y', strtotime( $emp['invited_at'] ) ) ) . '.' : 'Kutset ei ole saadetud.' ) . '</span></form>';
		}
		$soc  = ! empty( $emp['social'] );
		$out .= self::form( 'emp_social', $ret + array( 'user_id' => $user_id, 'mode' => $soc ? 'off' : 'on' ) ) . '<p>Sotsiaalmeedia (postituste kalender ja piltide üleslaadimine): <strong>' . ( $soc ? 'näeb ja muudab' : 'ei näe' ) . '</strong> <button class="button button-small" type="submit">' . ( $soc ? 'Peida' : 'Luba' ) . '</button></p></form>';
		$out .= self::form( 'emp_quick', $ret + array( 'user_id' => $user_id, 'mode' => 'off' ) ) . '<button class="button button-small" type="submit">Eemalda lisatööde töötajate hulgast</button></form>';
		return $out;
	}

	public static function types(): void {
		echo '<h1>Tööliigid</h1>' . self::form( 'type_save', array(), 'class="sl-card sl-form"' ) . '<table class="sl-table"><thead><tr><th>Nimi</th><th>Järjekord</th><th>Kasutusel</th></tr></thead><tbody>'; // phpcs:ignore
		foreach ( Repo::types() as $t ) {
			$id = (int) $t['id'];
			echo '<tr><td><input type="text" name="name[' . $id . ']" value="' . esc_attr( $t['name'] ) . '" aria-label="Nimi"></td><td><input type="number" name="sort[' . $id . ']" value="' . (int) $t['sort'] . '" class="sl-narrow" aria-label="Järjekord"></td><td><input type="checkbox" name="active[' . $id . ']" value="1"' . checked( (int) $t['active'], 1, false ) . ' aria-label="Kasutusel"></td></tr>';
		}
		echo '<tr><td><input type="text" name="name[new]" placeholder="Uus tööliik" aria-label="Uus tööliik"></td><td><input type="number" name="sort[new]" value="100" class="sl-narrow" aria-label="Järjekord"></td><td></td></tr></tbody></table>';
		echo '<p class="sl-muted">Tööliiki ei kustutata, et vanad kanded alles jääksid. Võta linnuke maha, siis seda uutele kannetele enam valida ei saa.</p><button class="sl-btn sl-primary" type="submit">Salvesta</button></form>';
	}

	public static function settings(): void {
		$c = Google::creds();
		$h = Sync::health();
		echo '<h1>Seaded</h1>';
		echo self::form( 'settings_save', array(), 'class="sl-card sl-form"' ); // phpcs:ignore
		echo '<h2>Google\'i kalender „Sasipea töötajad“</h2><label>Kalendri ID<input type="text" name="gcal_id" value="' . esc_attr( Google::calendar_id() ) . '" placeholder="…@group.calendar.google.com"></label>';
		echo '<label>Teenuskonto võti (JSON-faili sisu)<textarea name="gcal_key" rows="3" placeholder="' . ( $c ? 'Võti on salvestatud. Kleebi siia uus ainult siis, kui tahad seda vahetada.' : 'Kleebi siia allalaaditud JSON-faili kogu sisu' ) . '"></textarea></label>';
		if ( $c ) {
			echo '<p class="sl-muted">Teenuskonto: <strong>' . self::h( $c['client_email'] ) . '</strong>. Jaga kalendrid selle aadressiga. Võtit ennast siin enam ei näidata.</p><label class="sl-check"><input type="checkbox" name="gcal_key_remove" value="1"> Eemalda salvestatud võti</label>';
		}
		echo '<h2>Aastaplaani kalendrid</h2><p class="sl-muted">Sündmused elavad Google\'i kalendris. Siin vaates „Aastaplaan“ saab neid näha ja muuta, muudatused lähevad kohe Google\'isse ja vastupidi.</p>';
		$cals = Plan::calendars();
		for ( $i = 0, $n = count( $cals ) + 2; $i < $n; $i++ ) {
			$cal = $cals[ $i ] ?? array( 'name' => '', 'id' => '', 'color' => '#c9a24b', 'staff_edit' => 0 );
			echo '<div class="sl-row sl-calrow"><label>Nimi<input type="text" name="cal[' . $i . '][name]" value="' . esc_attr( $cal['name'] ) . '"' . ( isset( $cals[ $i ] ) ? '' : ' placeholder="Lisa kalender"' ) . '></label><label>Kalendri ID<input type="text" name="cal[' . $i . '][id]" value="' . esc_attr( $cal['id'] ) . '"></label><label>Värv<input type="color" name="cal[' . $i . '][color]" value="' . esc_attr( $cal['color'] ) . '"></label><label class="sl-check"><input type="checkbox" name="cal[' . $i . '][staff_edit]" value="1"' . checked( $cal['staff_edit'], 1, false ) . '> Töötajad võivad muuta</label></div>';
		}
		echo '<button class="sl-btn sl-primary" type="submit">Salvesta seaded</button></form>';

		echo '<div class="sl-card"><h2>Ühenduse seis</h2><p>Kalendrisse saatmist ootab: <strong>' . (int) $h['waiting'] . '</strong>. Veaga: <strong>' . (int) $h['errors'] . '</strong>.</p>';
		if ( $h['errors'] ) {
			echo '<div class="sl-note sl-err">' . self::h( $h['last'] ) . '</div>';
		}
		echo '<div class="sl-actions">' . self::form( 'gcal_test' ) . '<button class="sl-btn" type="submit">Kontrolli ühendust</button></form>' . self::form( 'sync_retry' ) . '<button class="sl-btn" type="submit">Saada ootel kanded kohe</button></form>' . self::form( 'sync_resend', array(), 'data-sl-confirm="Kas saata kõik kanded kalendrisse uuesti? Kasuta seda ainult siis, kui kalender on tühi või vahetatud, muidu tekivad topeltsündmused."' ) . '<button class="sl-btn" type="submit">Saada kõik uuesti</button></form></div>'; // phpcs:ignore
		echo '<p class="sl-muted">Rakenduse aadress: <strong>' . self::h( App::base() ) . '</strong>. Aadress tuleb WordPressi seadetest, nii et lehe kolimisel muutub see ise.</p></div>';
	}

	/* ====================== aastaplaan ====================== */

	public static function plan(): void {
		$year  = isset( $_GET['a'] ) ? (int) $_GET['a'] : (int) substr( Calc::today(), 0, 4 ); // phpcs:ignore
		$year  = max( 2020, min( 2100, $year ) );
		$month = isset( $_GET['k'] ) ? max( 0, min( 12, (int) $_GET['k'] ) ) : (int) substr( Calc::today(), 5, 2 ); // phpcs:ignore
		$cals  = Plan::calendars( true );
		$names = array( 1 => 'Jaanuar', 'Veebruar', 'Märts', 'Aprill', 'Mai', 'Juuni', 'Juuli', 'August', 'September', 'Oktoober', 'November', 'Detsember' );

		echo '<h1>Aastaplaan</h1>';
		if ( ! $cals || ! Google::has_key() ) {
			echo '<div class="sl-note sl-warn">Aastaplaani kalendrid on seadistamata.' . ( Access::is_admin() ? ' Sisesta teenuskonto võti ja kalendrite ID-d vaates <a href="' . esc_url( App::url( 'seaded' ) ) . '">Seaded</a>.' : ' Admin saab need seadetes lisada.' ) . '</div>';
			$cals = array();
		}
		$data   = $cals ? Plan::year( $year ) : array( 'events' => array(), 'errors' => array() );
		$events = $data['events'];
		foreach ( $data['errors'] as $err ) {
			echo '<div class="sl-note sl-err">' . self::h( $err ) . '</div>';
		}
		$editable = array_filter( $cals, array( Plan::class, 'can_edit' ) );
		// 0.6.1: sotsiaalmeedia postitused (kõik kontod) on aastaplaanis näha; muuta saab neid vaates Sotsiaalmeedia.
		foreach ( Social::plan_events( $year ) as $key => $acc ) {
			$i          = 1000 + count( $cals );
			$cals[ $i ] = array( 'name' => 'Postitused: ' . $acc['name'], 'color' => $acc['color'] );
			foreach ( $acc['events'] as $x ) {
				$events[] = array( 'cal' => $i ) + $x;
			}
		}
		// 0.6.2: admini antud tööülesanded (olek "planeeritud") on aastaplaanis vaatamiseks; muuta saab neid kande vaates.
		$me      = Access::employee();
		$me_id   = $me ? (int) $me['id'] : 0;
		$emps    = Repo::employees();
		$tasks   = Calc::task_events( Repo::entries( array( 'from' => $year . '-01-01', 'to' => $year . '-12-31', 'status' => Calc::PLANNED, 'order' => 'asc' ) ), $emps, Repo::types(), $me_id, Access::is_admin() );
		$task_of = array();
		if ( $tasks ) {
			$ti          = 2000;
			$cals[ $ti ] = array( 'name' => 'Tööülesanded', 'color' => '#3d6b5c' );
			foreach ( $tasks as $x ) {
				$task_of[ $x['emp'] ] = (string) $emps[ $x['emp'] ]['name'];
				$events[]             = array( 'cal' => $ti, 'url' => $x['own'] ? App::url( 'kanne', array( 'id' => $x['entry'] ) ) : '' ) + $x;
			}
			asort( $task_of );
		}
		usort( $events, static fn( $a, $b ) => array( $a['start'], $a['start_time'] ) <=> array( $b['start'], $b['start_time'] ) );

		// Vorm: uus või muudetav sündmus.
		$edit = isset( $_GET['muuda'] ) ? sanitize_text_field( wp_unslash( $_GET['muuda'] ) ) : ''; // phpcs:ignore
		$new  = isset( $_GET['uus'] ) ? sanitize_text_field( wp_unslash( $_GET['uus'] ) ) : ''; // phpcs:ignore
		$ev   = null;
		if ( '' !== $edit ) {
			foreach ( $events as $x ) {
				if ( $x['cal'] . ':' . $x['id'] === $edit ) {
					$ev = $x;
					break;
				}
			}
		}
		if ( $editable && ( $ev || '' !== $new ) && ( ! $ev || isset( $editable[ $ev['cal'] ] ) ) ) {
			$d = Calc::valid_date( $new ) ? $new : Calc::today();
			echo self::form( 'plan_save', array( 'event_id' => $ev['id'] ?? '' ), 'class="sl-card sl-form" id="sl-plan-form"' ); // phpcs:ignore
			echo '<h2>' . ( $ev ? 'Muuda sündmust' : 'Uus sündmus' ) . '</h2>';
			if ( $ev ) {
				echo '<input type="hidden" name="cal" value="' . (int) $ev['cal'] . '"><p><span class="sl-dot" style="background:' . esc_attr( $cals[ $ev['cal'] ]['color'] ) . '"></span>' . self::h( $cals[ $ev['cal'] ]['name'] ) . ( $ev['recurring'] ? ' <span class="sl-muted">(korduv sündmus: muudad ainult seda ühte korda)</span>' : '' ) . '</p>';
			} else {
				echo '<label>Kalender<select name="cal">';
				foreach ( $editable as $i => $cal ) {
					echo '<option value="' . (int) $i . '">' . self::h( $cal['name'] ) . '</option>';
				}
				echo '</select></label>';
			}
			echo '<label>Pealkiri<input type="text" name="title" value="' . esc_attr( $ev['title'] ?? '' ) . '" required></label>';
			echo '<div class="sl-row"><label>Algus<input type="date" name="start" value="' . esc_attr( $ev['start'] ?? $d ) . '" required></label><label>Lõpp<input type="date" name="end" value="' . esc_attr( $ev['end'] ?? $d ) . '"></label></div>';
			echo '<div class="sl-row"><label>Kell (tühi = kogu päev)<input type="time" name="start_time" value="' . esc_attr( $ev['start_time'] ?? '' ) . '"></label><label>Kuni<input type="time" name="end_time" value="' . esc_attr( $ev['end_time'] ?? '' ) . '"></label></div>';
			echo '<label>Kirjeldus<textarea name="desc" rows="3">' . esc_textarea( $ev['desc'] ?? '' ) . '</textarea></label>';
			echo '<div class="sl-actions"><button class="sl-btn sl-primary" type="submit">Salvesta</button><a class="sl-btn" href="' . esc_url( App::url( 'plaan', array( 'a' => $year, 'k' => $month ) ) ) . '">Loobu</a></div></form>';
			if ( $ev ) {
				echo self::form( 'plan_delete', array( 'cal' => $ev['cal'], 'event_id' => $ev['id'], 'a' => $year, 'k' => $month ), 'class="sl-del" data-sl-confirm="Kas kustutada see sündmus ka Google\'i kalendrist?"' ) . '<button class="sl-btn sl-danger" type="submit">Kustuta sündmus</button></form>'; // phpcs:ignore
			}
		}

		// Navigeerimine.
		echo '<div class="sl-monthnav"><a class="sl-btn sl-small" href="' . esc_url( App::url( 'plaan', array( 'a' => $year - 1, 'k' => $month ) ) ) . '" aria-label="Eelmine aasta">‹</a><strong>' . (int) $year . '</strong><a class="sl-btn sl-small" href="' . esc_url( App::url( 'plaan', array( 'a' => $year + 1, 'k' => $month ) ) ) . '" aria-label="Järgmine aasta">›</a>';
		if ( $editable ) {
			echo '<a class="sl-btn sl-primary sl-small" href="' . esc_url( App::url( 'plaan', array( 'a' => $year, 'k' => $month, 'uus' => $month ? sprintf( '%04d-%02d-01', $year, $month ) : Calc::today() ) ) ) . '#sl-plan-form">＋ Sündmus</a>';
		}
		echo '</div><div class="sl-tabs"><a href="' . esc_url( App::url( 'plaan', array( 'a' => $year, 'k' => 0 ) ) ) . '"' . ( 0 === $month ? ' class="on"' : '' ) . '>Terve aasta</a>';
		foreach ( $names as $m => $n ) {
			echo '<a href="' . esc_url( App::url( 'plaan', array( 'a' => $year, 'k' => $m ) ) ) . '"' . ( $m === $month ? ' class="on"' : '' ) . '>' . self::h( in_array( $m, array( 6, 7 ), true ) ? $n : mb_substr( $n, 0, 3 ) ) . '</a>';
		}
		echo '</div><div class="sl-legend">';
		foreach ( $cals as $i => $cal ) {
			echo '<label class="sl-check"><input type="checkbox" checked data-sl-cal="' . (int) $i . '"><span class="sl-dot" style="background:' . esc_attr( $cal['color'] ) . '"></span>' . self::h( $cal['name'] ) . '</label>';
		}
		echo '</div>';
		if ( $task_of ) {
			echo '<label class="sl-taskfilter">Tööülesanded<select data-sl-emp-filter><option value="">Kõik töötajad</option>';
			if ( $me_id ) {
				echo '<option value="' . (int) $me_id . '">Minu ülesanded</option>';
			}
			foreach ( $task_of as $id => $name ) {
				if ( $id !== $me_id ) {
					echo '<option value="' . (int) $id . '">' . self::h( $name ) . '</option>';
				}
			}
			echo '</select></label>';
		}

		$chip = static function ( array $x, bool $with_date ) use ( $cals, $editable, $year, $month ): string {
			$when = $with_date ? gmdate( 'd.m', strtotime( $x['start'] ) ) . ( $x['end'] !== $x['start'] ? '–' . gmdate( 'd.m', strtotime( $x['end'] ) ) : '' ) . ' ' : '';
			$txt  = '<span class="sl-ev-when">' . esc_html( $when . $x['start_time'] ) . '</span> ' . esc_html( $x['title'] );
			$attr = ' class="sl-ev" data-cal="' . (int) $x['cal'] . '"' . ( isset( $x['emp'] ) ? ' data-emp="' . (int) $x['emp'] . '"' : '' ) . ' style="--c:' . esc_attr( $cals[ $x['cal'] ]['color'] ) . '" title="' . esc_attr( $cals[ $x['cal'] ]['name'] . ( '' !== $x['desc'] ? ': ' . wp_strip_all_tags( $x['desc'] ) : '' ) ) . '"';
			if ( isset( $x['url'] ) ) {
				return '' !== $x['url'] ? '<a' . $attr . ' href="' . esc_url( $x['url'] ) . '">' . $txt . '</a>' : '<span' . $attr . '>' . $txt . '</span>';
			}
			return isset( $editable[ $x['cal'] ] )
				? '<a' . $attr . ' href="' . esc_url( App::url( 'plaan', array( 'a' => $year, 'k' => $month, 'muuda' => $x['cal'] . ':' . $x['id'] ) ) ) . '#sl-plan-form">' . $txt . '</a>'
				: '<span' . $attr . '>' . $txt . '</span>';
		};

		if ( 0 === $month ) {
			echo '<div class="sl-year">';
			foreach ( $names as $m => $n ) {
				$a = sprintf( '%04d-%02d-01', $year, $m );
				$b = gmdate( 'Y-m-t', strtotime( $a ) );
				echo '<section class="sl-card"><h2><a href="' . esc_url( App::url( 'plaan', array( 'a' => $year, 'k' => $m ) ) ) . '">' . self::h( $n ) . '</a></h2>';
				$any = false;
				foreach ( $events as $x ) {
					if ( $x['start'] <= $b && $x['end'] >= $a ) {
						echo $chip( $x, true ); // phpcs:ignore
						$any = true;
					}
				}
				echo ( $any ? '' : '<p class="sl-muted">–</p>' ) . '</section>';
			}
			echo '</div>';
			return;
		}

		$first = new \DateTimeImmutable( sprintf( '%04d-%02d-01', $year, $month ), Calc::tz() );
		$days  = (int) $first->format( 't' );
		$today = Calc::today();
		$by    = array();
		for ( $d = 1; $d <= $days; $d++ ) {
			$date = sprintf( '%04d-%02d-%02d', $year, $month, $d );
			foreach ( $events as $x ) {
				if ( $x['start'] <= $date && $x['end'] >= $date ) {
					$by[ $date ][] = $x;
				}
			}
		}
		// Lai ekraan: kuu ruudustik.
		echo '<div class="sl-grid" aria-hidden="false"><div class="sl-grid-head">E</div><div class="sl-grid-head">T</div><div class="sl-grid-head">K</div><div class="sl-grid-head">N</div><div class="sl-grid-head">R</div><div class="sl-grid-head">L</div><div class="sl-grid-head">P</div>';
		echo str_repeat( '<div class="sl-day sl-day-off"></div>', (int) $first->format( 'N' ) - 1 ); // phpcs:ignore
		for ( $d = 1; $d <= $days; $d++ ) {
			$date = sprintf( '%04d-%02d-%02d', $year, $month, $d );
			echo '<div class="sl-day' . ( $date === $today ? ' sl-today' : '' ) . '">';
			echo $editable ? '<a class="sl-daynum" href="' . esc_url( App::url( 'plaan', array( 'a' => $year, 'k' => $month, 'uus' => $date ) ) ) . '#sl-plan-form" title="Lisa sündmus">' . $d . '</a>' : '<span class="sl-daynum">' . $d . '</span>'; // phpcs:ignore
			foreach ( $by[ $date ] ?? array() as $x ) {
				echo $chip( $x, false ); // phpcs:ignore
			}
			echo '</div>';
		}
		echo str_repeat( '<div class="sl-day sl-day-off"></div>', ( 7 - ( (int) $first->format( 'N' ) - 1 + $days ) % 7 ) % 7 ); // phpcs:ignore
		echo '</div>';
		// Telefon: päevade nimekiri.
		echo '<div class="sl-agenda">';
		if ( ! $by ) {
			echo '<p class="sl-muted">Sellel kuul sündmusi pole.</p>';
		}
		foreach ( $by as $date => $list ) {
			echo '<div class="sl-card sl-agenda-day"><strong>' . self::h( Calc::date_label( $date ) ) . '</strong>';
			foreach ( $list as $x ) {
				echo $chip( $x, false ); // phpcs:ignore
			}
			echo '</div>';
		}
		echo '</div>';
	}
}
