<?php
// Ainult loeb. Käivita: wp --path=/home/np6628/public_html/sasipeaakadeemia eval-file sam-export.php
$out = array();
$posts = get_posts( array( 'post_type' => 'sam_modell', 'post_status' => 'any', 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) );
foreach ( $posts as $p ) {
	$meta = array();
	foreach ( get_post_meta( $p->ID ) as $k => $v ) {
		if ( 0 === strpos( $k, '_sam_' ) ) {
			$meta[ $k ] = maybe_unserialize( $v[0] );
		}
	}
	$terms = array();
	foreach ( array( 'sam_sugu', 'sam_juuksed', 'sam_pikkus', 'sam_teenus' ) as $tax ) {
		$t = wp_get_object_terms( $p->ID, $tax, array( 'fields' => 'names' ) );
		$terms[ $tax ] = is_wp_error( $t ) ? array() : array_values( $t );
	}
	$out[] = array(
		'id' => $p->ID, 'title' => $p->post_title, 'status' => $p->post_status,
		'date' => $p->post_date, 'date_gmt' => $p->post_date_gmt,
		'modified' => $p->post_modified, 'modified_gmt' => $p->post_modified_gmt,
		'meta' => $meta, 'terms' => $terms,
	);
}
$u = wp_upload_dir( null, false );
$file = '/home/np6628/sam-export.json';
file_put_contents( $file, wp_json_encode( array( 'src_dir' => trailingslashit( $u['basedir'] ) . 'sam-private', 'models' => $out ) ) );
chmod( $file, 0600 );
echo 'EXPORT modelle: ' . count( $out ) . "\n";
