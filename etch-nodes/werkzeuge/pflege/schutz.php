<?php
/**
 * Stellt die Härtung vom Snippet auf das Plugin Bausteine Schutz um. Aufruf über pflege.mjs.
 * Eingabe: snippet (Titel in WPCodeBox), marker (.htaccess-Block des Snippets), rest_offen, pfade_gesperrt (kommen dazu).
 * Reihenfolge: erst steht der Schutz des Plugins, dann geht das Snippet aus. Es bleibt in WPCodeBox liegen.
 */

defined( 'ABSPATH' ) || exit;

$pf_ein = (array) json_decode( (string) base64_decode( (string) ( $args[0] ?? '' ) ), true );
$pf_tun = ! empty( $pf_ein['ausfuehren'] );
$pf_s   = (array) ( $pf_ein['schutz'] ?? array() );
wp_set_current_user( (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 ) );
if ( ! function_exists( 'bschutz_e' ) || ! function_exists( 'bschutz_speichern' ) || ! function_exists( 'bschutz_htaccess_schreiben' ) ) {
	echo "Abbruch: Bausteine Schutz ist nicht aktiv, das Snippet bleibt eingeschaltet.\n";
	return;
}

foreach ( array( 'rest_offen', 'pfade_gesperrt' ) as $pf_k ) {
	$pf_ist  = (array) bschutz_e( $pf_k );
	$pf_dazu = array_values( array_diff( (array) ( $pf_s[ $pf_k ] ?? array() ), $pf_ist ) );
	if ( $pf_dazu && $pf_tun ) {
		bschutz_speichern( array( $pf_k => array_merge( $pf_ist, $pf_dazu ) ) );
	}
	echo "$pf_k: ", implode( ', ', $pf_ist ) ?: '–', $pf_dazu ? ( $pf_tun ? ' | ergänzt: ' : ' | würde ergänzt: ' ) . implode( ', ', $pf_dazu ) : '', "\n";
}
if ( $pf_tun && ! bschutz_htaccess_schreiben( true ) ) {
	echo "Abbruch: Der Block „Bausteine-Schutz“ ließ sich nicht in die .htaccess schreiben, das Snippet bleibt eingeschaltet.\n";
	return;
}

global $wpdb;
$pf_titel = (string) ( $pf_s['snippet'] ?? '' );
$pf_liste = '' === $pf_titel ? array() : $wpdb->get_results( $wpdb->prepare( "SELECT id, enabled FROM {$wpdb->prefix}wpcb_snippets WHERE title = %s", $pf_titel ) );
if ( ! $pf_liste ) {
	echo "Snippet „{$pf_titel}“: nicht gefunden, nichts auszuschalten\n";
}
$pf_aus = true;
foreach ( $pf_liste as $pf_x ) {
	if ( ! $pf_x->enabled || ! $pf_tun ) {
		echo "Snippet „{$pf_titel}“: ", $pf_x->enabled ? 'würde ausgeschaltet' : 'ist aus', "\n";
		continue;
	}
	// Freigabe des Werkzeugs nur für diesen Aufruf, in der Datenbank ändert sich nichts.
	add_filter( 'pre_option_wpcb_mcp_allowed_tools', static fn() => array( 'wpcodebox_disable_snippet' ) );
	$pf_f   = function_exists( 'wp_get_ability' ) ? wp_get_ability( 'wpcodebox/disable-snippet' ) : null;
	$pf_r   = $pf_f ? $pf_f->execute( array( 'id' => (int) $pf_x->id ) ) : new WP_Error( 'fehlt', 'Funktion von WPCodeBox fehlt' );
	$pf_aus = $pf_aus && ! is_wp_error( $pf_r );
	echo "Snippet „{$pf_titel}“: ", is_wp_error( $pf_r ) ? 'FEHLER ' . $pf_r->get_error_message() . ' – in WPCodeBox von Hand ausschalten, dann erneut aufrufen' : 'ausgeschaltet', "\n";
}

$pf_marker = (string) ( $pf_s['marker'] ?? '' );
$pf_datei  = ABSPATH . '.htaccess';
if ( '' !== $pf_marker && 'Bausteine-Schutz' !== $pf_marker && $pf_aus && is_file( $pf_datei ) ) {
	$pf_q   = preg_quote( $pf_marker, '/' );
	$pf_alt = (string) file_get_contents( $pf_datei );
	$pf_neu = preg_replace( "/\\R?# BEGIN $pf_q\\R.*?# END $pf_q(?=\\R|\$)/s", '', $pf_alt );
	if ( is_string( $pf_neu ) && $pf_neu !== $pf_alt ) {
		if ( $pf_tun ) {
			file_put_contents( $pf_datei, $pf_neu );
		}
		echo "Block „{$pf_marker}“ in der .htaccess: ", $pf_tun ? 'entfernt' : 'würde entfernt', "\n";
	}
}
