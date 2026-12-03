<?php
/**
 * Kacheln (Agency Core, medialab/tile) aus den Leistungen befüllen
 *
 * Eine Kachel gehört zu einer Leistung (CPT "service"), wenn
 *   1. ihr Link (Feld "Link") auf die Leistungsseite zeigt, oder
 *   2. ihr Titel genau dem Titel einer Leistung entspricht (Groß-/Kleinschreibung egal).
 *
 * Dann gilt für leere Felder der Kachel:
 *   - Icon  leer  → Icon der Leistung (Feld "Icon" an der Leistung, siehe service-icons.php)
 *   - Titel leer  → Titel der Leistung   (nur bei Zuordnung über den Link)
 *   - Text  leer  → Textauszug der Leistung (nur bei Zuordnung über den Link, nur wenn vorhanden)
 *
 * Was in der Kachel selbst eingetragen ist ("Eigenes Icon", Titel, Text), hat immer
 * Vorrang und bleibt unverändert. Der Button-Text bleibt immer der Kachel.
 * Wirkt nur auf der Website (Ausgabe); im Editor bleibt die Kachel wie eingetragen.
 * Der Agency Core bleibt unverändert (Filter render_block_data).
 *
 * Abschalten: add_filter( 'ml_tile_services', '__return_false' );
 *
 * @package custom-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Normalisiert einen Titel für den Vergleich ("Websites &amp; Relaunch" = "websites & relaunch").
 */
function ml_tile_normalize_title( string $title ): string {
    $title = html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES, 'UTF-8' );
    $title = trim( (string) preg_replace( '/\s+/u', ' ', $title ) );
    return function_exists( 'mb_strtolower' ) ? mb_strtolower( $title, 'UTF-8' ) : strtolower( $title );
}

/**
 * ID der veröffentlichten Leistung, auf die der Link zeigt, sonst 0.
 */
function ml_tile_service_by_link( string $url ): int {
    $url = trim( $url );
    if ( '' === $url || '#' === $url[0] ) {
        return 0;
    }
    static $cache = [];
    if ( isset( $cache[ $url ] ) ) {
        return $cache[ $url ];
    }

    $id = (int) url_to_postid( $url );
    if ( $id && 'service' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ) {
        return $cache[ $url ] = $id;
    }
    return $cache[ $url ] = 0;
}

/**
 * ID der veröffentlichten Leistung mit genau diesem Titel, sonst 0.
 */
function ml_tile_service_by_title( string $title ): int {
    static $map = null;

    $key = ml_tile_normalize_title( $title );
    if ( '' === $key ) {
        return 0;
    }
    if ( null === $map ) {
        $map = [];
        $ids = get_posts( [
            'post_type'      => 'service',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'orderby'        => [ 'menu_order' => 'ASC', 'ID' => 'ASC' ],
        ] );
        foreach ( $ids as $id ) {
            $name = ml_tile_normalize_title( get_the_title( $id ) );
            if ( '' !== $name && ! isset( $map[ $name ] ) ) {
                $map[ $name ] = (int) $id;
            }
        }
    }
    return $map[ $key ] ?? 0;
}

add_filter( 'render_block_data', function ( $parsed_block ) {
    if ( 'medialab/tile' !== ( $parsed_block['blockName'] ?? '' ) || ! function_exists( 'ml_service_icon_id' ) ) {
        return $parsed_block;
    }
    if ( ! apply_filters( 'ml_tile_services', true ) ) {
        return $parsed_block;
    }

    $attrs = (array) ( $parsed_block['attrs'] ?? [] );
    $icon  = trim( (string) ( $attrs['icon'] ?? '' ) );
    $title = trim( (string) ( $attrs['title'] ?? '' ) );
    $text  = trim( (string) ( $attrs['text'] ?? '' ) );

    // Alles ausgefüllt: nichts zu tun, keine Abfrage.
    if ( '' !== $icon && '' !== $title && '' !== $text ) {
        return $parsed_block;
    }

    $service = ml_tile_service_by_link( (string) ( $attrs['linkUrl'] ?? '' ) );
    $by_link = $service > 0;
    if ( ! $service && '' !== $title ) {
        $service = ml_tile_service_by_title( $title );
    }
    if ( ! $service ) {
        return $parsed_block;
    }

    if ( '' === $icon ) {
        $icon_id = ml_service_icon_id( $service );
        if ( '' !== $icon_id ) {
            $attrs['icon'] = $icon_id;
        }
    }
    if ( $by_link ) {
        if ( '' === $title ) {
            $attrs['title'] = get_the_title( $service );
        }
        if ( '' === $text && has_excerpt( $service ) ) {
            $attrs['text'] = wp_strip_all_tags( get_the_excerpt( $service ) );
        }
    }

    $parsed_block['attrs'] = $attrs;
    return $parsed_block;
} );
