<?php
namespace SL;

defined( 'ABSPATH' ) || exit;

/**
 * Automaatne postitamine Instagrami ja Facebooki (Meta Graph API, "Instagram API with Facebook Login").
 *
 * - Admin loob Meta arendajalehel ühe rakenduse ja kleebib siia App ID ja App Secreti. Nupp "Ühenda Facebookiga"
 *   toob lehed, mida ta haldab, koos lehe võtmete ja seotud Instagrami ärikontodega.
 * - Iga kalendri konto (nt Fuente) seotakse ühe Facebooki lehega; eraldi linnukesed Instagram, Facebook ja "automaatne".
 * - Postitus läheb ise üles ainult siis, kui olek on "Kinnitatud" või "Ajastatud", kellaaeg on määratud, siia on üles laaditud
 *   vähemalt üks pilt või video ja aeg on käes (kuid mitte rohkem kui LATE_HOURS tundi möödas).
 * - Instagram ja Facebook märgitakse eraldi (pub_ig, pub_fb), nii et kordus ei postita sama asja kaks korda.
 * - Võtmeid ei näidata kunagi lehel tagasi.
 */
final class Meta {

	public const OPTION = 'sl_social_meta';

	/** Kui kaua pärast planeeritud aega veel ise postitatakse. Vanemad jäävad käsitsi otsustada. */
	public const LATE_HOURS = 12;

	public const MAX_TRIES = 3;

	public const CAPTION_MAX = 2200;
	public const HASHTAG_MAX = 30;

	private const SCOPES = 'pages_show_list,pages_read_engagement,pages_manage_posts,instagram_basic,instagram_content_publish,business_management';

	public static function init(): void {
		add_action( Sync::HOOK, array( self::class, 'tick' ), 20 );
	}

	/* ================= Puhtad abifunktsioonid (testitavad) ================= */

	/** "18:5" või "18.05" -> "18:05"; vigane -> "". */
	public static function norm_time( string $s ): string {
		if ( ! preg_match( '/^\s*(\d{1,2})[:.](\d{1,2})\s*$/', $s, $m ) || (int) $m[1] > 23 || (int) $m[2] > 59 ) {
			return '';
		}
		return sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] );
	}

	public static function hashtags( string $text ): int {
		return (int) preg_match_all( '/(?<![\p{L}\p{N}_])#[\p{L}\p{N}_]+/u', $text );
	}

	/**
	 * Mis on puudu, et postitus saaks ise üles minna. Tühi massiiv = kõik on olemas.
	 *
	 * @param array $post  rida tabelist (status, post_time, media)
	 * @param array $link  konto ühendus: page, ig (bool), fb (bool), has_ig (lehel on Instagrami konto)
	 * @param int   $files üles laaditud failide arv
	 * @return list<string>
	 */
	public static function missing( array $post, array $link, int $files, string $caption ): array {
		$out = array();
		if ( '' === (string) ( $link['page'] ?? '' ) || ( empty( $link['ig'] ) && empty( $link['fb'] ) ) ) {
			$out[] = 'konto pole Instagrami ega Facebookiga ühendatud';
			return $out;
		}
		if ( ! in_array( (string) ( $post['status'] ?? '' ), array( 'kinnitatud', 'ajastatud' ), true ) ) {
			$out[] = 'olek peab olema „Kinnitatud“ või „Ajastatud“';
		}
		if ( '' === self::norm_time( (string) ( $post['post_time'] ?? '' ) ) ) {
			$out[] = 'kellaaeg on määramata';
		}
		if ( $files < 1 ) {
			$out[] = 'pilt või video on siia üles laadimata';
		}
		if ( $files > 10 ) {
			$out[] = 'korraga saab postitada kuni 10 faili';
		}
		if ( ! empty( $link['ig'] ) ) {
			if ( empty( $link['has_ig'] ) ) {
				$out[] = 'Facebooki lehega pole seotud Instagrami ärikontot';
			}
			if ( mb_strlen( $caption ) > self::CAPTION_MAX ) {
				$out[] = 'tekst on Instagrami jaoks liiga pikk (kuni ' . self::CAPTION_MAX . ' märki)';
			}
			if ( self::hashtags( $caption ) > self::HASHTAG_MAX ) {
				$out[] = 'Instagram lubab kuni ' . self::HASHTAG_MAX . ' teemaviidet';
			}
		}
		return $out;
	}

	/**
	 * Kas planeeritud aeg on käes. $now ja tulemus on lehe ajavööndis kujul "Y-m-d H:i".
	 *
	 * @return string "early" (veel vara), "due" (postita) või "stale" (liiga ammu, ise enam ei postita)
	 */
	public static function due( string $date, string $time, string $now, int $late_hours = self::LATE_HOURS ): string {
		$when = $date . ' ' . $time;
		if ( $when > $now ) {
			return 'early';
		}
		$a = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $when );
		$b = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $now );
		if ( ! $a || ! $b ) {
			return 'stale';
		}
		return ( $b->getTimestamp() - $a->getTimestamp() ) > $late_hours * 3600 ? 'stale' : 'due';
	}

	/** Meta veateade inimkeeles. */
	public static function explain( int $code, string $msg ): string {
		$map = array(
			190 => 'Facebooki ühendus on aegunud. Admin peab vajutama uuesti „Ühenda Facebookiga“.',
			10  => 'Rakendusel puudub selleks luba. Kontrolli Meta rakenduse õigusi ja ühenda uuesti.',
			200 => 'Sul puudub selle lehe haldamise õigus või rakendusel pole postitamise luba.',
			4   => 'Meta piirab hetkel päringuid. Proovime hiljem uuesti.',
			9   => 'Instagrami ööpäevane postituste piir on täis.',
			368 => 'Meta blokeeris tegevuse ajutiselt. Proovi hiljem.',
		);
		$base = $map[ $code ] ?? 'Meta vastas veaga.';
		return '' !== $msg ? $base . ' (' . mb_substr( $msg, 0, 240 ) . ')' : $base;
	}

	/* ================= Seaded ================= */

	public static function settings(): array {
		$o = get_option( self::OPTION );
		$o = is_array( $o ) ? $o : array();
		return array(
			'app_id'     => (string) ( $o['app_id'] ?? '' ),
			'app_secret' => (string) ( $o['app_secret'] ?? '' ),
			'pages'      => is_array( $o['pages'] ?? null ) ? $o['pages'] : array(),
			'map'        => is_array( $o['map'] ?? null ) ? $o['map'] : array(),
			'connected'  => (string) ( $o['connected'] ?? '' ),
		);
	}

	public static function save_settings( array $s ): void {
		update_option( self::OPTION, $s, false );
	}

	/** Konto ühendus koos lehe andmetega (ilma võtmeta). */
	public static function link( string $account ): array {
		$s = self::settings();
		$m = is_array( $s['map'][ $account ] ?? null ) ? $s['map'][ $account ] : array();
		$p = (string) ( $m['page'] ?? '' );
		$pg = is_array( $s['pages'][ $p ] ?? null ) ? $s['pages'][ $p ] : null;
		if ( ! $pg ) {
			return array( 'page' => '', 'ig' => false, 'fb' => false, 'auto' => false, 'has_ig' => false, 'page_name' => '', 'ig_name' => '' );
		}
		return array(
			'page'      => $p,
			'ig'        => ! empty( $m['ig'] ),
			'fb'        => ! empty( $m['fb'] ),
			'auto'      => ! empty( $m['auto'] ),
			'has_ig'    => '' !== (string) ( $pg['ig_id'] ?? '' ),
			'page_name' => (string) ( $pg['name'] ?? '' ),
			'ig_name'   => (string) ( $pg['ig_name'] ?? '' ),
		);
	}

	public static function redirect_uri(): string {
		return App::url( 'sotsiaalmeedia', array( 'meta' => 'tagasi' ) );
	}

	/* ================= HTTP ================= */

	private static function base(): string {
		return rtrim( defined( 'SL_META_BASE' ) ? (string) SL_META_BASE : 'https://graph.facebook.com/v25.0', '/' );
	}

	private static function dialog(): string {
		return defined( 'SL_META_DIALOG' ) ? (string) SL_META_DIALOG : 'https://www.facebook.com/v25.0/dialog/oauth';
	}

	/**
	 * @return array{0: ?array, 1: string} vastus ja veateade (tühi, kui korras)
	 */
	private static function call( string $method, string $path, array $params ): array {
		$url  = self::base() . '/' . ltrim( $path, '/' );
		$args = array( 'timeout' => 30, 'method' => $method );
		if ( 'GET' === $method ) {
			$url = add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $params ) ), $url );
		} else {
			$args['body'] = $params;
		}
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			return array( null, 'Metaga ei saanud ühendust: ' . $res->get_error_message() );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( ! is_array( $data ) || isset( $data['error'] ) || $code >= 400 ) {
			$e = is_array( $data['error'] ?? null ) ? $data['error'] : array();
			return array( null, self::explain( (int) ( $e['code'] ?? 0 ), (string) ( $e['error_user_msg'] ?? $e['message'] ?? ( 'HTTP ' . $code ) ) ) );
		}
		return array( $data, '' );
	}

	/* ================= Ühendamine (OAuth) ================= */

	/** Facebooki sisselogimise aadress; tühi, kui App ID või Secret on puudu. */
	public static function connect_url(): string {
		$s = self::settings();
		if ( '' === $s['app_id'] || '' === $s['app_secret'] ) {
			return '';
		}
		return add_query_arg(
			array(
				'client_id'     => rawurlencode( $s['app_id'] ),
				'redirect_uri'  => rawurlencode( self::redirect_uri() ),
				'state'         => wp_create_nonce( 'sl_meta_oauth' ),
				'scope'         => rawurlencode( self::SCOPES ),
				'response_type' => 'code',
			),
			self::dialog()
		);
	}

	/** Facebookist tagasi: vaheta kood võtme vastu ja loe lehed. Tagastab veateate või tühja. */
	public static function oauth_return( string $code, string $state ): string {
		if ( ! Access::is_admin() || ! wp_verify_nonce( $state, 'sl_meta_oauth' ) ) {
			return 'Ühendamine aegus. Proovi uuesti.';
		}
		$s = self::settings();
		[ $tok, $err ] = self::call( 'GET', 'oauth/access_token', array( 'client_id' => $s['app_id'], 'client_secret' => $s['app_secret'], 'redirect_uri' => self::redirect_uri(), 'code' => $code ) );
		if ( $err || empty( $tok['access_token'] ) ) {
			return $err ?: 'Facebook ei andnud võtit.';
		}
		// Pikaajaline kasutajavõti: sellest saadud lehe võtmed ei aegu.
		[ $long, $err ] = self::call( 'GET', 'oauth/access_token', array( 'grant_type' => 'fb_exchange_token', 'client_id' => $s['app_id'], 'client_secret' => $s['app_secret'], 'fb_exchange_token' => $tok['access_token'] ) );
		if ( $err || empty( $long['access_token'] ) ) {
			return $err ?: 'Facebook ei andnud pikaajalist võtit.';
		}
		[ $acc, $err ] = self::call( 'GET', 'me/accounts', array( 'fields' => 'id,name,access_token,instagram_business_account{id,username}', 'limit' => 100, 'access_token' => $long['access_token'] ) );
		if ( $err ) {
			return $err;
		}
		$pages = array();
		foreach ( (array) ( $acc['data'] ?? array() ) as $p ) {
			$id = preg_replace( '/\D/', '', (string) ( $p['id'] ?? '' ) );
			if ( '' === $id || empty( $p['access_token'] ) ) {
				continue;
			}
			$pages[ $id ] = array(
				'name'    => sanitize_text_field( (string) ( $p['name'] ?? $id ) ),
				'token'   => (string) $p['access_token'],
				'ig_id'   => preg_replace( '/\D/', '', (string) ( $p['instagram_business_account']['id'] ?? '' ) ),
				'ig_name' => sanitize_text_field( (string) ( $p['instagram_business_account']['username'] ?? '' ) ),
			);
		}
		if ( ! $pages ) {
			return 'Facebook ei andnud ühtegi lehte. Vali sisselogimisel lehed, mida tahad ühendada, ja kontrolli, et sul on nende haldamise õigus.';
		}
		$s['pages']     = $pages;
		$s['connected'] = current_time( 'mysql', true );
		self::save_settings( $s );
		return '';
	}

	/* ================= Avaldamine ================= */

	/** Failid, mida postitada: [ url, video (bool), id ]. PNG/WebP/GIF jaoks tehakse Instagrami tarbeks JPG koopia. */
	private static function files( array $ids, bool $for_ig ): array {
		$out = array();
		foreach ( $ids as $mid ) {
			$url = wp_get_attachment_url( $mid );
			if ( ! $url ) {
				continue;
			}
			$mime  = (string) get_post_mime_type( $mid );
			$video = str_starts_with( $mime, 'video/' );
			if ( $for_ig && ! $video && 'image/jpeg' !== $mime ) {
				$url = self::jpeg_copy( $mid ) ?: '';
				if ( '' === $url ) {
					return array( 'error' => 'Instagram võtab ainult JPG-pilte ja faili ' . wp_basename( (string) get_attached_file( $mid ) ) . ' ei saanud JPG-ks teha. Laadi see üles JPG-na.' );
				}
			}
			$out[] = array( 'url' => $url, 'video' => $video, 'id' => $mid );
		}
		return $out;
	}

	private static function jpeg_copy( int $mid ): string {
		$done = (string) get_post_meta( $mid, '_sl_social_jpg', true );
		$up   = wp_get_upload_dir();
		if ( '' !== $done && file_exists( trailingslashit( $up['basedir'] ) . $done ) ) {
			return trailingslashit( $up['baseurl'] ) . $done;
		}
		$file = (string) get_attached_file( $mid );
		$ed   = $file ? wp_get_image_editor( $file ) : null;
		if ( ! $ed || is_wp_error( $ed ) ) {
			return '';
		}
		$ed->set_quality( 90 );
		$saved = $ed->save( preg_replace( '/\.[^.]+$/', '', $file ) . '-ig.jpg', 'image/jpeg' );
		if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
			return '';
		}
		$rel = ltrim( str_replace( trailingslashit( $up['basedir'] ), '', $saved['path'] ), '/' );
		update_post_meta( $mid, '_sl_social_jpg', $rel );
		return trailingslashit( $up['baseurl'] ) . $rel;
	}

	/**
	 * Instagram: üks samm korraga. Videote töötlemine võtab Metal aega, seega olek hoitakse $st sees ja
	 * järgmine samm tehakse järgmisel korral.
	 *
	 * @return array{0: string, 1: string, 2: array} [ valmis postituse id või "", veateade või "", uus olek ]
	 */
	private static function step_instagram( string $ig, string $token, array $files, string $caption, array $st ): array {
		$single = 1 === count( $files );
		// 1. Konteinerid.
		if ( empty( $st['items'] ) ) {
			$st['items'] = array();
			foreach ( $files as $f ) {
				$p = array( 'access_token' => $token );
				if ( $f['video'] ) {
					$p['video_url']  = $f['url'];
					$p['media_type'] = $single ? 'REELS' : 'VIDEO';
				} else {
					$p['image_url'] = $f['url'];
				}
				if ( $single ) {
					$p['caption'] = $caption;
				} else {
					$p['is_carousel_item'] = 'true';
				}
				[ $r, $err ] = self::call( 'POST', $ig . '/media', $p );
				if ( $err || empty( $r['id'] ) ) {
					return array( '', $err ?: 'Instagram ei võtnud faili vastu.', array() );
				}
				$st['items'][] = (string) $r['id'];
			}
		}
		// 2. Kas failid on töödeldud?
		$wait = self::wait( $st['items'], $token );
		if ( '' !== $wait[1] ) {
			return array( '', $wait[1], array() );
		}
		if ( $wait[0] ) {
			return array( '', '', $st );
		}
		// 3. Karusselli ümbris.
		$final = $st['items'][0];
		if ( ! $single ) {
			if ( empty( $st['parent'] ) ) {
				[ $r, $err ] = self::call( 'POST', $ig . '/media', array( 'media_type' => 'CAROUSEL', 'children' => implode( ',', $st['items'] ), 'caption' => $caption, 'access_token' => $token ) );
				if ( $err || empty( $r['id'] ) ) {
					return array( '', $err ?: 'Instagram ei loonud karusselli.', array() );
				}
				$st['parent'] = (string) $r['id'];
			}
			$wait = self::wait( array( $st['parent'] ), $token );
			if ( '' !== $wait[1] ) {
				return array( '', $wait[1], array() );
			}
			if ( $wait[0] ) {
				return array( '', '', $st );
			}
			$final = $st['parent'];
		}
		// 4. Avalda.
		[ $r, $err ] = self::call( 'POST', $ig . '/media_publish', array( 'creation_id' => $final, 'access_token' => $token ) );
		if ( $err || empty( $r['id'] ) ) {
			return array( '', $err ?: 'Instagram ei avaldanud postitust.', array() );
		}
		return array( (string) $r['id'], '', array() );
	}

	/** @return array{0: bool, 1: string} [ tuleb veel oodata, veateade ] */
	private static function wait( array $containers, string $token ): array {
		foreach ( $containers as $c ) {
			[ $r, $err ] = self::call( 'GET', $c, array( 'fields' => 'status_code,status', 'access_token' => $token ) );
			if ( $err ) {
				return array( false, $err );
			}
			$code = (string) ( $r['status_code'] ?? 'FINISHED' );
			if ( 'ERROR' === $code || 'EXPIRED' === $code ) {
				return array( false, 'Instagram ei saanud faili töödelda (' . mb_substr( (string) ( $r['status'] ?? $code ), 0, 200 ) . '). Kontrolli pildi või video formaati.' );
			}
			if ( 'IN_PROGRESS' === $code ) {
				return array( true, '' );
			}
		}
		return array( false, '' );
	}

	/** @return array{0: string, 1: string} [ postituse id, veateade ] */
	private static function post_facebook( string $page, string $token, array $files, string $caption ): array {
		if ( 1 === count( $files ) && $files[0]['video'] ) {
			[ $r, $err ] = self::call( 'POST', $page . '/videos', array( 'file_url' => $files[0]['url'], 'description' => $caption, 'access_token' => $token ) );
			return array( (string) ( $r['id'] ?? '' ), $err );
		}
		$images = array_values( array_filter( $files, static fn( $f ) => ! $f['video'] ) );
		if ( ! $images ) {
			return array( '', 'Facebooki saab siit korraga panna ühe video või kuni 10 pilti.' );
		}
		if ( 1 === count( $images ) ) {
			[ $r, $err ] = self::call( 'POST', $page . '/photos', array( 'url' => $images[0]['url'], 'caption' => $caption, 'access_token' => $token ) );
			return array( (string) ( $r['post_id'] ?? $r['id'] ?? '' ), $err );
		}
		$p = array( 'message' => $caption, 'access_token' => $token );
		foreach ( $images as $i => $f ) {
			[ $r, $err ] = self::call( 'POST', $page . '/photos', array( 'url' => $f['url'], 'published' => 'false', 'access_token' => $token ) );
			if ( $err || empty( $r['id'] ) ) {
				return array( '', $err ?: 'Facebook ei võtnud pilti vastu.' );
			}
			$p[ 'attached_media[' . $i . ']' ] = wp_json_encode( array( 'media_fbid' => (string) $r['id'] ) );
		}
		[ $r, $err ] = self::call( 'POST', $page . '/feed', $p );
		return array( (string) ( $r['id'] ?? '' ), $err );
	}

	/**
	 * Postita üks postitus (või jätka pooleli jäänud). Tagastab "done", "working" (Meta töötleb videot) või veateate.
	 * Korraga töötleb ühte postitust ainult üks päring (lukk veerus pub_state).
	 */
	public static function publish( int $id, bool $manual = false ): string {
		global $wpdb;
		$t = Install::t( 'social_posts' );
		$p = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $p ) {
			return 'Postitust ei leitud.';
		}
		if ( 'done' === $p['pub_state'] ) {
			return 'done';
		}
		$link     = self::link( (string) $p['account'] );
		$accounts = Social::accounts();
		$caption  = Social::compose( (string) $p['body'], (string) ( $accounts[ $p['account'] ]['footer'] ?? '' ) );
		$ids      = Social::ids( (string) $p['media'] );
		$check    = $p;
		if ( $manual ) {
			$check['status']    = 'kinnitatud';
			$check['post_time'] = '00:00';
		}
		$miss = self::missing( $check, $link, count( $ids ), $caption );
		if ( $miss ) {
			return 'Ei saa postitada: ' . implode( '; ', $miss ) . '.';
		}
		// Lukk: ainult üks päring korraga. Üle 15 minuti vana lukk loetakse katkenuks.
		$now  = current_time( 'mysql', true );
		$took = $wpdb->query( $wpdb->prepare( "UPDATE $t SET pub_state = 'lock', pub_at = %s WHERE id = %d AND ( pub_state IN ( '', 'error', 'working' ) OR ( pub_state = 'lock' AND pub_at < %s ) )", $now, $id, gmdate( 'Y-m-d H:i:s', time() - 900 ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $took ) {
			return 'working';
		}
		$s     = self::settings();
		$token = (string) ( $s['pages'][ $link['page'] ]['token'] ?? '' );
		$st    = json_decode( (string) $p['pub_step'], true );
		$st    = is_array( $st ) ? $st : array();
		$ig_id = (string) $p['pub_ig'];
		$fb_id = (string) $p['pub_fb'];
		$err   = '';
		$busy  = false;

		if ( $link['ig'] && '' === $ig_id ) {
			$files = self::files( $ids, true );
			if ( isset( $files['error'] ) ) {
				$err = $files['error'];
			} else {
				[ $ig_id, $err, $st ] = self::step_instagram( (string) $s['pages'][ $link['page'] ]['ig_id'], $token, $files, $caption, $st );
				$busy                 = '' === $ig_id && '' === $err;
			}
		}
		if ( '' === $err && ! $busy && $link['fb'] && '' === $fb_id ) {
			[ $fb_id, $err ] = self::post_facebook( $link['page'], $token, self::files( $ids, false ), $caption );
			if ( '' === $err && '' === $fb_id ) {
				$err = 'Facebook ei avaldanud postitust.';
			}
		}

		$data = array( 'pub_ig' => $ig_id, 'pub_fb' => $fb_id, 'pub_step' => $st ? wp_json_encode( $st ) : '', 'pub_at' => $now );
		if ( '' !== $err ) {
			$data += array( 'pub_state' => 'error', 'pub_error' => $err, 'pub_tries' => (int) $p['pub_tries'] + 1 );
		} elseif ( $busy ) {
			$data += array( 'pub_state' => 'working', 'pub_error' => '' );
		} else {
			$data += array( 'pub_state' => 'done', 'pub_error' => '', 'status' => 'avaldatud', 'published_at' => $now, 'updated_at' => $now );
		}
		$wpdb->update( $t, $data, array( 'id' => $id ) );
		return '' !== $err ? $err : ( $busy ? 'working' : 'done' );
	}

	/** Cron (iga 5 minuti järel): postita need, mille aeg on käes. */
	public static function tick(): void {
		global $wpdb;
		$s = self::settings();
		if ( ! $s['pages'] || ! $s['map'] ) {
			return;
		}
		$t    = Install::t( 'social_posts' );
		$now  = wp_date( 'Y-m-d H:i' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, account, post_date, post_time, pub_state, pub_tries FROM $t WHERE status IN ( 'kinnitatud', 'ajastatud' ) AND post_time <> '' AND post_date <= %s AND pub_state IN ( '', 'error', 'working' ) ORDER BY post_date, post_time LIMIT 20", substr( $now, 0, 10 ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $rows as $r ) {
			$link = self::link( (string) $r['account'] );
			if ( ! $link['auto'] || '' === $link['page'] ) {
				continue;
			}
			if ( 'error' === $r['pub_state'] && (int) $r['pub_tries'] >= self::MAX_TRIES ) {
				continue;
			}
			// Pooleli olev (Meta töötleb videot) viiakse lõpuni; uut ei alustata, kui aeg pole käes või on ammu möödas.
			if ( 'working' !== $r['pub_state'] && 'due' !== self::due( (string) $r['post_date'], (string) $r['post_time'], $now ) ) {
				continue;
			}
			self::publish( (int) $r['id'] );
		}
	}
}
