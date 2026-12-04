<?php
/**
 * Farbauswahl unter der Galerie (linke Spalte), Entscheidung Markus 04.12.2026.
 *
 * Bei variablen Produkten mit Farbkreisen (media-lab-woocommerce, Filter mlw_variation_swatches) wandern die Farbkreise samt
 * Überschrift und Farbname per Skript aus dem Variationsformular in die Spalte unter die Galerie. Die Größenkacheln rücken dadurch
 * im Formular hoch, beide Spalten sind etwa gleich hoch. Das Auswahlfeld bleibt im Formular und ist weiter die einzige Quelle der
 * Wahrheit (die Farbkreise haben ihre Klick-Handler selbst). Unter 768 px bleiben die Farbkreise im Formular.
 *
 * Das Zwei-Spalten-Raster liefert assets/farbe-links.css über die body-Klasse ml-color-left. Die leere Box (#ml-color-box) steht
 * direkt nach der Galerie (woocommerce_before_single_product_summary, Prio 21, die Galerie hat 20).
 *
 * Dazu: Der Button "Zur Anfrage hinzufügen" (media-lab-woocommerce, Prio 31) steht am Ende der Spalte, nach Preis und Gesamtsumme (Prio 34).
 *
 * Abschaltbar: add_filter( 'ml_sku_color_left', '__return_false' );
 */

if ( ! defined( 'ABSPATH' ) ) exit;

function ml_sku_color_left_active( $product ): bool {
    if ( ! apply_filters( 'ml_sku_color_left', true ) ) {
        return false;
    }
    if ( ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) ) {
        return false;
    }
    if ( ! apply_filters( 'mlw_variation_swatches', false ) ) {
        return false;
    }
    // Konfigurierbare Produkte haben statt des Variationsformulars den Wizard
    if ( function_exists( 'get_field' ) && get_field( 'is_configurable', $product->get_id() ) ) {
        return false;
    }
    // Produkte mit nur einer Farbe zeigen die Farbmatrix (Kacheln mit Mengenfeld, media-lab-woocommerce ab 2.44.0): kein Farbfeld links
    if ( class_exists( 'MediaLab_Variation_Size_Matrix' ) && method_exists( 'MediaLab_Variation_Size_Matrix', 'mode_for' )
        && MediaLab_Variation_Size_Matrix::mode_for( $product ) === 'color' ) {
        return false;
    }
    $attributes = $product->get_variation_attributes();
    return ! empty( $attributes['pa_color'] );
}

add_filter( 'body_class', function ( $classes ) {
    if ( is_singular( 'product' ) && function_exists( 'wc_get_product' ) && ml_sku_color_left_active( wc_get_product( get_queried_object_id() ) ) ) {
        $classes[] = 'ml-color-left';
    }
    return $classes;
} );

add_action( 'woocommerce_before_single_product_summary', function () {
    global $product;
    if ( ml_sku_color_left_active( $product ) ) {
        echo '<div class="ml-color-box" id="ml-color-box"></div>';
    }
}, 21 );

add_action( 'wp_enqueue_scripts', function () {
    if ( ! function_exists( 'is_product' ) || ! is_product() || ! function_exists( 'wc_get_product' ) ) {
        return;
    }
    if ( ! ml_sku_color_left_active( wc_get_product( get_queried_object_id() ) ) ) {
        return;
    }
    $dir = __DIR__ . '/../assets/';
    $css = $dir . 'farbe-links.css';
    $js  = $dir . 'farbe-links.js';
    wp_enqueue_style( 'ml-sku-farbe-links', plugins_url( 'assets/farbe-links.css', __DIR__ ), [], file_exists( $css ) ? (string) filemtime( $css ) : null );
    wp_enqueue_script( 'ml-sku-farbe-links', plugins_url( 'assets/farbe-links.js', __DIR__ ), [], file_exists( $js ) ? (string) filemtime( $js ) : null, true );
}, 30 );

// Button "Zur Anfrage hinzufuegen" ans Ende der Spalte: nach dem Preis (Prio 32), vor dem Preis stand er bisher (Prio 31).
// Die Summenzeile (Gesamt ... Stueck) setzt das Skript direkt hinter den Preis, der Button folgt danach.
add_action( 'woocommerce_before_single_product_summary', function () {
    global $product;
    if ( ! ml_sku_color_left_active( $product ) ) {
        return;
    }
    $callback = [ 'MediaLab_Wishlist_Frontend', 'render_single_button' ];
    $priority = has_action( 'woocommerce_single_product_summary', $callback );
    if ( $priority !== false ) {
        remove_action( 'woocommerce_single_product_summary', $callback, $priority );
        add_action( 'woocommerce_single_product_summary', $callback, 34 );
    }
}, 1 );

/**
 * Der Button "Zur Anfrage hinzufügen" steht am Ende der Zusammenfassung, hinter Preis und Gesamtsumme (Entscheidung Markus 04.12.2026).
 * Das Starter-Kit hängt ihn bei Prio 31 ein, der Preis steht bei 32, die Summenzeile sitzt per Skript direkt hinter dem Preis.
 * Abschaltbar: add_filter( 'ml_sku_button_last', '__return_false' );
 */
add_action( 'wp', function () {
    if ( ! is_singular( 'product' ) || ! class_exists( 'MediaLab_Wishlist_Frontend' ) || ! apply_filters( 'ml_sku_button_last', true ) ) {
        return;
    }
    $callback = [ 'MediaLab_Wishlist_Frontend', 'render_single_button' ];
    if ( has_action( 'woocommerce_single_product_summary', $callback ) === 31 ) {
        remove_action( 'woocommerce_single_product_summary', $callback, 31 );
        add_action( 'woocommerce_single_product_summary', $callback, 34 );
    }
} );
