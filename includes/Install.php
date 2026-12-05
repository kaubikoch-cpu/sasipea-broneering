<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

/**
 * Tabelid (dbDelta), rollid ja algandmed.
 */
final class Install {

	public static function activate(): void {
		self::create_tables();
		Roles::install();
		self::seed();
		update_option( 'sb_db_version', SB_DB_VERSION );
		if ( ! get_option( Mailer::SINCE ) ) {
			update_option( Mailer::SINCE, time(), false );
		}
		Cron::schedule();
	}

	public static function maybe_upgrade(): void {
		$old = get_option( 'sb_db_version' );
		if ( $old !== SB_DB_VERSION ) {
			self::activate();
			// 0.40.0: kirjade arvestus algab siit; varasemate broneeringute kinnituskirja kohta andmeid pole.
			if ( ! get_option( Mailer::SINCE ) ) {
				update_option( Mailer::SINCE, time(), false );
			}
			// 0.9.3: aegu pakutakse ainult kuudes, mille töögraafik on koostatud. Seadetes saab selle välja lülitada.
			if ( false !== $old && (int) $old < 9 ) {
				$s = get_option( 'sb_settings' );
				if ( is_array( $s ) ) {
					$s['require_month'] = true;
					update_option( 'sb_settings', $s );
				}
			}
			// 0.24.0: hooldus koos teise teenusega on 30% soodsam ja 15 min lühem (Kaubi otsus 02.12.2026).
			if ( false !== $old && (int) $old < 17 ) {
				global $wpdb;
				$wpdb->query(
					'UPDATE ' . self::table( 'services' ) . ' SET combo_discount_pct = 30, combo_minus_min = CASE WHEN duration_min > 15 THEN 15 ELSE 0 END WHERE combo_discount_pct = 0 AND combo_minus_min = 0 AND category_id IN ( SELECT id FROM ' . self::table( 'categories' ) . " WHERE name LIKE '%hooldus%' )"
				);
			}
			// 0.11.0: tekstides on "praktikant" asemel "juuksuriõpilane" (ka salvestatud kirjamallides).
			if ( false !== $old && (int) $old < 12 ) {
				$s = get_option( 'sb_settings' );
				if ( is_array( $s ) ) {
					foreach ( (array) ( $s['templates'] ?? array() ) as $k => $v ) {
						$s['templates'][ $k ] = str_replace( 'Praktikant: {praktikant}', 'Juuksuriõpilane: {praktikant}', (string) $v );
					}
					if ( isset( $s['confirmation_note'] ) ) {
						$s['confirmation_note'] = str_replace( 'Tööd teevad praktikandid', 'Tööd teevad juuksuriõpilased', (string) $s['confirmation_note'] );
					}
					update_option( 'sb_settings', $s );
				}
			}
			// 0.11.2: modellide nõusoleku uus sõnastus. Muudetakse ainult siis, kui tekst on veel vaikimisi.
			if ( false !== $old && (int) $old < 13 ) {
				$s = get_option( 'sb_settings' );
				if ( is_array( $s ) && 'Lisa mind modellide andmebaasi.' === trim( (string) ( $s['consent_texts']['models'] ?? '' ) ) ) {
					$s['consent_texts']['models'] = 'Lisa mind ka tulevikus modellide andmebaasi.';
					if ( '2026-11' === (string) ( $s['consent_version'] ?? '' ) ) {
						$s['consent_version'] = '2026-11-2';
					}
					update_option( 'sb_settings', $s );
				}
			}
		}
	}

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'sb_' . $name;
	}

	public static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$t = static fn( $n ) => self::table( $n );

		$sql = array();

		$sql[] = "CREATE TABLE {$t('categories')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  hidden tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id)
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$t('services')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  category_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(190) NOT NULL,
  duration_min int(11) NOT NULL,
  price_cents int(11) NOT NULL DEFAULT 0,
  combo_discount_pct int(11) NOT NULL DEFAULT 0,
  combo_minus_min int(11) NOT NULL DEFAULT 0,
  material_extra tinyint(1) NOT NULL DEFAULT 0,
  note text NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  hidden tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY category_id (category_id)
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$t('staff')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NULL,
  name varchar(190) NOT NULL,
  photo_url varchar(255) NULL,
  active tinyint(1) NOT NULL DEFAULT 1,
  sort_order int(11) NOT NULL DEFAULT 0,
  ics_token char(32) NULL,
  level varchar(40) NOT NULL DEFAULT '',
  discount_pct tinyint(3) unsigned NULL,
  extra_min smallint(5) unsigned NULL,
  pay text NULL,
  color varchar(7) NULL,
  PRIMARY KEY  (id),
  KEY user_id (user_id)
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$t('staff_services')} (
  staff_id bigint(20) unsigned NOT NULL,
  service_id bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (staff_id,service_id)
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$t('schedules')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  staff_id bigint(20) unsigned NOT NULL,
  weekday tinyint(1) NOT NULL,
  start_min smallint(5) NOT NULL,
  end_min smallint(5) NOT NULL,
  PRIMARY KEY  (id),
  KEY staff_day (staff_id,weekday)
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$t('schedule_exceptions')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  staff_id bigint(20) unsigned NOT NULL,
  day date NOT NULL,
  start_min smallint(5) NULL,
  end_min smallint(5) NULL,
  is_off tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY staff_day (staff_id,day)
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$t('blocks')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  staff_id bigint(20) unsigned NULL,
  start_utc datetime NOT NULL,
  end_utc datetime NOT NULL,
  reason varchar(190) NULL,
  created_by bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  KEY span (start_utc,end_utc)
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$t('clients')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  first_name varchar(100) NOT NULL DEFAULT '',
  last_name varchar(100) NOT NULL DEFAULT '',
  phone varchar(40) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  notes text NULL,
  model_id bigint(20) unsigned NULL,
  last_contact_at datetime NULL,
  anonymized_at datetime NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY email (email),
  KEY phone (phone)
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$t('bookings')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  client_id bigint(20) unsigned NOT NULL,
  staff_id bigint(20) unsigned NOT NULL,
  service_id bigint(20) unsigned NOT NULL,
  service_ids varchar(100) NULL,
  service_label varchar(255) NULL,
  start_utc datetime NOT NULL,
  end_utc datetime NOT NULL,
  price_cents int(11) NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'booked',
  source varchar(10) NOT NULL DEFAULT 'online',
  comment text NULL,
  token_hash char(64) NULL,
  reminder_sent_at datetime NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY span (start_utc,end_utc),
  KEY staff (staff_id,start_utc),
  KEY client (client_id),
  KEY token_hash (token_hash)
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$t('consents')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  client_id bigint(20) unsigned NOT NULL,
  type varchar(20) NOT NULL,
  granted tinyint(1) NOT NULL,
  text_version varchar(20) NOT NULL,
  text_hash char(64) NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY client (client_id)
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$t('booking_log')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  booking_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NULL,
  action varchar(30) NOT NULL,
  details text NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY booking (booking_id)
) ENGINE=InnoDB $c;";

		// 0.40.0: kliendile saadetud kirjad broneeringu kaupa (kinnitus, meeldetuletus, aja muutus, tühistus).
		$sql[] = "CREATE TABLE {$t('mail_log')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  booking_id bigint(20) unsigned NOT NULL,
  kind varchar(20) NOT NULL,
  result varchar(10) NOT NULL,
  reason varchar(20) NULL,
  to_email varchar(190) NULL,
  error varchar(255) NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY booking (booking_id)
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$t('products')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL,
  price_cents int(11) NOT NULL DEFAULT 0,
  active tinyint(1) NOT NULL DEFAULT 1,
  sort_order int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id)
) ENGINE=InnoDB $c;";

		// Materjali ja toodete müügiread. kind: material (qty = grammid) või product (qty = tükid).
		$sql[] = "CREATE TABLE {$t('sales')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  booking_id bigint(20) unsigned NULL,
  staff_id bigint(20) unsigned NOT NULL,
  kind varchar(10) NOT NULL,
  product_id bigint(20) unsigned NULL,
  label varchar(190) NOT NULL,
  qty decimal(10,2) NOT NULL DEFAULT 1,
  unit_cents int(11) NOT NULL DEFAULT 0,
  total_cents int(11) NOT NULL DEFAULT 0,
  sku varchar(100) NULL,
  woo_order_id bigint(20) unsigned NULL,
  woo_product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  woo_variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  payment_id bigint(20) unsigned NULL,
  sold_at datetime NOT NULL,
  created_by bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  KEY booking (booking_id),
  KEY payment (payment_id),
  KEY staff_time (staff_id,sold_at)
) ENGINE=InnoDB $c;";

		// Kassa arved ja maksed. status: open (koostamisel) või paid. method: cash, card, transfer või mixed (jagatud makse; osad on veergudes *_cents).
		$sql[] = "CREATE TABLE {$t('payments')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  booking_id bigint(20) unsigned NULL,
  staff_id bigint(20) unsigned NOT NULL,
  client_id bigint(20) unsigned NULL,
  client_name varchar(190) NOT NULL DEFAULT '',
  invoice_date date NULL,
  notes text NULL,
  info_text text NULL,
  service_label varchar(190) NOT NULL DEFAULT '',
  service_cents int(11) NOT NULL DEFAULT 0,
  service_ids varchar(190) NULL,
  service_lines text NULL,
  service_staff text NULL,
  total_cents int(11) NOT NULL DEFAULT 0,
  method varchar(10) NULL,
  cash_cents int(11) NOT NULL DEFAULT 0,
  card_cents int(11) NOT NULL DEFAULT 0,
  transfer_cents int(11) NOT NULL DEFAULT 0,
  gift_cents int(11) NOT NULL DEFAULT 0,
  cash_given_cents int(11) NULL,
  status varchar(10) NOT NULL DEFAULT 'open',
  created_at datetime NOT NULL,
  paid_at datetime NULL,
  created_by bigint(20) unsigned NULL,
  paid_by bigint(20) unsigned NULL,
  email varchar(190) NULL,
  emailed_at datetime NULL,
  PRIMARY KEY  (id),
  KEY booking (booking_id),
  KEY client (client_id),
  KEY status_paid (status,paid_at)
) ENGINE=InnoDB $c;";

		// Kinkekaardid: kood, algne summa, jääk ja kehtivuse lõpp. sale_id = müügirida, payment_id = arve, millega kaart müüdi.
		$sql[] = "CREATE TABLE {$t('giftcards')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  code varchar(20) NOT NULL,
  amount_cents int(11) NOT NULL DEFAULT 0,
  balance_cents int(11) NOT NULL DEFAULT 0,
  sale_id bigint(20) unsigned NULL,
  payment_id bigint(20) unsigned NULL,
  client_id bigint(20) unsigned NULL,
  sold_at datetime NOT NULL,
  expires_on date NOT NULL,
  created_by bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY code (code),
  KEY sale (sale_id)
) ENGINE=InnoDB $c;";

		// Kinkekaardi kasutamised: millise arve eest ja kui palju kaardilt maha läks.
		$sql[] = "CREATE TABLE {$t('giftcard_uses')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  card_id bigint(20) unsigned NOT NULL,
  payment_id bigint(20) unsigned NOT NULL,
  amount_cents int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  created_by bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  KEY card (card_id),
  KEY payment (payment_id)
) ENGINE=InnoDB $c;";

		// sasipea.ee kinkekaardid (SASI-…): jääki siin EI hoita, see on ainult sasipea.ee-s. Siin on ainult see, mida kassa
		// ise tegi: müük (kind sale: müügirida, kood, PDF-link) ja kasutamine (kind use: arve, kood, summa, viide).
		// status: new (rida arvel, koodi veel pole), pending (päring saadeti, vastus teadmata), done,
		// refund (tuleb tagastada, ootab kinnitust), refunded, failed.
		$sql[] = "CREATE TABLE {$t('giftcard_remote')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  kind varchar(10) NOT NULL,
  payment_id bigint(20) unsigned NOT NULL,
  sale_id bigint(20) unsigned NULL,
  code varchar(30) NOT NULL DEFAULT '',
  amount_cents int(11) NOT NULL DEFAULT 0,
  ref varchar(60) NOT NULL DEFAULT '',
  status varchar(12) NOT NULL DEFAULT 'new',
  expires_on date NULL,
  left_cents int(11) NULL,
  pdf_url text NULL,
  pdf_at datetime NULL,
  recipient varchar(190) NOT NULL DEFAULT '',
  sender varchar(190) NOT NULL DEFAULT '',
  greeting text NULL,
  emailed tinyint(1) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  created_by bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  KEY payment (payment_id),
  KEY sale (sale_id),
  KEY code (code)
) ENGINE=InnoDB $c;";

		// Kassapäev: avamine (kes, millal, vahetusraha) ja sulgemine (kes, millal, loetud sularaha, terminali summa).
		$sql[] = "CREATE TABLE {$t('cash_days')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  day date NOT NULL,
  float_cents int(11) NOT NULL DEFAULT 0,
  opened_at datetime NULL,
  opened_name varchar(100) NULL,
  opened_by bigint(20) unsigned NULL,
  closed_at datetime NULL,
  closed_name varchar(100) NULL,
  closed_by bigint(20) unsigned NULL,
  counted_cents int(11) NULL,
  expected_cents int(11) NULL,
  terminal_cents int(11) NULL,
  card_cents int(11) NULL,
  note varchar(500) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  UNIQUE KEY day (day)
) ENGINE=InnoDB $c;";

		// Kassa liikumised: sularaha sissemaksed (in) ja väljamaksed (out).
		$sql[] = "CREATE TABLE {$t('cash_moves')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  day date NOT NULL,
  kind varchar(5) NOT NULL,
  amount_cents int(11) NOT NULL DEFAULT 0,
  reason varchar(190) NOT NULL DEFAULT '',
  name varchar(100) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  created_by bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  KEY day (day)
) ENGINE=InnoDB $c;";

		// Värviladu: toonid ja nende liikumised grammides. Laoseis = liikumiste summa.
		$sql[] = "CREATE TABLE {$t('colors')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  code varchar(40) NOT NULL DEFAULT '',
  name varchar(190) NOT NULL,
  sku varchar(100) NOT NULL DEFAULT '',
  gtin varchar(50) NOT NULL DEFAULT '',
  woo_product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  woo_variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  pack_g decimal(8,2) NOT NULL DEFAULT 100,
  bill varchar(40) NULL,
  is_ox tinyint(1) NOT NULL DEFAULT 0,
  ratio decimal(4,2) NOT NULL DEFAULT 1,
  active tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  KEY woo (woo_product_id,woo_variation_id)
) ENGINE=InnoDB $c;";

		// kind: in (lattu, +), use (kulu broneeringule, −), adjust (inventuuri parandus).
		$sql[] = "CREATE TABLE {$t('color_moves')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  color_id bigint(20) unsigned NOT NULL,
  kind varchar(10) NOT NULL,
  grams decimal(10,2) NOT NULL DEFAULT 0,
  booking_id bigint(20) unsigned NULL,
  client_id bigint(20) unsigned NULL,
  staff_id bigint(20) unsigned NULL,
  sale_id bigint(20) unsigned NULL,
  woo_order_id bigint(20) unsigned NULL,
  note varchar(190) NULL,
  created_at datetime NOT NULL,
  created_by bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  KEY color (color_id),
  KEY booking (booking_id),
  KEY client (client_id)
) ENGINE=InnoDB $c;";

		// Salongi müügiladu: müügitooted salongi riiulil tükkides. Laoseis = liikumiste summa.
		$sql[] = "CREATE TABLE {$t('salon_stock')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL,
  sku varchar(100) NOT NULL DEFAULT '',
  gtin varchar(50) NOT NULL DEFAULT '',
  woo_product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  woo_variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  price_cents int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY woo (woo_product_id,woo_variation_id)
) ENGINE=InnoDB $c;";

		// kind: in (lattu, +), use (kasutusele, −), adjust (inventuuri parandus).
		$sql[] = "CREATE TABLE {$t('salon_stock_moves')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  stock_id bigint(20) unsigned NOT NULL,
  qty int(11) NOT NULL DEFAULT 0,
  kind varchar(10) NOT NULL,
  note varchar(190) NULL,
  created_at datetime NOT NULL,
  created_by bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  KEY stock (stock_id)
) ENGINE=InnoDB $c;";

		// Inventuur triipkoodiga: üks rida = üks loetud toode (sama kood liidetakse kokku). kind: stock, shop, color, unknown.
		$sql[] = "CREATE TABLE {$t('inventory_lines')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  code varchar(100) NOT NULL,
  name varchar(190) NOT NULL DEFAULT '',
  sku varchar(100) NOT NULL DEFAULT '',
  gtin varchar(50) NOT NULL DEFAULT '',
  kind varchar(10) NOT NULL DEFAULT 'unknown',
  stock_id bigint(20) unsigned NOT NULL DEFAULT 0,
  woo_product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  woo_variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  qty int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  created_by bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  KEY code (code)
) ENGINE=InnoDB $c;";

		// Salongi tooted: salongi müügilao toode, mis on võetud salongis kasutusele. Üks rida = üks pakend.
		// ended_at NULL = kasutuses; muidu maha kantud (sai otsa).
		$sql[] = "CREATE TABLE {$t('salon_items')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL,
  sku varchar(100) NOT NULL DEFAULT '',
  gtin varchar(50) NOT NULL DEFAULT '',
  woo_product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  woo_variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  price_cents int(11) NOT NULL DEFAULT 0,
  stock_id bigint(20) unsigned NOT NULL DEFAULT 0,
  move_id bigint(20) unsigned NULL,
  woo_order_id bigint(20) unsigned NULL,
  taken_at datetime NOT NULL,
  taken_by bigint(20) unsigned NULL,
  ended_at datetime NULL,
  ended_by bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  KEY taken (taken_at),
  KEY ended (ended_at)
) ENGINE=InnoDB $c;";

		// Töötaja profiilikaart. Rida kuulub juuksuriõpilasele (staff_id) või ainult kasutajale (user_id; juhendaja, omanik).
		// id_code ja iban on tundlikud: loetakse ainult klassis Profile, kaardi omanikule ja salongi omanikule.
		$sql[] = "CREATE TABLE {$t('profiles')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  staff_id bigint(20) unsigned NULL,
  user_id bigint(20) unsigned NULL,
  first_name varchar(100) NOT NULL DEFAULT '',
  last_name varchar(100) NOT NULL DEFAULT '',
  phone varchar(40) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  birthday date NULL,
  address varchar(255) NOT NULL DEFAULT '',
  id_code varchar(20) NOT NULL DEFAULT '',
  job_title varchar(100) NOT NULL DEFAULT '',
  iban varchar(42) NOT NULL DEFAULT '',
  contract_from date NULL,
  contract_to date NULL,
  notes text NULL,
  photo_id bigint(20) unsigned NULL,
  updated_at datetime NULL,
  updated_by bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  KEY staff_id (staff_id),
  KEY user_id (user_id)
) ENGINE=InnoDB $c;";

		foreach ( $sql as $q ) {
			dbDelta( $q );
		}
	}

	/**
	 * Algandmed. Lisatakse ainult siis, kui tabelid on tühjad.
	 */
	public static function seed(): void {
		global $wpdb;
		if ( ! get_option( 'sb_settings' ) ) {
			update_option( 'sb_settings', Settings::defaults() );
		}
		if ( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table( 'services' ) ) > 0 ) {
			return;
		}

		$catalog = array(
			'Lõikus'                     => array(
				array( 'Juukselõikus', 90, 2000, 0, '' ),
				array( 'Suure muutusega juukselõikus', 120, 2500, 0, '' ),
			),
			'Värvimine ja triibutamine'  => array(
				array( 'Värvimine, lühikesed juuksed', 180, 2500, 1, '' ),
				array( 'Värvimine, pikad juuksed', 210, 3500, 1, '' ),
				array( 'Triibutamine, osaline (kuni 25 fooliumit)', 210, 4500, 1, '' ),
				array( 'Triibutamine, terve pea', 300, 6000, 1, '' ),
			),
			'Kompleksteenused'           => array(
				array( 'Lõikus + värvimine, lühikesed juuksed', 240, 4000, 1, '' ),
				array( 'Lõikus + värvimine, pikad juuksed', 270, 5000, 1, '' ),
				array( 'Lõikus + keemiline lokk', 240, 5000, 0, 'Ainult kuni õlgadeni juuksed. Materjal on hinnas.' ),
			),
			'Soengud'                    => array(
				array( 'Soeng, kuni õlgadeni juuksed', 90, 2000, 0, '' ),
				array( 'Soeng, pikad juuksed', 120, 2500, 0, '' ),
				array( 'Ülespandud soeng', 120, 3000, 0, 'Juuksed peavad olema puhtad ja kuivad.' ),
			),
			'Juuksehooldus'              => array(
				array( 'Juuksehooldus, lühikesed juuksed', 75, 2000, 0, '' ),
				array( 'Juuksehooldus, pikad juuksed', 90, 2500, 0, '' ),
			),
		);

		$service_ids = array();
		$ci          = 0;
		foreach ( $catalog as $cat => $services ) {
			$wpdb->insert( self::table( 'categories' ), array( 'name' => $cat, 'sort_order' => $ci++ ) );
			$cat_id = (int) $wpdb->insert_id;
			$si     = 0;
			foreach ( $services as $s ) {
				$wpdb->insert(
					self::table( 'services' ),
					array(
						'category_id'    => $cat_id,
						'name'           => $s[0],
						'duration_min'   => $s[1],
						'price_cents'    => $s[2],
						'material_extra' => $s[3],
						'note'           => $s[4],
						'sort_order'     => $si++,
					)
				);
				$service_ids[] = (int) $wpdb->insert_id;
			}
		}

		// OLETUS: päris juuksuriõpilaste nimesid ei tea. Loon kaks näidist, et broneerimine kohe töötaks.
		$hours = Settings::get()['opening_hours'];
		foreach ( array( 'Näidis: Juuksuriõpilane 1', 'Näidis: Juuksuriõpilane 2' ) as $i => $name ) {
			$wpdb->insert(
				self::table( 'staff' ),
				array(
					'name'       => $name,
					'active'     => 1,
					'sort_order' => $i,
					'ics_token'  => bin2hex( random_bytes( 16 ) ),
				)
			);
			$staff_id = (int) $wpdb->insert_id;
			foreach ( $service_ids as $sid ) {
				$wpdb->insert( self::table( 'staff_services' ), array( 'staff_id' => $staff_id, 'service_id' => $sid ) );
			}
			foreach ( $hours as $wd => $ranges ) {
				foreach ( $ranges as $r ) {
					$wpdb->insert(
						self::table( 'schedules' ),
						array(
							'staff_id'  => $staff_id,
							'weekday'   => (int) $wd,
							'start_min' => Settings::to_min( $r[0] ),
							'end_min'   => Settings::to_min( $r[1] ),
						)
					);
				}
			}
		}
	}
}
