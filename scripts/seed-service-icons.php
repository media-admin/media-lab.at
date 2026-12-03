<?php
/**
 * Einmalig: belegt das Feld "Icon" (service_icon) der Leistungen vor.
 *
 * Aufruf im Ordner at.media-lab/cms:
 *   wp eval-file ../scripts/seed-service-icons.php          (Vorschau, speichert nichts)
 *   wp eval-file ../scripts/seed-service-icons.php apply    (speichert)
 *
 * Zuordnung über Stichwörter in Titel und Slug. Bereits gesetzte Felder bleiben
 * unverändert, Leistungen ohne Treffer ebenfalls (Icon dann im Editor wählen).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$apply = isset( $args ) && in_array( 'apply', (array) $args, true );

// Stichwort (in sanitize_title-Schreibweise) => Icon-Name im Ordner assets/src/images/icons.
$map = [
    'newsletter'    => 'mail',
    'website'       => 'websites',
    'onlineshop'    => 'onlineshop',
    'wartung'       => 'wartung',
    'branding'      => 'branding-design',
    'marketing'     => 'marketing',
    'druck'         => 'print',
    'werbemittel'   => 'werbemittel-textilien',
    'aussenwerbung' => 'aussenwerbung',
    'messe'         => 'messe-event',
];

$dir   = get_template_directory() . '/assets/src/images/icons/';
$posts = get_posts( [
    'post_type'      => 'service',
    'post_status'    => [ 'publish', 'draft', 'pending', 'private' ],
    'posts_per_page' => -1,
    'orderby'        => [ 'menu_order' => 'ASC', 'title' => 'ASC' ],
    'no_found_rows'  => true,
] );

WP_CLI::log( $apply ? 'Modus: speichern' : 'Modus: Vorschau (zum Speichern "apply" anhängen)' );

$set = 0;
foreach ( $posts as $p ) {
    $haystack = sanitize_title( $p->post_title ) . ' ' . $p->post_name;
    $icon     = '';
    foreach ( $map as $needle => $name ) {
        if ( false !== strpos( $haystack, $needle ) ) {
            $icon = $name;
            break;
        }
    }

    $current = function_exists( 'get_field' ) ? (string) get_field( 'service_icon', $p->ID ) : '';
    $label   = sprintf( '#%d %s (%s)', $p->ID, $p->post_title, $p->post_name );

    if ( '' !== $current ) {
        WP_CLI::log( sprintf( 'übersprungen  %-60s Feld bereits gesetzt: %s', $label, $current ) );
        continue;
    }
    if ( '' === $icon || ! is_readable( $dir . $icon . '.svg' ) ) {
        WP_CLI::log( sprintf( 'kein Treffer  %-60s Icon im Editor wählen', $label ) );
        continue;
    }

    WP_CLI::log( sprintf( '%-13s %-60s noun:%s', $apply ? 'gesetzt' : 'würde setzen', $label, $icon ) );
    if ( $apply ) {
        update_field( 'field_ml_service_icon', 'noun:' . $icon, $p->ID );
        $set++;
    }
}

WP_CLI::success( $apply ? $set . ' Leistung(en) aktualisiert.' : 'Vorschau beendet, nichts gespeichert.' );
