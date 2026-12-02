<?php
// Käivita: wp --path=/home/np6628/aeg.sasipea.ee eval-file sam-import.php
// Korduv käivitus ei tee topelt (kontrollib _sam_import_src).
$file = '/home/np6628/sam-export.json';
$data = json_decode( file_get_contents( $file ), true );
if ( ! $data || ! post_type_exists( 'sam_modell' ) || ! function_exists( 'sam_ensure_private_dir' ) ) {
	echo "IMPORT katkestatud: andmed voi modellide moodul puudub\n";
	return;
}
$n = 0; $skipped = 0; $photos = 0; $files = 0;
foreach ( $data['models'] as $m ) {
	$old = (int) $m['id'];
	$exists = get_posts( array( 'post_type' => 'sam_modell', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_sam_import_src', 'meta_value' => $old ) );
	if ( $exists ) { $skipped++; continue; }
	$id = wp_insert_post( wp_slash( array(
		'post_type' => 'sam_modell', 'post_title' => $m['title'], 'post_status' => $m['status'],
		'post_date' => $m['date'], 'post_date_gmt' => $m['date_gmt'],
	) ), true );
	if ( is_wp_error( $id ) ) { echo 'VIGA ' . $old . ': ' . $id->get_error_message() . "\n"; continue; }
	foreach ( $m['meta'] as $k => $v ) {
		if ( '_sam_photos' === $k && is_array( $v ) ) {
			foreach ( $v as $key => $e ) { if ( is_array( $e ) ) { $v[ $key ]['by'] = 0; } }
			$photos += count( $v );
		}
		update_post_meta( $id, $k, is_string( $v ) ? wp_slash( $v ) : $v );
	}
	update_post_meta( $id, '_sam_import_src', $old );
	foreach ( $m['terms'] as $tax => $names ) {
		$ids = array();
		foreach ( $names as $name ) {
			$t = get_term_by( 'name', $name, $tax );
			if ( ! $t ) { $r = wp_insert_term( $name, $tax ); $tid = is_wp_error( $r ) ? 0 : (int) $r['term_id']; }
			else { $tid = (int) $t->term_id; }
			if ( $tid ) { $ids[] = $tid; }
		}
		wp_set_object_terms( $id, $ids, $tax );
	}
	$src = $data['src_dir'] . '/' . $old;
	if ( is_dir( $src ) ) {
		$dst = sam_ensure_private_dir( (string) (int) $id );
		foreach ( (array) glob( $src . '/*.jpg' ) as $f ) {
			if ( copy( $f, $dst . '/' . basename( $f ) ) ) { $files++; }
		}
	}
	global $wpdb;
	$wpdb->update( $wpdb->posts, array( 'post_modified' => $m['modified'], 'post_modified_gmt' => $m['modified_gmt'] ), array( 'ID' => $id ) );
	$n++;
}
$total = wp_count_posts( 'sam_modell' );
echo "IMPORT lisatud: $n, vahele jaetud: $skipped, pildikirjeid: $photos, pildifaile: $files, kokku uues: " . array_sum( (array) $total ) . "\n";
