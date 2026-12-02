<?php
/**
 * Referenzen-Seite: Texte, Abfragen und Ausgabe für das Seiten-Template.
 *
 * Das Seiten-Template (theme/page-templates/template-referenzen.php) bleibt
 * bewusst schlank und ruft nur die Funktionen aus dieser Datei auf:
 *
 *   medialab_referenzen_texte()                 freigegebener Wortlaut
 *   medialab_render_referenzen_projekte()       Filter + Projektkarten
 *   medialab_render_referenzen_logos()          Logo-Reihe
 *   medialab_referenzen_cta_url()               Ziel des Buttons "Projekt besprechen"
 *
 * Grundlage: inc/kunden-projekte.php (Datenmodell und Abfragen) und
 * inc/referenzkarte.php (Karte). Es erscheint nur, was freigegeben ist:
 *  - Projekte: Veröffentlichungsfreigabe + "Auf der Referenzen-Seite zeigen"
 *    + Namensfreigabe des Kunden (siehe medialab_get_referenz_projekte()).
 *  - Logos: Namensfreigabe UND Logo-Freigabe des Kunden, Bild vorhanden.
 *
 * @package MediaLab_Project
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// =============================================================================
// 1. TEXTE
// =============================================================================

/**
 * Wortlaut der Seite (Reinschrift, von Markus am 29.11.2026, 21:18 Uhr freigegeben).
 *
 * Änderungen am Text müssen erneut freigegeben werden. Bei Bedarf lässt sich
 * der Text über den Filter `medialab_referenzen_texte` anpassen (zum Beispiel
 * für die englische Fassung).
 *
 * @return array<string, string>
 */
function medialab_referenzen_texte(): array {
    $texte = array(
        'dachzeile'         => 'Referenzen',
        'h1'                => 'Nicht nur Leistungen. Konkrete Lösungen.',
        'einstieg'          => 'Hinter jedem Auftritt steht eine Aufgabe: Eine Marke soll verständlich werden, ein Auftritt im Alltag zusammenpassen, ein Medium seinen Zweck erfüllen. Hier zeigen wir ausgewählte Projekte und Unternehmen, mit denen wir zusammenarbeiten oder zusammengearbeitet haben.',
        'projekte_h2'       => 'Ausgewählte Projekte',
        'projekte_text'     => 'Zu jedem Projekt sehen Sie, welche Leistungen wir umgesetzt haben.',
        'filter_alle'       => 'Alle Projekte',
        'projekt_button'    => 'Projekt ansehen',
        'logos_h2'          => 'Unternehmen und Organisationen, die auf Media Lab setzen',
        'logos_text'        => 'Eine Auswahl von Unternehmen und Organisationen, mit denen wir zusammenarbeiten oder zusammengearbeitet haben.',
        'abschluss_h2'      => 'Ein ähnliches Projekt geplant?',
        'abschluss_text'    => 'Erzählen Sie uns, was Sie vorhaben. Gemeinsam sehen wir, wie wir Sie unterstützen können.',
        'abschluss_button'  => 'Projekt besprechen',
    );

    $gefiltert = apply_filters( 'medialab_referenzen_texte', $texte );
    return is_array( $gefiltert ) ? array_merge( $texte, $gefiltert ) : $texte;
}

/**
 * Ziel des Buttons "Projekt besprechen".
 *
 * /kontakt/ (von Markus am 02.12.2026 bestätigt). Über den Filter
 * `medialab_referenzen_cta_url` anpassbar.
 */
function medialab_referenzen_cta_url(): string {
    return (string) apply_filters( 'medialab_referenzen_cta_url', home_url( '/kontakt/' ) );
}

// =============================================================================
// 2. ABFRAGEN
// =============================================================================

/**
 * Leistungen (oberste Ebene der Leistungs-Kategorien) eines Projekts.
 *
 * Unterkategorien zählen zur übergeordneten Leistung; das Datenmodell trägt
 * übergeordnete Kategorien beim Speichern automatisch mit ein. Fehlt der
 * Elternbegriff trotzdem, wird der Begriff selbst verwendet.
 *
 * @param array<int, array<string, mixed>> $projekt_terms Begriffe aus medialab_ref_terms().
 * @return array<string, string> Slug => Name
 */
function medialab_referenzen_leistungen( array $projekt_terms ): array {
    $oberste = array();
    foreach ( $projekt_terms as $term ) {
        if ( (int) $term['parent'] === 0 ) {
            $oberste[ (string) $term['slug'] ] = (string) $term['name'];
        }
    }
    if ( $oberste ) {
        return $oberste;
    }
    $alle = array();
    foreach ( $projekt_terms as $term ) {
        $alle[ (string) $term['slug'] ] = (string) $term['name'];
    }
    return $alle;
}

/**
 * Adresse der Referenzen-Seite mit vorgewähltem Leistungs-Filter. Die Chips der
 * Leistungen verlinken dorthin. Filter `medialab_leistung_url` (Slug, Name):
 * erlaubt stattdessen die Adresse einer Leistungsseite.
 */
function medialab_referenzen_filter_url( string $slug, string $name = '' ): string {
    $standard = medialab_referenzen_url_basis() . '#leistung=' . rawurlencode( $slug );
    return (string) apply_filters( 'medialab_leistung_url', $standard, $slug, $name );
}

/** Adresse der Referenzen-Seite (auch ohne geladenes inc/projektseite.php). */
function medialab_referenzen_url_basis(): string {
    return function_exists( 'medialab_referenzen_url' ) ? medialab_referenzen_url() : home_url( '/referenzen/' );
}

/**
 * Filter-Einträge: nur Leistungen, zu denen es sichtbare Projekte gibt.
 *
 * Reihenfolge: alphabetisch nach Name; über den Filter
 * `medialab_referenzen_filter_reihenfolge` (Array von Slugs) frei festlegbar.
 *
 * @param array<int, array<string, mixed>> $projekte Ergebnis von medialab_get_referenz_projekte().
 * @return array<string, string> Slug => Name
 */
function medialab_referenzen_filter_eintraege( array $projekte ): array {
    $eintraege = array();
    foreach ( $projekte as $projekt ) {
        $eintraege += medialab_referenzen_leistungen( $projekt['service_terms'] );
    }

    $reihenfolge = (array) apply_filters( 'medialab_referenzen_filter_reihenfolge', array() );
    if ( $reihenfolge ) {
        $sortiert = array();
        foreach ( $reihenfolge as $slug ) {
            if ( isset( $eintraege[ $slug ] ) ) {
                $sortiert[ $slug ] = $eintraege[ $slug ];
            }
        }
        // Nicht genannte Leistungen hinten anhängen.
        return $sortiert + $eintraege;
    }

    asort( $eintraege, SORT_NATURAL | SORT_FLAG_CASE );
    return $eintraege;
}

/**
 * Kunden mit Logo für die Logo-Reihe.
 *
 * Nur mit Namensfreigabe UND Logo-Freigabe und vorhandenem Bild. Koordinaten
 * sind hier nicht nötig (anders als bei der Karte).
 *
 * @return array<int, array{id:int, name:string, logo_id:int}>
 */
function medialab_get_referenz_logos(): array {
    $kunden = get_posts( array(
        'post_type'      => 'medialab_logo',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
    ) );

    $logos = array();
    foreach ( $kunden as $kunde ) {
        if ( ! medialab_ref_flag_allows( get_post_meta( $kunde->ID, 'kunde_freigabe_name', true ) ) ) {
            continue;
        }
        if ( ! medialab_ref_flag_allows( get_post_meta( $kunde->ID, 'kunde_freigabe_logo', true ) ) ) {
            continue;
        }
        $bild = (int) get_post_meta( $kunde->ID, 'logo_cpt_image', true );
        if ( ! $bild ) {
            continue;
        }
        $logos[] = array(
            'id'      => $kunde->ID,
            'name'    => (string) ( get_post_meta( $kunde->ID, 'logo_cpt_name', true ) ?: get_the_title( $kunde ) ),
            'logo_id' => $bild,
        );
    }

    return $logos;
}

// =============================================================================
// 3. AUSGABE
// =============================================================================

/**
 * Filter-Skript (reine Verbesserung): Ohne JavaScript bleiben alle Projekte
 * sichtbar und der Filter versteckt. Mit JavaScript blendet ein Klick die
 * Projekte der gewählten Leistung ein, alle anderen aus.
 */
const MEDIALAB_REFERENZEN_JS = <<<'JS'
(function () {
  var filter = document.querySelector('[data-referenzen-filter]');
  var liste = document.querySelector('[data-referenzen-liste]');
  if (!filter || !liste) { return; }
  var status = document.querySelector('[data-referenzen-status]');
  var knoepfe = filter.querySelectorAll('button[data-filter]');
  var eintraege = Array.prototype.slice.call(liste.querySelectorAll('[data-leistungen]'));
  var DAUER = 200; // entspricht der Übergangszeit in _referenzen.scss
  var timer = null;

  function ruhig() {
    return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  }

  function passt(li, slug) {
    return slug === '' || (li.getAttribute('data-leistungen') || '').split(' ').indexOf(slug) !== -1;
  }

  // Ausblenden, Umordnen und Einblenden weich; ohne Animation, wenn reduzierte Bewegung gewünscht ist.
  function anwenden(slug, animiert) {
    var zeigen = eintraege.filter(function (li) { return passt(li, slug); });
    var weg = eintraege.filter(function (li) { return !passt(li, slug); });

    Array.prototype.forEach.call(knoepfe, function (k) {
      k.setAttribute('aria-pressed', k.getAttribute('data-filter') === slug ? 'true' : 'false');
    });
    if (status) { status.textContent = zeigen.length === 1 ? '1 Projekt' : zeigen.length + ' Projekte'; }

    // Laufende Animation sofort beenden.
    if (timer) { clearTimeout(timer); timer = null; }
    eintraege.forEach(function (li) { li.classList.remove('is-weg'); li.style.transition = ''; li.style.transform = ''; });

    var ausblenden = weg.filter(function (li) { return !li.hidden; });
    var einblenden = zeigen.filter(function (li) { return li.hidden; });

    if (!animiert || ruhig()) {
      zeigen.forEach(function (li) { li.hidden = false; });
      weg.forEach(function (li) { li.hidden = true; });
      return;
    }

    // Positionen der bleibenden Karten merken (für die Verschiebung).
    var bleiben = zeigen.filter(function (li) { return !li.hidden; });
    var vorher = bleiben.map(function (li) { return li.getBoundingClientRect(); });

    function umschalten() {
      timer = null;
      ausblenden.forEach(function (li) { li.hidden = true; li.classList.remove('is-weg'); });
      einblenden.forEach(function (li) { li.classList.add('is-weg'); li.hidden = false; });

      bleiben.forEach(function (li, i) {
        var jetzt = li.getBoundingClientRect();
        var dx = vorher[i].left - jetzt.left;
        var dy = vorher[i].top - jetzt.top;
        if (dx || dy) {
          li.style.transition = 'none';
          li.style.transform = 'translate(' + dx + 'px,' + dy + 'px)';
        }
      });
      void liste.offsetWidth; // Layout erzwingen, damit der Übergang startet
      bleiben.forEach(function (li) { li.style.transition = ''; li.style.transform = ''; });
      einblenden.forEach(function (li) { li.classList.remove('is-weg'); });
    }

    if (ausblenden.length) {
      ausblenden.forEach(function (li) { li.classList.add('is-weg'); });
      timer = setTimeout(umschalten, DAUER);
    } else {
      umschalten();
    }
  }

  function vorhanden(slug) {
    return slug !== '' && Array.prototype.some.call(knoepfe, function (k) {
      return k.getAttribute('data-filter') === slug;
    });
  }

  // Adresse #leistung=<slug>: Projektseiten und Chips verlinken so auf einen Filter.
  function slugAusAdresse() {
    var treffer = /^#leistung=(.+)$/.exec(window.location.hash || '');
    if (!treffer) { return ''; }
    try { return decodeURIComponent(treffer[1]); } catch (e) { return ''; }
  }

  function merken(slug) {
    if (!window.history || !window.history.replaceState) { return; }
    window.history.replaceState(null, '', slug === '' ? window.location.pathname + window.location.search : '#leistung=' + encodeURIComponent(slug));
  }

  Array.prototype.forEach.call(knoepfe, function (k) {
    k.addEventListener('click', function () {
      var slug = k.getAttribute('data-filter');
      anwenden(slug, true);
      merken(slug);
    });
  });

  // Chips auf den Projektkarten filtern direkt (ohne neue Seite).
  liste.addEventListener('click', function (e) {
    var chip = e.target && e.target.closest ? e.target.closest('a[data-leistung]') : null;
    if (!chip) { return; }
    var slug = chip.getAttribute('data-leistung');
    if (!vorhanden(slug)) { return; }
    e.preventDefault();
    anwenden(slug, true);
    merken(slug);
    filter.scrollIntoView({ behavior: ruhig() ? 'auto' : 'smooth', block: 'center' });
  });

  window.addEventListener('hashchange', function () {
    var slug = slugAusAdresse();
    anwenden(vorhanden(slug) ? slug : '', true);
  });

  filter.hidden = false;
  var start = slugAusAdresse();
  if (vorhanden(start)) { anwenden(start, false); }
})();
JS;

/**
 * Filter und Projektkarten.
 *
 * @param array $args  service (Slug), branche (Slug), limit: wie medialab_get_referenz_projekte().
 * @return string HTML; leer, wenn es keine sichtbaren Projekte gibt.
 */
function medialab_render_referenzen_projekte( array $args = array() ): string {
    $projekte = medialab_get_referenz_projekte( $args );
    if ( ! $projekte ) {
        return '';
    }

    $texte    = medialab_referenzen_texte();
    $filter   = medialab_referenzen_filter_eintraege( $projekte );
    $mit_filter = count( $filter ) > 1; // Ein einzelner Filter wäre überflüssig.

    wp_register_script( 'ml-referenzen', '', array(), '1.0', true );
    wp_enqueue_script( 'ml-referenzen' );
    wp_add_inline_script( 'ml-referenzen', MEDIALAB_REFERENZEN_JS );

    ob_start();
    ?>
    <?php if ( $mit_filter ) : ?>
        <div class="referenzen-filter" data-referenzen-filter hidden>
            <ul class="referenzen-filter__liste">
                <li>
                    <button type="button" class="referenzen-filter__knopf" data-filter="" aria-pressed="true"><?php echo esc_html( $texte['filter_alle'] ); ?></button>
                </li>
                <?php foreach ( $filter as $slug => $name ) : ?>
                    <li>
                        <button type="button" class="referenzen-filter__knopf" data-filter="<?php echo esc_attr( $slug ); ?>" aria-pressed="false"><?php echo esc_html( $name ); ?></button>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="screen-reader-text" role="status" aria-live="polite" data-referenzen-status></p>
        </div>
    <?php endif; ?>

    <ul class="referenzen-projekte" data-referenzen-liste>
        <?php foreach ( $projekte as $projekt ) : ?>
            <?php echo medialab_render_projekt_karte( $projekt, $texte ); // phpcs:ignore WordPress.Security.EscapeOutput -- in der Render-Funktion escaped ?>
        <?php endforeach; ?>
    </ul>
    <?php
    return (string) ob_get_clean();
}

/**
 * Zeile mit Ort und Branche des Kunden als HTML: "Ort, Land · Branche, Branche".
 * Das Land steht immer dabei (leer = Österreich), sobald es einen Ort gibt. Ort und Branche
 * sind getrennt; das Trennzeichen ist ein eigenes Element (Klasse kunde-zeile__trenner), damit
 * es neutral gefärbt werden kann. Leer, wenn es weder Ort noch Branche gibt. Alles ist escaped.
 *
 * @param string   $ort      Ort des Kunden.
 * @param string   $land     Land des Kunden.
 * @param string[] $branchen Namen der Branchen des Kunden.
 */
function medialab_kunde_zeile( string $ort, string $land, array $branchen ): string {
    $ort  = trim( $ort );
    $land = trim( $land );
    if ( $ort !== '' && $land === '' ) {
        $land = 'Österreich';
    }
    $teile = array_filter(
        array(
            implode( ', ', array_filter( array( $ort, $land ), function ( $t ) { return $t !== ''; } ) ),
            implode( ', ', array_filter( array_map( 'trim', array_map( 'strval', $branchen ) ), function ( $t ) { return $t !== ''; } ) ),
        ),
        function ( $teil ) { return $teil !== ''; }
    );
    return implode( ' <span class="kunde-zeile__trenner" aria-hidden="true">·</span> ', array_map( 'esc_html', array_values( $teile ) ) );
}

/**
 * Eine Projektkarte (<li>) für Referenzen-Seite und "Weitere Projekte".
 *
 * @param array<string, mixed>  $projekt Eintrag aus medialab_get_referenz_projekte().
 * @param array<string, string> $texte   Ergebnis von medialab_referenzen_texte().
 */
function medialab_render_projekt_karte( array $projekt, array $texte ): string {
    $leistungen   = medialab_referenzen_leistungen( $projekt['service_terms'] );
    $kunde_zeile  = medialab_kunde_zeile(
        (string) ( $projekt['ort'] ?? '' ),
        (string) ( $projekt['land'] ?? '' ),
        array_column( (array) ( $projekt['branchen'] ?? array() ), 'name' )
    );
    $ueberschrift = $projekt['kunde'] !== '' ? $projekt['kunde'] : $projekt['title'];
    $bild         = $projekt['thumbnail_id']
        ? wp_get_attachment_image( $projekt['thumbnail_id'], 'medium_large', false, array(
            'class'   => 'referenzen-projekt__bild',
            'loading' => 'lazy',
            'alt'     => '',
        ) )
        : '';

    // Kleine Bilder und SVG (meist Logos) vollständig zeigen statt zuschneiden.
    $logo_bild = $projekt['thumbnail_id'] && function_exists( 'medialab_projekt_bildbreite' )
        && medialab_projekt_bildbreite( (int) $projekt['thumbnail_id'] ) < 1000;

    ob_start();
    ?>
    <li class="referenzen-projekt" data-leistungen="<?php echo esc_attr( implode( ' ', array_keys( $leistungen ) ) ); ?>">
        <article class="referenzen-projekt__karte">
            <div class="referenzen-projekt__medien<?php echo $bild ? '' : ' referenzen-projekt__medien--leer'; ?><?php echo $logo_bild ? ' referenzen-projekt__medien--logo' : ''; ?>">
                <?php if ( $bild !== '' ) : ?>
                    <?php // Bild führt zum Projekt; für Tastatur und Screenreader genügt der Button darunter. ?>
                    <a class="referenzen-projekt__medien-link" href="<?php echo esc_url( $projekt['permalink'] ); ?>" tabindex="-1" aria-hidden="true">
                        <?php echo $bild; // phpcs:ignore WordPress.Security.EscapeOutput -- von wp_get_attachment_image erzeugt ?>
                    </a>
                <?php endif; ?>
            </div>
            <div class="referenzen-projekt__inhalt">
                <h3 class="referenzen-projekt__titel"><?php echo esc_html( $ueberschrift ); ?></h3>
                <?php if ( $kunde_zeile !== '' ) : ?>
                    <p class="referenzen-projekt__kunde"><?php echo $kunde_zeile; // phpcs:ignore WordPress.Security.EscapeOutput -- in medialab_kunde_zeile() escaped ?></p>
                <?php endif; ?>
                <?php if ( $projekt['kunde'] !== '' && $projekt['title'] !== '' && $projekt['title'] !== $projekt['kunde'] ) : ?>
                    <p class="referenzen-projekt__projekt"><?php echo esc_html( $projekt['title'] ); ?></p>
                <?php endif; ?>
                <?php if ( $leistungen ) : ?>
                    <ul class="referenzen-projekt__leistungen">
                        <?php foreach ( $leistungen as $slug => $name ) : ?>
                            <li><a href="<?php echo esc_url( medialab_referenzen_filter_url( (string) $slug, $name ) ); ?>" data-leistung="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $name ); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                <?php elseif ( $projekt['leistungen'] !== '' ) : ?>
                    <p class="referenzen-projekt__leistungen-text"><?php echo esc_html( $projekt['leistungen'] ); ?></p>
                <?php endif; ?>
                <a class="btn btn--outline referenzen-projekt__link" href="<?php echo esc_url( $projekt['permalink'] ); ?>">
                    <?php echo esc_html( $texte['projekt_button'] ); ?>
                    <span class="screen-reader-text">: <?php echo esc_html( $ueberschrift ); ?></span>
                </a>
            </div>
        </article>
    </li>
    <?php
    return (string) ob_get_clean();
}

/**
 * Logo-Reihe: eine gemeinsame Reihe, ohne Gruppenüberschriften.
 * Alternativtext je Logo: "Logo [Firmenname]".
 *
 * @param bool $mit_links Ob ein Logo zum Projekt des Kunden führt (Standard: ja, wie auf der Referenzen-Seite).
 * @return string HTML; leer, wenn kein Logo freigegeben ist.
 */
function medialab_render_referenzen_logos( bool $mit_links = true ): string {
    // Logo führt zum Projekt des Kunden, falls es ein sichtbares Projekt gibt.
    $ziele = array();
    foreach ( medialab_get_referenz_projekte() as $projekt ) {
        if ( $projekt['kunde_id'] && ! isset( $ziele[ $projekt['kunde_id'] ] ) ) {
            $ziele[ $projekt['kunde_id'] ] = (string) $projekt['permalink'];
        }
    }
    $texte = medialab_referenzen_texte();

    $zeilen = array();
    foreach ( medialab_get_referenz_logos() as $logo ) {
        $bild = wp_get_attachment_image( $logo['logo_id'], 'medium', false, array(
            'class'   => 'referenzen-logos__bild',
            'loading' => 'lazy',
            'alt'     => 'Logo ' . $logo['name'],
        ) );
        if ( $bild === '' ) {
            continue;
        }
        if ( $mit_links && ! empty( $ziele[ $logo['id'] ] ) ) {
            $bild = '<a class="referenzen-logos__link" href="' . esc_url( $ziele[ $logo['id'] ] ) . '" aria-label="' . esc_attr( $texte['projekt_button'] . ': ' . $logo['name'] ) . '">' . $bild . '</a>';
        }
        $zeilen[] = $bild;
    }
    if ( ! $zeilen ) {
        return '';
    }

    ob_start();
    ?>
    <ul class="referenzen-logos">
        <?php foreach ( $zeilen as $bild ) : ?>
            <li class="referenzen-logos__eintrag"><?php echo $bild; // phpcs:ignore WordPress.Security.EscapeOutput -- von wp_get_attachment_image erzeugt ?></li>
        <?php endforeach; ?>
    </ul>
    <?php
    return (string) ob_get_clean();
}
