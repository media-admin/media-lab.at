<?php
/**
 * Kunden, Projekte, Leistungen, Branchen und Schlagworte (Referenzen)
 *
 * Projekt-Plugin media-lab.at. Entscheidungen Markus 29.11.2026:
 *  - Projekte werden über die Leistungs-Kategorien (service_category) zugeordnet,
 *    mehrfach wählbar; Unterkategorien sind möglich (z. B. Textilien unter
 *    "Werbemittel & Textilien").
 *  - Die Projekt-Kategorien (project_category) heißen im Backend "Branchen".
 *  - Neue Schlagworte (project_tag), nur im Backend, ohne eigene Seiten.
 *  - Der Logo-Beitragstyp des Agency Core (medialab_logo) wird hier zu "Kunden"
 *    erweitert: Freigaben für Name und Logo sowie die Anschrift. Der Standort für
 *    die Karte wird beim Speichern automatisch aus der Anschrift ermittelt,
 *    Koordinaten werden nie von Hand eingegeben.
 *    Der Agency Core bleibt unverändert, die Blöcke Logo-Grid und Logo-Slider
 *    lesen weiter aus demselben Beitragstyp.
 *  - Nicht passende Projektfelder (Technologies, Project URL, Project Date,
 *    Client) werden im Backend ausgeblendet; "Client" wird aus dem Kunden befüllt.
 *
 * Einbau: Datei nach inc/kunden-projekte.php des Projekt-Plugins kopieren und in
 * der Init-Funktion nach acf-config.php laden:
 *     require_once MEDIALAB_PROJECT_PATH . 'inc/kunden-projekte.php';
 *
 * @package MediaLab_Project
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// =============================================================================
// 1. KUNDEN (Beitragstyp medialab_logo aus dem Agency Core)
// =============================================================================

add_filter( 'register_post_type_args', 'medialab_ref_kunden_args', 10, 2 );

function medialab_ref_kunden_args( array $args, string $post_type ): array {
    if ( $post_type !== 'medialab_logo' ) {
        return $args;
    }

    $args['labels'] = array_merge( $args['labels'] ?? array(), array(
        'name'               => 'Kunden',
        'singular_name'      => 'Kunde',
        'menu_name'          => 'Kunden',
        'all_items'          => 'Alle Kunden',
        'add_new'            => 'Neu',
        'add_new_item'       => 'Kunde hinzufügen',
        'edit_item'          => 'Kunde bearbeiten',
        'new_item'           => 'Neuer Kunde',
        'view_item'          => 'Kunde ansehen',
        'search_items'       => 'Kunden suchen',
        'not_found'          => 'Keine Kunden gefunden',
        'not_found_in_trash' => 'Keine Kunden im Papierkorb',
    ) );
    $args['menu_icon'] = 'dashicons-building';

    return $args;
}

/**
 * Das Logo-Bild ist im Agency Core Pflicht. Bei Kunden ohne Logo-Freigabe
 * (nur Name und Karte) darf es leer bleiben.
 */
add_filter( 'acf/load_field/name=logo_cpt_image', function ( array $field ): array {
    $field['required'] = 0;
    return $field;
} );

/**
 * Datenschutz-Standard: Ein Logo erscheint im Frontend (Logo-Grid, Logo-Slider,
 * Referenzen) nur, wenn "Logo darf gezeigt werden" aktiv ist. Nie gespeicherte
 * Altbestände (Meta leer) bleiben sichtbar, ein bewusst abgewähltes Häkchen
 * (Meta "0") blendet das Logo aus. Im Backend bleibt das Bild immer sichtbar.
 */
add_filter( 'acf/format_value/name=logo_cpt_image', function ( $value, $post_id ) {
    if ( is_admin() || ! is_numeric( $post_id ) ) {
        return $value;
    }
    $raw = get_post_meta( (int) $post_id, 'kunde_freigabe_logo', true );
    return medialab_ref_flag_allows( $raw, true ) ? $value : false;
}, 10, 2 );

/**
 * Wahrheitswert eines gespeicherten Häkchens.
 *
 * @param mixed $raw        Meta-Wert ('1', '0' oder leer = nie gespeichert).
 * @param bool  $legacy_ok  Ob ein nie gespeicherter Wert als erlaubt gilt.
 */
function medialab_ref_flag_allows( $raw, bool $legacy_ok = false ): bool {
    if ( $raw === '' || $raw === null || $raw === false ) {
        return $legacy_ok;
    }
    return (string) $raw === '1';
}

/**
 * Koordinaten prüfen (Breite -90 bis 90, Länge -180 bis 180, beide gesetzt).
 */
function medialab_ref_valid_coords( $lat, $lng ): bool {
    if ( $lat === '' || $lng === '' || $lat === null || $lng === null ) {
        return false;
    }
    if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
        return false;
    }
    $lat = (float) $lat;
    $lng = (float) $lng;
    return $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180;
}

// =============================================================================
// 2. TAXONOMIEN: Leistungen, Branchen, Schlagworte
// =============================================================================

/**
 * Beschriftungen der Taxonomie "Branchen" (medialab_branche, am Kunden).
 *
 * Die Begriffe in project_category sind keine Branchen: Sie ordnen Referenzen den
 * Leistungsseiten zu (Slug = Slug der Leistung, siehe ml_service_cpt_posts() im Theme).
 */
function medialab_ref_branche_labels(): array {
    return array(
        'name'              => 'Branchen',
        'singular_name'     => 'Branche',
        'menu_name'         => 'Branchen',
        'all_items'         => 'Alle Branchen',
        'search_items'      => 'Branchen durchsuchen',
        'parent_item'       => 'Übergeordnete Branche',
        'parent_item_colon' => 'Übergeordnete Branche:',
        'edit_item'         => 'Branche bearbeiten',
        'update_item'       => 'Branche aktualisieren',
        'add_new_item'      => 'Neue Branche hinzufügen',
        'new_item_name'     => 'Name der neuen Branche',
        'not_found'         => 'Keine Branchen gefunden',
        'back_to_items'     => 'Zurück zu den Branchen',
    );
}

add_action( 'init', 'medialab_ref_register_taxonomies', 20 );

function medialab_ref_register_taxonomies(): void {
    // Leistungen: dieselben Begriffe wie bei den Leistungsseiten.
    register_taxonomy_for_object_type( 'service_category', 'project' );

    // Branchen: eigene Taxonomie am Kunden (Projekte erben die Branche ihres Kunden). Nicht öffentlich (keine Archive,
    // keine Adressen); die Begriffe in project_category bleiben der Leistungs-Zuordnung vorbehalten.
    register_taxonomy( 'medialab_branche', array( 'medialab_logo' ), array(
        'labels'             => medialab_ref_branche_labels(),
        'hierarchical'       => true,
        'public'             => false,
        'publicly_queryable' => false,
        'show_ui'            => true,
        'show_in_menu'       => true,
        'show_in_nav_menus'  => false,
        'show_in_rest'       => true,
        'show_admin_column'  => true,
        'rewrite'            => false,
        'query_var'          => false,
    ) );

    // Schlagworte: nur im Backend, keine eigenen Seiten, nicht im Frontend abfragbar.
    register_taxonomy( 'project_tag', array( 'project' ), array(
        'labels' => array(
            'name'                       => 'Schlagworte',
            'singular_name'              => 'Schlagwort',
            'menu_name'                  => 'Schlagworte',
            'all_items'                  => 'Alle Schlagworte',
            'search_items'               => 'Schlagworte durchsuchen',
            'popular_items'              => 'Häufige Schlagworte',
            'edit_item'                  => 'Schlagwort bearbeiten',
            'update_item'                => 'Schlagwort aktualisieren',
            'add_new_item'               => 'Neues Schlagwort hinzufügen',
            'new_item_name'              => 'Name des neuen Schlagworts',
            'separate_items_with_commas' => 'Schlagworte mit Kommas trennen',
            'add_or_remove_items'        => 'Schlagworte hinzufügen oder entfernen',
            'choose_from_most_used'      => 'Aus den häufigsten Schlagworten wählen',
            'not_found'                  => 'Keine Schlagworte gefunden',
        ),
        'hierarchical'       => false,
        'public'             => false,
        'publicly_queryable' => false,
        'show_ui'            => true,
        'show_in_nav_menus'  => false,
        'show_admin_column'  => true,
        'show_in_rest'       => true,
        'rewrite'            => false,
    ) );
}

/**
 * Wird eine Unterkategorie gewählt (z. B. Textilien), kommen die übergeordneten
 * Leistungen automatisch dazu. So erscheint das Projekt unter beiden Begriffen,
 * auch wenn die Zuordnung über den Block-Editor (REST) gespeichert wird.
 */
add_action( 'set_object_terms', function ( $object_id, $terms, $tt_ids, $taxonomy ) {
    static $busy = false;
    if ( $busy || $taxonomy !== 'service_category' || get_post_type( $object_id ) !== 'project' ) {
        return;
    }

    $ids = array_map( 'intval', wp_get_object_terms( $object_id, 'service_category', array( 'fields' => 'ids' ) ) );
    $all = $ids;
    foreach ( $ids as $term_id ) {
        foreach ( get_ancestors( $term_id, 'service_category', 'taxonomy' ) as $ancestor ) {
            $all[] = (int) $ancestor;
        }
    }
    $all = array_values( array_unique( $all ) );
    if ( count( $all ) === count( $ids ) ) {
        return;
    }

    $busy = true;
    wp_set_object_terms( $object_id, $all, 'service_category' );
    $busy = false;
}, 20, 4 );

// =============================================================================
// 3. ACF-FELDER
// =============================================================================

add_action( 'acf/include_fields', 'medialab_ref_register_fields' );

function medialab_ref_register_fields(): void {
    if ( ! function_exists( 'acf_add_local_field_group' ) ) {
        return;
    }

    // ── Kunde ────────────────────────────────────────────────────────────────
    acf_add_local_field_group( array(
        'key'    => 'group_ml_kunde',
        'title'  => 'Kunde: Freigaben und Standort',
        'fields' => array(
            array(
                'key'          => 'field_ml_kunde_freigabe_name',
                'label'        => 'Name darf öffentlich genannt werden',
                'name'         => 'kunde_freigabe_name',
                'type'         => 'true_false',
                'ui'           => 1,
                'default_value'=> 0,
                'instructions' => 'Ohne dieses Häkchen erscheint der Kunde nirgends öffentlich, auch nicht auf der Karte und nicht auf Projektkarten.',
                'wrapper'      => array( 'width' => '33' ),
            ),
            array(
                'key'          => 'field_ml_kunde_freigabe_logo',
                'label'        => 'Logo darf gezeigt werden',
                'name'         => 'kunde_freigabe_logo',
                'type'         => 'true_false',
                'ui'           => 1,
                'default_value'=> 0,
                'instructions' => 'Ohne dieses Häkchen wird das Logo im Frontend nicht ausgegeben (Logo-Reihe, Referenzen).',
                'wrapper'      => array( 'width' => '33' ),
            ),
            array(
                'key'          => 'field_ml_kunde_freigabe_notiz',
                'label'        => 'Freigabe: Notiz',
                'name'         => 'kunde_freigabe_notiz',
                'type'         => 'text',
                'instructions' => 'Intern. Wer hat wann und wie bestätigt, z. B. "per Mail, 12.12.2026".',
                'wrapper'      => array( 'width' => '34' ),
            ),
            array(
                'key'          => 'field_ml_kunde_strasse',
                'label'        => 'Straße und Hausnummer',
                'name'         => 'kunde_strasse',
                'type'         => 'text',
                'instructions' => 'Anschrift des Kunden. Sie bleibt im Backend und wird nicht öffentlich ausgegeben.',
                'wrapper'      => array( 'width' => '50' ),
            ),
            array(
                'key'     => 'field_ml_kunde_plz',
                'label'   => 'PLZ',
                'name'    => 'kunde_plz',
                'type'    => 'text',
                'wrapper' => array( 'width' => '15' ),
            ),
            array(
                'key'          => 'field_ml_kunde_ort',
                'label'        => 'Ort',
                'name'         => 'kunde_ort',
                'type'         => 'text',
                'instructions' => 'Der Ort wird bei Referenzen und auf der Karte angezeigt.',
                'wrapper'      => array( 'width' => '35' ),
            ),
            array(
                'key'           => 'field_ml_kunde_land',
                'label'         => 'Land',
                'name'          => 'kunde_land',
                'type'          => 'text',
                'default_value' => 'Österreich',
                'instructions'  => 'Auch Kunden im Ausland möglich, z. B. Deutschland oder Schweiz (deutscher Ländername).',
                'wrapper'       => array( 'width' => '50' ),
            ),
            array(
                'key'     => 'field_ml_kunde_geo_info',
                'label'   => 'Standort für die Karte',
                'name'    => 'kunde_geo_info',
                'type'    => 'message',
                'message' => '',
                'esc_html'=> 0,
                'wrapper' => array( 'width' => '50' ),
            ),
        ),
        'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'medialab_logo' ) ) ),
        'menu_order'      => 5,
        'position'        => 'normal',
        'style'           => 'default',
        'label_placement' => 'top',
    ) );

    // ── Projekt ──────────────────────────────────────────────────────────────
    acf_add_local_field_group( array(
        'key'    => 'group_ml_projekt',
        'title'  => 'Projekt: Referenz',
        'fields' => array(
            array(
                'key'           => 'field_ml_projekt_kunde',
                'label'         => 'Kunde',
                'name'          => 'projekt_kunde',
                'type'          => 'post_object',
                'post_type'     => array( 'medialab_logo' ),
                'return_format' => 'id',
                'allow_null'    => 1,
                'multiple'      => 0,
                'ui'            => 1,
                'instructions'  => 'Der Kunde muss unter "Kunden" angelegt sein. Der Name wird nur mit Namensfreigabe gezeigt.',
            ),
            array(
                'key'          => 'field_ml_projekt_aufgabe',
                'label'        => 'Aufgabe in einer Zeile',
                'name'          => 'projekt_aufgabe',
                'type'         => 'text',
                'maxlength'    => 140,
                'instructions' => 'Kurztext, erscheint als Einleitung auf der Projektseite. Leer = Zeile bleibt ausgeblendet.',
            ),
            array(
                'key'          => 'field_ml_projekt_leistungen_text',
                'label'        => 'Umgesetzte Leistungen (Freitext)',
                'name'         => 'projekt_leistungen_text',
                'type'         => 'text',
                'instructions' => 'Zum Beispiel "Logo, Geschäftsausstattung, Fahrzeugbeschriftung". Nur tatsächlich erbrachte Leistungen. Leer = ausgeblendet.',
            ),
            array(
                'key'          => 'field_ml_projekt_zeitraum',
                'label'        => 'Zeitraum',
                'name'         => 'projekt_zeitraum',
                'type'         => 'text',
                'instructions' => 'Zum Beispiel "2019" oder "2021 bis 2023". Leer = ausgeblendet.',
                'wrapper'      => array( 'width' => '50' ),
            ),
            array(
                'key'           => 'field_ml_projekt_stimme',
                'label'         => 'Kundenstimme (optional)',
                'name'          => 'projekt_stimme',
                'type'          => 'post_object',
                'post_type'     => array( 'testimonial' ),
                'return_format' => 'id',
                'allow_null'    => 1,
                'multiple'      => 0,
                'ui'            => 1,
                'instructions'  => 'Nur freigegebene Aussagen. Leer = Bereich ausgeblendet.',
                'wrapper'       => array( 'width' => '50' ),
            ),
            array(
                'key'          => 'field_ml_projekt_ausgangslage',
                'label'        => 'Ausgangslage (optional)',
                'name'         => 'projekt_ausgangslage',
                'type'         => 'textarea',
                'rows'         => 4,
                'new_lines'    => 'wpautop',
                'instructions' => 'Leer = Bereich ausgeblendet.',
            ),
            array(
                'key'          => 'field_ml_projekt_loesung',
                'label'        => 'Lösung (optional)',
                'name'         => 'projekt_loesung',
                'type'         => 'textarea',
                'rows'         => 4,
                'new_lines'    => 'wpautop',
                'instructions' => 'Leer = Bereich ausgeblendet.',
            ),
            array(
                'key'          => 'field_ml_projekt_freigabe',
                'label'        => 'Veröffentlichungsfreigabe liegt vor',
                'name'         => 'projekt_freigabe',
                'type'         => 'true_false',
                'ui'           => 1,
                'default_value'=> 0,
                'instructions' => 'Gilt für Projektangaben, Bilder und Aussagen. Ohne Häkchen erscheint das Projekt nicht auf der Referenzen-Seite.',
                'wrapper'      => array( 'width' => '50' ),
            ),
            array(
                'key'               => 'field_ml_projekt_auf_referenzen',
                'label'             => 'Auf der Referenzen-Seite zeigen',
                'name'              => 'projekt_auf_referenzen',
                'type'              => 'true_false',
                'ui'                => 1,
                'default_value'     => 0,
                'conditional_logic' => array( array( array(
                    'field'    => 'field_ml_projekt_freigabe',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
                'wrapper'           => array( 'width' => '50' ),
            ),
        ),
        'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'project' ) ) ),
        'menu_order'      => 5,
        'position'        => 'normal',
        'style'           => 'default',
        'label_placement' => 'top',
    ) );
}

/** Nicht passende Felder des Gerüsts im Backend ausblenden (Daten bleiben erhalten). */
foreach ( array( 'technologies', 'project_url', 'project_date', 'client' ) as $medialab_ref_hidden ) {
    add_filter( 'acf/prepare_field/name=' . $medialab_ref_hidden, function ( $field ) {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( $screen && $screen->post_type === 'project' ) {
            return false;
        }
        return $field;
    } );
}
unset( $medialab_ref_hidden );

/** Anzeige des ermittelten Standorts im Kunden-Formular (nur Information, keine Eingabe). */
add_filter( 'acf/prepare_field/name=kunde_geo_info', function ( $field ) {
    $post_id = (int) get_the_ID();
    $status  = $post_id ? (string) get_post_meta( $post_id, 'kunde_geo_status', true ) : '';
    $lat     = $post_id ? get_post_meta( $post_id, 'kunde_lat', true ) : '';
    $lng     = $post_id ? get_post_meta( $post_id, 'kunde_lng', true ) : '';

    if ( $status === 'ok' && medialab_ref_valid_coords( $lat, $lng ) ) {
        $text = 'Gefunden. Der Kunde erscheint auf der Karte (Name muss freigegeben sein).';
    } elseif ( $status === 'fehlt' ) {
        $text = 'Die Anschrift wurde nicht gefunden. Bitte Straße, PLZ und Ort prüfen und speichern. Bis dahin erscheint der Kunde nicht auf der Karte.';
    } else {
        $text = 'Wird beim Speichern automatisch aus der Anschrift ermittelt. Koordinaten müssen nicht eingegeben werden.';
    }
    $field['message'] = esc_html( $text );
    return $field;
} );

/**
 * Nach dem Speichern eines Projekts:
 *  - "Client" aus dem Kunden übernehmen (die bestehenden Komponenten lesen es),
 *  - ohne Veröffentlichungsfreigabe nie auf der Referenzen-Seite zeigen.
 */
add_action( 'acf/save_post', function ( $post_id ) {
    if ( ! is_numeric( $post_id ) || get_post_type( (int) $post_id ) !== 'project' ) {
        return;
    }
    $post_id = (int) $post_id;

    $kunde_id = (int) get_post_meta( $post_id, 'projekt_kunde', true );
    if ( $kunde_id ) {
        $name = get_post_meta( $kunde_id, 'logo_cpt_name', true ) ?: get_the_title( $kunde_id );
        update_post_meta( $post_id, 'client', $name );
    }

    if ( ! medialab_ref_flag_allows( get_post_meta( $post_id, 'projekt_freigabe', true ) ) ) {
        update_post_meta( $post_id, 'projekt_auf_referenzen', '0' );
    }
}, 20 );

// =============================================================================
// 3b. STANDORT AUS DER ANSCHRIFT (automatisch, keine Koordinaten-Eingabe)
// =============================================================================

/** Kennung der Anschrift: Nur bei einer Änderung wird neu abgefragt. */
function medialab_ref_adresse_hash( array $a ): string {
    $teile = array();
    foreach ( array( 'strasse', 'plz', 'ort', 'land' ) as $key ) {
        $teile[] = mb_strtolower( trim( (string) ( $a[ $key ] ?? '' ) ), 'UTF-8' );
    }
    return md5( implode( '|', $teile ) );
}

/** Antwort des Geokodierungsdienstes lesen (erster Treffer). */
function medialab_ref_parse_geocode_response( string $body ): ?array {
    $data = json_decode( $body, true );
    if ( ! is_array( $data ) || empty( $data[0]['lat'] ) || empty( $data[0]['lon'] ) ) {
        return null;
    }
    if ( ! medialab_ref_valid_coords( $data[0]['lat'], $data[0]['lon'] ) ) {
        return null;
    }
    return array( 'lat' => (float) $data[0]['lat'], 'lng' => (float) $data[0]['lon'] );
}

/**
 * Anschrift in Koordinaten umwandeln (Nominatim / OpenStreetMap).
 *
 * Der Aufruf läuft vom Server beim Speichern eines Kunden im Backend, nie im
 * Frontend und nie mit Besucherdaten. Übertragen wird nur die Firmenanschrift.
 * Über den Filter "medialab_ref_geocode_pre" lässt sich ein anderer Dienst oder
 * ein festes Ergebnis einsetzen (Array mit lat und lng).
 */
function medialab_ref_geocode( array $a ): ?array {
    $pre = apply_filters( 'medialab_ref_geocode_pre', null, $a );
    if ( is_array( $pre ) ) {
        return medialab_ref_valid_coords( $pre['lat'] ?? null, $pre['lng'] ?? null )
            ? array( 'lat' => (float) $pre['lat'], 'lng' => (float) $pre['lng'] )
            : null;
    }

    $query = array_filter( array(
        'format'     => 'jsonv2',
        'limit'      => 1,
        'street'     => trim( (string) ( $a['strasse'] ?? '' ) ),
        'postalcode' => trim( (string) ( $a['plz'] ?? '' ) ),
        'city'       => trim( (string) ( $a['ort'] ?? '' ) ),
        'country'    => trim( (string) ( $a['land'] ?? '' ) ) ?: 'Österreich',
    ), function ( $v ) {
        return $v !== '' && $v !== null;
    } );

    $response = wp_remote_get( add_query_arg( $query, 'https://nominatim.openstreetmap.org/search' ), array(
        'timeout' => 10,
        'headers' => array(
            'User-Agent'      => 'MediaLab-Referenzkarte/1.0 (' . home_url() . ')',
            'Accept-Language' => 'de',
        ),
    ) );

    if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) !== 200 ) {
        return null;
    }
    return medialab_ref_parse_geocode_response( (string) wp_remote_retrieve_body( $response ) );
}

/**
 * Standort eines Kunden aus seiner Anschrift ermitteln und als Meta speichern.
 * Fragt nur neu ab, wenn sich die Anschrift geändert hat oder der letzte
 * Versuch nicht gefunden wurde. Auch für Importe nutzbar.
 */
function medialab_ref_update_standort( int $kunde_id ): void {
    $a = array(
        'strasse' => (string) get_post_meta( $kunde_id, 'kunde_strasse', true ),
        'plz'     => (string) get_post_meta( $kunde_id, 'kunde_plz', true ),
        'ort'     => (string) get_post_meta( $kunde_id, 'kunde_ort', true ),
        'land'    => (string) get_post_meta( $kunde_id, 'kunde_land', true ),
    );

    if ( trim( $a['plz'] . $a['ort'] ) === '' ) {
        foreach ( array( 'kunde_lat', 'kunde_lng', 'kunde_geo_hash', 'kunde_geo_status' ) as $key ) {
            delete_post_meta( $kunde_id, $key );
        }
        return;
    }

    $hash = medialab_ref_adresse_hash( $a );
    if ( $hash === get_post_meta( $kunde_id, 'kunde_geo_hash', true )
        && get_post_meta( $kunde_id, 'kunde_geo_status', true ) === 'ok' ) {
        return;
    }

    $geo = medialab_ref_geocode( $a );
    update_post_meta( $kunde_id, 'kunde_geo_hash', $hash );
    if ( $geo ) {
        update_post_meta( $kunde_id, 'kunde_lat', $geo['lat'] );
        update_post_meta( $kunde_id, 'kunde_lng', $geo['lng'] );
        update_post_meta( $kunde_id, 'kunde_geo_status', 'ok' );
    } else {
        update_post_meta( $kunde_id, 'kunde_lat', '' );
        update_post_meta( $kunde_id, 'kunde_lng', '' );
        update_post_meta( $kunde_id, 'kunde_geo_status', 'fehlt' );
    }
}

add_action( 'acf/save_post', function ( $post_id ) {
    if ( is_numeric( $post_id ) && get_post_type( (int) $post_id ) === 'medialab_logo' ) {
        medialab_ref_update_standort( (int) $post_id );
    }
}, 30 );

// =============================================================================
// 3c. KUNDENSTIMMEN (Testimonials): am Kunden verknüpft, ohne eigene Seite
// =============================================================================

/**
 * Entscheidung 29.11.2026: Testimonials haben keine eigene Seite und keine eigene
 * URL, sie erscheinen nur als Teile anderer Seiten. Einzelansicht und Archiv
 * werden abgeschaltet; Blöcke und Abfragen im Code arbeiten weiter.
 */
add_filter( 'register_post_type_args', function ( array $args, string $post_type ): array {
    if ( $post_type !== 'testimonial' ) {
        return $args;
    }
    $args['publicly_queryable'] = false;
    $args['exclude_from_search'] = true;
    $args['has_archive']        = false;
    $args['rewrite']            = false;
    $args['show_in_nav_menus']  = false;
    return $args;
}, 20, 2 );

// Zuordnung zu Leistungen wie bei Projekten und FAQ (für Leistungsseiten).
add_action( 'init', function () {
    register_taxonomy_for_object_type( 'service_category', 'testimonial' );
}, 20 );

add_action( 'acf/include_fields', function () {
    if ( ! function_exists( 'acf_add_local_field_group' ) ) {
        return;
    }
    acf_add_local_field_group( array(
        'key'    => 'group_ml_stimme',
        'title'  => 'Kundenstimme: Kunde und Freigabe',
        'fields' => array(
            array(
                'key'           => 'field_ml_stimme_kunde',
                'label'         => 'Kunde',
                'name'          => 'testimonial_kunde',
                'type'          => 'post_object',
                'post_type'     => array( 'medialab_logo' ),
                'return_format' => 'id',
                'allow_null'    => 1,
                'multiple'      => 0,
                'ui'            => 1,
                'instructions'  => 'Ein Kunde kann mehrere Stimmen haben. Ist der Name des Kunden nicht freigegeben, wird die Stimme nicht gezeigt. Ist "Unternehmen" unten leer, wird der Kundenname verwendet.',
            ),
            array(
                'key'           => 'field_ml_stimme_freigabe',
                'label'         => 'Aussage ist zur Veröffentlichung freigegeben',
                'name'          => 'testimonial_freigabe',
                'type'          => 'true_false',
                'ui'            => 1,
                'default_value' => 0,
                'instructions'  => 'Ohne Häkchen wird die Stimme nirgends gezeigt.',
                'wrapper'       => array( 'width' => '50' ),
            ),
            array(
                'key'          => 'field_ml_stimme_freigabe_notiz',
                'label'        => 'Freigabe: Notiz',
                'name'         => 'testimonial_freigabe_notiz',
                'type'         => 'text',
                'instructions' => 'Intern. Wer hat wann und wie bestätigt, auch Name und Funktion.',
                'wrapper'      => array( 'width' => '50' ),
            ),
        ),
        'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'testimonial' ) ) ),
        'menu_order'      => 1,
        'position'        => 'side',
        'style'           => 'default',
        'label_placement' => 'top',
    ) );
} );

/** Im Kunden-Formular: welche Stimmen sind verknüpft (nur Anzeige). */
add_action( 'acf/include_fields', function () {
    if ( ! function_exists( 'acf_add_local_field_group' ) ) {
        return;
    }
    acf_add_local_field_group( array(
        'key'    => 'group_ml_kunde_stimmen',
        'title'  => 'Kunde: verknüpfte Kundenstimmen',
        'fields' => array(
            array(
                'key'      => 'field_ml_kunde_stimmen_info',
                'label'    => 'Kundenstimmen',
                'name'     => 'kunde_stimmen_info',
                'type'     => 'message',
                'message'  => '',
                'esc_html' => 0,
            ),
        ),
        'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'medialab_logo' ) ) ),
        'menu_order' => 10,
        'position'   => 'normal',
        'style'      => 'default',
    ) );
} );

add_filter( 'acf/prepare_field/name=kunde_stimmen_info', function ( $field ) {
    $kunde_id = (int) get_the_ID();
    $stimmen  = $kunde_id ? get_posts( array(
        'post_type'      => 'testimonial',
        'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
        'posts_per_page' => -1,
        'meta_query'     => array( array( 'key' => 'testimonial_kunde', 'value' => $kunde_id ) ),
    ) ) : array();

    if ( ! $stimmen ) {
        $field['message'] = esc_html( 'Noch keine Kundenstimme verknüpft. Stimmen werden unter "Testimonials" angelegt und dort dem Kunden zugeordnet.' );
        return $field;
    }

    $zeilen = array();
    foreach ( $stimmen as $s ) {
        $frei     = medialab_ref_flag_allows( get_post_meta( $s->ID, 'testimonial_freigabe', true ) );
        $zeilen[] = '<a href="' . esc_url( get_edit_post_link( $s->ID ) ) . '">' . esc_html( get_the_title( $s ) ) . '</a> ('
            . ( $frei ? 'freigegeben' : 'keine Freigabe' ) . ')';
    }
    $field['message'] = implode( '<br>', $zeilen );
    return $field;
} );

// =============================================================================
// 4. ADMIN-SPALTEN
// =============================================================================

add_filter( 'manage_project_posts_columns', function ( array $cols ): array {
    $cols['ml_kunde']    = 'Kunde';
    $cols['ml_referenz'] = 'Referenzen-Seite';
    return $cols;
} );

add_action( 'manage_project_posts_custom_column', function ( string $col, int $post_id ) {
    if ( $col === 'ml_kunde' ) {
        $kunde_id = (int) get_post_meta( $post_id, 'projekt_kunde', true );
        echo $kunde_id ? esc_html( get_the_title( $kunde_id ) ) : '–';
    } elseif ( $col === 'ml_referenz' ) {
        $frei = medialab_ref_flag_allows( get_post_meta( $post_id, 'projekt_freigabe', true ) );
        $zeig = medialab_ref_flag_allows( get_post_meta( $post_id, 'projekt_auf_referenzen', true ) );
        echo $frei && $zeig ? 'sichtbar' : ( $frei ? 'freigegeben, nicht gezeigt' : 'keine Freigabe' );
    }
}, 10, 2 );

add_filter( 'manage_medialab_logo_posts_columns', function ( array $cols ): array {
    $cols['ml_freigabe'] = 'Freigabe Name / Logo';
    $cols['ml_ort']      = 'Ort';
    return $cols;
}, 20 );

add_action( 'manage_medialab_logo_posts_custom_column', function ( string $col, int $post_id ) {
    if ( $col === 'ml_freigabe' ) {
        $name = medialab_ref_flag_allows( get_post_meta( $post_id, 'kunde_freigabe_name', true ) ) ? 'Name ja' : 'Name nein';
        $logo = medialab_ref_flag_allows( get_post_meta( $post_id, 'kunde_freigabe_logo', true ), true ) ? 'Logo ja' : 'Logo nein';
        echo esc_html( $name . ' / ' . $logo );
    } elseif ( $col === 'ml_ort' ) {
        $ort = (string) get_post_meta( $post_id, 'kunde_ort', true );
        echo $ort !== '' ? esc_html( $ort ) : '–';
    }
}, 10, 2 );

// =============================================================================
// 5. ABFRAGEN FÜR TEMPLATES (Referenzen-Seite, Leistungsseiten, Karte)
// =============================================================================

/**
 * Projekte für die Referenzen-Seite.
 *
 * Nur Projekte mit Veröffentlichungsfreigabe UND "Auf der Referenzen-Seite
 * zeigen". Hat das Projekt einen Kunden, muss dessen Name freigegeben sein.
 *
 * @param array $args  service  (Slug einer Leistungs-Kategorie, inkl. Unterkategorien)
 *                     branche  (Slug einer Branche des Kunden)
 *                     schlagwort (Slug eines Schlagworts)
 *                     limit    (Standard: alle)
 * @return array<int, array<string, mixed>> Rohdaten, Ausgabe im Template escapen.
 */
function medialab_get_referenz_projekte( array $args = array() ): array {
    $tax_query = array();
    if ( ! empty( $args['service'] ) ) {
        $tax_query[] = array( 'taxonomy' => 'service_category', 'field' => 'slug', 'terms' => (array) $args['service'], 'include_children' => true );
    }
    // Die Branche gehört zum Kunden: erst die Kunden mit dieser Branche, dann deren Projekte.
    $branche_projekte = null; // null = kein Branchenfilter
    if ( ! empty( $args['branche'] ) ) {
        $kunden_ids       = get_posts( array(
            'post_type'      => 'medialab_logo',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'tax_query'      => array( array( 'taxonomy' => 'medialab_branche', 'field' => 'slug', 'terms' => (array) $args['branche'], 'include_children' => true ) ),
        ) );
        $branche_projekte = $kunden_ids ? get_posts( array(
            'post_type'      => 'project',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_query'     => array( array( 'key' => 'projekt_kunde', 'value' => $kunden_ids, 'compare' => 'IN' ) ),
        ) ) : array();
    }
    if ( ! empty( $args['schlagwort'] ) ) {
        $tax_query[] = array( 'taxonomy' => 'project_tag', 'field' => 'slug', 'terms' => (array) $args['schlagwort'] );
    }

    $posts = get_posts( array(
        'post_type'      => 'project',
        'post_status'    => 'publish',
        'posts_per_page' => isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : -1,
        'post__in'       => null === $branche_projekte ? array() : ( $branche_projekte ?: array( 0 ) ),
        'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
        'meta_query'     => array(
            'relation' => 'AND',
            array( 'key' => 'projekt_freigabe', 'value' => '1' ),
            array( 'key' => 'projekt_auf_referenzen', 'value' => '1' ),
        ),
        'tax_query'      => $tax_query,
    ) );

    $projekte = array();
    foreach ( $posts as $post ) {
        $kunde_id   = (int) get_post_meta( $post->ID, 'projekt_kunde', true );
        $kunde_name = '';
        if ( $kunde_id ) {
            if ( ! medialab_ref_flag_allows( get_post_meta( $kunde_id, 'kunde_freigabe_name', true ) ) ) {
                continue; // Name nicht freigegeben: Projekt nicht zeigen.
            }
            $kunde_name = (string) ( get_post_meta( $kunde_id, 'logo_cpt_name', true ) ?: get_the_title( $kunde_id ) );
        }

        $stimme_id = (int) get_post_meta( $post->ID, 'projekt_stimme', true );

        $projekte[] = array(
            'id'            => $post->ID,
            'title'         => get_the_title( $post ),
            'permalink'     => get_permalink( $post ),
            'thumbnail_id'  => (int) get_post_thumbnail_id( $post ),
            'kunde_id'      => $kunde_id,
            'kunde'         => $kunde_name,
            'ort'           => $kunde_id ? (string) get_post_meta( $kunde_id, 'kunde_ort', true ) : '',
            'land'          => $kunde_id ? trim( (string) get_post_meta( $kunde_id, 'kunde_land', true ) ) : '',
            'aufgabe'       => (string) get_post_meta( $post->ID, 'projekt_aufgabe', true ),
            'leistungen'    => (string) get_post_meta( $post->ID, 'projekt_leistungen_text', true ),
            'zeitraum'      => (string) get_post_meta( $post->ID, 'projekt_zeitraum', true ),
            'ausgangslage'  => (string) get_post_meta( $post->ID, 'projekt_ausgangslage', true ),
            'loesung'       => (string) get_post_meta( $post->ID, 'projekt_loesung', true ),
            'stimme_id'     => $stimme_id ?: null,
            'service_terms' => medialab_ref_terms( $post->ID, 'service_category' ),
            'branchen'      => $kunde_id ? medialab_ref_terms( $kunde_id, 'medialab_branche' ) : array(),
            'schlagworte'   => medialab_ref_terms( $post->ID, 'project_tag' ),
        );
    }

    return $projekte;
}

/** Begriffe eines Beitrags als einfache Liste (id, name, slug, parent). */
function medialab_ref_terms( int $post_id, string $taxonomy ): array {
    $terms = get_the_terms( $post_id, $taxonomy );
    if ( ! is_array( $terms ) ) {
        return array();
    }
    return array_map( function ( $t ) {
        return array( 'id' => (int) $t->term_id, 'name' => $t->name, 'slug' => $t->slug, 'parent' => (int) $t->parent );
    }, $terms );
}

/**
 * Kunden für die Karte (räumliche Verteilung).
 *
 * Aufgenommen werden nur Kunden mit Namensfreigabe und gültigen Koordinaten.
 * Das Logo ist nur enthalten, wenn die Logo-Freigabe vorliegt.
 *
 * @return array<int, array<string, mixed>>
 */
function medialab_get_kunden_karte(): array {
    $kunden = get_posts( array(
        'post_type'      => 'medialab_logo',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
    ) );

    // Anzahl der sichtbaren Referenzprojekte je Kunde.
    $projekte_je_kunde = array();
    foreach ( medialab_get_referenz_projekte() as $p ) {
        if ( $p['kunde_id'] ) {
            $projekte_je_kunde[ $p['kunde_id'] ] = ( $projekte_je_kunde[ $p['kunde_id'] ] ?? 0 ) + 1;
        }
    }

    $punkte = array();
    foreach ( $kunden as $kunde ) {
        if ( ! medialab_ref_flag_allows( get_post_meta( $kunde->ID, 'kunde_freigabe_name', true ) ) ) {
            continue;
        }
        $lat = get_post_meta( $kunde->ID, 'kunde_lat', true );
        $lng = get_post_meta( $kunde->ID, 'kunde_lng', true );
        if ( ! medialab_ref_valid_coords( $lat, $lng ) ) {
            continue;
        }

        $logo = null;
        if ( medialab_ref_flag_allows( get_post_meta( $kunde->ID, 'kunde_freigabe_logo', true ) ) ) {
            $image = get_post_meta( $kunde->ID, 'logo_cpt_image', true );
            $logo  = $image ? (int) $image : null; // Attachment-ID
        }

        $punkte[] = array(
            'id'       => $kunde->ID,
            'name'     => (string) ( get_post_meta( $kunde->ID, 'logo_cpt_name', true ) ?: get_the_title( $kunde ) ),
            'ort'      => (string) get_post_meta( $kunde->ID, 'kunde_ort', true ),
            'land'     => (string) ( get_post_meta( $kunde->ID, 'kunde_land', true ) ?: 'Österreich' ),
            // Auf zwei Nachkommastellen gerundet (rund 1 km): auf der Karte genügt
            // die Region, die genaue Lage der Anschrift wird nicht ausgegeben.
            'lat'      => round( (float) $lat, 2 ),
            'lng'      => round( (float) $lng, 2 ),
            'logo_id'  => $logo,
            'branchen' => medialab_ref_terms( $kunde->ID, 'medialab_branche' ),
            'projekte' => $projekte_je_kunde[ $kunde->ID ] ?? 0,
        );
    }

    return $punkte;
}

/**
 * Kundenstimmen für Referenzen- und Leistungsseiten.
 *
 * Nur Stimmen mit Veröffentlichungsfreigabe. Ist ein Kunde verknüpft, muss
 * dessen Name freigegeben sein. Ist "Unternehmen" an der Stimme leer, wird der
 * Kundenname verwendet.
 *
 * @param array $args  kunde_id (nur Stimmen dieses Kunden)
 *                     service  (Slug einer Leistungs-Kategorie, inkl. Unterkategorien)
 *                     ids      (nur diese Stimmen, z. B. die Stimme eines Projekts)
 *                     limit    (Standard: alle)
 * @return array<int, array<string, mixed>> Rohdaten, Ausgabe im Template escapen.
 */
function medialab_get_stimmen( array $args = array() ): array {
    $meta_query = array( array( 'key' => 'testimonial_freigabe', 'value' => '1' ) );
    if ( ! empty( $args['kunde_id'] ) ) {
        $meta_query[] = array( 'key' => 'testimonial_kunde', 'value' => (int) $args['kunde_id'] );
    }

    $query = array(
        'post_type'      => 'testimonial',
        'post_status'    => 'publish',
        'posts_per_page' => isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : -1,
        'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
        'meta_query'     => $meta_query,
    );
    if ( ! empty( $args['ids'] ) ) {
        $query['post__in'] = array_map( 'intval', (array) $args['ids'] );
    }
    if ( ! empty( $args['service'] ) ) {
        $query['tax_query'] = array( array(
            'taxonomy'         => 'service_category',
            'field'            => 'slug',
            'terms'            => (array) $args['service'],
            'include_children' => true,
        ) );
    }

    $stimmen = array();
    foreach ( get_posts( $query ) as $post ) {
        $kunde_id   = (int) get_post_meta( $post->ID, 'testimonial_kunde', true );
        $kunde_name = '';
        if ( $kunde_id ) {
            if ( ! medialab_ref_flag_allows( get_post_meta( $kunde_id, 'kunde_freigabe_name', true ) ) ) {
                continue;
            }
            $kunde_name = (string) ( get_post_meta( $kunde_id, 'logo_cpt_name', true ) ?: get_the_title( $kunde_id ) );
        }

        $firma = (string) get_post_meta( $post->ID, 'company', true );

        $stimmen[] = array(
            'id'       => $post->ID,
            'text'     => (string) $post->post_content,
            'autor'    => (string) get_post_meta( $post->ID, 'author_name', true ),
            'position' => (string) get_post_meta( $post->ID, 'position', true ),
            'firma'    => $firma !== '' ? $firma : $kunde_name,
            'bild_id'  => (int) get_post_meta( $post->ID, 'author_image', true ) ?: null,
            'kunde_id' => $kunde_id ?: null,
        );
    }

    return $stimmen;
}
