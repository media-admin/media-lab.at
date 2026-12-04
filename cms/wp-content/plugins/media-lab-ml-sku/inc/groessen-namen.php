<?php
/**
 * Schreibweise der Konfektionsgrößen (12/2026)
 *
 * Die Lieferanten schreiben Buchstabengrößen unterschiedlich (MidOcean: s, m, l, xl, xxl, 4xl, andere: XXS, 3XL, 5XL). Auf der
 * Produktseite (Größenmatrix), in der Wunschliste und in der Anfrage steht der Name des pa_size-Begriffs. Dieses Modul schreibt
 * Buchstabengrößen groß (s -> S, xxl -> XXL, 4xl -> 4XL, s/m -> S/M):
 *
 *   1. Neue Begriffe: Filter pre_insert_term, also auch beim Anlegen durch WP All Import.
 *   2. Bestehende Begriffe, einmalig: wp ml-groessen-namen [--dry-run]
 *
 * Geändert wird nur der Name des Begriffs, nie der Slug. Der Import findet die Begriffe über den Slug, die Zuordnung in
 * data/groessen.csv (Spalte slug) bleibt gültig. Zahlen- und Wortgrößen (10_S, 104, 6m, child, large ...) bleiben unverändert.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Großgeschriebene Form einer Buchstabengröße, sonst der Name unverändert.
 * Erkannt werden XXXS bis XXXL, 3XS bis 9XL, S, M, L und Doppelgrößen mit / oder - (S/M, L/XL).
 */
function ml_gn_normalize( $name ) {
	$name = (string) $name;
	$tok  = '(?:\d{1,2}x[sl]|x{1,3}[sl]|[sml])';
	if ( preg_match( '#^\s*' . $tok . '(?:\s*[/-]\s*' . $tok . ')?\s*$#i', $name ) ) {
		return strtoupper( trim( $name ) );
	}
	return $name;
}

// Neue Begriffe von pa_size gleich in der richtigen Schreibweise anlegen (auch durch WP All Import)
add_filter( 'pre_insert_term', function ( $term, $taxonomy ) {
	if ( $taxonomy === 'pa_size' && is_string( $term ) ) {
		return ml_gn_normalize( $term );
	}
	return $term;
}, 10, 2 );

if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
	/** wp ml-groessen-namen: Namen bestehender pa_size-Begriffe in Großbuchstaben schreiben. */
	class ML_Groessen_Namen_CLI {
		/**
		 * Schreibt Buchstabengrößen von pa_size groß (s -> S). Nur der Name, nie der Slug.
		 *
		 * ## OPTIONS
		 *
		 * [--dry-run]
		 * : Nur anzeigen, was geändert würde.
		 */
		public function __invoke( $args, $assoc_args ) {
			$dry   = ! empty( $assoc_args['dry-run'] );
			$terms = get_terms( array( 'taxonomy' => 'pa_size', 'hide_empty' => false ) );
			if ( is_wp_error( $terms ) ) {
				WP_CLI::error( $terms->get_error_message() );
			}
			$changed = 0;
			foreach ( $terms as $term ) {
				$new = ml_gn_normalize( $term->name );
				if ( $new === $term->name ) {
					continue;
				}
				WP_CLI::log( sprintf( '%s: "%s" -> "%s"', $term->slug, $term->name, $new ) );
				if ( ! $dry ) {
					$res = wp_update_term( $term->term_id, 'pa_size', array( 'name' => $new, 'slug' => $term->slug ) );
					if ( is_wp_error( $res ) ) {
						WP_CLI::warning( $term->slug . ': ' . $res->get_error_message() );
						continue;
					}
				}
				$changed++;
			}
			WP_CLI::success( sprintf( '%d von %d Begriffen %s.', $changed, count( $terms ), $dry ? 'würden geändert (Probelauf)' : 'geändert' ) );
		}
	}
	WP_CLI::add_command( 'ml-groessen-namen', 'ML_Groessen_Namen_CLI' );
}
