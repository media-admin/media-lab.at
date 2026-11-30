<?php
/**
 * Bildnachweise (Credits)
 *
 * Verzeichnis aller verwendeten Illustrationen, Icons und Bilder samt
 * Urheber, Quelle und Lizenz. Die Ausgabe (z. B. im Impressum) erfolgt per
 * Shortcode [ml_credits] und wird aus den veröffentlichten Einträgen erzeugt.
 *
 * - Eigener, nicht öffentlicher Beitragstyp `ml_credit` (keine eigene URL,
 *   kein Archiv, nicht in der Suche, nicht in der REST-API).
 * - Eintrag = Titel (Name des Icons bzw. der Sammlung) + Felder aus der
 *   ACF-Gruppe `group_credit` (Urheber, Quelle, Lizenz, jeweils mit Link).
 * - Nur Einträge mit Status "Veröffentlicht" erscheinen. Entwürfe werden
 *   nicht ausgegeben, solange eine Ressource noch nicht im Einsatz ist.
 * - Ohne veröffentlichte Einträge erzeugt der Shortcode keine Ausgabe.
 * - Die Werte werden direkt aus dem Postmeta gelesen; ACF wird zur Laufzeit
 *   nicht benötigt.
 *
 * @package MediaLab_Project
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Beitragstyp registrieren
 */
function medialab_credits_register_cpt() {
    $labels = array(
        'name'               => __('Bildnachweise', 'media-lab-project'),
        'singular_name'      => __('Bildnachweis', 'media-lab-project'),
        'menu_name'          => __('Bildnachweise', 'media-lab-project'),
        'add_new'            => __('Neu hinzufügen', 'media-lab-project'),
        'add_new_item'       => __('Neuen Bildnachweis hinzufügen', 'media-lab-project'),
        'edit_item'          => __('Bildnachweis bearbeiten', 'media-lab-project'),
        'new_item'           => __('Neuer Bildnachweis', 'media-lab-project'),
        'search_items'       => __('Bildnachweise suchen', 'media-lab-project'),
        'not_found'          => __('Keine Bildnachweise gefunden', 'media-lab-project'),
        'not_found_in_trash' => __('Keine Bildnachweise im Papierkorb gefunden', 'media-lab-project'),
    );

    register_post_type('ml_credit', array(
        'labels'              => $labels,
        'public'              => false,
        'publicly_queryable'  => false,
        'exclude_from_search' => true,
        'show_ui'             => true,
        'show_in_menu'        => true,
        'show_in_nav_menus'   => false,
        'show_in_rest'        => false,
        'has_archive'         => false,
        'rewrite'             => false,
        'query_var'           => false,
        'supports'            => array('title', 'page-attributes'),
        'menu_icon'           => 'dashicons-awards',
        'menu_position'       => 58,
        'capability_type'     => 'post',
    ));
}
add_action('init', 'medialab_credits_register_cpt');

/**
 * Platzhalter im Titelfeld
 */
add_filter('enter_title_here', function ($title, $post) {
    if ($post && 'ml_credit' === $post->post_type) {
        return __('Name des Icons bzw. der Sammlung', 'media-lab-project');
    }
    return $title;
}, 10, 2);

/**
 * Spalten in der Listenansicht
 */
add_filter('manage_ml_credit_posts_columns', function ($columns) {
    $new = array();
    foreach ($columns as $key => $label) {
        $new[$key] = $label;
        if ('title' === $key) {
            $new['credit_author']  = __('Urheber', 'media-lab-project');
            $new['credit_source']  = __('Quelle', 'media-lab-project');
            $new['credit_license'] = __('Lizenz', 'media-lab-project');
        }
    }
    return $new;
});

add_action('manage_ml_credit_posts_custom_column', function ($column, $post_id) {
    if (in_array($column, array('credit_author', 'credit_source', 'credit_license'), true)) {
        echo esc_html((string) get_post_meta($post_id, $column, true));
    }
}, 10, 2);

/**
 * Veröffentlichte Einträge als einfache Arrays laden
 *
 * @return array[] Liste mit den Schlüsseln name, author, source, source_url, license, license_url
 */
function medialab_credits_get_items() {
    $posts = get_posts(array(
        'post_type'        => 'ml_credit',
        'post_status'      => 'publish',
        'posts_per_page'   => -1,
        'orderby'          => array('menu_order' => 'ASC', 'title' => 'ASC'),
        'no_found_rows'    => true,
    ));

    $items = array();
    foreach ($posts as $post) {
        $name = trim((string) get_the_title($post));
        if ('' === $name) {
            continue;
        }
        $items[] = array(
            'name'        => $name,
            'author'      => trim((string) get_post_meta($post->ID, 'credit_author', true)),
            'source'      => trim((string) get_post_meta($post->ID, 'credit_source', true)),
            'source_url'  => trim((string) get_post_meta($post->ID, 'credit_source_url', true)),
            'license'     => trim((string) get_post_meta($post->ID, 'credit_license', true)),
            'license_url' => trim((string) get_post_meta($post->ID, 'credit_license_url', true)),
        );
    }

    return $items;
}

/**
 * Text und optionalen Link ausgeben (alles maskiert)
 */
function medialab_credits_link($text, $url) {
    if ('' === $text) {
        return '';
    }
    $safe_url = ('' === $url) ? '' : esc_url($url);
    if ('' === $safe_url) {
        // Keine oder ungültige URL (z. B. javascript:) – nur Text, kein Link.
        return esc_html($text);
    }
    return sprintf(
        '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
        $safe_url,
        esc_html($text)
    );
}

/**
 * Einen Eintrag als HTML formatieren:
 * „Name“ von Urheber. Quelle: … Lizenz: …
 */
function medialab_credits_format_item(array $item) {
    $segments = array();

    $head = '„' . esc_html($item['name']) . '“';
    if ('' !== $item['author']) {
        /* translators: %s: Name des Urhebers */
        $head .= ' ' . sprintf(esc_html__('von %s', 'media-lab-project'), esc_html($item['author']));
    }
    $segments[] = $head;

    $source = medialab_credits_link($item['source'], $item['source_url']);
    if ('' !== $source) {
        /* translators: %s: Quelle bzw. Anbieter (ggf. als Link) */
        $segments[] = sprintf(esc_html__('Quelle: %s', 'media-lab-project'), $source);
    }

    $license = medialab_credits_link($item['license'], $item['license_url']);
    if ('' !== $license) {
        /* translators: %s: Lizenz (ggf. als Link) */
        $segments[] = sprintf(esc_html__('Lizenz: %s', 'media-lab-project'), $license);
    }

    $html = implode('. ', $segments) . '.';

    /**
     * Filtert das HTML eines einzelnen Bildnachweises.
     *
     * @param string $html Fertig maskiertes HTML.
     * @param array  $item Rohdaten des Eintrags.
     */
    return (string) apply_filters('medialab_credits_item_html', $html, $item);
}

/**
 * Gesamte Liste ausgeben. Ohne veröffentlichte Einträge: leerer String.
 */
function medialab_credits_render() {
    $items = medialab_credits_get_items();
    if (empty($items)) {
        return '';
    }

    $out = '<ul class="ml-credits">';
    foreach ($items as $item) {
        $out .= '<li class="ml-credits__item">' . medialab_credits_format_item($item) . '</li>';
    }
    $out .= '</ul>';

    return $out;
}

add_shortcode('ml_credits', function () {
    return medialab_credits_render();
});
