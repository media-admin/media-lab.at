<?php
/**
 * Leistungen und Referenzen: Zuordnung über die Leistungs-Kategorien (service_category).
 *
 * Eine Leistungsseite (CPT "service") zeigt die freigegebenen Projekte, die in den
 * Begriffen der Leistungs-Kategorien liegen, die ihr zugeordnet sind:
 *  1. Begriffe, bei denen das Feld "Leistungsseite" (leistung_seite) auf diese Seite zeigt,
 *  2. sonst der Begriff, dessen Slug dem Slug der Leistung entspricht.
 * Die Projekt-Kategorien (project_category) waren nur ein Spiegel davon und sind im Backend
 * ausgeblendet; ihre Daten bleiben erhalten.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'register_taxonomy_args', function ( array $args, string $taxonomy ): array {
    if ( 'project_category' !== $taxonomy ) {
        return $args;
    }
    $args['show_ui']            = false;
    $args['show_in_menu']       = false;
    $args['show_in_nav_menus']  = false;
    $args['show_admin_column']  = false;
    $args['show_in_quick_edit'] = false;
    $args['show_tagcloud']      = false;
    return $args;
}, 99, 2 );

// Der Agency Core fügt der Projektliste eine Spalte "Categories" (project_category) hinzu; hier
// tragen Projekte dort keine Begriffe mehr (die Zuordnung läuft über die Leistungs-Kategorien).
add_filter( 'manage_project_posts_columns', function ( array $columns ): array {
    unset( $columns['taxonomy-project_category'] );
    return $columns;
}, 99 );

/**
 * Slugs der Leistungs-Kategorien, die zu einer Leistungsseite gehören.
 *
 * @return string[]
 */
function medialab_get_leistung_slugs( int $service_id ): array {
    if ( $service_id <= 0 ) {
        return array();
    }
    $terms = get_terms( array(
        'taxonomy'   => 'service_category',
        'hide_empty' => false,
        'meta_query' => array( array( 'key' => 'leistung_seite', 'value' => (string) $service_id ) ),
    ) );
    $slugs = array();
    if ( is_array( $terms ) ) {
        foreach ( $terms as $term ) {
            $slugs[] = (string) $term->slug;
        }
    }
    if ( ! $slugs ) {
        $term = get_term_by( 'slug', (string) get_post_field( 'post_name', $service_id ), 'service_category' );
        if ( $term && ! is_wp_error( $term ) ) {
            $slugs[] = (string) $term->slug;
        }
    }
    return $slugs;
}

/**
 * Freigegebene Projekte einer Leistungsseite (Reihenfolge wie auf der Referenzen-Seite).
 *
 * @return WP_Post[]
 */
function medialab_get_leistung_projekte( int $service_id ): array {
    $slugs = medialab_get_leistung_slugs( $service_id );
    if ( ! $slugs || ! function_exists( 'medialab_get_referenz_projekte' ) ) {
        return array();
    }
    $ids = array_map( 'intval', wp_list_pluck( medialab_get_referenz_projekte( array( 'service' => $slugs ) ), 'id' ) );
    if ( ! $ids ) {
        return array();
    }
    return get_posts( array(
        'post_type'      => 'project',
        'post_status'    => 'publish',
        'post__in'       => $ids,
        'orderby'        => 'post__in',
        'posts_per_page' => -1,
        'no_found_rows'  => true,
    ) );
}
