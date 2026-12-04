<?php
/**
 * Einheitliche Preisanzeige auf der Produktseite, Entscheidung Markus 04.12.2026.
 *
 * Gilt für alle Produkttypen (einfaches Produkt, Farbmatrix, Größenmatrix), unabhängig von der Farbauswahl links
 * (inc/farbe-links.php). Das Skript hört auf das Ereignis mlw:price-updated des Shops (media-lab-woocommerce), die Regeln
 * stehen in assets/preisanzeige.js und assets/preisanzeige.css.
 *
 * Abschaltbar: add_filter( 'ml_sku_unified_price', '__return_false' );
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'wp_enqueue_scripts', function () {
    if ( ! function_exists( 'is_product' ) || ! is_product() || ! apply_filters( 'ml_sku_unified_price', true ) ) {
        return;
    }
    $dir = __DIR__ . '/../assets/';
    $css = $dir . 'preisanzeige.css';
    $js  = $dir . 'preisanzeige.js';
    wp_enqueue_style( 'ml-sku-preisanzeige', plugins_url( 'assets/preisanzeige.css', __DIR__ ), [], file_exists( $css ) ? (string) filemtime( $css ) : null );
    wp_enqueue_script( 'ml-sku-preisanzeige', plugins_url( 'assets/preisanzeige.js', __DIR__ ), [], file_exists( $js ) ? (string) filemtime( $js ) : null, true );
}, 30 );
