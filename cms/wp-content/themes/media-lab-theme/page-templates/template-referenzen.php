<?php
/**
 * Template Name: Referenzen
 *
 * Aufbau: Einstieg, ausgewählte Projekte (mit Leistungsfilter), Logo-Reihe und
 * Referenzkarte, Abschluss. Texte und Abfragen kommen aus dem Projekt-Plugin
 * (inc/referenzen-seite.php), damit das Template nur den Rahmen enthält.
 *
 * Abschnitte ohne Inhalt (keine freigegebenen Projekte, Logos oder Standorte)
 * werden samt Überschrift nicht ausgegeben.
 *
 * @package Custom_Theme
 */
if ( ! defined( 'ABSPATH' ) ) exit;

get_header();
get_template_part( 'template-parts/hero-image' );
get_template_part( 'template-parts/components/breadcrumbs' );

$ready = function_exists( 'medialab_referenzen_texte' )
    && function_exists( 'medialab_render_referenzen_projekte' )
    && function_exists( 'medialab_render_referenzen_logos' );

$t        = $ready ? medialab_referenzen_texte() : array();
$projekte = $ready ? medialab_render_referenzen_projekte() : '';
$logos    = $ready ? medialab_render_referenzen_logos() : '';
$karte    = $ready && function_exists( 'medialab_render_referenzkarte' ) ? medialab_render_referenzkarte() : '';
?>

<main id="primary" class="site-main referenzen">

    <?php if ( ! $ready ) : ?>
        <div class="container">
            <?php if ( current_user_can( 'manage_options' ) ) : ?>
                <p>Hinweis für Administratoren: Das Projekt-Plugin mit <code>inc/referenzen-seite.php</code> ist nicht geladen.</p>
            <?php endif; ?>
        </div>
    <?php else : ?>

        <section class="referenzen__abschnitt referenzen__einstieg">
            <div class="container">
                <p class="referenzen__dachzeile"><?php echo esc_html( $t['dachzeile'] ); ?></p>
                <h1 class="referenzen__titel"><?php echo esc_html( $t['h1'] ); ?></h1>
                <p class="referenzen__einleitung"><?php echo esc_html( $t['einstieg'] ); ?></p>
            </div>
        </section>

        <?php if ( $projekte !== '' ) : ?>
            <section class="referenzen__abschnitt referenzen__projekte" aria-labelledby="referenzen-projekte-titel">
                <div class="container">
                    <header class="referenzen__kopf">
                        <h2 id="referenzen-projekte-titel"><?php echo esc_html( $t['projekte_h2'] ); ?></h2>
                        <p><?php echo esc_html( $t['projekte_text'] ); ?></p>
                    </header>
                    <?php echo $projekte; // phpcs:ignore WordPress.Security.EscapeOutput -- in der Render-Funktion escaped ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ( $logos !== '' || $karte !== '' ) : ?>
            <section class="referenzen__abschnitt referenzen__kunden" aria-labelledby="referenzen-kunden-titel">
                <div class="container">
                    <header class="referenzen__kopf">
                        <h2 id="referenzen-kunden-titel"><?php echo esc_html( $t['logos_h2'] ); ?></h2>
                        <p><?php echo esc_html( $t['logos_text'] ); ?></p>
                    </header>
                    <?php echo $logos; // phpcs:ignore WordPress.Security.EscapeOutput -- in der Render-Funktion escaped ?>
                    <?php if ( $karte !== '' ) : ?>
                        <div class="referenzen__karte">
                            <?php echo $karte; // phpcs:ignore WordPress.Security.EscapeOutput -- in der Render-Funktion escaped ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <section class="referenzen__abschnitt referenzen__abschluss" aria-labelledby="referenzen-abschluss-titel">
            <div class="container">
                <h2 id="referenzen-abschluss-titel"><?php echo esc_html( $t['abschluss_h2'] ); ?></h2>
                <p><?php echo esc_html( $t['abschluss_text'] ); ?></p>
                <a class="btn btn--primary" href="<?php echo esc_url( medialab_referenzen_cta_url() ); ?>"><?php echo esc_html( $t['abschluss_button'] ); ?></a>
            </div>
        </section>

    <?php endif; ?>

</main>

<?php get_footer(); ?>
