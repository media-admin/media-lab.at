<?php
/**
 * Template Name: Blockseite (ohne Titel)
 *
 * Für Seiten, deren Inhalt vollständig aus dem Block-Editor kommt (z. B. Agentur):
 * Der Hero-Block liefert die H1, deshalb gibt das Template weder den Seitentitel noch
 * einen Container aus. Blöcke mit voller Breite (Hero, CTA-Banner) laufen bis an den
 * Rand, Textabschnitte setzen ihren Container selbst (Gruppen-Block mit der Klasse
 * "container"). Die Abschnittsstile teilt sich das Template mit der Startseite
 * (Klasse site-main--home, siehe assets/src/scss/pages/_home.scss).
 *
 * @package CustomTheme
 */

get_header();
?>

<main id="primary" class="site-main site-main--blocks site-main--home">
    <?php
    while ( have_posts() ) :
        the_post();
        ?>
        <article <?php post_class( 'blocks-article' ); ?>>
            <div class="entry-content blocks-content">
                <?php the_content(); ?>
            </div>
        </article>
        <?php
    endwhile;
    ?>
</main>

<?php
get_footer();
