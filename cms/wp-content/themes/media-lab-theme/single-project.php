<?php
/**
 * Einzelansicht eines Referenzprojekts (Inhaltstyp "Projekte").
 *
 * Aufbau: Kopf (Kunde, Aufgabe), Bild, Eckdaten, Inhalt aus dem Editor,
 * Ausgangslage, Lösung, Galerie, Kundenstimme, weitere Projekte, Abschluss.
 * Felder ohne Inhalt entfallen samt Überschrift. Kein Hero-Bild: Das
 * Beitragsbild eines Projekts ist meist ein Logo und würde als Hero vergrößert
 * und ausgeblendet (die Seite hat einen eigenen Kopf mit Überschrift). Daten und Texte kommen aus dem
 * Projekt-Plugin (inc/projektseite.php).
 *
 * Nicht freigegebene Projekte liefert das Plugin für Besucher als 404 aus;
 * angemeldete Redakteure sehen sie mit Hinweis als Vorschau.
 *
 * @package Custom_Theme
 */
if ( ! defined( 'ABSPATH' ) ) exit;

get_header();
get_template_part( 'template-parts/components/breadcrumbs' );

$ready = function_exists( 'medialab_get_projekt_detail' ) && function_exists( 'medialab_projekt_texte' );
?>

<main id="primary" class="site-main projekt">
<?php while ( have_posts() ) : the_post();

    if ( ! $ready ) : ?>
        <div class="container">
            <?php if ( current_user_can( 'manage_options' ) ) : ?>
                <p>Hinweis für Administratoren: Das Projekt-Plugin mit <code>inc/projektseite.php</code> ist nicht geladen.</p>
            <?php endif; ?>
        </div>
    <?php continue; endif;

    $d = medialab_get_projekt_detail( get_the_ID() );

    // Doppelte Absicherung (das Plugin liefert für Besucher bereits einen 404).
    if ( ! $d['freigegeben'] && ! current_user_can( 'edit_post', get_the_ID() ) ) {
        continue;
    }

    $t        = medialab_projekt_texte();
    $kunde    = $d['kunde'];
    $name     = $kunde['name'] !== '' ? $kunde['name'] : $d['title'];
    // Kein zweites Logo im Kopf, wenn das Beitragsbild dieselbe Datei ist.
    $logo     = ( $kunde['logo_id'] && $d['freigegeben'] && (int) $kunde['logo_id'] !== (int) $d['thumbnail_id'] )
        ? wp_get_attachment_image( $kunde['logo_id'], 'medium', false, array( 'class' => 'projekt__logo', 'alt' => 'Logo ' . $name, 'loading' => 'lazy' ) )
        : '';
    $eckdaten = array();
    // Je Eintrag: array( HTML, lang ). Kurze Angaben (Ort, Branche, Zeitraum) bekommen nur so viel Breite
    // wie nötig, lange (Leistungen, Umsetzung) teilen sich den Rest.
    $ort_text = medialab_projekt_ort_text( $kunde['ort'], $kunde['land'] );
    // Ort und Branche gehören zum Kunden und stehen im Kopf unter dem Namen.
    $kunde_zeile = medialab_kunde_zeile( $kunde['ort'], $kunde['land'], $d['branchen'] );
    if ( $d['leistungen'] ) {
        $chips = '';
        foreach ( $d['leistungen'] as $slug => $leistung ) {
            $chips .= '<li><a href="' . esc_url( medialab_projekt_leistung_url( (string) $slug, $leistung ) ) . '">' . esc_html( $leistung ) . '</a></li>';
        }
        $eckdaten[ $t['eckdaten_leistungen'] ] = array( '<ul class="projekt__leistungen">' . $chips . '</ul>', true );
    }
    if ( $d['leistungen_text'] !== '' ) { $eckdaten[ $t['eckdaten_umgesetzt'] ] = array( esc_html( $d['leistungen_text'] ), true ); }
    if ( $d['zeitraum'] !== '' )   { $eckdaten[ $t['eckdaten_zeitraum'] ] = array( esc_html( $d['zeitraum'] ), false ); }
    if ( $d['schlagworte'] )       { $eckdaten[ $t['eckdaten_schlagworte'] ] = array( esc_html( implode( ', ', $d['schlagworte'] ) ), false ); }
    $galerie  = medialab_render_projekt_galerie( $d['galerie'], $name, get_the_ID(), $t['galerie_label'] );
    // Kleine Bilder (zum Beispiel Logos) in Originalgröße zeigen statt hochskaliert.
    $bild_klein = $d['thumbnail_breite'] < 1000; // 0 = Breite unbekannt (SVG): ebenfalls wie ein Logo behandeln
    $inhalt   = trim( get_the_content() );
    $weitere  = medialab_render_projekt_weitere( get_the_ID() );
    ?>

    <article <?php post_class( 'projekt__artikel' ); ?>>

        <?php if ( ! $d['freigegeben'] ) : ?>
            <p class="projekt__vorschau" role="note"><?php echo esc_html( $t['vorschau_hinweis'] ); ?></p>
        <?php endif; ?>

        <header class="projekt__kopf">
            <div class="container">
                <a class="projekt__zurueck" href="<?php echo esc_url( medialab_referenzen_url() ); ?>"><span aria-hidden="true">←</span> <?php echo esc_html( $t['zurueck'] ); ?></a>
                <div class="projekt__kopf-zeile">
                <div class="projekt__kopf-text">
                <h1 class="projekt__titel"><?php echo esc_html( $name ); ?></h1>
                <?php if ( $kunde_zeile !== '' ) : ?>
                    <p class="projekt__kunde"><?php echo $kunde_zeile; // phpcs:ignore WordPress.Security.EscapeOutput -- in medialab_kunde_zeile() escaped ?></p>
                <?php endif; ?>
                <?php if ( $kunde['name'] !== '' && $d['title'] !== '' && $d['title'] !== $kunde['name'] ) : ?>
                    <p class="projekt__projekt"><?php echo esc_html( $d['title'] ); ?></p>
                <?php endif; ?>
                <?php if ( $d['aufgabe'] !== '' ) : ?>
                    <p class="projekt__aufgabe"><?php echo esc_html( $d['aufgabe'] ); ?></p>
                <?php endif; ?>
                </div>
                <?php if ( $logo !== '' ) : ?>
                    <?php if ( $d['website'] !== '' ) : ?>
                        <a class="projekt__logo-rahmen projekt__logo-rahmen--link" href="<?php echo esc_url( $d['website'] ); ?>" target="_blank" rel="noopener noreferrer">
                            <?php echo $logo; // phpcs:ignore WordPress.Security.EscapeOutput -- von wp_get_attachment_image erzeugt ?>
                            <span class="screen-reader-text"><?php echo esc_html( sprintf( $t['logo_link_sr'], $name ) ); ?></span>
                        </a>
                    <?php else : ?>
                        <span class="projekt__logo-rahmen"><?php echo $logo; // phpcs:ignore WordPress.Security.EscapeOutput -- von wp_get_attachment_image erzeugt ?></span>
                    <?php endif; ?>
                <?php endif; ?>
                </div>
            </div>
        </header>

        <?php if ( $d['thumbnail_id'] ) : ?>
            <div class="container">
                <figure class="projekt__bild-rahmen<?php echo $bild_klein ? ' projekt__bild-rahmen--klein' : ''; ?>">
                    <?php echo wp_get_attachment_image( $d['thumbnail_id'], 'full', false, array( 'class' => 'projekt__bild' . ( $d['thumbnail_svg'] ? ' projekt__bild--svg' : '' ), 'alt' => '', 'loading' => 'eager', 'fetchpriority' => 'high' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                </figure>
            </div>
        <?php endif; ?>

        <?php if ( $eckdaten ) : ?>
            <section class="projekt__abschnitt projekt__abschnitt--eckdaten">
                <div class="container">
                    <dl class="projekt__eckdaten">
                        <?php foreach ( $eckdaten as $label => $eintrag ) : ?>
                            <div class="projekt__eckdatum<?php echo $eintrag[1] ? ' projekt__eckdatum--lang' : ''; ?>">
                                <dt><?php echo esc_html( $label ); ?></dt>
                                <dd><?php echo $eintrag[0]; // phpcs:ignore WordPress.Security.EscapeOutput -- oben escaped ?></dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                </div>
            </section>
        <?php endif; ?>

        <?php if ( $inhalt !== '' ) : ?>
            <section class="projekt__abschnitt">
                <div class="container">
                    <div class="projekt__text entry-content"><?php the_content(); ?></div>
                </div>
            </section>
        <?php endif; ?>

        <?php foreach ( array( 'ausgangslage' => 'ausgangslage_h2', 'loesung' => 'loesung_h2' ) as $feld => $ueberschrift ) :
            $html = medialab_projekt_text_html( $d[ $feld ] );
            if ( $html === '' ) { continue; } ?>
            <section class="projekt__abschnitt">
                <div class="container">
                    <div class="projekt__text">
                        <h2><?php echo esc_html( $t[ $ueberschrift ] ); ?></h2>
                        <?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in medialab_projekt_text_html ?>
                    </div>
                </div>
            </section>
        <?php endforeach; ?>

        <?php if ( $galerie !== '' ) : ?>
            <section class="projekt__abschnitt">
                <div class="container">
                    <?php echo $galerie; // phpcs:ignore WordPress.Security.EscapeOutput -- in der Render-Funktion escaped ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ( $d['stimme'] ) : $s = $d['stimme']; ?>
            <section class="projekt__abschnitt">
                <div class="container">
                    <figure class="projekt__stimme">
                        <blockquote class="projekt__zitat"><?php echo esc_html( $s['text'] ); ?></blockquote>
                        <figcaption class="projekt__zitatgeber">
                            <?php if ( $s['bild_id'] ) {
                                echo wp_get_attachment_image( $s['bild_id'], 'thumbnail', false, array( 'class' => 'projekt__zitatbild', 'alt' => '', 'loading' => 'lazy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
                            } ?>
                            <span>
                                <?php if ( $s['autor'] !== '' ) : ?><strong><?php echo esc_html( $s['autor'] ); ?></strong><?php endif; ?>
                                <?php
                                $zusatz = array_filter( array( $s['position'], $s['firma'] ) );
                                if ( $zusatz ) : ?><br><?php echo esc_html( implode( ', ', $zusatz ) ); ?><?php endif; ?>
                            </span>
                        </figcaption>
                    </figure>
                </div>
            </section>
        <?php endif; ?>

    </article>

    <?php if ( $weitere !== '' ) : ?>
        <section class="projekt__abschnitt projekt__weitere" aria-labelledby="projekt-weitere-titel">
            <div class="container">
                <h2 id="projekt-weitere-titel"><?php echo esc_html( $t['weitere_h2'] ); ?></h2>
                <?php echo $weitere; // phpcs:ignore WordPress.Security.EscapeOutput -- in der Render-Funktion escaped ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="projekt__abschnitt projekt__abschluss" aria-labelledby="projekt-abschluss-titel">
        <div class="container">
            <h2 id="projekt-abschluss-titel"><?php echo esc_html( $t['abschluss_h2'] ); ?></h2>
            <p><?php echo esc_html( $t['abschluss_text'] ); ?></p>
            <a class="btn btn--primary" href="<?php echo esc_url( function_exists( 'medialab_referenzen_cta_url' ) ? medialab_referenzen_cta_url() : home_url( '/kontakt/' ) ); ?>"><?php echo esc_html( $t['abschluss_button'] ); ?></a>
        </div>
    </section>

<?php endwhile; ?>
</main>

<?php get_footer(); ?>
