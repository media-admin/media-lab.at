<?php
/**
 * Auswahl + Preisrechner: bereitet die Daten für assets/js/calculator.js auf.
 *
 * Sicherheit: Der Faktor des Lieferanten wird HIER auf alle Preise gerechnet. Der Browser bekommt nur
 * Verkaufspreise. Ist "Preise anzeigen" aus, enthält die Ausgabe gar keine Preisfelder.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class ML_Deco_Calculator {

	/** Rundet auf 4 Stellen (Faktor ist bereits eingerechnet). */
	private static function r( $value, float $factor ): ?float {
		return $value === null ? null : round( (float) $value * $factor, 4 );
	}

	public static function markup( array $data, array $pricelist, bool $show, float $factor, float $handling, int $product_id = 0 ): string {
		$payload = self::payload( $data, $pricelist, $show, $factor, $handling );
		if ( empty( $payload['positions'] ) ) {
			return '';
		}
		$payload['productId'] = $product_id;
		// Beschriftung der Teilsummen je nach Produktart ("Textil" bei Textilien, sonst "Artikel")
		if ( $product_id ) {
			$payload['i18n']['combinedParts'] = self::parts_text( $product_id );
		}
		// Farbwert -> Farbcode der Varianten (Positionsbilder je Farbe), nur wenn ein Produkt Farblisten hat
		$has_colors = false;
		foreach ( $payload['positions'] as $pos ) {
			if ( ! empty( $pos['colors'] ) ) {
				$has_colors = true;
				break;
			}
		}
		if ( $has_colors && $product_id && class_exists( 'ML_Deco_Frontend' ) ) {
			$map = ML_Deco_Frontend::color_map( $product_id );
			if ( $map ) {
				$payload['colorMap']  = (object) $map;
				$payload['colorAttr'] = 'attribute_' . ML_Deco_Frontend::color_attribute();
			}
		}

		$json = wp_json_encode( $payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$qty  = (string) apply_filters( 'ml_deco_qty_selector', '.mlw-wishlist-qty__input, .configurator-number__input[x-model\\.number*="quantity"], form.cart input.qty, input[name="quantity"]' );

		return '<section class="mld-calc" data-qty-selector="' . esc_attr( $qty ) . '">'
			. '<h3 class="mld__h">' . esc_html__( 'Veredelung wählen', 'media-lab-ml-decoration' ) . '</h3>'
			. '<div class="mld-calc__ui"></div>'
			. '<noscript><p class="mld__note">' . esc_html__( 'Für die Auswahl wird JavaScript benötigt. Die Möglichkeiten finden Sie unten im Überblick.', 'media-lab-ml-decoration' ) . '</p></noscript>'
			. '<script type="application/json" class="mld-calc__data">' . $json . '</script>'
			. '</section>';
	}

	public static function payload( array $data, array $pricelist, bool $show, float $factor, float $handling ): array {
		$techs     = [];
		$positions = [];

		foreach ( (array) ( $data['positions'] ?? [] ) as $position ) {
			$entries = [];
			foreach ( (array) ( $position['techniques'] ?? [] ) as $pt ) {
				$id   = (string) ( $pt['id'] ?? '' );
				$tech = $pricelist['techniques'][ $id ] ?? null;
				if ( ! is_array( $tech ) ) {
					continue;
				}
				if ( ! isset( $techs[ $id ] ) ) {
					$techs[ $id ] = self::technique_payload( $tech, $show, $factor );
				}
				$entries[] = [ 'id' => $id, 'maxColours' => (int) ( $pt['max_colours'] ?? 0 ) ];
			}
			if ( ! $entries ) {
				continue;
			}
			$size_cm     = ML_Deco_Render::size_cm( $position );
			$box         = self::preview_box( $position );
			$positions[] = [
				'id'         => (string) ( $position['id'] ?? '' ),
				'label'      => ML_Deco_Render::position_label( $position ),
				'size'       => ML_Deco_Render::size_label( $position ),
				'maxArea'    => isset( $position['max_area'] ) ? (float) $position['max_area'] : 0.0,
				// Maße der Position in cm (0 = unbekannt): Auswahl von Breite und Höhe des Motivs
				'w'          => $size_cm ? $size_cm['w'] : 0.0,
				'h'          => $size_cm ? $size_cm['h'] : 0.0,
				'image'      => (string) ( $position['image'] ?? '' ),
				// Farbcodes mit eigenem Positionsbild (MidOcean): das Bild einer Farbe ergibt sich aus dem Standardbild
				'colors'     => array_values( array_map( 'strval', (array) ( $position['colors'] ?? [] ) ) ),
				// Logo-Vorschau: Lage der Druckfläche im Positionsbild (Pixel [links, oben, rechts, unten]) und das Bild ohne
				// Druckfläche. Beides nur, wenn der Lieferant die Eckpunkte liefert und die Fläche nicht gedreht ist.
				'box'        => $box ?: null,
				'imageBlank' => $box ? self::clean_image_url( $position['image_blank'] ?? '' ) : '',
				'techniques' => $entries,
			];
		}

		// Einheitliche Grundfarbe der Positionsbilder: Die Lieferantendaten listen die Farben je Position in anderer
		// Reihenfolge, das erste Bild jeder Position hätte sonst je Position eine andere Produktfarbe (mal schwarz, mal weiß).
		// Gewählt wird die erste Farbe (nach der Reihenfolge der ersten Position), zu der JEDE Position mit Farbliste ein Bild hat.
		$common = null;
		foreach ( $positions as $p ) {
			if ( count( $p['colors'] ) > 1 ) {
				$common = $common === null ? $p['colors'] : array_values( array_intersect( $common, $p['colors'] ) );
			}
		}

		return [
			'showPrices'   => $show,
			'format'       => self::price_format(),
			'handling'     => $show ? round( $handling * $factor, 4 ) : 0,
			'techniques'   => (object) $techs,
			'positions'    => $positions,
			'defaultColor' => $common ? (string) $common[0] : '',
			// Logo-Upload je Position (false = aus)
			'logo'         => ML_Deco_Files::enabled() ? [
				'maxMb'      => ML_Deco_Files::max_mb(),
				'ext'        => ML_Deco_Files::EXTENSIONS,
				'privacyUrl' => function_exists( 'get_privacy_policy_url' ) ? (string) get_privacy_policy_url() : '',
			] : false,
			'i18n'         => self::strings( $show ),
		];
	}

	/**
	 * Lage der Druckfläche für die Logo-Vorschau, oder null (keine Vorschau).
	 * Die Prüfung ist bewusst streng: lieber keine Vorschau als eine falsche.
	 *
	 * @return int[]|null [links, oben, rechts, unten] in Pixeln des Positionsbilds
	 */
	private static function preview_box( array $position ): ?array {
		$box = $position['box'] ?? null;
		if ( ! is_array( $box ) || count( $box ) !== 4 || (int) ( $position['rotation'] ?? 0 ) !== 0 ) {
			return null;
		}
		$box = array_map( 'intval', array_values( $box ) );
		if ( $box[0] < 0 || $box[1] < 0 || $box[2] <= $box[0] || $box[3] <= $box[1] ) {
			return null;
		}
		if ( self::clean_image_url( $position['image_blank'] ?? '' ) === '' ) {
			return null;
		}
		return $box;
	}

	private static function clean_image_url( $url ): string {
		$url = trim( (string) $url );
		return preg_match( '#^https://#i', $url ) ? $url : '';
	}

	// ── Berechnung (Spiegel von assets/js/calculator.js, arbeitet auf dem Payload) ──────────────

	/** Passende Mengenstaffel, oder null (über der letzten Makito-Staffel: Preis auf Anfrage). */
	public static function find_scale( array $range, int $qty ): ?array {
		$scales = array_values( (array) ( $range['scales'] ?? [] ) );
		$found  = null;
		foreach ( $scales as $s ) {
			if ( $qty >= (int) ( $s['qty'] ?? 1 ) ) {
				$found = $s;
			}
		}
		if ( $found === null ) {
			$found = $scales[0] ?? null;
		}
		if ( $found === null ) {
			return null;
		}
		$last = $scales[ count( $scales ) - 1 ];
		if ( $found === $last && isset( $last['upto'] ) && $last['upto'] !== null && $qty > (int) $last['upto'] ) {
			return null;
		}
		return $found;
	}

	public static function unit_price( array $tech, array $scale, int $colours, float $area ): float {
		$price = (float) ( $scale['price'] ?? 0 );
		$unit  = $price;
		if ( array_key_exists( 'cm', $scale ) ) {
			$unit = $price + (float) $scale['cm'] * $area;
		} elseif ( ( $tech['pricing'] ?? '' ) === 'area' ) {
			$unit = $price * $area;
		}
		if ( $colours > 1 && ! empty( $scale['next'] ) ) {
			$unit += (float) $scale['next'] * ( $colours - 1 );
		}
		$min = (float) ( $tech['minUnit'] ?? 0 );
		if ( $min > 0 ) {
			$unit = max( $unit, $min );
		}
		return $unit;
	}

	/**
	 * Eine Linie (Position + Technik) berechnen. Werte sind bereits mit dem Faktor verrechnet.
	 *
	 * @return array{onRequest:bool, unit:float, setup:float, surcharge:float, running:float, total:float, minJob:bool, minQty:int}
	 */
	public static function compute_line( array $tech, array $range, int $qty, int $colours, float $area, bool $repeat, float $handling ): array {
		$res   = [ 'onRequest' => false, 'unit' => 0.0, 'setup' => 0.0, 'surcharge' => 0.0, 'running' => 0.0, 'total' => 0.0, 'minJob' => false, 'minQty' => 0 ];
		// Technik ohne Vorab-Preis (Cotton: Stick, der Preis hängt vom Projekt ab)
		if ( ! empty( $tech['onRequest'] ) ) {
			$res['onRequest'] = true;
			return $res;
		}
		$scale = self::find_scale( $range, $qty );
		if ( $scale === null ) {
			$res['onRequest'] = true;
			return $res;
		}

		$res['unit']    = self::unit_price( $tech, $scale, $colours, $area ) + $handling;
		$res['running'] = $qty * $res['unit'];

		// Mindestauftragswert (Makito-Tarif): gilt je Farbe. Jede Farbe kostet mindestens minJob,
		// die erste Farbe mit dem Preis, jede weitere mit dem Preis "weitere Farbe".
		$minJob = (float) ( $tech['minJob'] ?? 0 );
		if ( $minJob > 0 ) {
			if ( $colours > 1 && ! empty( $scale['next'] ) ) {
				$first   = $qty * ( self::unit_price( $tech, $scale, 1, $area ) + $handling );
				$more    = $qty * (float) $scale['next'];
				$running = max( $first, $minJob ) + ( $colours - 1 ) * max( $more, $minJob );
			} else {
				$running = max( $res['running'], $minJob );
			}
			if ( $running > $res['running'] + 1e-9 ) {
				$res['minJob']  = true;
				$res['running'] = $running;
			}
		}

		// Klischee/Einrichtung: bei Techniken mit "je Farbe" (Makito-Tarif "CLICHÉ X COLOR") für jede Farbe
		$res['setup'] = $repeat ? (float) ( $tech['setupRepeat'] ?? 0 ) : (float) ( $tech['setup'] ?? 0 );
		if ( ! empty( $tech['setupPerColour'] ) && $colours > 1 ) {
			$res['setup'] *= $colours;
		}

		// Mindermengen-Zuschlag (Cotton): einmal je Position und Technik, wenn die Menge unter der Grenze liegt
		$below = (int) ( $tech['surchargeBelow'] ?? 0 );
		$fee   = (float) ( $tech['surcharge'] ?? 0 );
		if ( $below > 0 && $fee > 0 && $qty < $below ) {
			$res['surcharge'] = $fee;
		}
		$res['total'] = round( $res['running'], 2 ) + round( $res['setup'], 2 ) + round( $res['surcharge'], 2 );

		if ( ! empty( $tech['minQty'] ) && $qty < (int) $tech['minQty'] ) {
			$res['minQty'] = (int) $tech['minQty'];
		}
		return $res;
	}

	/**
	 * Darstellung der Beträge wie im restlichen Shop (WooCommerce-Einstellungen):
	 * Währungssymbol, Position, Dezimal- und Tausendertrenner.
	 */
	private static function price_format(): array {
		$decode = static fn( string $v ): string => html_entity_decode( $v, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return [
			'pattern'  => function_exists( 'get_woocommerce_price_format' ) ? $decode( (string) get_woocommerce_price_format() ) : "%1\$s\u{00A0}%2\$s",
			'symbol'   => function_exists( 'get_woocommerce_currency_symbol' ) ? $decode( (string) get_woocommerce_currency_symbol() ) : 'EUR',
			'decimal'  => function_exists( 'wc_get_price_decimal_separator' ) ? (string) wc_get_price_decimal_separator() : ',',
			'thousand' => function_exists( 'wc_get_price_thousand_separator' ) ? (string) wc_get_price_thousand_separator() : '.',
		];
	}

	private static function technique_payload( array $tech, bool $show, float $factor ): array {
		$payload = [
			'name'       => ML_Deco_Render::technique_name( $tech ),
			'fullColour' => ML_Deco_Render::is_full_colour( ML_Deco_Render::technique_name( $tech ) ),
			'pricing'    => (string) ( $tech['pricing'] ?? '' ),
		];
		$lead = trim( (string) ( ( (array) ( $tech['lead_time'] ?? [] ) )['de'] ?? '' ) );
		if ( $lead !== '' ) {
			$payload['leadTime'] = $lead;
		}
		if ( ! $show ) {
			return $payload;
		}
		if ( ! empty( $tech['on_request'] ) ) {
			$payload['onRequest'] = true;   // kein Preis vorab, der Rechner zeigt "Preis auf Anfrage"
		}
		// Vorkosten sind nur ein Richtwert (Cotton): Spaltenüberschrift und Hinweis im Rechner ändern sich
		$payload['setupEstimate'] = ! empty( $tech['setup_estimate'] ) && ( $tech['setup'] ?? 0 ) > 0;

		$ranges = [];
		foreach ( (array) ( $tech['ranges'] ?? [] ) as $range ) {
			$scales = [];
			foreach ( (array) ( $range['scales'] ?? [] ) as $s ) {
				$scale = [ 'qty' => (int) ( $s['qty'] ?? 1 ), 'price' => self::r( $s['price'] ?? 0, $factor ) ];
				if ( array_key_exists( 'upto', $s ) ) {
					$scale['upto'] = $s['upto'] === null ? null : (int) $s['upto'];
				}
				if ( array_key_exists( 'next', $s ) ) {
					$scale['next'] = self::r( $s['next'], $factor );
				}
				if ( array_key_exists( 'cm', $s ) ) {
					$scale['cm'] = self::r( $s['cm'], $factor );   // Schlüssel muss erhalten bleiben (Makito-Formel)
				}
				$scales[] = $scale;
			}
			$ranges[] = [
				'from'   => isset( $range['from'] ) ? (float) $range['from'] : null,
				'to'     => isset( $range['to'] ) ? (float) $range['to'] : null,
				'scales' => $scales,
			];
		}

		return $payload + [
			'nextColour' => ! empty( $tech['next_colour'] ),
			'setupPerColour' => ! empty( $tech['setup_per_colour'] ),
			'setup'      => self::r( $tech['setup'] ?? 0, $factor ),
			'setupRepeat'=> self::r( $tech['setup_repeat'] ?? 0, $factor ),
			'minJob'     => self::r( $tech['min_job'] ?? 0, $factor ),
			'minQty'     => ! empty( $tech['min_qty'] ) ? (int) $tech['min_qty'] : 0,
			'minUnit'    => self::r( $tech['min_unit_price'] ?? 0, $factor ),
			'surchargeBelow' => ! empty( $tech['min_surcharge_below'] ) ? (int) $tech['min_surcharge_below'] : 0,
			'surcharge'  => self::r( $tech['min_surcharge'] ?? 0, $factor ),
			'ranges'     => $ranges,
		];
	}

	public static function payload_strings( int $product_id = 0 ): array {
		$strings = self::strings( true );
		if ( $product_id ) {
			$strings['combinedParts'] = self::parts_text( $product_id );
		}
		return $strings;
	}

	/**
	 * Ist das Produkt ein Textil? Ja, wenn es in der Kategorie "Textilien" (Slug textilien) oder einer ihrer Unterkategorien liegt.
	 * Filter ml_deco_is_textile( $is_textile, $product_id ) für andere Zuordnungen.
	 */
	public static function is_textile( int $product_id ): bool {
		$is = false;
		if ( $product_id && taxonomy_exists( 'product_cat' ) ) {
			$root = get_term_by( 'slug', 'textilien', 'product_cat' );
			$terms = $root && ! is_wp_error( $root ) ? get_the_terms( $product_id, 'product_cat' ) : false;
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					if ( (int) $term->term_id === (int) $root->term_id || term_is_ancestor_of( (int) $root->term_id, (int) $term->term_id, 'product_cat' ) ) {
						$is = true;
						break;
					}
				}
			}
		}
		return (bool) apply_filters( 'ml_deco_is_textile', $is, $product_id );
	}

	/** Beschriftung der Teilsummen unter dem Gesamtpreis: "Textil" bei Textilien, sonst "Artikel". */
	public static function parts_text( int $product_id ): string {
		return self::is_textile( $product_id )
			? /* translators: 1: Textilsumme, 2: Veredelungssumme */ __( 'Textil %1$s + Veredelung %2$s', 'media-lab-ml-decoration' )
			: /* translators: 1: Artikelsumme, 2: Veredelungssumme */ __( 'Artikel %1$s + Veredelung %2$s', 'media-lab-ml-decoration' );
	}

	private static function strings( bool $show ): array {
		return [
			'hint'        => $show
				? __( 'Wählen Sie je Position eine Technik. Der Preis ist eine Schätzung (netto).', 'media-lab-ml-decoration' )
				: __( 'Wählen Sie je Position eine Technik. Die Preise erhalten Sie mit Ihrer Anfrage.', 'media-lab-ml-decoration' ),
			'none'        => __( '– keine Veredelung –', 'media-lab-ml-decoration' ),
			'technique'   => __( 'Technik', 'media-lab-ml-decoration' ),
			'colours'     => __( 'Farben', 'media-lab-ml-decoration' ),
			'motifSize'   => __( 'Motivgröße', 'media-lab-ml-decoration' ),
			'motifArea'   => __( 'Motivfläche (cm²)', 'media-lab-ml-decoration' ),
			'quantity'    => __( 'Menge (Stück)', 'media-lab-ml-decoration' ),
			'repeat'      => __( 'Wiederholungsauftrag (Einrichtung günstiger)', 'media-lab-ml-decoration' ),
			'colourOne'   => __( '1 Farbe', 'media-lab-ml-decoration' ),
			'colourMany'  => __( '%d Farben', 'media-lab-ml-decoration' ),
			'areaTo'      => __( 'bis %s cm²', 'media-lab-ml-decoration' ),
			'areaBetween' => __( '%1$s bis %2$s cm²', 'media-lab-ml-decoration' ),
			'areaFrom'    => __( 'ab %s cm²', 'media-lab-ml-decoration' ),
			'pick'        => __( 'Noch keine Veredelung gewählt.', 'media-lab-ml-decoration' ),
			'selection'   => __( 'Ihre Auswahl', 'media-lab-ml-decoration' ),
			'colPos'      => __( 'Position / Technik', 'media-lab-ml-decoration' ),
			'colUnit'     => __( 'Pro Stück', 'media-lab-ml-decoration' ),
			'colSetup'    => __( 'Einrichtung', 'media-lab-ml-decoration' ),
			'colSetupEstimate' => __( 'Vorkosten (Richtwert)', 'media-lab-ml-decoration' ),
			'setupNote'   => ML_Deco_Settings::setup_note(),
			'leadTime'    => __( 'Produktionszeit: %s', 'media-lab-ml-decoration' ),
			'colTotal'    => __( 'Summe', 'media-lab-ml-decoration' ),
			'onRequest'   => __( 'Preis auf Anfrage', 'media-lab-ml-decoration' ),
			'surcharge'   => /* translators: 1: Mengengrenze, 2: Betrag */ __( 'inkl. Mindermengen-Zuschlag (unter %1$s Stück): %2$s', 'media-lab-ml-decoration' ),
			'requestNote' => __( 'Positionen mit „Preis auf Anfrage“ sind in der Summe nicht enthalten.', 'media-lab-ml-decoration' ),
			'total'       => __( 'Veredelung gesamt (netto, ca.)', 'media-lab-ml-decoration' ),
			'average'     => __( 'Durchschnitt pro Stück: %s', 'media-lab-ml-decoration' ),
			'combined'    => __( 'Gesamt inkl. Veredelung (ca., netto)', 'media-lab-ml-decoration' ),
			'combinedFor' => /* translators: %s: Stückzahl */ __( 'Gesamt inkl. Veredelung (%s Stück, ca., netto)', 'media-lab-ml-decoration' ),
			'combinedParts' => /* translators: 1: Textilsumme, 2: Veredelungssumme */ __( 'Textil %1$s + Veredelung %2$s', 'media-lab-ml-decoration' ),
			'minQty'     => __( 'Mindestmenge für diese Technik: %s Stück.', 'media-lab-ml-decoration' ),
			'minJob'      => __( 'Mindestauftragswert angewendet.', 'media-lab-ml-decoration' ),
			'maxArea'     => __( 'Preis bei Motivfläche %s cm².', 'media-lab-ml-decoration' ),
			'sendNote'    => __( 'Ihre Auswahl wird mit Ihrer Anfrage übermittelt.', 'media-lab-ml-decoration' ),
			'zoomImage'   => __( 'Druckposition „%s“ vergrößern', 'media-lab-ml-decoration' ),
			'previewTitle' => __( 'Vorschau auf dem Produkt', 'media-lab-ml-decoration' ),
			'previewAlt'  => __( 'Vorschau: Ihr Logo auf der Druckposition „%s“', 'media-lab-ml-decoration' ),
			'previewNote' => __( 'Unverbindliche Vorschau zur Orientierung. Größe, Lage und Farben bestimmen wir bei der Umsetzung gemeinsam mit Ihnen. Logos mit weißem Hintergrund erscheinen hier ebenfalls mit weißem Hintergrund.', 'media-lab-ml-decoration' ),
			'resetPos'    => __( 'Zurücksetzen', 'media-lab-ml-decoration' ),
			'resetPosFor' => __( 'Veredelung für „%s“ zurücksetzen', 'media-lab-ml-decoration' ),
			'resetAll'    => __( 'Auswahl zurücksetzen', 'media-lab-ml-decoration' ),
			'exampleImages' => __( 'Die Bilder der Druckpositionen sind Beispielabbildungen des Lieferanten, die Produktfarbe kann abweichen.', 'media-lab-ml-decoration' ),
			'motifDims'   => __( 'Motivmaße', 'media-lab-ml-decoration' ),
			'motifW'      => __( 'Breite (cm)', 'media-lab-ml-decoration' ),
			'motifH'      => __( 'Höhe (cm)', 'media-lab-ml-decoration' ),
			'dimsMax'     => __( 'Max. %s × %s cm', 'media-lab-ml-decoration' ),
			'dimsArea'    => __( 'Fläche: %s cm²', 'media-lab-ml-decoration' ),
			'dimsRow'     => __( 'Motiv %1$s × %2$s cm', 'media-lab-ml-decoration' ),
			'dimsInfo'    => __( 'Optional: Breite und Höhe Ihres Motivs', 'media-lab-ml-decoration' ),
			'dimsOptional'=> __( 'Optional: Breite und Höhe statt der Größenstufe', 'media-lab-ml-decoration' ),
			'logoReplace' => __( 'Ersetzen', 'media-lab-ml-decoration' ),
			'logoWord'    => __( 'Logo', 'media-lab-ml-decoration' ),
			'logoLabel'   => __( 'Logo / Motiv', 'media-lab-ml-decoration' ),
			'logoLater'   => __( 'Logo später per Mail', 'media-lab-ml-decoration' ),
			'logoUpload'  => __( 'Datei hochladen', 'media-lab-ml-decoration' ),
			'logoSame'    => __( 'Gleiches Logo wie %s', 'media-lab-ml-decoration' ),
			'logoRemove'  => __( 'Datei entfernen', 'media-lab-ml-decoration' ),
			'logoFileFor' => __( 'Logo-Datei für „%s“', 'media-lab-ml-decoration' ),
			'logoUploading' => __( 'Datei wird hochgeladen …', 'media-lab-ml-decoration' ),
			'logoBadType' => __( 'Dieses Dateiformat ist nicht erlaubt. Erlaubt: %s.', 'media-lab-ml-decoration' ),
			'logoTooBig'  => __( 'Die Datei ist zu groß (max. %d MB).', 'media-lab-ml-decoration' ),
			'logoFailed'  => __( 'Der Upload ist fehlgeschlagen. Bitte versuchen Sie es noch einmal oder senden Sie das Logo per Mail.', 'media-lab-ml-decoration' ),
			'logoGone'    => __( 'Die hochgeladene Datei ist nicht mehr vorhanden. Bitte laden Sie sie erneut hoch oder senden Sie das Logo per Mail.', 'media-lab-ml-decoration' ),
			'logoNeedFile' => __( 'Bitte laden Sie Ihr Logo hoch oder wählen Sie „Logo später per Mail“.', 'media-lab-ml-decoration' ),
			'logoMissing' => __( 'Datei fehlt noch', 'media-lab-ml-decoration' ),
			'logoFormats' => __( 'Erlaubt: %s, max. %d MB.', 'media-lab-ml-decoration' ),
			'logoPrivacy' => __( 'Die Datei wird nur zur Bearbeitung Ihrer Anfrage gespeichert. Mehr dazu in der', 'media-lab-ml-decoration' ),
			'logoPrivacyLink' => __( 'Datenschutzerklärung', 'media-lab-ml-decoration' ),
		];
	}
}
