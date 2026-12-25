<?php
/**
 * Liest die Felddefinitionen aus wp-content/<prefix>/metabox/ in den Meta-Box-Builder ein. Aufruf über pflege.mjs.
 * Nur neue und neuere Dateien; was im Builder neuer ist, bleibt und wird gemeldet. Gespeicherte Werte sind nicht betroffen.
 */

defined( 'ABSPATH' ) || exit;

$pf_ein = (array) json_decode( (string) base64_decode( (string) ( $args[0] ?? '' ) ), true );
if ( ! class_exists( '\MBB\LocalJson' ) || ! \MBB\LocalJson::is_enabled() ) {
	echo "Abbruch: Meta Box findet keinen beschreibbaren Ordner wp-content/{$pf_ein['prefix']}/metabox (Filter mb_json_paths gesetzt? Rechte?).\n";
	return;
}
\MBB\JsonService::clear_cache();
// Beitragstypen und Taxonomien kann Meta Box nicht aus Dateien laden; sie abzufragen bricht ab, sobald dort einer angelegt ist.
foreach ( array( 'mb-settings-page', 'meta-box' ) as $pf_typ ) {
	$pf_neu = array();
	foreach ( \MBB\JsonService::get_json( array( 'post_type' => $pf_typ ) ) as $pf_x ) {
		if ( $pf_x['is_newer'] > 0 ) {
			$pf_neu[] = $pf_x;
		}
		echo $pf_x['id'], ': ', array( -1 => 'im Builder neuer, bleibt', 0 => 'gleich', 1 => empty( $pf_ein['ausfuehren'] ) ? 'würde eingelesen' : 'eingelesen' )[ $pf_x['is_newer'] ], "\n";
	}
	if ( $pf_neu && ! empty( $pf_ein['ausfuehren'] ) ) {
		\MBB\LocalJson::import_many( $pf_neu );
	}
}
