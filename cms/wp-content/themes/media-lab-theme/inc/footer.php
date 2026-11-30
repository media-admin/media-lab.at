<?php
/**
 * Footer-Helfer
 *
 * - Widget-Bereich "Footer Newsletter" (vierte Spalte, bleibt leer = Spalte entfällt)
 * - Kontaktblock und Social-Links aus den ACF-Optionen des Top-Headers
 *   (Agency Core → Top Header). Der Top-Header selbst muss dafür nicht aktiv sein.
 * - Menüspalte mit Überschrift aus dem Menünamen
 *
 * @package custom-theme
 */

defined('ABSPATH') || exit;

/**
 * Widget-Bereich für den Newsletter-Einstieg im Footer.
 * Inhalt: Überschrift, Text und Fluent-Form-Shortcode als Blöcke.
 * Erst befüllen, wenn Einwilligung, Double Opt-in und Versand geprüft sind.
 */
add_action('widgets_init', function () {
    register_sidebar(array(
        'name'          => __('Footer Newsletter', 'custom-theme'),
        'id'            => 'footer-newsletter',
        'description'   => __('Vierte Footer-Spalte (Newsletter-Anmeldung). Bleibt der Bereich leer, wird die Spalte nicht ausgegeben.', 'custom-theme'),
        'before_widget' => '<div id="%1$s" class="footer-widget %2$s">',
        'after_widget'  => '</div>',
        'before_title'  => '<h2 class="site-footer__heading">',
        'after_title'   => '</h2>',
    ));
});

/**
 * Menüspalte: Überschrift = Menüname (in WordPress unter Design → Menüs vergeben).
 *
 * @param string $location Menü-Position (footer, footer-company)
 */
function ml_footer_menu_column($location) {
    if (!has_nav_menu($location)) {
        return;
    }

    $locations = get_nav_menu_locations();
    $menu      = isset($locations[$location]) ? wp_get_nav_menu_object($locations[$location]) : null;
    $heading   = $menu ? $menu->name : '';
    ?>
    <div class="site-footer__col">
        <?php if ($heading) : ?>
            <h2 class="site-footer__heading"><?php echo esc_html($heading); ?></h2>
        <?php endif; ?>
        <?php
        wp_nav_menu(array(
            'theme_location'       => $location,
            'menu_class'           => 'footer-nav__list',
            'container'            => 'nav',
            'container_class'      => 'footer-nav',
            'container_aria_label' => $heading ?: __('Footer Navigation', 'custom-theme'),
            'depth'                => 1,
            'fallback_cb'          => false,
        ));
        ?>
    </div>
    <?php
}

/**
 * Kontaktblock (Adresse, Telefon, E-Mail) und Social-Links.
 * Öffnungszeiten werden bewusst nicht ausgegeben (Entscheidung Markus 23.11.2026).
 */
function ml_footer_contact() {
    if (!function_exists('get_field')) {
        return;
    }

    $address = get_field('top_header_address', 'option');
    $phone   = get_field('top_header_phone', 'option');
    $email   = get_field('top_header_email', 'option');
    $social  = get_field('top_header_social', 'option');

    $has_address = !empty($address['enable']) && (!empty($address['street']) || !empty($address['city']));
    $has_phone   = !empty($phone['enable']) && !empty($phone['number']);
    $has_email   = !empty($email['enable']) && !empty($email['address']);

    if ($has_address || $has_phone || $has_email) :
        ?>
        <address class="site-footer__contact">
            <?php if ($has_address) : ?>
                <span class="site-footer__contact-item">
                    <?php echo esc_html(trim(($address['street'] ?? '') . ', ' . ($address['city'] ?? ''), ', ')); ?>
                </span>
            <?php endif; ?>
            <?php if ($has_phone) : ?>
                <a class="site-footer__contact-item" href="tel:<?php echo esc_attr(preg_replace('/\s+/', '', $phone['number'])); ?>">
                    <?php echo esc_html(!empty($phone['display']) ? $phone['display'] : $phone['number']); ?>
                </a>
            <?php endif; ?>
            <?php if ($has_email) : ?>
                <a class="site-footer__contact-item" href="mailto:<?php echo esc_attr($email['address']); ?>">
                    <?php echo esc_html($email['address']); ?>
                </a>
            <?php endif; ?>
        </address>
        <?php
    endif;

    if (empty($social['enable'])) {
        return;
    }

    $labels = array(
        'facebook'  => 'Facebook',
        'instagram' => 'Instagram',
        'linkedin'  => 'LinkedIn',
        'twitter'   => 'X / Twitter',
        'youtube'   => 'YouTube',
        'xing'      => 'Xing',
    );

    $order = function_exists('medialab_get_top_header_social_order')
        ? medialab_get_top_header_social_order()
        : array_keys($labels);

    $links = array();
    foreach ($order as $key) {
        if (!empty($labels[$key]) && !empty($social[$key])) {
            $links[$key] = $social[$key];
        }
    }

    if (!$links) {
        return;
    }
    ?>
    <ul class="site-footer__social" aria-label="<?php esc_attr_e('Social Media', 'custom-theme'); ?>">
        <?php foreach ($links as $key => $url) : ?>
            <li>
                <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer">
                    <?php echo esc_html($labels[$key]); ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
}
