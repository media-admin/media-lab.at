<?php
/**
 * Legt die ersten Bildnachweise als ENTWURF an (idempotent: bestehende
 * Einträge mit gleichem Titel werden nicht doppelt angelegt).
 *
 * Aufruf (im Ordner at.media-lab/cms):
 *   wp eval-file ../scripts/seed-credits.php
 *
 * Die Einträge bleiben Entwürfe und erscheinen erst im Frontend, wenn sie
 * auf "Veröffentlicht" gestellt werden (also sobald die Ressource im Einsatz ist).
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!post_type_exists('ml_credit')) {
    WP_CLI::error('Beitragstyp ml_credit nicht gefunden. Ist das Plugin media-lab-plugin aktiv?');
}

$entries = array(
    array(
        'title'       => 'On Fire',
        'author'      => 'Craftwork',
        'source'      => 'onfire.craftwork.design',
        'source_url'  => 'https://onfire.craftwork.design',
        'license'     => 'Commercial License',
        'license_url' => 'https://craftwork.design/license',
    ),
    array(
        'title'       => 'Open Peeps',
        'author'      => 'Pablo Stanley',
        'source'      => 'openpeeps.com',
        'source_url'  => 'https://openpeeps.com',
        'license'     => 'CC0 1.0',
        'license_url' => 'https://creativecommons.org/publicdomain/zero/1.0/',
    ),
);

// The Noun Project: je verwendetem Icon ein Eintrag (Quelle: Theme-Manifest).
// Lizenz bleibt leer, bis geklärt ist, ob beim Download "Free with attribution"
// (CC BY 3.0) oder "Public Domain" angegeben war. Titel stammen aus dem
// Dateinamen und sind vor Veröffentlichung mit der Icon-Seite abzugleichen.
$manifest_file = get_template_directory() . '/assets/src/images/icons/icons.json';
if (is_readable($manifest_file)) {
    $manifest = json_decode((string) file_get_contents($manifest_file), true);
    foreach ((array) $manifest as $icon) {
        $entries[] = array(
            'title'       => $icon['title'] . ' (' . $icon['author'] . ')',
            'author'      => $icon['author'],
            'source'      => 'The Noun Project',
            'source_url'  => $icon['source_url'],
            'license'     => '',
            'license_url' => '',
        );
    }
} else {
    WP_CLI::warning('Icon-Manifest nicht gefunden: ' . $manifest_file);
}

// ACF-Feldschlüssel (siehe acf-json/group_credit.json)
$field_keys = array(
    'credit_author'      => 'field_credit_author',
    'credit_source'      => 'field_credit_source',
    'credit_source_url'  => 'field_credit_source_url',
    'credit_license'     => 'field_credit_license',
    'credit_license_url' => 'field_credit_license_url',
);

$existing_titles = array();
foreach (get_posts(array('post_type' => 'ml_credit', 'post_status' => 'any', 'posts_per_page' => -1)) as $p) {
    $existing_titles[] = $p->post_title;
}

foreach ($entries as $entry) {
    if (in_array($entry['title'], $existing_titles, true)) {
        WP_CLI::log('Übersprungen (existiert): ' . $entry['title']);
        continue;
    }

    $post_id = wp_insert_post(array(
        'post_type'   => 'ml_credit',
        'post_status' => 'draft',
        'post_title'  => $entry['title'],
    ), true);

    if (is_wp_error($post_id)) {
        WP_CLI::warning('Fehler bei ' . $entry['title'] . ': ' . $post_id->get_error_message());
        continue;
    }

    $values = array(
        'credit_author'      => $entry['author'],
        'credit_source'      => $entry['source'],
        'credit_source_url'  => $entry['source_url'],
        'credit_license'     => $entry['license'],
        'credit_license_url' => $entry['license_url'],
    );
    foreach ($values as $name => $value) {
        update_post_meta($post_id, $name, $value);
        update_post_meta($post_id, '_' . $name, $field_keys[$name]);
    }

    WP_CLI::success('Angelegt (Entwurf): ' . $entry['title'] . ' [ID ' . $post_id . ']');
}
