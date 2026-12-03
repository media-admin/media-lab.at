<?php
/**
 * Prüfung: Kacheln aus den Leistungen befüllen (inc/tile-services.php)
 *
 * Rendert ein Kachel-Raster mit Testkacheln und zeigt je Kachel, ob Icon, Titel und Text
 * aus der Leistung kamen. Speichert nichts.
 *
 * Aufruf im Ordner at.media-lab/cms:
 *   wp eval-file ../scripts/check-tile-services.php
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$service = get_posts( [
    'post_type'      => 'service',
    'post_status'    => 'publish',
    'posts_per_page' => 1,
    'post_parent'    => 0,
    'orderby'        => [ 'menu_order' => 'ASC', 'ID' => 'ASC' ],
] );
$link = $service ? get_permalink( $service[0] ) : '';

$cases = [
    'nur Titel "Messe & Event" (Zuordnung über Titel)' => [ 'title' => 'Messe & Event', 'text' => 'Eigener Text' ],
    'nur Link auf eine Leistung (Zuordnung über Link)'   => [ 'linkUrl' => $link ],
    'Titel ohne passende Leistung'                       => [ 'title' => 'Gibt es nicht', 'text' => 'x' ],
    'Eigenes Icon hat Vorrang'                           => [ 'title' => 'Messe & Event', 'icon' => 'noun:print', 'text' => 'x' ],
];

$tiles = [];
foreach ( $cases as $attrs ) {
    $tiles[] = [
        'blockName'    => 'medialab/tile',
        'attrs'        => $attrs,
        'innerBlocks'  => [],
        'innerHTML'    => '',
        'innerContent' => [],
    ];
}

$html = render_block( [
    'blockName'    => 'medialab/tile-grid',
    'attrs'        => [],
    'innerBlocks'  => $tiles,
    'innerHTML'    => '<ul></ul>',
    'innerContent' => array_merge( [ '<ul>' ], array_fill( 0, count( $tiles ), null ), [ '</ul>' ] ),
] );

$items = preg_split( '/(?=<li\b)/', $html );
array_shift( $items );

$i = 0;
foreach ( $cases as $label => $attrs ) {
    $item  = $items[ $i++ ] ?? '';
    $icon  = false !== strpos( $item, 'ml-tile__icon' ) ? ( false !== strpos( $item, '<svg' ) ? 'Icon (SVG)' : 'Icon (Text)' ) : 'kein Icon';
    $title = preg_match( '/class="ml-tile__title"[^>]*>(.*?)<\/h/s', $item, $m ) ? trim( wp_strip_all_tags( $m[1] ) ) : '-';
    $text  = preg_match( '/class="ml-tile__text"[^>]*>(.*?)<\/p>/s', $item, $m ) ? wp_strip_all_tags( $m[1] ) : '-';
    WP_CLI::log( sprintf( "%s\n    %s | Titel: %s | Text: %s", $label, $icon, $title, mb_strimwidth( $text, 0, 60, '…' ) ) );
}

WP_CLI::success( 'Prüfung beendet, nichts gespeichert.' );
