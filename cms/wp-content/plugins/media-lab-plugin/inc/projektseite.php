<?php
/**
 * Projektseite: Daten, Texte, Zugriffsschutz und Ausgabe für die Einzelansicht
 * eines Referenzprojekts (Theme-Template: theme/single-project.php).
 *
 *   medialab_projekt_texte()              Beschriftungen der Seite (filterbar)
 *   medialab_get_projekt_detail( $id )    alle Angaben eines Projekts
 *   medialab_projekt_freigegeben( $id )   Veröffentlichungsfreigabe + Namensfreigabe
 *   medialab_render_projekt_weitere( $id ) "Weitere Projekte" als Karten
 *   medialab_projekt_galerie_ids( $id )   Bilder der Galerie (ACF-Feld "gallery")
 *   medialab_render_projekt_galerie(...)  Galerie als Raster mit Lightbox
 *
 * Zugriffsschutz: Ein veröffentlichtes Projekt ohne Veröffentlichungsfreigabe
 * (oder mit nicht freigegebenem Kundennamen) liefert für Besucher einen 404.
 * Angemeldete Redakteurinnen und Redakteure sehen die Seite als Vorschau mit
 * Hinweis. Das Projektarchiv (/projekte/) leitet auf die Referenzen-Seite um.
 *
 * Grundlage: inc/kunden-projekte.php und inc/referenzen-seite.php.
 *
 * @package MediaLab_Project
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// =============================================================================
// 1. TEXTE
// =============================================================================

/**
 * Beschriftungen der Projektseite. ENTWURF: Diese Texte sind nicht freigegeben
 * (nur Abschluss-Text und Button entsprechen dem freigegebenen Wortlaut der
 * Referenzen-Seite). Anpassbar über den Filter `medialab_projekt_texte`.
 *
 * @return array<string, string>
 */
function medialab_projekt_texte(): array {
    $referenzen = function_exists( 'medialab_referenzen_texte' ) ? medialab_referenzen_texte() : array();

    $texte = array(
        'zurueck'           => 'Alle Referenzen',
        'eckdaten_ort'      => 'Ort',
        'eckdaten_branche'  => 'Branche',
        'eckdaten_leistungen' => 'Leistungen',
        'eckdaten_umgesetzt'  => 'Umsetzung',
        'eckdaten_zeitraum' => 'Zeitraum',
        'eckdaten_schlagworte' => 'Schlagworte',
        'ausgangslage_h2'   => 'Ausgangslage',
        'loesung_h2'        => 'Lösung',
        'weitere_h2'        => 'Weitere Projekte',
        'abschluss_h2'      => $referenzen['abschluss_h2'] ?? 'Ein ähnliches Projekt geplant?',
        'abschluss_text'    => $referenzen['abschluss_text'] ?? 'Erzählen Sie uns, was Sie vorhaben. Gemeinsam sehen wir, wie wir Sie unterstützen können.',
        'abschluss_button'  => $referenzen['abschluss_button'] ?? 'Projekt besprechen',
        'galerie_label'     => 'Bildergalerie',
        'logo_link_sr'      => 'Website von %s öffnen (öffnet in neuem Tab)',
        'seo_titel'         => '%s – Referenz | Media Lab',
        'seo_beschreibung'  => 'Referenz %1$s: %2$s. Ein Projekt von Media Lab.',
        'seo_und_mehr'      => 'und mehr',
        'seo_beschreibung_kurz' => 'Referenz %1$s. Ein Projekt von Media Lab.',
        'vorschau_hinweis'  => 'Vorschau für angemeldete Benutzer: Dieses Projekt ist nicht freigegeben und für Besucher nicht sichtbar.',
    );

    $gefiltert = apply_filters( 'medialab_projekt_texte', $texte );
    return is_array( $gefiltert ) ? array_merge( $texte, $gefiltert ) : $texte;
}

/** Adresse der Referenzen-Seite (Rücklink, Umleitung). Filter: `medialab_referenzen_url`. */
function medialab_referenzen_url(): string {
    return (string) apply_filters( 'medialab_referenzen_url', home_url( '/referenzen/' ) );
}

// =============================================================================
// 2. DATEN
// =============================================================================

/**
 * Darf das Projekt öffentlich gezeigt werden?
 * Ja, wenn die Veröffentlichungsfreigabe vorliegt und (falls ein Kunde
 * verknüpft ist) dessen Name freigegeben ist.
 */
function medialab_projekt_freigegeben( int $post_id ): bool {
    if ( ! medialab_ref_flag_allows( get_post_meta( $post_id, 'projekt_freigabe', true ) ) ) {
        return false;
    }
    $kunde_id = (int) get_post_meta( $post_id, 'projekt_kunde', true );
    if ( $kunde_id && ! medialab_ref_flag_allows( get_post_meta( $kunde_id, 'kunde_freigabe_name', true ) ) ) {
        return false;
    }
    return true;
}

/**
 * Alle Angaben eines Projekts für die Projektseite (Rohdaten, im Template escapen).
 * Enthält auch bei fehlender Freigabe Daten (für die Vorschau); die Freigabe steht
 * in `freigegeben`. Der Kunde (Name, Ort, Logo) wird dann ohne Freigabe-Prüfung
 * geliefert und darf nur in der Vorschau erscheinen.
 *
 * @return array<string, mixed>
 */
function medialab_get_projekt_detail( int $post_id ): array {
    $kunde_id = (int) get_post_meta( $post_id, 'projekt_kunde', true );

    $kunde = array( 'id' => 0, 'name' => '', 'ort' => '', 'land' => '', 'logo_id' => null );
    if ( $kunde_id ) {
        $kunde['id']   = $kunde_id;
        $kunde['name'] = (string) ( get_post_meta( $kunde_id, 'logo_cpt_name', true ) ?: get_the_title( $kunde_id ) );
        $kunde['ort']  = (string) get_post_meta( $kunde_id, 'kunde_ort', true );
        $kunde['land'] = trim( (string) get_post_meta( $kunde_id, 'kunde_land', true ) );
        if ( medialab_ref_flag_allows( get_post_meta( $kunde_id, 'kunde_freigabe_logo', true ) ) ) {
            $logo = (int) get_post_meta( $kunde_id, 'logo_cpt_image', true );
            $kunde['logo_id'] = $logo ?: null;
        }
    }

    $stimme    = null;
    $stimme_id = (int) get_post_meta( $post_id, 'projekt_stimme', true );
    if ( $stimme_id && function_exists( 'medialab_get_stimmen' ) ) {
        $treffer = medialab_get_stimmen( array( 'ids' => array( $stimme_id ) ) );
        $stimme  = $treffer ? $treffer[0] : null;
    }

    $terms = medialab_ref_terms( $post_id, 'service_category' );

    $thumb_id = (int) get_post_thumbnail_id( $post_id );

    return array(
        'id'            => $post_id,
        'freigegeben'   => medialab_projekt_freigegeben( $post_id ),
        'title'         => (string) get_the_title( $post_id ),
        'thumbnail_id'  => $thumb_id,
        'thumbnail_breite' => medialab_projekt_bildbreite( $thumb_id ),
        'thumbnail_svg' => medialab_projekt_ist_svg( $thumb_id ),
        'galerie'       => medialab_projekt_galerie_ids( $post_id, $thumb_id ),
        'website'       => medialab_projekt_website( $post_id ),
        'kunde'         => $kunde,
        'aufgabe'       => (string) get_post_meta( $post_id, 'projekt_aufgabe', true ),
        'leistungen'    => medialab_referenzen_leistungen( $terms ),
        'leistungen_text' => (string) get_post_meta( $post_id, 'projekt_leistungen_text', true ),
        'zeitraum'      => (string) get_post_meta( $post_id, 'projekt_zeitraum', true ),
        'ausgangslage'  => (string) get_post_meta( $post_id, 'projekt_ausgangslage', true ),
        'loesung'       => (string) get_post_meta( $post_id, 'projekt_loesung', true ),
        'branchen'      => $kunde['id'] ? array_column( medialab_ref_terms( $kunde['id'], 'medialab_branche' ), 'name' ) : array(),
        'schlagworte'   => array_column( medialab_ref_terms( $post_id, 'project_tag' ), 'name' ),
        'stimme'        => $stimme,
    );
}

/** Breite des Originalbilds in Pixel (0, wenn unbekannt). */
function medialab_projekt_bildbreite( int $attachment_id ): int {
    if ( ! $attachment_id || ! function_exists( 'wp_get_attachment_metadata' ) ) {
        return 0;
    }
    $meta = wp_get_attachment_metadata( $attachment_id );
    return is_array( $meta ) ? (int) ( $meta['width'] ?? 0 ) : 0;
}

/**
 * Ist der Anhang eine SVG-Datei? SVG hat keine feste Pixelgröße: WordPress gibt
 * sie mit width="1" height="1" aus, das Bild muss per CSS eine Größe bekommen.
 */
function medialab_projekt_ist_svg( int $attachment_id ): bool {
    return $attachment_id > 0 && function_exists( 'get_post_mime_type' ) && get_post_mime_type( $attachment_id ) === 'image/svg+xml';
}

/**
 * Bilder der Projektgalerie: ACF-Galeriefeld "gallery" (Projekt-Starter, Gruppe
 * "Project Details"). ACF speichert eine Liste von Anhang-IDs. Das Beitragsbild
 * ($ausser) wird nicht doppelt gezeigt; Duplikate und ungültige Einträge entfallen.
 *
 * @return int[]
 */
function medialab_projekt_galerie_ids( int $post_id, int $ausser = 0 ): array {
    $roh = get_post_meta( $post_id, 'gallery', true );
    if ( is_string( $roh ) && $roh !== '' ) {
        $roh = function_exists( 'maybe_unserialize' ) ? maybe_unserialize( $roh ) : $roh;
        if ( is_string( $roh ) ) {
            $roh = explode( ',', $roh );
        }
    }
    if ( ! is_array( $roh ) ) {
        return array();
    }
    $ids = array();
    foreach ( $roh as $eintrag ) {
        $id = is_array( $eintrag ) ? (int) ( $eintrag['ID'] ?? $eintrag['id'] ?? 0 ) : (int) $eintrag;
        if ( $id > 0 && $id !== $ausser && ! in_array( $id, $ids, true ) ) {
            $ids[] = $id;
        }
    }
    return $ids;
}

/**
 * Ort für die Eckdaten: "Ort" oder "Ort, Land". Das Land erscheint nur, wenn es nicht Österreich ist
 * (wie bei den Karten auf der Referenzen-Seite); ein leeres Land gilt als Österreich.
 * Filter `medialab_projekt_land_anzeigen` ( bool $zeigen, string $land ) erlaubt, es immer zu zeigen.
 */
function medialab_projekt_ort_text( string $ort, string $land ): string {
    $ort  = trim( $ort );
    $land = trim( $land );
    $zeigen = $land !== '' && $land !== 'Österreich';
    $zeigen = (bool) apply_filters( 'medialab_projekt_land_anzeigen', $zeigen, $land );
    $teile  = array_filter( array( $ort, $zeigen ? $land : '' ), function ( $t ) { return $t !== ''; } );
    return implode( ', ', $teile );
}

/**
 * Ziel eines Leistungs-Chips auf der Projektseite (Hybrid):
 * Ist der Leistung (Kategorie "Leistungen") eine veröffentlichte Seite zugeordnet,
 * führt der Chip dorthin. Sonst bleibt der Referenzen-Filter das Ziel
 * (medialab_referenzen_filter_url). Auf den Karten der Referenzen-Seite filtern die Chips immer.
 *
 * Zuordnung: Feld "Leistungsseite" am Begriff (Leistungs-Kategorien bearbeiten), Auswahl aus den Leistungen (Inhaltstyp service).
 * Filter `medialab_projekt_leistung_url` (Adresse, Slug, Name) erlaubt eine eigene Regel.
 */
function medialab_projekt_leistung_url( string $slug, string $name = '' ): string {
    $url  = '';
    $term = function_exists( 'get_term_by' ) ? get_term_by( 'slug', $slug, 'service_category' ) : false;
    if ( $term && ! empty( $term->term_id ) && function_exists( 'get_term_meta' ) ) {
        $seite = (int) get_term_meta( $term->term_id, 'leistung_seite', true );
        if ( $seite && get_post_status( $seite ) === 'publish' ) {
            $url = (string) get_permalink( $seite );
        }
    }
    if ( $url === '' ) {
        $url = medialab_referenzen_filter_url( $slug, $name );
    }
    return (string) apply_filters( 'medialab_projekt_leistung_url', $url, $slug, $name );
}

/** Feld "Leistungsseite" am Begriff der Kategorie "Leistungen". */
add_action( 'acf/include_fields', function () {
    if ( ! function_exists( 'acf_add_local_field_group' ) ) {
        return;
    }
    acf_add_local_field_group( array(
        'key'    => 'group_ml_leistung_seite',
        'title'  => 'Leistung: Seite',
        'fields' => array(
            array(
                'key'           => 'field_ml_leistung_seite',
                'label'         => 'Leistungsseite',
                'name'          => 'leistung_seite',
                'type'          => 'post_object',
                'post_type'     => array( 'service' ),
                'return_format' => 'id',
                'allow_null'    => 1,
                'multiple'      => 0,
                'instructions'  => 'Optional. Ist hier eine veröffentlichte Seite gewählt, verlinken die Leistungs-Chips auf der Projektseite dorthin. Ohne Auswahl öffnen sie den Filter auf der Referenzen-Seite.',
            ),
        ),
        'location' => array( array( array( 'param' => 'taxonomy', 'operator' => '==', 'value' => 'service_category' ) ) ),
    ) );
} );

/**
 * Website des Projekts: ACF-Feld "project_url" (Projekt-Starter). Nur http(s).
 * Leer, wenn nichts oder etwas anderes hinterlegt ist.
 */
function medialab_projekt_website( int $post_id ): string {
    $url = trim( (string) get_post_meta( $post_id, 'project_url', true ) );
    return preg_match( '#^https?://#i', $url ) ? $url : '';
}

/** Mehrzeiligen Text sicher ausgeben (Absätze aus Zeilenumbrüchen). */
function medialab_projekt_text_html( string $text ): string {
    $text = trim( $text );
    return $text === '' ? '' : wpautop( esc_html( $text ) );
}

/**
 * "Weitere Projekte": sichtbare Referenzprojekte außer dem aktuellen, zuerst
 * solche mit gemeinsamer Leistung. Höchstens $limit.
 *
 * @return array<int, array<string, mixed>> Einträge wie medialab_get_referenz_projekte().
 */
function medialab_get_weitere_projekte( int $exclude_id, int $limit = 3 ): array {
    $alle = array_values( array_filter(
        medialab_get_referenz_projekte(),
        function ( $p ) use ( $exclude_id ) {
            return (int) $p['id'] !== $exclude_id;
        }
    ) );
    if ( ! $alle ) {
        return array();
    }

    $eigene = array_keys( medialab_referenzen_leistungen( medialab_ref_terms( $exclude_id, 'service_category' ) ) );
    $gemeinsam = function ( $p ) use ( $eigene ) {
        return count( array_intersect( $eigene, array_keys( medialab_referenzen_leistungen( $p['service_terms'] ) ) ) );
    };
    // Stabil sortieren: mehr Gemeinsamkeiten zuerst, sonst Reihenfolge der Abfrage.
    $mit_index = array();
    foreach ( $alle as $i => $p ) {
        $mit_index[] = array( $gemeinsam( $p ), $i, $p );
    }
    usort( $mit_index, function ( $a, $b ) {
        return $b[0] <=> $a[0] ?: $a[1] <=> $b[1];
    } );

    return array_slice( array_column( $mit_index, 2 ), 0, max( 1, $limit ) );
}

// =============================================================================
// 3. AUSGABE
// =============================================================================

/**
 * Galerie als Raster. Jedes Bild öffnet in der Theme-Lightbox (data-lightbox);
 * ohne JavaScript öffnet der Link das Bild in voller Größe.
 *
 * @param int[]  $ids      Anhang-IDs aus medialab_projekt_galerie_ids().
 * @param string $name     Name des Projekts (für Bildbeschreibung und Bildunterschrift).
 * @param int    $post_id  Projekt (Gruppenname der Lightbox).
 * @return string HTML; leer ohne Bilder.
 */
function medialab_render_projekt_galerie( array $ids, string $name, int $post_id, string $label = 'Bildergalerie' ): string {
    $eintraege = array();
    foreach ( $ids as $id ) {
        $voll = wp_get_attachment_image_url( (int) $id, 'full' );
        $alt  = trim( (string) get_post_meta( (int) $id, '_wp_attachment_image_alt', true ) );
        $bild = wp_get_attachment_image( (int) $id, 'medium_large', false, array(
            'class'   => 'projekt__galerie-bild',
            'loading' => 'lazy',
            'alt'     => $alt !== '' ? $alt : $name,
        ) );
        if ( ! $voll || $bild === '' ) {
            continue;
        }
        $eintraege[] = array( 'voll' => $voll, 'bild' => $bild );
    }
    if ( ! $eintraege ) {
        return '';
    }

    ob_start();
    ?>
    <ul class="projekt__galerie" aria-label="<?php echo esc_attr( $label ); ?>">
        <?php foreach ( $eintraege as $e ) : ?>
            <li class="projekt__galerie-eintrag">
                <a class="projekt__galerie-link" href="<?php echo esc_url( $e['voll'] ); ?>" data-lightbox="projekt-<?php echo (int) $post_id; ?>" data-caption="<?php echo esc_attr( $name ); ?>">
                    <?php echo $e['bild']; // phpcs:ignore WordPress.Security.EscapeOutput -- von wp_get_attachment_image erzeugt ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
    return (string) ob_get_clean();
}

/**
 * "Weitere Projekte" als Kartenliste. Leer, wenn es keine anderen sichtbaren
 * Projekte gibt.
 */
function medialab_render_projekt_weitere( int $post_id, int $limit = 3 ): string {
    $projekte = medialab_get_weitere_projekte( $post_id, $limit );
    if ( ! $projekte ) {
        return '';
    }
    $texte = medialab_referenzen_texte();

    ob_start();
    ?>
    <ul class="referenzen-projekte">
        <?php foreach ( $projekte as $projekt ) : ?>
            <?php echo medialab_render_projekt_karte( $projekt, $texte ); // phpcs:ignore WordPress.Security.EscapeOutput -- in der Render-Funktion escaped ?>
        <?php endforeach; ?>
    </ul>
    <?php
    return (string) ob_get_clean();
}

// =============================================================================
// 4. ZUGRIFFSSCHUTZ
// =============================================================================

/**
 * Nicht freigegebene Projekte: 404 für Besucher.
 * Redakteure mit Bearbeitungsrecht sehen die Seite weiterhin (Vorschau).
 */
add_action( 'template_redirect', function () {
    if ( ! is_singular( 'project' ) ) {
        return;
    }
    $id = (int) get_queried_object_id();
    if ( medialab_projekt_freigegeben( $id ) || current_user_can( 'edit_post', $id ) ) {
        return;
    }
    global $wp_query;
    $wp_query->set_404();
    status_header( 404 );
    nocache_headers();
} );

/**
 * Das Projektarchiv und die Branchen- und Schlagwort-Archive würden alle
 * veröffentlichten Projekte ohne Freigabeprüfung auflisten. Die Referenzen-Seite
 * ersetzt sie, deshalb Umleitung (dauerhaft). Abschaltbar:
 * add_filter( 'medialab_projekt_archiv_umleiten', '__return_false' );
 */
add_action( 'template_redirect', function () {
    if ( is_admin() || ! apply_filters( 'medialab_projekt_archiv_umleiten', true ) ) {
        return;
    }
    if ( is_post_type_archive( 'project' ) || is_tax( array( 'project_category', 'project_tag' ) ) ) {
        wp_safe_redirect( medialab_referenzen_url(), 301 );
        exit;
    }
}, 9 );

// =============================================================================
// 5. SEO: TITEL UND BESCHREIBUNG DER PROJEKTSEITE
// =============================================================================

/**
 * Titel und Beschreibung der Projektseite (Muster, kein Feld pro Projekt nötig).
 *
 * Titel: "[Kunde] – Referenz | Media Lab" (ganzer Titel, wie die SEO-Titel der Leistungsseiten).
 * Beschreibung: "Referenz [Kunde]: [Umsetzung, gekürzt]. Ein Projekt von Media Lab." (höchstens 155 Zeichen).
 *
 * Ausgabe:
 *  - Media Lab SEO Toolkit ab 1.17.0 (Klasse MLT_SEO_Meta): Das Toolkit liest die Felder
 *    _mlt_seo_title und _mlt_seo_description und gibt Titel, Meta-Beschreibung, Open Graph,
 *    Twitter Cards und Schema aus. Ist beim Projekt nichts eingetragen, liefert dieses Plugin
 *    das Muster auf der Projektseite als Wert dieser Felder (Filter get_post_metadata, nur im
 *    Frontend, im Editor bleiben die Felder leer). Ein eingetragener Wert hat Vorrang.
 *  - Ohne dieses Toolkit: Dieses Plugin gibt Titel und Meta-Beschreibung selbst aus
 *    (nicht bei aktivem Yoast, Rank Math oder SEOPress).
 *
 * @return array{titel: string, beschreibung: string}
 */
function medialab_projekt_seo( int $post_id ): array {
    $d    = medialab_get_projekt_detail( $post_id );
    $t    = medialab_projekt_texte();
    $name = $d['kunde']['name'] !== '' ? $d['kunde']['name'] : $d['title'];

    $roh = $d['leistungen_text'] !== '' ? $d['leistungen_text'] : ( $d['aufgabe'] !== '' ? $d['aufgabe'] : implode( ', ', $d['leistungen'] ) );
    $roh = trim( (string) preg_replace( '/\s+/u', ' ', $roh ) );
    $roh = rtrim( $roh, " .,;:" );

    $max = 155;
    if ( $roh === '' ) {
        $text = sprintf( $t['seo_beschreibung_kurz'], $name );
    } else {
        $rahmen = mb_strlen( sprintf( $t['seo_beschreibung'], $name, '' ) );
        $platz  = max( 0, $max - $rahmen );
        if ( mb_strlen( $roh ) > $platz ) {
            // Bei Aufzählungen am letzten ganzen Eintrag kürzen ("…, Kuverts und mehr"), sonst am letzten Wort.
            $mehr  = ' ' . $t['seo_und_mehr'];
            $kopf  = mb_substr( $roh, 0, max( 0, $platz - mb_strlen( $mehr ) ) );
            $komma = mb_strrpos( $kopf, ',' );
            if ( $komma !== false && $komma > 0 ) {
                $roh = mb_substr( $kopf, 0, $komma ) . $mehr;
            } else {
                $kopf  = mb_substr( $roh, 0, max( 0, $platz - 1 ) );
                $leer  = mb_strrpos( $kopf, ' ' );
                $roh   = rtrim( $leer ? mb_substr( $kopf, 0, $leer ) : $kopf, " .,;:" ) . '…';
            }
        }
        $text = sprintf( $t['seo_beschreibung'], $name, $roh );
    }

    return array(
        'titel'        => sprintf( $t['seo_titel'], $name ),
        'beschreibung' => $text,
    );
}

/** Wahr nur auf der Seite eines freigegebenen Projekts (die Vorschau nicht freigegebener Projekte bekommt kein Muster). */
function medialab_projekt_seo_aktiv(): bool {
    return ! is_admin() && is_singular( 'project' ) && medialab_projekt_freigegeben( (int) get_queried_object_id() );
}

/** Läuft ein anderes SEO-Plugin? Dann gibt dieses Plugin nichts aus. */
function medialab_projekt_fremdes_seo_plugin(): bool {
    return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'SEOPRESS_VERSION' );
}

/** Übernimmt das Media Lab SEO Toolkit (ab 1.17.0, MLT_SEO_Meta) die Ausgabe? */
function medialab_projekt_toolkit_aktiv(): bool {
    return class_exists( 'MLT_SEO_Meta' ) && MLT_SEO_Meta::enabled();
}

/**
 * Toolkit-Felder: Ohne eingetragenen Wert das Muster liefern (nur auf der Projektseite im Frontend).
 * Der Rückgabewert null lässt WordPress den gespeicherten Wert lesen.
 */
add_filter( 'get_post_metadata', function ( $wert, $objekt_id, $schluessel, $einzeln ) {
    static $laeuft = false;
    if ( $wert !== null || $laeuft || ( $schluessel !== '_mlt_seo_title' && $schluessel !== '_mlt_seo_description' ) ) {
        return $wert;
    }
    if ( ! medialab_projekt_toolkit_aktiv() || ! medialab_projekt_seo_aktiv() || (int) get_queried_object_id() !== (int) $objekt_id ) {
        return $wert;
    }
    $laeuft = true;
    $eigener = trim( (string) get_post_meta( $objekt_id, $schluessel, true ) );
    $laeuft = false;
    if ( $eigener !== '' ) {
        return $wert;
    }
    $seo   = medialab_projekt_seo( (int) $objekt_id );
    $muster = $schluessel === '_mlt_seo_title' ? $seo['titel'] : $seo['beschreibung'];
    return $einzeln ? $muster : array( $muster );
}, 10, 4 );

// Eigene Ausgabe nur ohne das Toolkit (siehe oben).
function medialab_projekt_eigene_seo_ausgabe(): bool {
    return ! medialab_projekt_toolkit_aktiv() && ! medialab_projekt_fremdes_seo_plugin() && medialab_projekt_seo_aktiv();
}

add_filter( 'document_title_parts', function ( $parts ) {
    if ( medialab_projekt_eigene_seo_ausgabe() ) {
        return array( 'title' => medialab_projekt_seo( (int) get_queried_object_id() )['titel'] );
    }
    return $parts;
} );

add_action( 'wp_head', function () {
    if ( ! medialab_projekt_eigene_seo_ausgabe() ) {
        return;
    }
    $seo = medialab_projekt_seo( (int) get_queried_object_id() );
    echo '<meta name="description" content="' . esc_attr( $seo['beschreibung'] ) . '">' . "\n";
}, 1 );
