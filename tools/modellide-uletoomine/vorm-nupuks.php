<?php
// Uhekordne, vanal lehel (sasipeaakadeemia.ee): lehe 35 (/modellid/) Elementori luhikoodi vidin 560bb87
// [sam_modell_vorm] -> nupp aeg.sasipea.ee/modelliks/. Varukoopia: meta _elementor_data_bak_20261203.
// Tagasi: wp eval-file vorm-nupuks.php tagasi
$post_id = 35;
$widget  = '560bb87';
$bak_key = '_elementor_data_bak_20261203';
$undo    = ! empty( $args ) && 'tagasi' === $args[0];
$raw     = get_post_meta( $post_id, '_elementor_data', true );
if ( $undo ) {
	$bak = get_post_meta( $post_id, $bak_key, true );
	if ( ! $bak ) { echo "TAGASI: varukoopiat pole\n"; return; }
	update_post_meta( $post_id, '_elementor_data', wp_slash( $bak ) );
	echo "TAGASI: vorm taastatud\n";
} else {
	$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
	if ( ! is_array( $data ) ) { echo "KATKESTATUD: Elementori andmeid ei leitud\n"; return; }
	$html = '<p>Registreerumine käib meie broneerimissüsteemis ja võtab paar minutit.</p>'
		. '<p><a href="https://aeg.sasipea.ee/modelliks/" style="display:inline-block;background:#e3a742;color:#000;border-radius:64px;padding:16px 32px;font-size:15px;font-weight:500;text-decoration:none">Registreeru modelliks</a></p>';
	$hits = 0;
	$walk = function ( &$els ) use ( &$walk, $widget, $html, &$hits ) {
		foreach ( $els as &$el ) {
			if ( isset( $el['id'] ) && $widget === $el['id'] && isset( $el['settings']['shortcode'] ) && false !== strpos( $el['settings']['shortcode'], 'sam_modell_vorm' ) ) {
				$el['settings']['shortcode'] = $html;
				$hits++;
			}
			if ( ! empty( $el['elements'] ) ) { $walk( $el['elements'] ); }
		}
	};
	$walk( $data );
	if ( 1 !== $hits ) { echo "KATKESTATUD: vidinat ei leitud (leitud $hits), midagi ei muudetud\n"; return; }
	if ( ! get_post_meta( $post_id, $bak_key, true ) ) {
		update_post_meta( $post_id, $bak_key, wp_slash( $raw ) );
	}
	update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
	echo "MUUDETUD: vormi asemel nupp\n";
}
delete_post_meta( $post_id, '_elementor_element_cache' );
delete_post_meta( $post_id, '_elementor_css' );
if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
	\Elementor\Plugin::$instance->files_manager->clear_cache();
	echo "Elementori vahemalu tuhjendatud\n";
}
clean_post_cache( $post_id );
