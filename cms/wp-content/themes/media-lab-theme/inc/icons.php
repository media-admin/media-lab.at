<?php
/**
 * Projekt-Icons für die Blöcke des Agency Core (z. B. Kachel).
 *
 * Meldet den Ordner assets/src/images/icons als Icon-Set "noun" an. Im Kachel-Block
 * wird dann als Icon zum Beispiel "noun:websites" eingetragen (Feld "Eigenes Icon").
 * Die Ausgabe übernimmt der Core (medialab_icon_svg, ab Agency Core 1.41.0); Farbe
 * und Größe kommen aus dem CSS (currentColor, 1em). Ohne passenden Core bleibt das
 * Icon unsichtbar und es entsteht kein Fehler.
 *
 * Die Icons stammen von The Noun Project. Nennung: Bildverzeichnis (CPT ml_credit),
 * siehe icons.json im Icon-Ordner.
 *
 * @package CustomTheme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_filter( 'medialab_icon_sets', function ( $sets ) {
    $sets['noun'] = [
        'label' => 'Media Lab Icons',
        'dir'   => get_template_directory() . '/assets/src/images/icons',
    ];
    return $sets;
} );
