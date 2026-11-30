</main><!-- #main-content: in header.php geöffnet, hier schließen, damit der Footer nicht im <main> steckt -->

<footer class="site-footer">
    <div class="container">

        <?php
        // ── Newsletter: eigene Zeile über den Spalten (Bereich entfällt, wenn der Widget-Bereich leer ist) ──
        if (is_active_sidebar('footer-newsletter')) : ?>
            <div class="site-footer__newsletter">
                <?php dynamic_sidebar('footer-newsletter'); ?>
            </div>
        <?php endif; ?>

        <div class="site-footer__inner">
            <?php
            // ── Logo oder Site-Name ───────────────────────────────────────
            $logo = function_exists('get_field') ? get_field('logo_desktop', 'option') : null;
            // Dunkelmodus-Variante (optional): nur wenn der Dunkelmodus eingeschaltet ist, ohne gespeicherten Wert gilt: an
            $dark_mode_on = function_exists('get_field') ? get_field('dark_mode_enabled', 'option') : null;
            $dark_mode_on = ($dark_mode_on === null || $dark_mode_on === '') ? true : (bool) $dark_mode_on;
            $logo_dark    = ($dark_mode_on && function_exists('get_field')) ? get_field('logo_desktop_dark', 'option') : null;
            if ( ! $logo_dark || empty( $logo_dark['url'] ) || ( $logo && ! empty( $logo['url'] ) && $logo_dark['url'] === $logo['url'] ) ) {
                $logo_dark = null;
            }
            ?>
            <div class="site-footer__col site-footer__brand">
                <?php if ( $logo && ! empty( $logo['url'] ) ) : ?>
                    <a href="<?php echo esc_url( home_url('/') ); ?>" class="site-footer__logo-link">
                        <img
                            src="<?php echo esc_url( $logo['url'] ); ?>"
                            alt="<?php bloginfo('name'); ?>"
                            class="site-footer__logo<?php echo $logo_dark ? ' site-footer__logo--light' : ''; ?>"
                            loading="lazy"
                        >
                        <?php if ( $logo_dark ) : ?>
                        <img
                            src="<?php echo esc_url( $logo_dark['url'] ); ?>"
                            alt="<?php bloginfo('name'); ?>"
                            class="site-footer__logo site-footer__logo--dark"
                            loading="lazy"
                        >
                        <?php endif; ?>
                    </a>
                <?php else : ?>
                    <a href="<?php echo esc_url( home_url('/') ); ?>" class="site-footer__site-name">
                        <?php bloginfo('name'); ?>
                    </a>
                <?php endif; ?>

                <?php
                $tagline = get_bloginfo('description');
                if ($tagline) : ?>
                    <p class="site-footer__tagline"><?php echo esc_html($tagline); ?></p>
                <?php endif; ?>

                <?php
                // ── Kontakt + Social (ACF-Optionen des Top-Headers) ───────────
                if (function_exists('ml_footer_contact')) {
                    ml_footer_contact();
                }
                ?>
            </div>

            <?php
            // ── Menüspalten: Überschrift = Menüname ───────────────────────────
            if (function_exists('ml_footer_menu_column')) {
                ml_footer_menu_column('footer');
                ml_footer_menu_column('footer-company');
            }
            ?>

        </div><!-- .site-footer__inner -->

        <div class="site-footer__bottom">

            <p class="site-footer__copyright">
                &copy; <?php echo date('Y'); ?> <?php bloginfo('name'); ?>.
                <?php esc_html_e('Alle Rechte vorbehalten.', 'custom-theme'); ?>
            </p>

            <?php
            // ── Footer Legal Navigation ───────────────────────────────────────────
            if ( has_nav_menu('footer-legal') ) :
                wp_nav_menu([
                    'theme_location'       => 'footer-legal',
                    'menu_class'           => 'footer-legal__list',
                    'container'            => 'nav',
                    'container_class'      => 'footer-legal',
                    'container_aria_label' => __('Rechtliche Links', 'custom-theme'),
                    'depth'                => 1,       // Nur eine Ebene – keine Submenüs
                    'fallback_cb'          => false,
                ]);
            endif;
            ?>

        </div><!-- .site-footer__bottom -->

        <?php
        // Agentur-Credit: Standard an, abschaltbar unter Agency Core → Logo / Globale Einstellungen
        $footer_credit_on = function_exists('get_field') ? get_field('footer_credit_enabled', 'option') : null;
        $footer_credit_on = ($footer_credit_on === null || $footer_credit_on === '') ? true : (bool) $footer_credit_on;
        if ( $footer_credit_on ) :
        ?>
        <div class="site-footer__credit">

            <p>
                <?php esc_html_e('Konzept und Programmierung:', 'custom-theme'); ?>
                    <a 
                    href="https://www.media-lab.at"
                    target="_blank"
                    rel="noopener noreferrer"
                >Media Lab Tritremmel GmbH</a>
            </p>
        </div>
        <?php endif; ?>

    </div><!-- .container -->
</footer>

</div><!-- #page -->

<?php
// ── Back-to-Top Button ────────────────────────────────────────────────────
if ( function_exists('get_field') && get_field('btt_enabled', 'option') ) : ?>
<button
    class="back-to-top"
    aria-label="<?php esc_attr_e('Zurück nach oben', 'custom-theme'); ?>"
    type="button"
>
    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
        <polyline points="18 15 12 9 6 15"></polyline>
    </svg>
</button>
<?php endif; ?>

<?php 
// ── Media-Lab AI Agent Widget (falls aktiviert) ─────────────────────────────
if (function_exists('mlt_ai_render_widget')) { mlt_ai_render_widget(); } ?>

<?php wp_footer(); ?>
</body>
</html>
