<?php
/**
 * Custom Taxonomies Registration
 * 
 * @package MediaLab_Project
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Register Custom Taxonomies
 *
 * Hinweis: faq_category und carousel_category sind in custom-post-types.php ebenfalls
 * registriert. Diese Datei wird danach geladen und überschreibt die Registrierung. Ohne
 * 'show_ui' => true gilt bei 'public' => false auch show_ui = false: keine Menüseite
 * und im Beitrags-Editor kein Kategorie-Feld. Darum steht show_ui hier ausdrücklich.
 */
function medialab_project_register_taxonomies() {
    
    // Project Category
    register_taxonomy('project_category', 'project', array(
        'labels' => array(
            'name' => 'Projekt Kategorien',
            'singular_name' => 'Projekt Kategorie',
        ),
        'hierarchical' => true,
        'public' => true,
        'show_in_rest' => true,
        'show_admin_column' => true,
    ));
    
    // Service Category
    register_taxonomy('service_category', 'service', array(
        'labels' => array(
            'name' => 'Leistungs-Kategorien',
            'singular_name' => 'Leistungs-Kategorie',
        ),
        'hierarchical' => true,
        'public' => true,
        'show_in_rest' => true,
        'show_admin_column' => true,
    ));
    
    // FAQ Category
    register_taxonomy('faq_category', 'faq', array(
        'labels' => array(
            'name' => 'FAQ Kategorien',
            'singular_name' => 'FAQ Kategorie',
        ),
        'hierarchical' => true,
        'public' => false,
        'show_ui' => true,
        'show_in_nav_menus' => false,
        'show_tagcloud' => false,
        'show_in_rest' => true,
        'show_admin_column' => true,
    ));
    
    // Carousel Category
    register_taxonomy('carousel_category', 'carousel', array(
        'labels' => array(
            'name' => 'Karussell Kategorien',
            'singular_name' => 'Karussell Kategorie',
        ),
        'hierarchical' => true,
        'public' => false,
        'show_ui' => true,
        'show_in_nav_menus' => false,
        'show_tagcloud' => false,
        'show_in_rest' => true,
        'show_admin_column' => true,
    ));
    
    // Job Category
    register_taxonomy('job_category', 'job', array(
        'labels' => array(
            'name' => 'Job Categories',
            'singular_name' => 'Job Category',
        ),
        'hierarchical' => true,
        'public' => true,
        'show_in_rest' => true,
        'show_admin_column' => true,
    ));
    
    // Job Type
    register_taxonomy('job_type', 'job', array(
        'labels' => array(
            'name' => 'Job Types',
            'singular_name' => 'Job Type',
        ),
        'hierarchical' => true,
        'public' => true,
        'show_in_rest' => true,
        'show_admin_column' => true,
    ));
    
    // Job Location
    register_taxonomy('job_location', 'job', array(
        'labels' => array(
            'name' => 'Job Locations',
            'singular_name' => 'Job Location',
        ),
        'hierarchical' => true,
        'public' => true,
        'show_in_rest' => true,
        'show_admin_column' => true,
    ));
}
add_action('init', 'medialab_project_register_taxonomies');
