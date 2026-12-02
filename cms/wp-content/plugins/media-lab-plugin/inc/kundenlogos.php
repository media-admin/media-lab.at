<?php
/**
 * Kundenlogos: nur die Logos freigegebener Kunden, ohne Details.
 *
 * 1. Filter `medialab_logo_posts` (Agency Core ab 1.42.0): Die Blöcke Logo-Grid und Logo-Slider mit der
 *    Quelle „CPT“ zeigen nur Kunden mit Namens- UND Logo-Freigabe. Maßgeblich ist dieselbe Liste wie auf
 *    der Referenzen-Seite (medialab_get_referenz_logos()).
 * 2. Shortcode [kundenlogos]: Logo-Reihe der Referenzen-Seite, standardmäßig ohne Überschrift und ohne Links.
 *    - link="ja"      Logos führen zum Projekt des Kunden (falls es ein sichtbares Projekt gibt)
 *    - titel="…"      optionale Überschrift über der Reihe
 *
 * @package MediaLab_Plugin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Kunden ohne Freigabe aus den Logo-Blöcken des Agency Core entfernen.
 *
 * @param mixed $posts Einträge des Beitragstyps medialab_logo.
 * @return array
 */
add_filter( 'medialab_logo_posts', function ( $posts ): array {
	if ( ! is_array( $posts ) ) {
		return array();
	}
	$erlaubt = array_flip( wp_list_pluck( medialab_get_referenz_logos(), 'id' ) );
	return array_values( array_filter( $posts, function ( $eintrag ) use ( $erlaubt ): bool {
		return $eintrag instanceof WP_Post && isset( $erlaubt[ $eintrag->ID ] );
	} ) );
} );

/**
 * Shortcode [kundenlogos link="nein" titel=""].
 */
add_shortcode( 'kundenlogos', function ( $atts ): string {
	$a = shortcode_atts( array(
		'link'  => 'nein',
		'titel' => '',
	), $atts, 'kundenlogos' );

	$mit_links = in_array( strtolower( trim( (string) $a['link'] ) ), array( 'ja', '1', 'true' ), true );
	$liste     = medialab_render_referenzen_logos( $mit_links );
	if ( $liste === '' ) {
		return '';
	}

	$titel = trim( (string) $a['titel'] );
	$kopf  = $titel !== '' ? '<h2 class="kundenlogos__titel">' . esc_html( $titel ) . '</h2>' : '';

	return '<div class="kundenlogos">' . $kopf . $liste . '</div>';
} );
