<?php
/**
 * Ordnet die Begriffe der Kategorie "Leistungen" (service_category) ihrer Leistungsseite zu
 * (Inhaltstyp service), damit die Leistungs-Chips auf der Projektseite dorthin führen.
 *
 * Zuordnung: Name des Begriffs = Titel der Leistung (ohne Beachtung von Groß-/Kleinschreibung,
 * ß/ss und HTML-Zeichen), ersatzweise gleicher Slug. Begriffe ohne eindeutige Leistung (zum Beispiel
 * Gruppen wie "Digital") werden nur gemeldet, nicht verändert. Nur veröffentlichte Leistungen.
 *
 * Ohne Argument: Probelauf, es wird nichts geschrieben. Mit "apply": Zuordnung speichern.
 * Mehrfaches Ausführen ist unbedenklich.
 *
 * Aufruf (Ordner at.media-lab/cms):
 *   wp eval-file ../skripte/setze-leistungsseiten.php            (Probelauf)
 *   wp eval-file ../skripte/setze-leistungsseiten.php apply      (speichern)
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$apply = isset( $args ) && in_array( 'apply', (array) $args, true );

$norm = function ( $text ) {
    return mb_convert_case( trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) ) ), MB_CASE_FOLD );
};
$ausgabe = function ( $zeile ) {
    if ( class_exists( 'WP_CLI' ) ) {
        WP_CLI::log( $zeile );
    } else {
        echo $zeile . "\n";
    }
};

$leistungen = get_posts( array(
    'post_type'      => 'service',
    'post_status'    => 'publish',
    'posts_per_page' => -1,
    'orderby'        => 'title',
    'order'          => 'ASC',
) );
$nach_titel = array();
$nach_slug  = array();
foreach ( $leistungen as $l ) {
    $nach_titel[ $norm( $l->post_title ) ][] = $l;
    $nach_slug[ (string) $l->post_name ][]   = $l;
}

$begriffe = get_terms( array( 'taxonomy' => 'service_category', 'hide_empty' => false ) );
if ( is_wp_error( $begriffe ) || ! is_array( $begriffe ) ) {
    $ausgabe( 'Die Kategorie "Leistungen" (service_category) ist nicht verfügbar.' );
    return;
}

$ausgabe( ( $apply ? 'SPEICHERN' : 'PROBELAUF (nichts wird geschrieben)' ) . ': ' . count( $begriffe ) . ' Begriffe, ' . count( $leistungen ) . ' veröffentlichte Leistungen' );

$gesetzt = 0; $unveraendert = 0; $offen = 0;
foreach ( $begriffe as $begriff ) {
    $treffer = $nach_titel[ $norm( $begriff->name ) ] ?? $nach_slug[ (string) $begriff->slug ] ?? array();
    if ( count( $treffer ) !== 1 ) {
        $offen++;
        $ausgabe( sprintf( '  - %s (%s): %s', $begriff->name, $begriff->slug, count( $treffer ) === 0 ? 'keine passende Leistung, nicht verändert' : 'mehrere passende Leistungen, nicht verändert' ) );
        continue;
    }
    $leistung = $treffer[0];
    $aktuell  = (int) get_term_meta( $begriff->term_id, 'leistung_seite', true );
    if ( $aktuell === (int) $leistung->ID ) {
        $unveraendert++;
        $ausgabe( sprintf( '  = %s -> %s (/%s/) bereits gesetzt', $begriff->name, html_entity_decode( $leistung->post_title, ENT_QUOTES, 'UTF-8' ), $leistung->post_name ) );
        continue;
    }
    $gesetzt++;
    $ausgabe( sprintf( '  + %s -> %s (/%s/)%s', $begriff->name, html_entity_decode( $leistung->post_title, ENT_QUOTES, 'UTF-8' ), $leistung->post_name, $aktuell ? ' (bisher ID ' . $aktuell . ')' : '' ) );
    if ( $apply ) {
        update_term_meta( $begriff->term_id, 'leistung_seite', (int) $leistung->ID );
        update_term_meta( $begriff->term_id, '_leistung_seite', 'field_ml_leistung_seite' ); // ACF-Verweis, damit das Feld im Editor gefüllt erscheint
    }
}

$ausgabe( sprintf( 'Ergebnis: %d %s, %d bereits gesetzt, %d ohne eindeutige Leistung.', $gesetzt, $apply ? 'gesetzt' : 'würden gesetzt', $unveraendert, $offen ) );
