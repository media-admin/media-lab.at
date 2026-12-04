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

    // Die einheitliche Preisanzeige (Summe statt Stückpreis) steckt seit 04.12.2026 in preisanzeige.js und gilt für alle Produkttypen.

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
