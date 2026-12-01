<?php
/**
 * Template Name: Homepage
 *
 * Startseite: Der Inhalt kommt vollständig aus dem Block-Editor (Hero-Block mit H1,
 * Kachel-Raster, Abschluss-Banner usw.). Das Template gibt deshalb weder den
 * Seitentitel noch einen Container aus: Blöcke mit voller Breite (Hero, CTA-Banner)
 * laufen bis an den Rand, Textabschnitte setzen ihren Container selbst
 * (Gruppen-Block mit der Klasse "container").
 *
 * @package CustomTheme
 */

get_header();
?>

<main id="primary" class="site-main site-main--home">
    <?php
    while ( have_posts() ) :
        the_post();
        ?>
        <article <?php post_class( 'home-article' ); ?>>
            <div class="entry-content home-content">
                <?php the_content(); ?>
            </div>
        </article>
        <?php
    endwhile;
    ?>
</main>

<?php
get_footer();
