<?php
/**
 * Archiv-Template: Leistungen (CPT "service") unter /leistungen/
 *
 * Übersicht aller veröffentlichten Leistungen, gruppiert nach Leistungs-Kategorie
 * (service_category: Digital · Marke & Kommunikation · Werbetechnik & Werbemittel).
 * Reihenfolge der Gruppen = Reihenfolge der Kategorien (ID), Reihenfolge der Leistungen = "Reihenfolge" im Editor (menu_order).
 * Karte: Titel + Textauszug, die ganze Karte ist ein Link. Leistungen ohne Kategorie stehen am Ende.
 *
 * @package custom-theme
 */

get_header();
get_template_part( 'template-parts/components/breadcrumbs' );

// Beiträge nach Kategorie gruppieren
$groups  = [];
$ungroup = [];
$terms   = get_terms( [ 'taxonomy' => 'service_category', 'hide_empty' => true, 'orderby' => 'term_id', 'order' => 'ASC' ] );
$terms   = is_array( $terms ) ? $terms : [];
foreach ( $terms as $term ) {
    $groups[ $term->term_id ] = [ 'name' => $term->name, 'posts' => [] ];
}
while ( have_posts() ) {
    the_post();
    $post_terms = get_the_terms( get_the_ID(), 'service_category' );
    if ( is_array( $post_terms ) && $post_terms && isset( $groups[ $post_terms[0]->term_id ] ) ) {
        $groups[ $post_terms[0]->term_id ]['posts'][] = get_post();
    } else {
        $ungroup[] = get_post();
    }
}
wp_reset_postdata();

$render_cards = static function ( array $posts ) {
    ?>
    <div class="service-archive__grid">
        <?php foreach ( $posts as $p ) :
            $excerpt = has_excerpt( $p ) ? wp_strip_all_tags( get_the_excerpt( $p ) ) : '';
            $thumb   = get_post_thumbnail_id( $p );
        ?>
            <a class="service-tile" href="<?php echo esc_url( get_permalink( $p ) ); ?>">
                <?php if ( $thumb ) : ?>
                    <span class="service-tile__media"><?php echo wp_get_attachment_image( $thumb, 'medium_large', false, [ 'class' => 'service-tile__image', 'loading' => 'lazy' ] ); ?></span>
                <?php endif; ?>
                <span class="service-tile__body">
                    <?php echo ml_service_icon_html( $p->ID, 'service-tile__icon' ); ?>
                    <span class="service-tile__title"><?php echo esc_html( get_the_title( $p ) ); ?></span>
                    <?php if ( $excerpt ) : ?>
                        <span class="service-tile__text"><?php echo esc_html( wp_trim_words( $excerpt, 28, '…' ) ); ?></span>
                    <?php endif; ?>
                    <span class="service-tile__more"><?php esc_html_e( 'Mehr erfahren', 'custom-theme' ); ?> <span aria-hidden="true">→</span></span>
                </span>
            </a>
        <?php endforeach; ?>
    </div>
    <?php
};
?>

<main id="primary" class="site-main service-archive">

    <header class="service-archive__header">
        <div class="container">
            <h1 class="service-archive__title"><?php post_type_archive_title(); ?></h1>
        </div>
    </header>

    <?php foreach ( $groups as $group ) : if ( empty( $group['posts'] ) ) continue; ?>
        <section class="service-archive__group">
            <div class="container">
                <h2 class="service-archive__group-title"><?php echo esc_html( $group['name'] ); ?></h2>
                <?php $render_cards( $group['posts'] ); ?>
            </div>
        </section>
    <?php endforeach; ?>

    <?php if ( $ungroup ) : ?>
        <section class="service-archive__group">
            <div class="container">
                <?php if ( $groups ) : ?>
                    <h2 class="service-archive__group-title"><?php esc_html_e( 'Weitere Leistungen', 'custom-theme' ); ?></h2>
                <?php endif; ?>
                <?php $render_cards( $ungroup ); ?>
            </div>
        </section>
    <?php endif; ?>

</main>

<?php get_footer(); ?>
