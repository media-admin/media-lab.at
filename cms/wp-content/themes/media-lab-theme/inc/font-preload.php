<?php
/**
 * Preload der beiden Schriftschnitte über dem Falz (Latin).
 * Dateinamen sind hash-los (Vite-Build, assets/dist/assets/).
 * Die URL muss exakt der URL im CSS entsprechen, daher kein ?ver=-Parameter,
 * sonst lädt der Browser die Schrift doppelt.
 */
if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_head', function () {
    $base  = get_template_directory_uri() . '/assets/dist/assets/';
    $fonts = array(
        'urw-dock-400-latin.woff2', // Fließtext
        'aleo-700-latin.woff2',     // Überschriften
    );

    foreach ($fonts as $file) {
        printf(
            '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
            esc_url($base . $file)
        );
    }
}, 1);