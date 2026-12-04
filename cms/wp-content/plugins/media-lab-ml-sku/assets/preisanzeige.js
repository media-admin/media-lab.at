/**
 * Einheitliche Preisanzeige auf der Produktseite (siehe inc/preisanzeige.php).
 *
 * Entscheidung Markus 04.12.2026 (14:20 und 14:29 Uhr), gilt für alle Produkttypen (einfach, Farbmatrix, Größenmatrix):
 * Sobald die Summe feststeht (der Shop meldet mlw:price-updated mit total), verschwinden die graue/rote Stückpreiszeile (.price)
 * und die Zeile "Gesamt (n Stück): X" (.mlw-price-total). Zu sehen ist nur der große rote Betrag:
 * mit gewählter Veredelung der Gesamtpreis inkl. Veredelung (.mld-price-combined, media-lab-ml-decoration),
 * sonst die Summe der Ware (.ml-price-big, hier erzeugt). Vor der Eingabe (keine Summe) bleibt die Preisangabe des Shops stehen.
 */
( function () {
    'use strict';

    document.addEventListener( 'mlw:price-updated', function ( e ) {
        var detail  = e && e.detail;
        var summary = document.querySelector( '.single-product .summary' );
        if ( ! summary ) return;

        var hasTotal = !! ( detail && typeof detail.total === 'number' );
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
} )();
