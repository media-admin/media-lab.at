<?php
/**
 * HTML-Ausgabe des Veredelungs-Tabs.
 *
 * Preise erscheinen NUR, wenn der Schalter des Lieferanten aktiv ist. Bei "aus" werden
 * Einkaufspreise gar nicht erst in den HTML-Code geschrieben (kein CSS-Verstecken).
 * Alle Preise = Einkaufspreis x Faktor des Lieferanten.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class ML_Deco_Render {

	/** Bekannte MidOcean-Positionsbegriffe (Rest bleibt unverändert, nur Schreibweise). */
	private const POSITION_TOKENS = [
		'FRONT'  => 'Vorderseite',
		'BACK'   => 'Rückseite',
		'SIDE'   => 'Seite',
		'TOP'    => 'Oben',
		'BOTTOM' => 'Unten',
		'LEFT'   => 'Links',
		'RIGHT'  => 'Rechts',
		'CHEST'  => 'Brust',
		'ARM'    => 'Ärmel',
		'LID'    => 'Deckel',
		'INSIDE' => 'Innenseite',
		'POCKET' => 'Tasche',
		'UPPER'  => 'oben',
		'LOWER'  => 'unten',
		'360'    => '360°',
	];

	/** Gibt es für dieses Produkt etwas anzuzeigen? */
	public static function available( int $product_id ): bool {
		if ( ! ML_Deco_Settings::enabled() ) {
			return false;
		}
		$key = ML_Deco_Store::supplier_key_for_product( $product_id );
		return $key !== null
			&& ML_Deco_Store::product_data( $product_id ) !== null
			&& ML_Deco_Store::pricelist( $key ) !== null;
	}

	public static function render( int $product_id ): string {
		if ( ! self::available( $product_id ) ) {
			return '';
		}

		$key       = (string) ML_Deco_Store::supplier_key_for_product( $product_id );
		$data      = (array) ML_Deco_Store::product_data( $product_id );
		$pricelist = (array) ML_Deco_Store::pricelist( $key );
		$show      = ML_Deco_Settings::show_prices( $key );
		$factor    = ML_Deco_Settings::factor( $key );

		$handling = 0.0;
		if ( $show && apply_filters( 'ml_deco_include_handling', true, $product_id, $key ) ) {
			$handling = ML_Deco_Calc::handling( $pricelist, $data['manipulation'] ?? null );
		}

		ob_start();
		echo '<div class="mld">';

		// Auswahl + Preisrechner (nur wenn aktiviert), darunter die Übersicht aller Möglichkeiten
		$overviewAcc = false;
		$withCalc = ML_Deco_Settings::calc_enabled() && apply_filters( 'ml_deco_calculator_enabled', true, $product_id );
		if ( $withCalc ) {
			echo ML_Deco_Calculator::markup( $data, $pricelist, $show, $factor, $handling, $product_id ); // phpcs:ignore WordPress.Security.EscapeOutput -- intern escaped / JSON-kodiert
			// Übersicht aller Möglichkeiten: standardmäßig zugeklappt (Entscheidung Markus 04.12.2026), per Filter ml_deco_overview_accordion abschaltbar
			if ( apply_filters( 'ml_deco_overview_accordion', true, $product_id ) ) {
				$overviewAcc = true;
				echo '<details class="mld-overview"><summary class="mld-overview__summary"><h3 class="mld__h">' . esc_html__( 'Alle Möglichkeiten im Überblick', 'media-lab-ml-decoration' ) . '</h3></summary><div class="mld-overview__body">';
			} else {
				echo '<h3 class="mld__h">' . esc_html__( 'Alle Möglichkeiten im Überblick', 'media-lab-ml-decoration' ) . '</h3>';
			}
		}

		// Bilder der Druckpositionen: Sind sie schon im Auswahlbereich oben zu sehen, entfallen sie im Überblick darunter.
		// Ohne Rechner (Einstellung aus) bleiben sie im Überblick. Per Filter änderbar.
		$overviewImages = (bool) apply_filters( 'ml_deco_overview_images', ! $withCalc, $product_id );

		$printed = 0;
		foreach ( (array) $data['positions'] as $position ) {
			$techs = [];
			foreach ( (array) ( $position['techniques'] ?? [] ) as $pt ) {
				$tech = $pricelist['techniques'][ $pt['id'] ?? '' ] ?? null;
				if ( is_array( $tech ) ) {
					$techs[] = [ 'tech' => $tech, 'max_colours' => (int) ( $pt['max_colours'] ?? 0 ) ];
				}
			}
			if ( ! $techs ) {
				continue;
			}
			self::render_position( $position, $techs, $show, $factor, $handling, $overviewImages );
			$printed++;
		}

		if ( $printed === 0 ) {
			ob_end_clean();
			return '';
		}
		if ( $overviewAcc ) {
			echo '</div></details>';
		}

		$note = $show ? ML_Deco_Settings::price_note() : ML_Deco_Settings::noprice_note();
		if ( $note !== '' ) {
			echo '<p class="mld__note">' . esc_html( $note ) . '</p>';
		}
		if ( $show && self::any_setup_estimate( $data, $pricelist ) && ML_Deco_Settings::setup_note() !== '' ) {
			echo '<p class="mld__note">' . esc_html( ML_Deco_Settings::setup_note() ) . '</p>';
		}

		echo '</div>';
		return (string) ob_get_clean();
	}

	/** Hat mindestens eine angezeigte Technik Vorkosten, die nur ein Richtwert sind? */
	private static function any_setup_estimate( array $data, array $pricelist ): bool {
		foreach ( (array) $data['positions'] as $position ) {
			foreach ( (array) ( $position['techniques'] ?? [] ) as $pt ) {
				$tech = $pricelist['techniques'][ $pt['id'] ?? '' ] ?? null;
				if ( is_array( $tech ) && ! empty( $tech['setup_estimate'] ) && ( $tech['setup'] ?? 0 ) > 0 ) {
					return true;
				}
			}
		}
		return false;
	}

	private static function render_position( array $position, array $techs, bool $show, float $factor, float $handling, bool $showImage = true ): void {
		$label = self::position_label( $position );
		$size  = self::size_label( $position );
		$area  = isset( $position['max_area'] ) ? (float) $position['max_area'] : 0.0;

		echo '<section class="mld__position">';
		echo '<div class="mld__pos-head">';
		if ( $showImage && ! empty( $position['image'] ) ) {
			// Vorschaubild öffnet per Klick die Vergrößerung (assets/js/decoration.js)
			echo '<button type="button" class="mld__img-btn" data-mld-full="' . esc_url( $position['image'] ) . '" data-mld-title="' . esc_attr( $label ) . '"'
				. ' aria-label="' . esc_attr( sprintf( __( 'Druckposition „%s“ vergrößern', 'media-lab-ml-decoration' ), $label ) ) . '">'
				. '<img class="mld__img" loading="lazy" src="' . esc_url( $position['image'] ) . '" alt=""></button>';
		}
		echo '<div>';
		echo '<h4 class="mld__pos-title">' . esc_html( $label ) . '</h4>';
		if ( $size !== '' ) {
			echo '<p class="mld__meta">' . esc_html( sprintf( __( 'Max. Druckfläche: %s', 'media-lab-ml-decoration' ), $size ) ) . '</p>';
		}
		echo '</div></div>';

		echo '<div class="mld__techs">';
		foreach ( $techs as $entry ) {
			self::render_technique( $entry['tech'], $entry['max_colours'], $area, $show, $factor, $handling );
		}
		echo '</div></section>';
	}

	private static function render_technique( array $tech, int $max_colours, float $area, bool $show, float $factor, float $handling ): void {
		$name    = self::technique_name( $tech );
		$colours = '';
		if ( self::is_full_colour( $name ) ) {
			// Vollfarbtechnik (Digital, Sublimation, DTF ...): Farbanzahl ist nicht relevant, Lieferant meldet hier "1"
			$colours = '';
		} elseif ( $max_colours === 1 ) {
			$colours = __( '1 Farbe', 'media-lab-ml-decoration' );
		} elseif ( $max_colours > 1 ) {
			$colours = sprintf( __( 'bis %d Farben', 'media-lab-ml-decoration' ), $max_colours );
		}

		if ( ! $show ) {
			echo '<div class="mld__tech mld__tech--plain"><span class="mld__tech-name">' . esc_html( $name ) . '</span>';
			if ( $colours !== '' ) {
				echo '<span class="mld__tech-colours">' . esc_html( $colours ) . '</span>';
			}
			echo '</div>';
			return;
		}

		echo '<details class="mld__tech"><summary><span class="mld__tech-name">' . esc_html( $name ) . '</span>';
		if ( $colours !== '' ) {
			echo '<span class="mld__tech-colours">' . esc_html( $colours ) . '</span>';
		}
		echo '</summary><div class="mld__tech-body">';

		if ( ! empty( $tech['on_request'] ) ) {
			// kein Vorab-Preis (Cotton: Stick): keine Staffel, nur der Hinweis und die Produktionszeit
			echo '<p class="mld__note">' . esc_html__( 'Preis auf Anfrage – er richtet sich nach Ihrem Motiv, Sie erhalten ihn mit Ihrem Angebot.', 'media-lab-ml-decoration' ) . '</p>';
		} else {
			$ranges = ML_Deco_Calc::relevant_ranges( $tech, $area > 0 ? $area : null );
			$multi  = count( $ranges ) > 1;
			foreach ( $ranges as $range ) {
				self::render_table( $tech, $range, $area, $factor, $handling, $multi );
			}
		}

		self::render_facts( $tech, $factor );
		echo '</div></details>';
	}

	private static function render_table( array $tech, array $range, float $area, float $factor, float $handling, bool $multi ): void {
		$rows     = ML_Deco_Calc::merge_rows( ML_Deco_Calc::rows( $tech, $range, $area, $handling ), $factor );
		$withNext = ! empty( $tech['next_colour'] );
		$caption  = $multi ? ML_Deco_Calc::range_label( $range ) : '';

		// Preis hängt von der Fläche ab: sagen, für welche Fläche der Preis gilt
		$isAreaPrice = ( $tech['pricing'] ?? '' ) === 'area';
		$priceHead   = $isAreaPrice && $area > 0
			? sprintf( __( 'Preis pro Stück (bei %s cm²)', 'media-lab-ml-decoration' ), number_format_i18n( $area, floor( $area ) === $area ? 0 : 1 ) )
			: __( 'Preis pro Stück', 'media-lab-ml-decoration' );

		echo '<div class="mld__scroll"><table class="mld__table">';
		if ( $caption !== '' ) {
			echo '<caption>' . esc_html( $caption ) . '</caption>';
		}
		echo '<thead><tr><th scope="col">' . esc_html__( 'Menge', 'media-lab-ml-decoration' ) . '</th>';
		echo '<th scope="col">' . esc_html( $priceHead ) . '</th>';
		if ( $withNext ) {
			echo '<th scope="col">' . esc_html__( 'je weitere Farbe', 'media-lab-ml-decoration' ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( self::qty_label( $row['from'], $row['to'] ) ) . '</td>';
			echo '<td>' . self::money( $row['unit'] * $factor ) . '</td>'; // wc_price liefert sicheres HTML
			if ( $withNext ) {
				echo '<td>' . ( $row['next'] !== null ? '+ ' . self::money( $row['next'] * $factor ) : '&ndash;' ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function render_facts( array $tech, float $factor ): void {
		$facts = [];
		if ( ( $tech['setup'] ?? 0 ) > 0 ) {
			if ( ! empty( $tech['setup_estimate'] ) ) {
				$facts[] = sprintf( __( 'Vorkosten (Richtwert, einmalig): %s', 'media-lab-ml-decoration' ), self::money( $tech['setup'] * $factor ) );
			} else {
				$facts[] = sprintf(
					! empty( $tech['setup_per_colour'] ) ? __( 'Einrichtung (einmalig, je Farbe): %s', 'media-lab-ml-decoration' ) : __( 'Einrichtung (einmalig): %s', 'media-lab-ml-decoration' ),
					self::money( $tech['setup'] * $factor )
				);
			}
		}
		if ( ( $tech['setup_repeat'] ?? 0 ) > 0 ) {
			$facts[] = sprintf( __( 'Bei Wiederholung: %s', 'media-lab-ml-decoration' ), self::money( $tech['setup_repeat'] * $factor ) );
		}
		if ( ! empty( $tech['min_job'] ) ) {
			$facts[] = sprintf(
				! empty( $tech['setup_per_colour'] ) ? __( 'Mindestauftragswert je Farbe: %s', 'media-lab-ml-decoration' ) : __( 'Mindestauftragswert: %s', 'media-lab-ml-decoration' ),
				self::money( $tech['min_job'] * $factor )
			);
		}
		if ( ! empty( $tech['min_qty'] ) ) {
			$facts[] = sprintf( __( 'Mindestmenge: %s Stk.', 'media-lab-ml-decoration' ), esc_html( number_format_i18n( (int) $tech['min_qty'] ) ) );
		}
		if ( ! empty( $tech['min_surcharge_below'] ) && ( $tech['min_surcharge'] ?? 0 ) > 0 ) {
			$facts[] = sprintf(
				/* translators: 1: Betrag, 2: Mengengrenze */
				__( 'Mindermengen-Zuschlag: %1$s je Position (unter %2$s Stk.)', 'media-lab-ml-decoration' ),
				self::money( $tech['min_surcharge'] * $factor ),
				esc_html( number_format_i18n( (int) $tech['min_surcharge_below'] ) )
			);
		}
		$lead = trim( (string) ( ( (array) ( $tech['lead_time'] ?? [] ) )['de'] ?? '' ) );
		if ( $lead !== '' ) {
			$facts[] = esc_html( sprintf( __( 'Produktionszeit: %s', 'media-lab-ml-decoration' ), $lead ) );
		}
		if ( $facts ) {
			// Beträge kommen als sicheres wc_price-HTML, Text selbst stammt aus unseren Übersetzungen
			echo '<p class="mld__facts">' . implode( ' &middot; ', $facts ) . '</p>';
		}
	}

	// ── Hilfsfunktionen ────────────────────────────────────────────────────────

	public static function money( float $value ): string {
		$value = round( $value, 3 );
		$cents = $value * 100;
		$dec   = abs( $cents - round( $cents ) ) < 0.0001 ? 2 : 3; // EUR 0,105 nicht auf EUR 0,11 runden
		return function_exists( 'wc_price' )
			? wc_price( $value, [ 'decimals' => $dec ] )
			: esc_html( 'EUR ' . number_format_i18n( $value, $dec ) );
	}

	private static function qty_label( int $from, ?int $to ): string {
		if ( $to === null ) {
			return sprintf( __( 'ab %s', 'media-lab-ml-decoration' ), number_format_i18n( $from ) );
		}
		if ( $to <= $from ) {
			return number_format_i18n( $from );
		}
		return number_format_i18n( $from ) . ' – ' . number_format_i18n( $to );
	}

	/** Techniken, bei denen "x Farben" nichts aussagt (Name enthält Fullcolor / Vollfarbe). */
	public static function is_full_colour( string $name ): bool {
		return (bool) apply_filters( 'ml_deco_is_full_colour', (bool) preg_match( '/full\s?colou?r|vollfarb/iu', $name ), $name );
	}

	public static function technique_name( array $tech ): string {
		$names = (array) ( $tech['name'] ?? [] );
		$name  = (string) ( $names['de'] ?? $names['en'] ?? '' );
		return $name !== '' ? $name : __( 'Veredelung', 'media-lab-ml-decoration' );
	}

	public static function position_label( array $position ): string {
		$name = trim( (string) ( $position['name'] ?? '' ) );
		if ( $name !== '' ) {
			return $name; // Makito liefert fertige deutsche Namen
		}
		$id    = trim( (string) ( $position['id'] ?? '' ) );
		$parts = preg_split( '/\s+/', $id ) ?: [];
		$out   = [];
		foreach ( $parts as $part ) {
			$up    = strtoupper( $part );
			$out[] = self::POSITION_TOKENS[ $up ] ?? ( ctype_digit( $part ) ? $part : ucfirst( strtolower( $part ) ) );
		}
		$label = trim( implode( ' ', $out ) );
		return (string) apply_filters( 'ml_deco_position_label', $label !== '' ? $label : $id, $position );
	}

	/**
	 * Maße einer Position in cm (mm und cm sind bekannt, sonst null). Einheitlich für Anzeige, Eingabegrenzen und Prüfung.
	 *
	 * @return array{w:float,h:float}|null
	 */
	public static function size_cm( array $position ): ?array {
		$w = (float) ( $position['w'] ?? 0 );
		$h = (float) ( $position['h'] ?? 0 );
		if ( $w <= 0 || $h <= 0 ) {
			return null;
		}
		$unit   = strtolower( (string) ( $position['unit'] ?? 'mm' ) );
		$factor = $unit === 'mm' ? 0.1 : ( $unit === 'cm' ? 1.0 : null );
		if ( $factor === null ) {
			return null;
		}
		$w = round( $w * $factor, 2 );
		$h = round( $h * $factor, 2 );
		return ( $w > 0 && $h > 0 ) ? [ 'w' => $w, 'h' => $h ] : null;
	}

	/** Maße einer Position als Text, durchgehend in cm ("4 × 2 cm", rund: "⌀ 4 cm"). */
	public static function size_label( array $position ): string {
		$size = self::size_cm( $position );
		if ( ! $size ) {
			return '';
		}
		$fmt = static fn( float $v ): string => number_format_i18n( $v, abs( $v - round( $v ) ) < 0.005 ? 0 : 1 );
		if ( ( $position['shape'] ?? '' ) === 'Ellipse' && abs( $size['w'] - $size['h'] ) < 0.01 ) {
			return '⌀ ' . $fmt( $size['w'] ) . ' cm';
		}
		return $fmt( $size['w'] ) . ' × ' . $fmt( $size['h'] ) . ' cm';
	}
}
