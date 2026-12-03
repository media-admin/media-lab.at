<?php
/**
 * Leistungs-Icons (CPT "service")
 *
 * Jede Leistung hat ein Feld "Icon" (Auswahl aus dem Projekt-Icon-Set "noun",
 * siehe inc/icons.php und assets/src/images/icons/icons.json). Das Icon wird dann
 * an einer Stelle gepflegt und erscheint im Kopf der Leistungsseite und auf den
 * Karten der Leistungen-Übersicht.
 *
 * - Feld leer: das Icon der übergeordneten Leistung (z. B. Newsletter unter
 *   Marketing-Begleitung), sonst kein Icon.
 * - Feld "Kein Icon": bewusst ohne Icon (auch kein Icon der übergeordneten Leistung).
 *
 * Die Feldgruppe wird hier per PHP registriert (kein ACF-JSON-Sync nötig). Die
 * Ausgabe des SVG übernimmt der Agency Core (medialab_icon_svg); ohne passenden
 * Core oder bei unbekanntem Icon entsteht kein Icon und kein Fehler.
 *
 * Helfer:
 * - ml_service_icon_choices()  Auswahl für das Feld (ID => Bezeichnung)
 * - ml_service_icon_id()       gewählte Icon-ID einer Leistung (mit Fallback) oder ''
 * - ml_service_icon_html()     fertiges <span> mit dem Icon oder ''
 *
 * @package custom-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Auswahl für das Feld: Icon-ID => Bezeichnung, aus icons.json des Icon-Ordners.
 *
 * @return array<string,string>
 */
function ml_service_icon_choices(): array {
    static $choices = null;
    if ( null !== $choices ) {
        return $choices;
    }

    $choices = [];
    $file    = get_template_directory() . '/assets/src/images/icons/icons.json';
    $list    = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : [];

    foreach ( (array) $list as $row ) {
        $name = is_array( $row ) ? (string) ( $row['name'] ?? '' ) : '';
        if ( ! preg_match( '/^[a-z0-9_-]{1,80}$/', $name ) ) {
            continue;
        }
        $use   = trim( (string) preg_replace( '/^(Leistung|Funktion)\s+/u', '', (string) ( $row['use'] ?? '' ) ) );
        $label = '' !== $use ? $use . ' (' . $name . ')' : $name;

        $choices[ 'noun:' . $name ] = $label;
    }

    return $choices;
}

/**
 * Feldgruppe "Leistung: Icon" (Seitenleiste im Editor der Leistung).
 */
add_action( 'acf/init', function () {
    if ( ! function_exists( 'acf_add_local_field_group' ) ) {
        return;
    }

    acf_add_local_field_group( [
        'key'      => 'group_ml_service_icon',
        'title'    => 'Leistung: Icon',
        'fields'   => [
            [
                'key'           => 'field_ml_service_icon',
                'label'         => 'Icon',
                'name'          => 'service_icon',
                'type'          => 'select',
                'instructions'  => 'Erscheint im Kopf der Leistungsseite und auf der Karte in der Übersicht. Leer = Icon der übergeordneten Leistung.',
                'choices'       => [ 'none' => 'Kein Icon' ] + ml_service_icon_choices(),
                'allow_null'    => 1,
                'placeholder'   => 'Automatisch',
                'ui'            => 1,
                'return_format' => 'value',
            ],
        ],
        'location' => [
            [
                [ 'param' => 'post_type', 'operator' => '==', 'value' => 'service' ],
            ],
        ],
        'position'   => 'side',
        'menu_order' => 20,
    ] );
} );

/**
 * Icon-ID einer Leistung (z. B. "noun:websites") oder ''.
 *
 * Reihenfolge: eigenes Feld, dann die übergeordnete Leistung (eine Ebene).
 * "none" im eigenen Feld unterdrückt das Icon vollständig.
 */
function ml_service_icon_id( $post_id = null ): string {
    $post_id = (int) ( $post_id ?: get_the_ID() );
    if ( ! $post_id || ! function_exists( 'get_field' ) || ! function_exists( 'medialab_icon_svg' ) ) {
        return '';
    }

    for ( $depth = 0; $post_id && $depth < 2; $depth++ ) {
        $value = get_field( 'service_icon', $post_id );
        $value = is_string( $value ) ? trim( $value ) : '';

        if ( 'none' === $value ) {
            return '';
        }
        if ( '' !== $value && '' !== medialab_icon_svg( $value ) ) {
            return $value;
        }
        $post_id = (int) wp_get_post_parent_id( $post_id );
    }

    return '';
}

/**
 * Icon einer Leistung als <span class="ml-service-icon …"> (dekorativ, aria-hidden)
 * oder '' ohne Icon. Farbe und Größe kommen aus dem CSS (currentColor, 1em).
 *
 * @param int|null $post_id Leistung; null = aktueller Beitrag.
 * @param string   $class   zusätzliche CSS-Klasse(n).
 */
function ml_service_icon_html( $post_id = null, string $class = '' ): string {
    $id  = ml_service_icon_id( $post_id );
    $svg = '' !== $id ? medialab_icon_svg( $id ) : '';
    if ( '' === $svg ) {
        return '';
    }

    return sprintf(
        '<span class="ml-service-icon%1$s" aria-hidden="true">%2$s</span>',
        '' !== $class ? ' ' . esc_attr( $class ) : '',
        $svg // bereits bereinigtes SVG aus dem Agency Core (wp_kses-Allowlist).
    );
}
