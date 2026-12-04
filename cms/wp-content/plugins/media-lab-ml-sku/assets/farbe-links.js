/**
 * Farbkreise unter die Galerie setzen (siehe inc/farbe-links.php).
 *
 * Ab 768 px wandern .mlw-swatches (Farbkreise), .mlw-swatches__current (Farbname) und eine Überschrift in #ml-color-box,
 * darunter bleiben sie im Variationsformular. Das Auswahlfeld verlässt das Formular nie, die Klick-Handler hängen an den
 * Farbkreisen selbst und funktionieren an jeder Stelle im Dokument.
 */
( function () {
    'use strict';

    var box = document.getElementById( 'ml-color-box' );
    if ( ! box ) return;

    // Preisanzeige bei Mengen (Entscheidung Markus 04.12.2026, 14:20 Uhr): Sobald Mengen eingetragen sind und die Summe feststeht,
    // verschwinden die Preisspanne (rot) und die Zeile "Gesamt (n Stück): X" des Shops. Zu sehen ist nur der große rote Betrag:
    // mit gewählter Veredelung der Gesamtpreis inkl. Veredelung (.mld-price-combined, media-lab-ml-decoration), sonst die Textilsumme
    // (.ml-price-big, hier erzeugt). Vor der Eingabe bleibt die Spanne zur Orientierung.
    document.addEventListener( 'mlw:price-updated', function ( e ) {
        var detail   = e && e.detail;
        var summary  = document.querySelector( '.single-product .summary' );
        if ( ! summary ) return;
        var hasTotal = !! ( detail && detail.matrix && typeof detail.total === 'number' );
        summary.classList.toggle( 'ml-price-has-total', hasTotal );

        var totalEl = summary.querySelector( '.mlw-price-total' );
        var big     = summary.querySelector( '.ml-price-big' );
        if ( ! hasTotal || ! totalEl ) {
            if ( big ) big.hidden = true;
            return;
        }
        if ( ! big ) {
            big = document.createElement( 'p' );
            big.className = 'ml-price-big';
            big.appendChild( document.createElement( 'strong' ) );
            totalEl.insertAdjacentElement( 'afterend', big );
        }
        // Der Shop schreibt "Gesamt (n Stück): Betrag" ins Element, der Betrag steht hinter dem letzten ": "
        var text = totalEl.textContent || '';
        var idx  = text.lastIndexOf( ': ' );
        big.firstChild.textContent = idx >= 0 ? text.slice( idx + 2 ) : text;
        big.hidden = false;
    } );

    var mq    = window.matchMedia( '(min-width: 768px)' );
    var state = null;

    function place() {
        if ( ! state ) return;
        var parent = state.select.parentNode;
        if ( mq.matches ) {
            state.wrap.appendChild( state.group );
            if ( state.current ) state.wrap.appendChild( state.current );
            if ( state.wrap.parentNode !== box ) box.appendChild( state.wrap );
            if ( state.row ) { state.row.classList.add( 'ml-color-moved' ); state.row.style.display = 'none'; }
        } else {
            parent.insertBefore( state.group, state.select );
            if ( state.current ) parent.insertBefore( state.current, state.select.nextSibling );
            if ( state.wrap.parentNode ) state.wrap.parentNode.removeChild( state.wrap );
            if ( state.row ) { state.row.classList.remove( 'ml-color-moved' ); state.row.style.display = ''; }
        }
    }

    function init() {
        var form    = document.querySelector( 'form.variations_form' );
        var group   = form && form.querySelector( '.mlw-swatches' );
        var select  = form && form.querySelector( 'select.mlw-swatches-select' );
        if ( ! group || ! select ) return false;

        var label = select.id ? form.querySelector( 'label[for="' + select.id + '"]' ) : null;
        var wrap  = document.createElement( 'div' );
        wrap.className = 'ml-color-field';
        if ( label && label.textContent.trim() ) {
            var title = document.createElement( 'p' );
            title.className = 'ml-color-field__label';
            title.textContent = label.textContent.trim();
            wrap.appendChild( title );
        }

        state = {
            select:  select,
            group:   group,
            current: form.querySelector( '.mlw-swatches__current' ),
            row:     select.closest( 'tr' ),
            wrap:    wrap
        };
        place();
        if ( mq.addEventListener ) { mq.addEventListener( 'change', place ); } else if ( mq.addListener ) { mq.addListener( place ); }
        return true;
    }

    // Die Farbkreise baut media-lab-woocommerce beim DOM-Ready: kurz warten, falls sie noch nicht da sind
    function start( tries ) {
        if ( init() || tries <= 0 ) return;
        window.setTimeout( function () { start( tries - 1 ); }, 100 );
    }

    if ( document.readyState === 'loading' ) {
        document.addEventListener( 'DOMContentLoaded', function () { start( 20 ); } );
    } else {
        start( 20 );
    }
} )();
