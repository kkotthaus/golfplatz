<?php
/**
 * Gibt alle in WordPress gepflegten Inhalte als JSON aus: { "<Datei>": "<Inhalt>" }. Nur lesend.
 * Aufruf über pflege.mjs (Standardeingabe, daher ohne __DIR__). Keine Zugangsdaten, keine Lizenzschlüssel, keine Formulareinträge.
 * Nicht enthalten: Beiträge und eigene Beitragstypen, Mediathek, Einstellungsseiten – dafür gibt es die Datenbank-Sicherung.
 */

defined( 'ABSPATH' ) || exit;

ini_set( 'serialize_precision', '-1' ); // Kommazahlen überall gleich schreiben (0.053), sonst unterscheiden sich lokal und live

$pf_ein      = (array) json_decode( (string) base64_decode( (string) ( $args[0] ?? '' ) ), true );
$pf_json    = fn( $x ) => wp_json_encode( $x, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n";
$pf_markup  = fn( $p ) => trim( str_replace( "\r\n", "\n", $p->post_content ) ) . "\n";
$pf_dateien = array();
$pf_liste   = array();
$pf_inhalte = '';

foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $pf_p ) {
	$pf_pfad                                    = get_page_uri( $pf_p ) ?: "entwurf-$pf_p->ID";
	$pf_dateien[ "seiten/$pf_pfad.html" ]      = $pf_markup( $pf_p );
	$pf_inhalte                                .= $pf_p->post_content;
	$pf_liste['seiten'][ $pf_pfad ]            = array(
		'id'                 => $pf_p->ID,
		'titel'              => $pf_p->post_title,
		'status'             => $pf_p->post_status,
		'reihenfolge'        => $pf_p->menu_order,
		'auszug'             => $pf_p->post_excerpt,
		'seopress_titel'     => (string) get_post_meta( $pf_p->ID, '_seopress_titles_title', true ),
		'seopress_beschreibung' => (string) get_post_meta( $pf_p->ID, '_seopress_titles_desc', true ),
		'felder'             => array_filter( array_map( fn( $k ) => (string) get_post_meta( $pf_p->ID, $k, true ), array_combine( (array) ( $pf_ein['seitenfelder'] ?? array() ), (array) ( $pf_ein['seitenfelder'] ?? array() ) ) ) ),
	);
}
foreach ( get_posts( array( 'post_type' => 'wp_template', 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'name', 'order' => 'ASC' ) ) as $pf_p ) {
	$pf_dateien[ "templates/$pf_p->post_name.html" ] = $pf_markup( $pf_p );
	$pf_liste['templates'][ $pf_p->post_name ]       = array( 'id' => $pf_p->ID, 'titel' => $pf_p->post_title );
	$pf_inhalte                                      .= $pf_p->post_content;
}
// Eigene Komponenten (ohne die aus OhMyEtch und EtchMegaMenuPro, die bringen ihre Plugins mit)
foreach ( get_posts( array( 'post_type' => 'wp_block', 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $pf_p ) {
	$pf_key = (string) get_post_meta( $pf_p->ID, 'etch_component_html_key', true );
	if ( '' === $pf_key || preg_match( '/' . str_replace( '/', '\/', (string) ( $pf_ein['ohne'] ?? '^(Ome|Dwc|Mega)' ) ) . '/i', $pf_key ) ) {
		continue;
	}
	$pf_dateien[ "komponenten/$pf_key.html" ] = $pf_markup( $pf_p );
	$pf_liste['komponenten'][ $pf_key ]       = array( 'id' => $pf_p->ID, 'name' => $pf_p->post_title, 'eigenschaften' => get_post_meta( $pf_p->ID, 'etch_component_properties', true ) );
	$pf_inhalte                               .= $pf_p->post_content;
}
foreach ( (array) get_option( 'etch_global_stylesheets', array() ) as $pf_x ) {
	if ( 'DWC Mega Menu' !== $pf_x['name'] && '' !== trim( $pf_x['css'] ) ) {
		$pf_dateien[ 'stylesheets/' . sanitize_title( $pf_x['name'] ) . '.css' ] = trim( str_replace( "\r\n", "\n", $pf_x['css'] ) ) . "\n";
	}
}
// Stile aus dem Etch-Editor, auf die der Inhalt verweist
$pf_stile = array_filter( (array) get_option( 'etch_styles', array() ), fn( $k ) => str_contains( $pf_inhalte, '"' . $k . '"' ), ARRAY_FILTER_USE_KEY );
$pf_dateien['stylesheets/etch-stile.json'] = $pf_json( (object) $pf_stile );

$pf_dateien['loops.json'] = $pf_json( (object) get_option( 'etch_loops', array() ) );

$pf_acss = class_exists( '\Automatic_CSS\API' ) ? (array) \Automatic_CSS\API::get_settings() : array();
$pf_acss = array_filter( $pf_acss, fn( $w, $k ) => '' !== $w && null !== $w && ! preg_match( '/licen[sc]e|secret|password|api-?key/i', (string) $k ), ARRAY_FILTER_USE_BOTH );
ksort( $pf_acss );
$pf_dateien['acss.json'] = $pf_json( $pf_acss );

$pf_um = array();
foreach ( get_posts( array( 'post_type' => 'seopress_404', 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) as $pf_p ) {
	$pf_typ = (string) get_post_meta( $pf_p->ID, '_seopress_redirections_type', true );
	if ( '' !== $pf_typ ) {
		$pf_um[] = array(
			'von'     => $pf_p->post_title,
			'nach'    => (string) wp_make_link_relative( (string) get_post_meta( $pf_p->ID, '_seopress_redirections_value', true ) ),
			'typ'     => $pf_typ,
			'aktiv'   => 'yes' === get_post_meta( $pf_p->ID, '_seopress_redirections_enabled', true ),
			'parameter' => (string) get_post_meta( $pf_p->ID, '_seopress_redirections_param', true ),
		);
	}
}
// Formulare aus WS Form (Aufbau, Empfänger, Texte – ohne die Anfragen)
if ( class_exists( 'WS_Form_Form' ) ) {
	global $wpdb;
	foreach ( $wpdb->get_results( "SELECT id, label FROM {$wpdb->prefix}wsf_form WHERE status = 'publish' ORDER BY id" ) as $pf_x ) {
		$pf_ws     = new WS_Form_Form();
		$pf_ws->id = (int) $pf_x->id;
		$pf_o      = $pf_ws->db_read( true, true, false, false, true );
		foreach ( array_keys( get_object_vars( $pf_o ) ) as $pf_k ) {
			if ( str_starts_with( $pf_k, 'count_' ) ) {
				unset( $pf_o->$pf_k ); // Zähler ändern sich mit jedem Besuch
			}
		}
		$pf_dateien[ 'formulare/' . sanitize_title( $pf_x->label ) . '.json' ] = $pf_json( $pf_o );
	}
}
$pf_dateien['weiterleitungen.json'] = $pf_json( $pf_um );
$pf_dateien['uebersicht.json']      = $pf_json( $pf_liste );
echo "\n@@PFLEGE@@", wp_json_encode( $pf_dateien ), "@@ENDE@@\n";
