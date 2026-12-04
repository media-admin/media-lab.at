/**
 * Mengenstaffel auf der Einzelproduktseite (Cotton Classics)
 *
 * Summenzeile und Preisanzeige zur Menge im Mengenfeld kommen aus media-lab-woocommerce (wishlist.js, ab 2.13.0).
 * Dieses Modul liefert nur die Staffel:
 *   - einen Haken fuer den Stueckpreis nach Menge (window.mlwUnitPriceFilters),
 *   - die Staffel-Tabelle bei variablen Produkten: serverseitig gerendert (media-lab-ml-sku, Preisspanne je Stufe über alle
 *     Varianten), immer sichtbar, nicht von Farbe oder Menge abhängig; hier nur die Markierung der aktiven Stufe,
 *   - die Markierung der aktiven Stufe (Event mlw:price-updated).
 * Einfache Produkte: Die Staffel steht als data-ml-tiers am Container (serverseitig gerendert).
 */

/** Staffelstufe fuer eine Menge: die hoechste Stufe, deren Mindestmenge erreicht ist. */
export function pickTier(tiers, qty) {
  let best = null;
  tiers.forEach((tier, index) => {
    const min = parseInt(tier.min_quantity, 10) || 0;
    if (qty >= min && (best === null || min > best.min)) {
      best = { index, min, discount: parseFloat(tier.discount_percent) || 0 };
    }
  });
  return best;
}

export function tierPrice(base, discountPercent) {
  return Math.round(base * (1 - discountPercent / 100) * 100) / 100;
}

function hasDiscount(tiers) {
  return Array.isArray(tiers) && tiers.some((t) => parseFloat(t.discount_percent) > 0);
}

function money(value) {
  return typeof window.mlwFormatMoney === 'function'
    ? window.mlwFormatMoney(value)
    : `${value.toFixed(2).replace('.', ',')} €`;
}

export default class PriceTiers {
  constructor() {
    this.variableBox = document.querySelector('.ml-price-tiers--variable');
    this.simpleBox = document.querySelector('.ml-price-tiers[data-ml-tiers]');
    this.form = document.querySelector('.variations_form');
    this.simpleTiers = null;
    this.tbody = null;

    if (!this.variableBox && !this.simpleBox) {
      return;
    }

    if (this.simpleBox) {
      this.initSimple();
    }

    if (this.variableBox) {
      this.tbody = this.variableBox.querySelector('tbody');
    }
    // Serverseitig gerenderte Tabelle (media-lab-ml-sku) bleibt, wie sie ist; nur ohne Zeilen baut das Skript sie auf
    this.serverRendered = Boolean(this.tbody && this.tbody.children.length);
    this.matrixKey = null;

    // Haken im Starter-Kit: Stueckpreis nach Menge. Danach einmal neu rechnen lassen.
    window.mlwUnitPriceFilters = window.mlwUnitPriceFilters || [];
    window.mlwUnitPriceFilters.push((price, qty, ctx) => this.unitPrice(price, qty, ctx));
    document.addEventListener('mlw:price-updated', (event) => this.highlight(event.detail));
    document.dispatchEvent(new CustomEvent('mlw:recalculate'));
  }

  initSimple() {
    let tiers = [];
    try {
      tiers = JSON.parse(this.simpleBox.dataset.mlTiers || '[]');
    } catch (e) {
      tiers = [];
    }

    if (hasDiscount(tiers)) {
      this.simpleTiers = tiers;
    }
  }

  /** Haken fuer mlwUnitPriceFilters: Stueckpreis der Staffelstufe, die zur Menge passt. */
  unitPrice(price, qty, ctx) {
    const tiers = this.simpleTiers || (ctx && ctx.variation ? ctx.variation.ml_price_tiers : null);
    if (!hasDiscount(tiers)) {
      return price;
    }
    const tier = pickTier(tiers, qty);
    return tier ? tierPrice(price, tier.discount) : price;
  }

  /**
   * Staffel der Größenmatrix: aus den Zusatzdaten der Varianten (mlwMatrix.variations[id].x.ml_price_tiers, Filter
   * mlw_variation_size_matrix_extra in media-lab-ml-sku). Immer die erste Variante mit Staffel (aufsteigende ID), unabhängig von
   * Farbe und Menge, damit die Tabelle immer gleich aussieht und zur serverseitig gerenderten Tabelle passt.
   */
  matrixTiers() {
    const variations = window.mlwMatrix && window.mlwMatrix.variations;
    if (!variations) {
      return null;
    }
    const ids = Object.keys(variations).sort((a, b) => Number(a) - Number(b));
    for (const id of ids) {
      const extra = variations[id].x;
      if (extra && hasDiscount(extra.ml_price_tiers)) {
        return extra.ml_price_tiers;
      }
    }
    return null;
  }

  /** Staffel-Tabelle der Matrix: Rabatt je Stufe (die Preise unterscheiden sich je Größe), aktive Stufe nach Gesamtmenge. */
  matrixUpdate(detail) {
    if (!this.variableBox || !this.tbody) {
      return;
    }
    const tiers = this.matrixTiers();
    if (!tiers) {
      return;
    }

    const key = JSON.stringify(tiers);
    if (!this.serverRendered && key !== this.matrixKey) {
      this.matrixKey = key;
      this.renderMatrix(tiers);
    }

    const tier = pickTier(tiers, detail.qty);
    const row = tier ? this.tbody.querySelectorAll('tr')[tier.index] : null;
    if (row) {
      row.classList.add('is-active');
    }
  }

  /**
   * Stückpreis je Staffelstufe über alle Varianten (die Größen haben verschiedene Preise): kleinster und größter Preis.
   * Jede Variante rechnet mit ihrer eigenen Staffel (pickTier bei der Mindestmenge der Stufe).
   */
  matrixPriceRange(minQuantity) {
    const variations = (window.mlwMatrix && window.mlwMatrix.variations) || {};
    let low = null;
    let high = null;
    Object.keys(variations).forEach((id) => {
      const v = variations[id];
      const base = typeof v.p === 'number' ? v.p : null;
      if (base === null) {
        return;
      }
      const own = v.x && hasDiscount(v.x.ml_price_tiers) ? v.x.ml_price_tiers : null;
      const tier = own ? pickTier(own, minQuantity) : null;
      const price = tier ? tierPrice(base, tier.discount) : base;
      low = low === null ? price : Math.min(low, price);
      high = high === null ? price : Math.max(high, price);
    });
    if (low === null) {
      return '';
    }
    return low === high ? money(low) : `${money(low)} – ${money(high)}`;
  }

  renderMatrix(tiers) {
    const percent = new Intl.NumberFormat('de-AT', { maximumFractionDigits: 2 });
    this.tbody.innerHTML = '';

    tiers.forEach((tier) => {
      const row = document.createElement('tr');
      const discount = parseFloat(tier.discount_percent) || 0;

      const qtyCell = document.createElement('td');
      qtyCell.textContent = `ab ${tier.min_quantity} Stück`;

      const priceCell = document.createElement('td');
      priceCell.textContent = this.matrixPriceRange(parseInt(tier.min_quantity, 10) || 0);

      const rateCell = document.createElement('td');
      rateCell.textContent = discount > 0 ? `−${percent.format(discount)} %` : '';

      row.appendChild(qtyCell);
      row.appendChild(priceCell);
      row.appendChild(rateCell);
      this.tbody.appendChild(row);
    });
  }

  /** Aktive Stufe in der Tabelle markieren (Event mlw:price-updated aus dem Starter-Kit). */
  highlight(detail) {
    document.querySelectorAll('.ml-price-tiers tbody tr.is-active').forEach((row) => row.classList.remove('is-active'));

    if (!detail) {
      return;
    }

    // Größenmatrix (media-lab-woocommerce ab 2.42.0): keine einzelne Variante, Menge = Gesamtmenge über alle Größen
    if (detail.matrix) {
      this.matrixUpdate(detail);
      return;
    }

    const tiers = this.simpleTiers || (detail.variation ? detail.variation.ml_price_tiers : null);
    const tbody = this.simpleTiers ? this.simpleBox.querySelector('tbody') : this.tbody;
    if (!hasDiscount(tiers) || !tbody) {
      return;
    }

    const tier = pickTier(tiers, detail.qty);
    const row = tier ? tbody.querySelectorAll('tr')[tier.index] : null;
    if (row) {
      row.classList.add('is-active');
    }
  }
}
