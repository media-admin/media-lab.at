<?php
/**
 * Referenzkarte: Standorte der Kunden auf einer Karte "Österreich und Umgebung".
 *
 * Aufbau: Die Grundkarte (Länder, Bundesländer, Flüsse, Seen, Städte) ist ein
 * Inline-SVG aus data/karte-oesterreich-umgebung.php, ohne Drittanbieter und
 * ohne externe Anfragen. Die Kunden-Markierungen liegen als HTML-Schaltflächen
 * darüber (Position in Prozent), damit sie auf jeder Bildschirmgröße gleich groß
 * bleiben. Beim Darüberfahren, Fokussieren oder Antippen öffnet sich eine Karte
 * mit Ort, Kundennamen und, wenn freigegeben, Logos.
 *
 * Verwendung im Template:  echo medialab_render_referenzkarte();
 * Verwendung im Editor:    [referenzkarte] oder [referenzkarte marker="medaillon"]
 *
 * Art der Markierung: Einstellungen > Referenzkarte (Halo oder Medaillon). Gilt
 * überall, wo nichts anderes angegeben ist; Shortcode-Attribut `marker` und der
 * Parameter `marker` im Template überschreiben die Einstellung.
 *
 * Das Ergebnis wird zwischengespeichert und beim Speichern, Statuswechsel oder
 * Löschen von Kunden und Projekten geleert.
 *
 * @package MediaLab_Project
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const MEDIALAB_REFERENZKARTE_CACHE = 'ml_referenzkarte_v4';

/** Basiskarte (Ausschnitt, Projektion, Länder, Bundesländer, Flüsse, Seen, Städte). */
function medialab_referenzkarte_basis(): array {
    static $basis = null;
    if ( $basis === null ) {
        $basis = include __DIR__ . '/data/karte-oesterreich-umgebung.php';
    }
    return $basis;
}

/**
 * Koordinaten in Kartenpositionen umrechnen (gleiche Projektion wie die
 * Basiskarte). Liefert null, wenn der Punkt außerhalb des Ausschnitts liegt.
 *
 * @return array{0: float, 1: float}|null
 */
function medialab_referenzkarte_position( float $lat, float $lng ): ?array {
    $b = medialab_referenzkarte_basis();
    if ( $lat < $b['lat_min'] || $lat > $b['lat_max'] || $lng < $b['lon_min'] || $lng > $b['lon_max'] ) {
        return null;
    }
    return array(
        round( ( $lng - $b['lon_min'] ) * $b['cos_lat0'] * $b['scale'], 1 ),
        round( ( $b['lat_max'] - $lat ) * $b['scale'], 1 ),
    );
}

/**
 * Kunden zu Kartenpunkten zusammenfassen. Gleiche (gerundete) Koordinaten
 * werden ein Punkt; Kunden außerhalb des Ausschnitts kommen in "weitere".
 * Die Logo-ID ist nur gesetzt, wenn der Kunde das Logo freigegeben hat
 * (medialab_get_kunden_karte liefert sie sonst nicht).
 *
 * @param array $kunden Ergebnis von medialab_get_kunden_karte().
 * @return array{punkte: array, weitere: array}
 */
function medialab_referenzkarte_gruppen( array $kunden ): array {
    $punkte  = array();
    $weitere = array();

    foreach ( $kunden as $k ) {
        $pos = medialab_referenzkarte_position( (float) $k['lat'], (float) $k['lng'] );
        if ( $pos === null ) {
            $weitere[] = array( 'name' => $k['name'], 'ort' => $k['ort'], 'land' => $k['land'] ?? '' );
            continue;
        }
        $key = $pos[0] . '|' . $pos[1];
        if ( ! isset( $punkte[ $key ] ) ) {
            $punkte[ $key ] = array(
                'x'      => $pos[0],
                'y'      => $pos[1],
                'ort'    => $k['ort'],
                'land'   => $k['land'] ?? '',
                'namen'  => array(),
                'kunden' => array(),
            );
        }
        $punkte[ $key ]['namen'][]  = $k['name'];
        $punkte[ $key ]['kunden'][] = array( 'name' => $k['name'], 'logo_id' => (int) ( $k['logo_id'] ?? 0 ) );
    }

    return array( 'punkte' => array_values( $punkte ), 'weitere' => $weitere );
}

/** Art der Markierung aus den Einstellungen ('halo' oder 'medaillon'). */
function medialab_referenzkarte_standard_marker(): string {
    return get_option( 'medialab_referenzkarte_marker', 'halo' ) === 'medaillon' ? 'medaillon' : 'halo';
}

/** Logo-URL (leer ohne Logo-ID oder wenn der Anhang fehlt). */
function medialab_referenzkarte_logo_url( int $logo_id ): string {
    if ( $logo_id <= 0 ) {
        return '';
    }
    $url = wp_get_attachment_image_url( $logo_id, 'medium' );
    return is_string( $url ) ? $url : '';
}

/**
 * Kleines Skript: Öffnen per Antippen und Schließen per Tippen daneben oder
 * Escape. Hover und Tastatur-Fokus laufen rein über CSS (:hover, :focus-within).
 * Nötig, weil Safari Schaltflächen beim Antippen nicht fokussiert.
 */
const MEDIALAB_REFERENZKARTE_JS = <<<'JS'
(function () {
  function schliessen(ausser) {
    document.querySelectorAll('.referenzkarte__ort.is-offen').forEach(function (o) {
      if (o !== ausser) { o.classList.remove('is-offen'); }
    });
  }
  document.addEventListener('click', function (e) {
    var marker = e.target.closest ? e.target.closest('.referenzkarte__marker') : null;
    var ort = marker ? marker.parentNode : null;
    schliessen(ort);
    if (ort) { ort.classList.toggle('is-offen'); }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { schliessen(null); }
  });
})();
JS;

/**
 * Karte als HTML ausgeben.
 *
 * @param array $args marker  'halo' (Punkt mit Ringen) oder 'medaillon' (Kreis mit Anzahl der Kunden);
 *                            ohne Angabe gilt die Einstellung unter Einstellungen > Referenzkarte
 *                    cache   false = Zwischenspeicher nicht verwenden (Standard: true)
 */
function medialab_render_referenzkarte( array $args = array() ): string {
    $args           = array_merge( array( 'marker' => null, 'cache' => true ), $args );
    $args['marker'] = $args['marker'] === null ? medialab_referenzkarte_standard_marker() : ( $args['marker'] === 'medaillon' ? 'medaillon' : 'halo' );
    $key            = MEDIALAB_REFERENZKARTE_CACHE . '_' . $args['marker'];

    // Skript immer einreihen, auch wenn das HTML aus dem Zwischenspeicher kommt.
    wp_register_script( 'ml-referenzkarte', '', array(), '1.0', true );
    wp_enqueue_script( 'ml-referenzkarte' );
    wp_add_inline_script( 'ml-referenzkarte', MEDIALAB_REFERENZKARTE_JS );

    if ( $args['cache'] ) {
        $html = get_transient( $key );
        if ( is_string( $html ) && $html !== '' ) {
            return $html;
        }
    }

    $basis   = medialab_referenzkarte_basis();
    $gruppen = medialab_referenzkarte_gruppen( medialab_get_kunden_karte() );
    $punkte  = $gruppen['punkte'];
    $weitere = $gruppen['weitere'];

    if ( ! $punkte && ! $weitere ) {
        return '';
    }

    $anzahl_kunden = count( $weitere );
    foreach ( $punkte as $p ) {
        $anzahl_kunden += count( $p['namen'] );
    }

    $titel_id = 'referenzkarte-titel';
    $desc_id  = 'referenzkarte-beschreibung';

    ob_start();
    ?>
    <figure class="referenzkarte">
        <div class="referenzkarte__flaeche">
            <svg class="referenzkarte__svg" viewBox="0 0 <?php echo esc_attr( $basis['width'] ); ?> <?php echo esc_attr( $basis['height'] ); ?>" role="img" aria-labelledby="<?php echo esc_attr( $titel_id . ' ' . $desc_id ); ?>" focusable="false">
                <title id="<?php echo esc_attr( $titel_id ); ?>">Standorte unserer Kunden in Österreich und Umgebung</title>
                <desc id="<?php echo esc_attr( $desc_id ); ?>"><?php echo esc_html( sprintf( 'Karte mit %d Kunden an %d Standorten.', $anzahl_kunden, count( $punkte ) ) ); ?></desc>
                <defs>
                    <clipPath id="referenzkarte-ausschnitt"><rect width="<?php echo esc_attr( $basis['width'] ); ?>" height="<?php echo esc_attr( $basis['height'] ); ?>"/></clipPath>
                </defs>
                <g class="referenzkarte__grundkarte" aria-hidden="true" clip-path="url(#referenzkarte-ausschnitt)">
                    <rect class="referenzkarte__meer" width="<?php echo esc_attr( $basis['width'] ); ?>" height="<?php echo esc_attr( $basis['height'] ); ?>"/>
                    <g class="referenzkarte__laender">
                        <?php foreach ( $basis['laender'] as $code => $land ) : ?>
                            <path class="referenzkarte__land referenzkarte__land--<?php echo esc_attr( strtolower( $code ) ); ?>" d="<?php echo esc_attr( $land['d'] ); ?>"/>
                        <?php endforeach; ?>
                    </g>
                    <g class="referenzkarte__bundeslaender">
                        <?php foreach ( $basis['bundeslaender'] as $bl ) : ?>
                            <path class="referenzkarte__bundesland" d="<?php echo esc_attr( $bl['d'] ); ?>"/>
                        <?php endforeach; ?>
                    </g>
                    <g class="referenzkarte__seen">
                        <?php foreach ( $basis['seen'] as $see ) : ?>
                            <path class="referenzkarte__see" d="<?php echo esc_attr( $see['d'] ); ?>"/>
                        <?php endforeach; ?>
                    </g>
                    <g class="referenzkarte__fluesse">
                        <?php foreach ( $basis['fluesse'] as $fluss ) : ?>
                            <path class="referenzkarte__fluss" d="<?php echo esc_attr( $fluss['d'] ); ?>"/>
                        <?php endforeach; ?>
                    </g>
                    <g class="referenzkarte__staedte">
                        <?php foreach ( $basis['staedte'] as $stadt ) :
                            $ende    = $stadt['anker'] === 'end';
                            $abstand = 6;
                            $belegt  = false;
                            foreach ( $punkte as $p ) {
                                if ( hypot( $p['x'] - $stadt['x'], $p['y'] - $stadt['y'] ) <= 14 ) {
                                    $belegt  = true;
                                    $abstand = 22;
                                }
                            }
                            ?>
                            <g class="referenzkarte__stadt referenzkarte__stadt--rang<?php echo esc_attr( $stadt['rang'] ); ?>">
                                <?php if ( ! $belegt ) : ?>
                                    <circle cx="<?php echo esc_attr( $stadt['x'] ); ?>" cy="<?php echo esc_attr( $stadt['y'] ); ?>" r="2.5"/>
                                <?php endif; ?>
                                <text x="<?php echo esc_attr( $stadt['x'] + ( $ende ? -$abstand : $abstand ) ); ?>" y="<?php echo esc_attr( $stadt['y'] + 4 ); ?>" text-anchor="<?php echo $ende ? 'end' : 'start'; ?>"><?php echo esc_html( $stadt['name'] ); ?></text>
                            </g>
                        <?php endforeach; ?>
                    </g>
                </g>
            </svg>

            <ul class="referenzkarte__orte referenzkarte__orte--<?php echo esc_attr( $args['marker'] ); ?>">
                <?php foreach ( $punkte as $i => $p ) :
                    $n       = count( $p['kunden'] );
                    $px      = $p['x'] / $basis['width'];
                    $py      = $p['y'] / $basis['height'];
                    $klassen = 'referenzkarte__ort';
                    $klassen .= $py < 0.38 ? ' referenzkarte__ort--unten' : '';
                    $klassen .= $px > 0.72 ? ' referenzkarte__ort--rechts' : ( $px < 0.2 ? ' referenzkarte__ort--links' : '' );
                    $mit_logo = false;
                    $zeilen   = array();
                    foreach ( $p['kunden'] as $k ) {
                        $url      = medialab_referenzkarte_logo_url( $k['logo_id'] );
                        $mit_logo = $mit_logo || $url !== '';
                        $zeilen[] = array( 'name' => $k['name'], 'logo' => $url );
                    }
                    $karte_id = 'referenzkarte-ort-' . ( $i + 1 );
                    $titel    = $p['ort'] . ( $p['land'] !== '' && $p['land'] !== 'Österreich' ? ' (' . $p['land'] . ')' : '' );
                    ?>
                    <li class="<?php echo esc_attr( $klassen ); ?>" style="--x: <?php echo esc_attr( round( $px * 100, 2 ) ); ?>%; --y: <?php echo esc_attr( round( $py * 100, 2 ) ); ?>%; --n: <?php echo esc_attr( $n ); ?>;">
                        <button type="button" class="referenzkarte__marker" aria-describedby="<?php echo esc_attr( $karte_id ); ?>" aria-label="<?php echo esc_attr( $titel . ': ' . ( $n === 1 ? '1 Kunde' : $n . ' Kunden' ) ); ?>">
                            <?php if ( $args['marker'] === 'medaillon' ) : ?>
                                <span class="referenzkarte__zahl" aria-hidden="true"><?php echo esc_html( $n ); ?></span>
                            <?php endif; ?>
                        </button>
                        <div class="referenzkarte__karte" id="<?php echo esc_attr( $karte_id ); ?>">
                            <p class="referenzkarte__karte-titel"><?php echo esc_html( $titel ); ?></p>
                            <ul class="referenzkarte__kunden<?php echo $mit_logo ? ' referenzkarte__kunden--logos' : ''; ?>">
                                <?php foreach ( $zeilen as $z ) : ?>
                                    <li class="referenzkarte__kunde">
                                        <?php if ( $mit_logo ) : ?>
                                            <span class="referenzkarte__logo-feld">
                                                <?php if ( $z['logo'] !== '' ) : ?>
                                                    <img class="referenzkarte__logo" src="<?php echo esc_url( $z['logo'] ); ?>" alt="" loading="lazy" decoding="async">
                                                <?php endif; ?>
                                            </span>
                                        <?php endif; ?>
                                        <span class="referenzkarte__kunde-name"><?php echo esc_html( $z['name'] ); ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <?php if ( $weitere ) : ?>
            <figcaption class="referenzkarte__weitere">
                <?php
                $teile = array();
                foreach ( $weitere as $w ) {
                    $teile[] = $w['name'] . ( $w['ort'] !== '' ? ', ' . $w['ort'] : '' ) . ( $w['land'] !== '' ? ' (' . $w['land'] . ')' : '' );
                }
                echo esc_html( 'Weitere Standorte: ' . implode( ' · ', $teile ) );
                ?>
            </figcaption>
        <?php endif; ?>
    </figure>
    <?php
    $html = trim( (string) ob_get_clean() );

    if ( $args['cache'] ) {
        set_transient( $key, $html, DAY_IN_SECONDS );
    }
    return $html;
}

add_shortcode( 'referenzkarte', function ( $atts ): string {
    $atts = shortcode_atts( array( 'marker' => '' ), $atts, 'referenzkarte' );
    // Ohne Attribut gilt die Einstellung im Backend.
    return medialab_render_referenzkarte( $atts['marker'] === '' ? array() : array( 'marker' => $atts['marker'] ) );
} );

// =============================================================================
// ZWISCHENSPEICHER LEEREN
// =============================================================================

function medialab_referenzkarte_cache_leeren(): void {
    foreach ( array( 'halo', 'medaillon' ) as $marker ) {
        delete_transient( MEDIALAB_REFERENZKARTE_CACHE . '_' . $marker );
    }
}

/** Nach dem Speichern der Felder (Standort wird bei Priorität 30 ermittelt). */
add_action( 'acf/save_post', function ( $post_id ) {
    if ( is_numeric( $post_id ) && in_array( get_post_type( (int) $post_id ), array( 'medialab_logo', 'project' ), true ) ) {
        medialab_referenzkarte_cache_leeren();
    }
}, 40 );

/** Statuswechsel (veröffentlicht, Entwurf, Papierkorb) und endgültiges Löschen. */
add_action( 'transition_post_status', function ( $new, $old, $post ) {
    if ( $post && in_array( $post->post_type, array( 'medialab_logo', 'project' ), true ) ) {
        medialab_referenzkarte_cache_leeren();
    }
}, 10, 3 );

add_action( 'deleted_post', function ( $post_id ) {
    if ( in_array( get_post_type( $post_id ), array( 'medialab_logo', 'project' ), true ) ) {
        medialab_referenzkarte_cache_leeren();
    }
} );

// =============================================================================
// EINSTELLUNG IM BACKEND: Einstellungen > Referenzkarte
// =============================================================================

add_action( 'admin_init', function () {
    register_setting(
        'medialab_referenzkarte',
        'medialab_referenzkarte_marker',
        array(
            'type'              => 'string',
            'default'           => 'halo',
            'sanitize_callback' => function ( $wert ) {
                return $wert === 'medaillon' ? 'medaillon' : 'halo';
            },
        )
    );
} );

add_action( 'admin_menu', function () {
    add_options_page(
        'Referenzkarte',
        'Referenzkarte',
        'manage_options',
        'medialab-referenzkarte',
        'medialab_referenzkarte_einstellungen_seite'
    );
} );

function medialab_referenzkarte_einstellungen_seite(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $aktuell = medialab_referenzkarte_standard_marker();
    $arten   = array(
        'halo'      => array( 'Halo', 'Kleiner Punkt mit weichen Ringen. Ruhig und dezent, wächst mit der Zahl der Kunden am Ort.' ),
        'medaillon' => array( 'Medaillon', 'Runde Marke mit der Anzahl der Kunden am Ort. Auf einen Blick lesbar, auch am Handy.' ),
    );
    ?>
    <div class="wrap">
        <h1>Referenzkarte</h1>
        <form method="post" action="options.php">
            <?php settings_fields( 'medialab_referenzkarte' ); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row">Art der Markierung</th>
                    <td>
                        <fieldset>
                            <?php foreach ( $arten as $wert => $text ) : ?>
                                <label style="display:block;margin-bottom:.75em;">
                                    <input type="radio" name="medialab_referenzkarte_marker" value="<?php echo esc_attr( $wert ); ?>" <?php checked( $aktuell, $wert ); ?>>
                                    <strong><?php echo esc_html( $text[0] ); ?></strong><br>
                                    <span class="description"><?php echo esc_html( $text[1] ); ?></span>
                                </label>
                            <?php endforeach; ?>
                            <p class="description">Gilt auf der ganzen Website. Einzelne Karten lassen sich überschreiben: <code>[referenzkarte marker="medaillon"]</code></p>
                        </fieldset>
                    </td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}
