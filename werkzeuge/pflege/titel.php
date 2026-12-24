<?php
/**
 * Übernimmt Seitentitel und alte Adressen nach SEOPress. Aufruf über pflege.mjs.
 * Eingabe: seiten { "<pfad>": { "titel": "…", "felder": { "<meta-key>": "…" } } }, weiterleitungen { "/alt/": "/neu/" }.
 * Vorhandene Angaben bleiben. Hält danach den heutigen Stand aller Seiten, Templates und Komponenten als Revision fest.
 */

defined( 'ABSPATH' ) || exit;

$pf_ein = (array) json_decode( (string) base64_decode( (string) ( $args[0] ?? '' ) ), true );
$pf_tun = ! empty( $pf_ein['ausfuehren'] );
wp_set_current_user( (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 ) );

// „MB Revision“ von Meta Box verhindert, dass beim Speichern in Etch Revisionen entstehen.
$pf_aio = get_option( 'meta_box_aio' );
if ( is_array( $pf_aio ) && in_array( 'mb-revision', (array) ( $pf_aio['extensions'] ?? array() ), true ) ) {
	if ( $pf_tun ) {
		$pf_aio['extensions'] = array_values( array_diff( $pf_aio['extensions'], array( 'mb-revision' ) ) );
		update_option( 'meta_box_aio', $pf_aio );
	}
	echo 'Meta Box „MB Revision“: ', $pf_tun ? 'ausgeschaltet' : 'würde ausgeschaltet', " (vorher prüfen, dass keine Feldgruppe Revisionen nutzt)\n";
}

foreach ( (array) ( $pf_ein['seiten'] ?? array() ) as $pf_pfad => $pf_x ) {
	$pf_p = get_page_by_path( $pf_pfad );
	if ( ! $pf_p ) {
		echo "FEHLT: Seite $pf_pfad\n";
		continue;
	}
	$pf_felder = (array) ( $pf_x['felder'] ?? array() );
	if ( '' !== (string) ( $pf_x['titel'] ?? '' ) ) {
		$pf_felder['_seopress_titles_title'] = $pf_x['titel'];
	}
	foreach ( $pf_felder as $pf_key => $pf_wert ) {
		$pf_ist = (string) get_post_meta( $pf_p->ID, $pf_key, true );
		if ( '' === $pf_ist && $pf_tun ) {
			update_post_meta( $pf_p->ID, $pf_key, wp_slash( $pf_wert ) );
		}
		echo "$pf_pfad, $pf_key: ", '' !== $pf_ist ? "bleibt „{$pf_ist}“" : ( $pf_tun ? 'gesetzt' : 'würde gesetzt' ) . " „{$pf_wert}“", "\n";
	}
}

$pf_da = array();
foreach ( get_posts( array( 'post_type' => 'seopress_404', 'post_status' => 'any', 'posts_per_page' => -1 ) ) as $pf_p ) {
	if ( '' !== (string) get_post_meta( $pf_p->ID, '_seopress_redirections_type', true ) ) {
		$pf_da[ trim( $pf_p->post_title, '/' ) ] = true;
	}
}
foreach ( (array) ( $pf_ein['weiterleitungen'] ?? array() ) as $pf_von => $pf_nach ) {
	if ( isset( $pf_da[ trim( $pf_von, '/' ) ] ) || ! $pf_tun ) {
		echo "$pf_von → $pf_nach: ", isset( $pf_da[ trim( $pf_von, '/' ) ] ) ? 'vorhanden, bleibt' : 'würde angelegt', "\n";
		continue;
	}
	// Über die Schnittstelle von SEOPress, damit die Einträge genauso aussehen wie von Hand angelegte.
	$pf_anfrage = new WP_REST_Request( 'POST', '/seopress/v1/redirections' );
	$pf_anfrage->set_header( 'content-type', 'application/json' );
	$pf_anfrage->set_body( wp_json_encode( array( 'origin' => $pf_von, 'destination' => home_url( $pf_nach ), 'type' => '301', 'enabled' => true, 'param' => 'without_param' ) ) );
	$pf_antwort = rest_do_request( $pf_anfrage );
	echo "$pf_von → $pf_nach: ", $pf_antwort->is_error() ? 'FEHLER ' . $pf_antwort->as_error()->get_error_message() : 'angelegt', "\n";
}

if ( $pf_tun ) {
	// Mit dem noch geladenen „MB Revision“ entstehen keine Revisionen, dann hilft ein zweiter Aufruf.
	$pf_n = 0;
	foreach ( get_posts( array( 'post_type' => array( 'page', 'wp_template', 'wp_block' ), 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $pf_id ) {
		$pf_n += is_int( wp_save_post_revision( $pf_id ) ) ? 1 : 0;
	}
	echo "Ausgangsstand als Revision gesichert: $pf_n (nach dem Ausschalten von „MB Revision“ ein zweites Mal aufrufen)\n";
}
