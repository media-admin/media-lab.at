<?php
/**
 * Single Template: Leistung (CPT "service")
 *
 * Aufbau: Kopfbereich → Editor-Inhalt → Preiskarten → Ablauf →
 *         weiterer Inhalt → FAQ → Abschluss-CTA.
 * Buttons: ein gemeinsamer Button (cta_label/cta_link) für Kopfbereich, Preiskarten und
 *          Abschluss; optional ein zweiter Kopf-Button (cta2_*) und ein eigener
 *          Abschluss-Button (closing_cta_*). Der Ablauf hat den Anker #ablauf.
 * Felder: ACF-Gruppe "Leistungsseite (Aufbau)" (group_service_page).
 * Leere Abschnitte werden nicht ausgegeben.
 *
 * @package custom-theme
 */

get_header();
get_template_part( 'template-parts/components/breadcrumbs' );
?>

<main id="primary" class="site-main service">

<?php
while ( have_posts() ) :
    the_post();

    $post_id  = get_the_ID();
    $has_acf  = function_exists( 'get_field' );
    $f        = static function ( $name ) use ( $post_id, $has_acf ) {
        return $has_acf ? get_field( $name, $post_id ) : null;
    };

    $cta      = ml_service_cta( $post_id );
    $cta2     = ml_service_cta2( $post_id );
    $c_cta    = ml_service_closing_cta( $post_id );
    $headline = trim( (string) $f( 'hero_headline' ) );
    $lead     = has_excerpt() ? get_the_excerpt() : '';
    $hero_img = (int) $f( 'hero_image' );

    $cards    = $f( 'price_cards' );
    $steps    = $f( 'process_steps' );
    $faqs     = ml_service_faq_items( $post_id );
    $refs     = ml_service_reference_items( $post_id );
    $quotes   = ml_service_testimonial_items( $post_id );
    $extra    = $f( 'extra_content' );
    $after_pr = $f( 'after_price_content' );
    $c_title  = trim( (string) $f( 'closing_title' ) );
    $c_text   = trim( (string) $f( 'closing_text' ) );
    $hl_tags  = [ 'em' => [] ];   // Hervorhebung in Überschriften: <em>Wort</em>

    $btn_html = static function ( array $btn, $class = 'btn btn--primary' ) {
        printf(
            '<a class="%1$s" href="%2$s"%3$s>%4$s</a>',
            esc_attr( $class ),
            esc_url( $btn['url'] ),
            '_blank' === $btn['target'] ? ' target="_blank" rel="noopener"' : '',
            esc_html( $btn['label'] )
        );
    };
    $cta_html = static function ( $class = 'btn btn--primary' ) use ( $btn_html, $cta ) {
        $btn_html( $cta, $class );
    };
?>

    <article id="post-<?php the_ID(); ?>" <?php post_class( 'service__article' ); ?>>

        <?php /* ── Kopfbereich ──────────────────────────────────────── */ ?>
        <header class="service-hero has-shapes<?php echo $hero_img ? ' service-hero--has-image' : ''; ?>">
            <div class="container service-hero__inner">
                <div class="service-hero__text">
                    <?php echo ml_service_icon_html( $post_id, 'service-hero__icon' ); ?>
                    <p class="service-hero__eyebrow hl-eyebrow"><?php the_title(); ?></p>
                    <h1 class="service-hero__title hl-display"><?php echo wp_kses( $headline !== '' ? $headline : get_the_title(), $hl_tags ); ?></h1>
                    <?php if ( $lead ) : ?>
                        <div class="service-hero__lead"><?php echo wp_kses_post( wpautop( $lead ) ); ?></div>
                    <?php endif; ?>
                    <div class="service-hero__actions">
                        <?php
                        $cta_html();
                        if ( $cta2 ) {
                            $btn_html( $cta2, 'btn btn--outline' );
                        }
                        ?>
                    </div>
                </div>
                <?php if ( $hero_img ) : ?>
                    <div class="service-hero__media">
                        <?php
                        echo wp_get_attachment_image( $hero_img, 'large', false, [
                            'class'         => 'service-hero__image',
                            'loading'       => 'eager',
                            'fetchpriority' => 'high',
                        ] );
                        ?>
                    </div>
                <?php endif; ?>
            </div>
        </header>

        <?php /* ── Editor-Inhalt ───────────────────────────────────── */ ?>
        <?php if ( '' !== trim( get_the_content() ) ) : ?>
        <section class="service-section service-section--content">
            <div class="container">
                <div class="entry-content service-content"><?php the_content(); ?></div>
            </div>
        </section>
        <?php endif; ?>

        <?php /* ── Preiskarten ─────────────────────────────────────── */ ?>
        <?php if ( ! empty( $cards ) ) : ?>
        <section class="service-section service-prices">
            <div class="container">
                <?php if ( $t = $f( 'price_heading' ) ) : ?>
                    <h2 class="service-section__title"><?php echo wp_kses( $t, $hl_tags ); ?></h2>
                <?php endif; ?>
                <?php if ( $t = $f( 'price_lead' ) ) : ?>
                    <p class="service-section__lead"><?php echo esc_html( $t ); ?></p>
                <?php endif; ?>

                <div class="service-prices__grid">
                    <?php foreach ( $cards as $card ) :
                        $features = ml_service_features( $card['features'] ?? '' );
                    ?>
                    <div class="service-price<?php echo ! empty( $card['featured'] ) ? ' service-price--featured' : ''; ?>">
                        <h3 class="service-price__title"><?php echo esc_html( $card['title'] ?? '' ); ?></h3>
                        <?php if ( ! empty( $card['claim'] ) ) : ?>
                            <p class="service-price__claim"><?php echo esc_html( $card['claim'] ); ?></p>
                        <?php endif; ?>
                        <?php if ( ! empty( $card['description'] ) ) : ?>
                            <p class="service-price__text"><?php echo esc_html( $card['description'] ); ?></p>
                        <?php endif; ?>

                        <?php if ( ! empty( $card['price_amount'] ) ) : ?>
                        <p class="service-price__price">
                            <?php if ( ! empty( $card['price_prefix'] ) ) : ?><span class="service-price__prefix"><?php echo esc_html( $card['price_prefix'] ); ?></span><?php endif; ?>
                            <span class="service-price__amount"><?php echo esc_html( $card['price_amount'] ); ?></span>
                            <?php if ( ! empty( $card['price_suffix'] ) ) : ?><span class="service-price__suffix"><?php echo esc_html( $card['price_suffix'] ); ?></span><?php endif; ?>
                        </p>
                        <?php endif; ?>

                        <?php if ( $features ) : ?>
                        <ul class="service-price__features">
                            <?php foreach ( $features as $feature ) : ?>
                                <li><?php echo esc_html( $feature ); ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <?php endif; ?>

                        <div class="service-price__footer"><?php $cta_html( ! empty( $card['featured'] ) ? 'btn btn--primary' : 'btn btn--outline' ); ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <?php if ( $note = $f( 'price_note' ) ) : ?>
                    <div class="service-note"><?php echo wp_kses_post( $note ); ?></div>
                <?php endif; ?>
            </div>
        </section>
        <?php endif; ?>

        <?php /* ── Inhalt nach den Preisen (z. B. Projekt, Betrieb, Drittanbieter) ── */ ?>
        <?php if ( $after_pr ) :
            $after_split = ml_service_split_cards( $after_pr );
        ?>
        <section class="service-section service-section--content">
            <div class="container">
                <?php if ( $after_split ) : ?>
                    <?php if ( '' !== $after_split['intro'] ) : ?>
                        <div class="entry-content service-content service-content--intro"><?php echo wp_kses_post( $after_split['intro'] ); ?></div>
                    <?php endif; ?>
                    <div class="service-infos">
                        <?php foreach ( $after_split['cards'] as $card ) : ?>
                            <article class="service-info">
                                <h3 class="service-info__title"><?php echo esc_html( $card['title'] ); ?></h3>
                                <div class="service-info__body entry-content"><?php echo wp_kses_post( $card['body'] ); ?></div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else : ?>
                    <div class="entry-content service-content"><?php echo wp_kses_post( $after_pr ); ?></div>
                <?php endif; ?>
            </div>
        </section>
        <?php endif; ?>

        <?php /* ── Ablauf ──────────────────────────────────────────── */ ?>
        <?php if ( ! empty( $steps ) ) : ?>
        <section id="ablauf" class="service-section service-process">
            <div class="container">
                <?php if ( $t = $f( 'process_heading' ) ) : ?>
                    <h2 class="service-section__title"><?php echo wp_kses( $t, $hl_tags ); ?></h2>
                <?php endif; ?>

                <ol class="service-process__list">
                    <?php foreach ( $steps as $step ) : ?>
                    <li class="service-process__step">
                        <h3 class="service-process__title"><?php echo esc_html( $step['title'] ?? '' ); ?></h3>
                        <?php if ( ! empty( $step['text'] ) ) : ?>
                            <p class="service-process__text"><?php echo esc_html( $step['text'] ); ?></p>
                        <?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ol>

                <?php if ( $note = $f( 'process_note' ) ) : ?>
                    <div class="service-note"><?php echo wp_kses_post( $note ); ?></div>
                <?php endif; ?>
            </div>
        </section>
        <?php endif; ?>

        <?php /* ── Weiterer Inhalt (z. B. Hosting) ─────────────────── */ ?>
        <?php if ( $extra ) : ?>
        <section class="service-section service-section--content">
            <div class="container">
                <div class="entry-content service-content"><?php echo wp_kses_post( $extra ); ?></div>
            </div>
        </section>
        <?php endif; ?>

        <?php /* ── Referenzen (CPT project) ────────────────────────── */ ?>
        <?php if ( ! empty( $refs ) ) : ?>
        <section class="service-section service-refs">
            <div class="container">
                <?php if ( $heading = $f( 'refs_heading' ) ) : ?>
                    <h2 class="service-section__title"><?php echo wp_kses( $heading, $hl_tags ); ?></h2>
                <?php endif; ?>

                <div class="service-refs__grid">
                    <?php foreach ( $refs as $ref ) : ?>
                    <article class="service-ref">
                        <?php if ( $ref['image'] ) : ?>
                            <div class="service-ref__media">
                                <?php echo wp_get_attachment_image( $ref['image'], 'medium_large', false, [ 'class' => 'service-ref__image', 'loading' => 'lazy' ] ); ?>
                            </div>
                        <?php endif; ?>
                        <div class="service-ref__body">
                            <?php if ( $ref['client'] ) : ?><p class="service-ref__client"><?php echo esc_html( $ref['client'] ); ?></p><?php endif; ?>
                            <h3 class="service-ref__title">
                                <?php if ( $ref['url'] ) : ?><a href="<?php echo esc_url( $ref['url'] ); ?>"><?php echo esc_html( $ref['title'] ); ?></a>
                                <?php else : echo esc_html( $ref['title'] ); endif; ?>
                            </h3>
                            <?php if ( $ref['text'] ) : ?><p class="service-ref__text"><?php echo esc_html( $ref['text'] ); ?></p><?php endif; ?>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <?php /* ── Kundenstimmen (CPT testimonial) ─────────────────── */ ?>
        <?php if ( ! empty( $quotes ) ) : ?>
        <section class="service-section service-quotes">
            <div class="container">
                <?php if ( $heading = $f( 'testimonials_heading' ) ) : ?>
                    <h2 class="service-section__title"><?php echo wp_kses( $heading, $hl_tags ); ?></h2>
                <?php endif; ?>

                <div class="service-quotes__grid">
                    <?php foreach ( $quotes as $quote ) : ?>
                    <figure class="service-quote">
                        <blockquote class="service-quote__text"><p><?php echo esc_html( $quote['quote'] ); ?></p></blockquote>
                        <figcaption class="service-quote__author">
                            <?php if ( $quote['image'] ) : ?>
                                <?php echo wp_get_attachment_image( $quote['image'], 'thumbnail', false, [ 'class' => 'service-quote__avatar', 'loading' => 'lazy' ] ); ?>
                            <?php endif; ?>
                            <span class="service-quote__name"><?php echo esc_html( $quote['name'] ); ?></span>
                            <?php if ( $quote['role'] ) : ?><span class="service-quote__role"><?php echo esc_html( $quote['role'] ); ?></span><?php endif; ?>
                        </figcaption>
                    </figure>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <?php /* ── FAQ ─────────────────────────────────────────────── */ ?>
        <?php if ( ! empty( $faqs ) ) : ?>
        <section class="service-section service-faq">
            <div class="container">
                <?php if ( $t = $f( 'faq_heading' ) ) : ?>
                    <h2 class="service-section__title"><?php echo wp_kses( $t, $hl_tags ); ?></h2>
                <?php endif; ?>

                <div class="service-faq__list">
                    <?php foreach ( $faqs as $faq ) : ?>
                    <details class="service-faq__item">
                        <summary class="service-faq__question"><?php echo esc_html( $faq['question'] ); ?></summary>
                        <div class="service-faq__answer"><?php echo wp_kses_post( $faq['answer'] ); ?></div>
                    </details>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <?php /* ── Abschluss ───────────────────────────────────────── */ ?>
        <?php if ( $c_title !== '' ) : ?>
        <section class="service-section service-closing">
            <div class="container">
                <h2 class="service-closing__title"><?php echo wp_kses( $c_title, $hl_tags ); ?></h2>
                <?php if ( $c_text !== '' ) : ?>
                    <p class="service-closing__text"><?php echo esc_html( $c_text ); ?></p>
                <?php endif; ?>
                <?php $btn_html( $c_cta ); ?>
            </div>
        </section>
        <?php endif; ?>

    </article>

<?php endwhile; ?>

</main>

<?php get_footer(); ?>
