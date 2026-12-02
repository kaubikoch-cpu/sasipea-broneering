<?php
namespace SB;

defined( 'ABSPATH' ) || exit;

/**
 * Juuksuriõpilase taseme mõju teenusele: soodustus hinnast ja lisaaeg kestusele.
 * Puhas PHP ilma WordPressi sõltuvusteta, et seda saaks eraldi testida.
 */
final class Pricing {

	/**
	 * Juuksuriõpilase tingimused: tase annab vaikeväärtused, juuksuriõpilase enda väljad
	 * (kui need on täidetud) asendavad taseme omad.
	 *
	 * @param array $staff  level, discount_override (int|null), extra_override (int|null)
	 * @param array $levels list<array{id:string,name:string,discount_pct:int,extra_min:int}>
	 * @return array{level_name:string,discount_pct:int,extra_min:int}
	 */
	public static function terms( array $staff, array $levels ): array {
		$out = array(
			'level_name'   => '',
			'discount_pct' => 0,
			'extra_min'    => 0,
		);
		foreach ( $levels as $l ) {
			if ( (string) $l['id'] === (string) ( $staff['level'] ?? '' ) && '' !== (string) $l['id'] ) {
				$out = array(
					'level_name'   => (string) $l['name'],
					'discount_pct' => (int) $l['discount_pct'],
					'extra_min'    => (int) $l['extra_min'],
				);
				break;
			}
		}
		if ( isset( $staff['discount_override'] ) ) {
			$out['discount_pct'] = (int) $staff['discount_override'];
		}
		if ( isset( $staff['extra_override'] ) ) {
			$out['extra_min'] = (int) $staff['extra_override'];
		}
		$out['discount_pct'] = max( 0, min( 100, $out['discount_pct'] ) );
		$out['extra_min']    = max( 0, min( 240, $out['extra_min'] ) );
		return $out;
	}

	/** Hind sentides pärast soodustust, ümardatud lähima sendini. */
	public static function price( int $cents, int $discount_pct ): int {
		$pct = max( 0, min( 100, $discount_pct ) );
		return (int) round( $cents * ( 100 - $pct ) / 100 );
	}

	/**
	 * Koos broneerimise soodustus. Teenus, millel on seade "koos teise teenusega" (protsent hinnast
	 * ja/või minutid ajast), on soodsam ja lühem siis, kui samas broneeringus on veel mõni teenus.
	 * Kui kõigil valitud teenustel on see seade, jääb kõige kallim (võrdsete korral esimene) täishinnaga.
	 * Sama reegel on vormis (booking.js, comboParts).
	 *
	 * @param list<array> $parts duration, price_cents, combo_pct, combo_min
	 * @return list<array{duration:int,price_cents:int,saved_cents:int,saved_min:int}>
	 */
	public static function combo_parts( array $parts ): array {
		$parts = array_values( $parts );
		$addon = array();
		foreach ( $parts as $i => $p ) {
			if ( (int) ( $p['combo_pct'] ?? 0 ) > 0 || (int) ( $p['combo_min'] ?? 0 ) > 0 ) {
				$addon[] = $i;
			}
		}
		if ( count( $parts ) > 1 && count( $addon ) === count( $parts ) ) {
			$keep = 0;
			foreach ( $parts as $i => $p ) {
				if ( (int) $p['price_cents'] > (int) $parts[ $keep ]['price_cents'] ) {
					$keep = $i;
				}
			}
			$addon = array_values( array_diff( $addon, array( $keep ) ) );
		}
		$out = array();
		foreach ( $parts as $i => $p ) {
			$dur   = (int) $p['duration'];
			$price = (int) $p['price_cents'];
			$d2    = $dur;
			$p2    = $price;
			if ( count( $parts ) > 1 && in_array( $i, $addon, true ) ) {
				$p2 = self::price( $price, (int) ( $p['combo_pct'] ?? 0 ) );
				$d2 = max( min( 5, $dur ), $dur - max( 0, (int) ( $p['combo_min'] ?? 0 ) ) );
			}
			$out[] = array(
				'duration'    => $d2,
				'price_cents' => $p2,
				'saved_cents' => $price - $p2,
				'saved_min'   => $dur - $d2,
			);
		}
		return $out;
	}

	/** Kestus minutites koos juuksuriõpilase lisaajaga. */
	public static function duration( int $minutes, int $extra_min ): int {
		return $minutes + max( 0, $extra_min );
	}
}
