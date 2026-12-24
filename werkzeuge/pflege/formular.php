<?php
/**
 * Trägt Empfänger und Betreff in die Mail-Aktion eines WS-Form-Formulars ein und die Formular-ID in die Etch-Komponente.
 * Aufruf über pflege.mjs. Eingabe je Formular: id, empfaenger, betreff (mit {name}, {firma} … = Feld mit der Klasse
 * <feldklasse><schlüssel>), feldklasse (Standard <prefix>-kf-), aktion (Name der Mail-Aktion, wenn es mehrere gibt), komponente (Key).
 * Felder, Texte und gespeicherte Anfragen bleiben.
 */

defined( 'ABSPATH' ) || exit;

$pf_ein = (array) json_decode( (string) base64_decode( (string) ( $args[0] ?? '' ) ), true );
$pf_tun = ! empty( $pf_ein['ausfuehren'] );
wp_set_current_user( (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 ) );
if ( ! class_exists( 'WS_Form_Form' ) ) {
	echo "Abbruch: WS Form ist nicht aktiv.\n";
	return;
}

foreach ( (array) $pf_ein['formulare'] as $pf_e ) {
	$pf_ws     = new WS_Form_Form();
	$pf_ws->id = (int) ( $pf_e['id'] ?? 0 );
	try {
		$pf_form = $pf_ws->db_read( true, true );
	} catch ( Exception $pf_x ) {
		$pf_form = null;
	}
	if ( ! is_object( $pf_form ) ) {
		echo "FEHLT: Formular {$pf_ws->id}\n";
		continue;
	}
	$pf_klasse = preg_quote( (string) ( $pf_e['feldklasse'] ?? $pf_ein['prefix'] . '-kf-' ), '/' );
	$pf_felder = array();
	foreach ( $pf_form->groups as $pf_g ) {
		foreach ( $pf_g->sections as $pf_s ) {
			foreach ( $pf_s->fields as $pf_f ) {
				if ( preg_match( "/(?:^|\\s)$pf_klasse([a-z]+)\\b/", (string) ( $pf_f->meta->class_field_wrapper ?? '' ), $pf_m ) ) {
					$pf_felder[ '{' . $pf_m[1] . '}' ] = '#field(' . (int) $pf_f->id . ')';
				}
			}
		}
	}
	$pf_betreff = strtr( (string) ( $pf_e['betreff'] ?? '' ), $pf_felder );
	if ( ! is_email( $pf_e['empfaenger'] ?? '' ) || '' === $pf_betreff || preg_match( '/\{[a-z]+\}/', $pf_betreff ) ) {
		echo "Abbruch bei Formular {$pf_ws->id}: Empfänger ungültig, Betreff leer oder Platzhalter ohne passendes Feld („{$pf_betreff}“, gefunden: ", implode( ' ', array_keys( $pf_felder ) ), ")\n";
		continue;
	}

	$pf_mails = array();
	foreach ( $pf_form->meta->action->groups[0]->rows as $pf_z ) {
		$pf_a = json_decode( $pf_z->data[1], true );
		if ( 'email' === ( $pf_a['id'] ?? '' ) && ( ! isset( $pf_e['aktion'] ) || $pf_e['aktion'] === $pf_z->data[0] ) ) {
			$pf_mails[] = $pf_z;
		}
	}
	if ( 1 !== count( $pf_mails ) ) {
		echo "Abbruch bei Formular {$pf_ws->id}: ", count( $pf_mails ), " passende Mail-Aktionen, genau eine wird gebraucht („aktion“ angeben)\n";
		continue;
	}
	$pf_a   = json_decode( $pf_mails[0]->data[1], true );
	$pf_alt = array( implode( ', ', array_column( (array) $pf_a['meta']['action_email_to'], 'action_email_email' ) ), $pf_a['meta']['action_email_subject'] );
	if ( array( $pf_e['empfaenger'], $pf_betreff ) === $pf_alt ) {
		echo "Formular {$pf_ws->id}: Empfänger und Betreff stimmen schon\n";
	} else {
		echo "Formular {$pf_ws->id}: {$pf_alt[0]} | {$pf_alt[1]}\n  → {$pf_e['empfaenger']} | $pf_betreff\n";
		if ( $pf_tun ) {
			$pf_a['meta']['action_email_to']      = array( array( 'action_email_email' => $pf_e['empfaenger'], 'action_email_name' => '' ) );
			$pf_a['meta']['action_email_subject'] = $pf_betreff;
			$pf_mails[0]->data[1]                 = wp_json_encode( $pf_a );
			$pf_meta                              = new WS_Form_Meta();
			$pf_meta->object                      = 'form';
			$pf_meta->parent_id                   = $pf_ws->id;
			$pf_meta->db_update_from_array( array( 'action' => $pf_form->meta->action ) );
			$pf_ws->db_checksum();
			$pf_ws->db_publish();
			echo "  eingetragen und veröffentlicht\n";
		}
	}

	if ( empty( $pf_e['komponente'] ) ) {
		continue;
	}
	$pf_da = get_posts( array( 'post_type' => 'wp_block', 'post_status' => 'publish', 'posts_per_page' => -1, 'meta_key' => 'etch_component_html_key', 'meta_value' => $pf_e['komponente'] ) );
	if ( ! $pf_da ) {
		echo "FEHLT: Komponente {$pf_e['komponente']}\n";
	}
	foreach ( $pf_da as $pf_p ) {
		$pf_neu = preg_replace( '/(<!-- wp:wsf-block\/form-add \{[^}]*"form_id":")[^"]*(")/', '${1}' . $pf_ws->id . '$2', $pf_p->post_content, -1, $pf_n );
		if ( $pf_n && $pf_neu !== $pf_p->post_content && $pf_tun ) {
			wp_update_post( array( 'ID' => $pf_p->ID, 'post_content' => wp_slash( $pf_neu ) ) );
		}
		echo "Komponente {$pf_e['komponente']} #$pf_p->ID: ", ! $pf_n ? 'kein Block von WS Form gefunden' : ( $pf_neu === $pf_p->post_content ? 'Formular-ID stimmt' : ( $pf_tun ? 'Formular-ID eingetragen' : 'Formular-ID würde eingetragen' ) ), "\n";
	}
}
