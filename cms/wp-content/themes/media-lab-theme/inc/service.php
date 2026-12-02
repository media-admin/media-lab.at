<?php
/**
 * Leistungsseiten (CPT "service"): Helfer für single-service.php
 *
 * - ml_service_cta()        Button-Text/-Ziel mit Fallback
 * - ml_service_cta2()       optionaler zweiter Kopf-Button (leer = kein Button)
 * - ml_service_closing_cta() Abschluss-Button (leer = gemeinsamer Button)
 * - ml_service_features()   Leistungsliste (eine pro Zeile) → Array
 * - ml_service_faq_items()  FAQ aus dem CPT "faq" (Kategorien), auch als
 *                           FAQ-Schema für media-lab-seo (Filter
 *                           mlt_schema_faq_items; das Plugin liest sonst nur
 *                           den Beitragsinhalt).
 *
 * @package custom-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Button-Daten der Leistungsseite.
 *
 * @return array{label:string,url:string,target:string}
 */
function ml_service_cta( $post_id = null ): array {
    $post_id = $post_id ?: get_the_ID();
    $label   = function_exists( 'get_field' ) ? trim( (string) get_field( 'cta_label', $post_id ) ) : '';
    $link    = function_exists( 'get_field' ) ? get_field( 'cta_link', $post_id ) : null;

    return [
        'label'  => $label !== '' ? $label : __( 'Projekt besprechen', 'custom-theme' ),
        'url'    => ! empty( $link['url'] ) ? $link['url'] : home_url( '/kontakt/' ),
        'target' => ! empty( $link['target'] ) ? $link['target'] : '_self',
    ];
}

/**
 * Optionaler zweiter Button im Kopfbereich (Felder cta2_label, cta2_link).
 * Ohne Button-Text wird kein zweiter Button ausgegeben. Ohne Ziel gilt /kontakt/;
 * für einen Sprung zum Ablauf als Ziel #ablauf eintragen.
 *
 * @return array{label:string,url:string,target:string}|null
 */
function ml_service_cta2( $post_id = null ): ?array {
    $post_id = $post_id ?: get_the_ID();
    if ( ! function_exists( 'get_field' ) ) {
        return null;
    }
    $label = trim( (string) get_field( 'cta2_label', $post_id ) );
    if ( '' === $label ) {
        return null;
    }
    $link = get_field( 'cta2_link', $post_id );

    return [
        'label'  => $label,
        'url'    => ! empty( $link['url'] ) ? $link['url'] : home_url( '/kontakt/' ),
        'target' => ! empty( $link['target'] ) ? $link['target'] : '_self',
    ];
}

/**
 * Button im Abschluss (Felder closing_cta_label, closing_cta_link).
 * Jedes leere Feld fällt auf den gemeinsamen Button (ml_service_cta) zurück.
 *
 * @return array{label:string,url:string,target:string}
 */
function ml_service_closing_cta( $post_id = null ): array {
    $post_id = $post_id ?: get_the_ID();
    $cta     = ml_service_cta( $post_id );
    if ( ! function_exists( 'get_field' ) ) {
        return $cta;
    }
    $label = trim( (string) get_field( 'closing_cta_label', $post_id ) );
    $link  = get_field( 'closing_cta_link', $post_id );

    return [
        'label'  => '' !== $label ? $label : $cta['label'],
        'url'    => ! empty( $link['url'] ) ? $link['url'] : $cta['url'],
        'target' => ! empty( $link['target'] ) ? $link['target'] : ( ! empty( $link['url'] ) ? '_self' : $cta['target'] ),
    ];
}

/**
 * Textarea "eine Leistung pro Zeile" → bereinigtes Array.
 */
function ml_service_features( $text ): array {
    $lines = preg_split( '/\R/', (string) $text );
    return array_values( array_filter( array_map( 'trim', $lines ), 'strlen' ) );
}

/**
 * Einträge eines CPT, die einer Leistung über Kategorien zugeordnet sind.
 *
 * Voraussetzung: Beitragstyp und Kategorie sind registriert (Plugin media-lab-project-starter;
 * Testimonials: testimonial_category). Fehlt eines davon, bleibt der Abschnitt leer.
 *
 * Auswahl: Kategorien aus dem ACF-Feld $field; leer = Kategorie, deren Slug dem
 * Slug der Leistung entspricht. Reihenfolge: Feld "display_order" (falls vorhanden),
 * Menüreihenfolge, Datum. Einträge in mehreren Kategorien erscheinen nur einmal.
 * Ist die Leistung noch nicht veröffentlicht, werden auch Entwürfe gezeigt (Vorschau).
 *
 * @return WP_Post[]
 */
function ml_service_cpt_posts( string $post_type, string $taxonomy, string $field, $post_id = null ): array {
    $post_id = $post_id ?: get_the_ID();
    if ( ! $post_id || ! post_type_exists( $post_type ) || ! taxonomy_exists( $taxonomy ) ) {
        return [];
    }

    $terms = function_exists( 'get_field' ) ? get_field( $field, $post_id ) : [];
    $terms = array_filter( array_map( 'intval', (array) $terms ) );

    if ( ! $terms ) {
        $fallback = get_term_by( 'slug', get_post_field( 'post_name', $post_id ), $taxonomy );
        if ( $fallback && ! is_wp_error( $fallback ) ) {
            $terms = [ (int) $fallback->term_id ];
        }
    }
    if ( ! $terms ) {
        return [];
    }

    $status = 'publish' === get_post_status( $post_id )
        ? 'publish'
        : [ 'publish', 'draft', 'pending', 'private' ];

    $posts = get_posts( [
        'post_type'      => $post_type,
        'post_status'    => $status,
        'posts_per_page' => -1,
        'no_found_rows'  => true,
        'tax_query'      => [ [
            'taxonomy' => $taxonomy,
            'field'    => 'term_id',
            'terms'    => array_values( $terms ),
        ] ],
    ] );

    usort( $posts, static function ( $a, $b ) {
        $oa = (int) get_post_meta( $a->ID, 'display_order', true );
        $ob = (int) get_post_meta( $b->ID, 'display_order', true );
        return [ $oa, $a->menu_order, $a->post_date ] <=> [ $ob, $b->menu_order, $b->post_date ];
    } );

    return $posts;
}

/**
 * Teilt Editor-Inhalt in Einleitung und Karten auf: jede H3 beginnt eine Karte
 * (Titel = H3, Text = alles bis zur nächsten H3). Alles vor der ersten H3 ist die Einleitung.
 * Gibt null zurück, wenn weniger als zwei H3-Abschnitte vorhanden sind (dann normal ausgeben).
 *
 * @param string $html Inhalt aus dem WYSIWYG-Feld.
 * @return array{intro:string,cards:array<int,array{title:string,body:string}>}|null
 */
function ml_service_split_cards( $html ) {
    $html = (string) $html;
    if ( '' === trim( $html ) ) {
        return null;
    }
    $chunks = preg_split( '/(?=<h3\b)/i', $html );
    $intro  = trim( (string) array_shift( $chunks ) );
    $cards  = [];
    foreach ( $chunks as $chunk ) {
        if ( preg_match( '/^<h3[^>]*>(.*?)<\/h3>(.*)$/is', trim( $chunk ), $m ) ) {
            $cards[] = [
                'title' => trim( wp_strip_all_tags( $m[1] ) ),
                'body'  => trim( $m[2] ),
            ];
        }
    }
    return count( $cards ) >= 2 ? [ 'intro' => $intro, 'cards' => $cards ] : null;
}

/**
 * FAQ-Einträge einer Leistung (CPT "faq", Kategorien).
 *
 * @return array<int,array{id:int,question:string,answer:string}>  answer = fertiges HTML
 */
function ml_service_faq_items( $post_id = null ): array {
    $items = [];
    foreach ( ml_service_cpt_posts( 'faq', 'faq_category', 'faq_categories', $post_id ) as $faq ) {
        $answer = function_exists( 'get_field' ) ? (string) get_field( 'answer', $faq->ID ) : '';
        if ( '' === trim( $answer ) ) {
            $answer = (string) $faq->post_content;
        }
        if ( '' === trim( $answer ) ) {
            continue;
        }
        $items[] = [
            'id'       => $faq->ID,
            'question' => get_the_title( $faq ),
            'answer'   => wpautop( $answer ),
        ];
    }
    return $items;
}

/**
 * Referenzen einer Leistung (CPT "project", Kategorien).
 *
 * @return array<int,array{id:int,title:string,client:string,text:string,image:int,url:string}>
 */
function ml_service_reference_items( $post_id = null ): array {
    $items = [];
    // Projekte kommen aus den Leistungs-Kategorien (Plugin media-lab-plugin, inc/leistungen-zuordnung.php).
    $projekte = function_exists( 'medialab_get_leistung_projekte' ) ? medialab_get_leistung_projekte( (int) ( $post_id ?: get_the_ID() ) ) : [];
    foreach ( $projekte as $p ) {
        $client = function_exists( 'get_field' ) ? trim( (string) get_field( 'client', $p->ID ) ) : '';
        $text   = has_excerpt( $p ) ? get_the_excerpt( $p ) : '';
        // Referenzen verlinken auf die Projektseite (single-project.php).
        // Abschalten: add_filter( 'ml_service_link_references', '__return_false' );
        $link   = apply_filters( 'ml_service_link_references', true ) ? get_permalink( $p ) : '';
        $items[] = [
            'id'     => $p->ID,
            'title'  => get_the_title( $p ),
            'client' => $client,
            'text'   => $text,
            'image'  => (int) get_post_thumbnail_id( $p ),
            'url'    => $link,
        ];
    }
    return $items;
}

/**
 * Kundenstimmen einer Leistung (CPT "testimonial", Kategorien).
 *
 * @return array<int,array{id:int,quote:string,name:string,role:string,image:int}>
 */
function ml_service_testimonial_items( $post_id = null ): array {
    $items = [];
    foreach ( ml_service_cpt_posts( 'testimonial', 'testimonial_category', 'testimonials_categories', $post_id ) as $t ) {
        $quote = trim( wp_strip_all_tags( (string) $t->post_content ) );
        if ( '' === $quote ) {
            continue;
        }
        $get   = static function ( $name ) use ( $t ) {
            return function_exists( 'get_field' ) ? trim( (string) get_field( $name, $t->ID ) ) : '';
        };
        $img   = function_exists( 'get_field' ) ? get_field( 'author_image', $t->ID ) : null;
        $role  = implode( ', ', array_filter( [ $get( 'position' ), $get( 'company' ) ] ) );
        $items[] = [
            'id'    => $t->ID,
            'quote' => $quote,
            'name'  => $get( 'author_name' ) ?: get_the_title( $t ),
            'role'  => $role,
            'image' => is_array( $img ) ? (int) ( $img['ID'] ?? 0 ) : (int) $img,
        ];
    }
    return $items;
}

/**
 * FAQ-Items für das Schema (Plugin media-lab-seo).
 */
add_filter( 'mlt_schema_faq_items', function ( $items, $post ) {
    if ( ! $post instanceof WP_Post || 'service' !== $post->post_type ) {
        return $items;
    }
    foreach ( ml_service_faq_items( $post->ID ) as $faq ) {
        $items[] = [ 'question' => $faq['question'], 'answer' => $faq['answer'] ];
    }
    return $items;
}, 10, 2 );

/**
 * Leistungen-Archiv: alle Hauptleistungen auf einer Seite, sortiert nach "Reihenfolge" (menu_order), dann Titel.
 * Unterseiten einer Leistung (z. B. Newsletter unter Marketing-Begleitung) erscheinen nicht im Archiv.
 */
add_action( 'pre_get_posts', function ( $query ) {
    if ( ! is_admin() && $query->is_main_query() && $query->is_post_type_archive( 'service' ) ) {
        $query->set( 'posts_per_page', -1 );
        $query->set( 'post_parent', 0 );
        $query->set( 'orderby', [ 'menu_order' => 'ASC', 'title' => 'ASC' ] );
    }
} );
