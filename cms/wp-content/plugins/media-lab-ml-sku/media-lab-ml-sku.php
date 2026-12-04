<?php
/**
 * Plugin Name: Media Lab – ML SKU Generator
 * Description: Generates Media Lab SKUs (ML-CODE-NNNNNN(-VVV)) for WooCommerce products/variations.
 *              Fires after WP All Import finishes writing custom fields (pmxi_saved_post),
 *              with a manual-save fallback and an atomic counter to avoid race conditions.
 * Version: 0.9.0
 */

defined('ABSPATH') || exit;

class MediaLab_ML_SKU_Generator {

        const SKU_PREFIX = 'ML';
        const PARENT_PAD = 6;
        const VAR_PAD    = 3;

        // supplier_code => token used in SKU (fallback mapping only;
        // the importer SHOULD already write the token directly into _ml_supplier_code)
        private $supplierTokens = [
                'cotton'   => 'LCC',
                'midocean' => 'DIM',
                'makito'   => 'TKM',
        ];

        private $isReprocessing = false;

        public function init() {
                // PRIMARY: fires after WP All Import has written all custom fields
                // (both for the imported product/parent AND for each imported variation)
                add_action('pmxi_saved_post', [$this, 'handle_import_saved_post'], 10, 1);

                // FALLBACK: manual edits/creation in wp-admin (not via importer)
                add_action('save_post_product', [$this, 'maybe_assign_skus_on_product_save'], 50, 3);
                add_action('save_post_product_variation', [$this, 'maybe_assign_sku_on_variation_save'], 50, 3);

                // SAFETY NET (BUG FIX, verifiziert 01.09.2026): WordPress feuert den
                // SPEZIFISCHEN Hook 'save_post_product' VOR dem GENERISCHEN Hook
                // 'save_post'. WooCommerce's eigene Metabox-Speicherroutine für
                // Produktdaten hängt an 'save_post' (Priorität 1) und überschreibt
                // unsere gerade gesetzte SKU im selben Request mit dem Wert aus dem
                // Formularfeld (der alten SKU, die beim Laden der Bearbeitungsseite
                // noch angezeigt wurde). Dieser zusätzliche Hook auf das generische
                // 'save_post' mit sehr hoher Priorität (999) garantiert, dass unsere
                // Zuweisung tatsächlich als Letztes läuft und nicht überschrieben wird.
                add_action('save_post', [$this, 'safety_net_after_woocommerce_save'], 999, 3);

                // SWEEP (BUG FIX, verifiziert 03.09.2026): WP All Import legt neue
                // Varianten offenbar zweistufig an - der Post wird zuerst mit
                // post_type='product' erstellt, und ERST DANACH (vermutlich per
                // direktem $wpdb-Zugriff, ohne erneuten save_post-Hook) final auf
                // 'product_variation' umgestellt. Feuert 'pmxi_saved_post' während
                // dieses Zwischenzustands, klassifiziert unser Code die Variante
                // fälschlich als 'product' und überspringt die SKU-Zuweisung dauerhaft
                // - kein weiterer Hook feuert danach mehr. Betrifft nicht-deterministisch
                // einen Teil der Varianten pro Importlauf (Timing-Rennen).
                // Lösung: Einmaliger Sweep nach Abschluss des GESAMTEN Imports, der
                // alle Varianten mit noch nicht-finaler SKU nachträglich korrigiert.
                // WP All Import Pro feuert 'pmxi_after_xml_import' ($import_id, $import), nicht 'pmxi_import_complete'.
                // Beide Hooks bedienen, die Sweeps sind idempotent.
                add_action('pmxi_import_complete', [$this, 'sweep_fix_stale_variation_skus'], 10, 1);
                add_action('pmxi_after_xml_import', [$this, 'sweep_fix_stale_variation_skus'], 10, 1);
                add_action('pmxi_import_complete', [$this, 'sweep_draft_products_without_image'], 10, 1);
                add_action('pmxi_after_xml_import', [$this, 'sweep_draft_products_without_image'], 10, 1);
                add_action('pmxi_import_complete', [$this, 'sweep_variation_attributes'], 10, 1);
                add_action('pmxi_after_xml_import', [$this, 'sweep_variation_attributes'], 10, 1);

                // INTERNER LAGERSTAND (Inventur-Feature, 2026-09): eigenes, im
                // WP-Admin editierbares Feld 'stock_inhouse' - unabhängig vom per
                // Feed importierten Lieferantenbestand (_stock). Zwei Render-/Save-
                // Stellen nötig, da Produktvarianten keine eigene Bearbeitungsseite
                // haben (siehe Methoden weiter unten).
                add_action('woocommerce_product_after_variable_attributes', [$this, 'render_stock_inhouse_variation_field'], 10, 3);
                add_action('woocommerce_save_product_variation', [$this, 'save_stock_inhouse_variation_field'], 10, 2);
                add_action('woocommerce_product_options_inventory_product_data', [$this, 'render_stock_inhouse_simple_field']);
                add_action('woocommerce_process_product_meta', [$this, 'save_stock_inhouse_simple_field']);

                // PREISKALKULATION (2026-09): Cotton-Classics-Preise aus dem Feed
                // sind EINKAUFSPREISE (Cotton Classics' eigener Verkaufspreis AN
                // Media Lab, Feldname "VKEinzel" aus DEREN Perspektive) - der
                // tatsächliche Shop-Verkaufspreis wird erst hier über einen im
                // WP-Admin editierbaren Faktor berechnet. Der Wert wird von
                // supplier-sync (eigenständiges CLI-Skript, lädt kein WordPress)
                // direkt per PDO aus wp_options gelesen, nicht über get_field().
                add_action('acf/init', [$this, 'register_pricing_options_page']);
        }

        /* ------------------------------------------------------------------ *
         *  Preiskalkulation: Aufschlagsfaktor Einkaufspreis -> Verkaufspreis
         * ------------------------------------------------------------------ */

        public function register_pricing_options_page() {
                if (!function_exists('acf_add_options_page')) return;

                acf_add_options_sub_page([
                        'page_title'  => 'Preiskalkulation',
                        'menu_title'  => 'Preiskalkulation',
                        'parent_slug' => 'woocommerce',
                        'capability'  => 'manage_woocommerce',
                        'slug'        => 'ml-pricing-factors',
                ]);

                acf_add_local_field_group([
                        'key'    => 'group_ml_pricing_factors',
                        'title'  => 'Preiskalkulation',
                        'fields' => [
                                [
                                        'key'           => 'field_ml_markup_factor_cotton_classics',
                                        'label'         => 'Aufschlagsfaktor Cotton Classics',
                                        'name'          => 'ml_markup_factor_cotton_classics',
                                        'type'          => 'number',
                                        'instructions'  => 'Verkaufspreis = Einkaufspreis (aus dem Cotton-Classics-Feed) x dieser Faktor. Beispiel: 1.8 = 80% Aufschlag. Wirkt erst ab dem naechsten Sync-Lauf (php sync.php cotton_classics), nicht rueckwirkend auf bereits importierte Preise.',
                                        'required'      => 1,
                                        'default_value' => 1,
                                        'min'           => 0.01,
                                        'step'          => 0.01,
                                ],
                        ],
                        'location' => [
                                [
                                        [
                                                'param'    => 'options_page',
                                                'operator' => '==',
                                                'value'    => 'ml-pricing-factors',
                                        ],
                                ],
                        ],
                ]);

                // MidOcean: Feed-Preise sind Einkaufspreise (bestaetigt 28.09.2026)
                acf_add_local_field([
                        'key'           => 'field_ml_markup_factor_midocean',
                        'label'         => 'Aufschlagsfaktor MidOcean',
                        'name'          => 'ml_markup_factor_midocean',
                        'type'          => 'number',
                        'instructions'  => 'Verkaufspreis = Einkaufspreis (aus dem MidOcean-Feed) x dieser Faktor. Wirkt erst ab dem naechsten Sync-Lauf (php sync.php midocean).',
                        'required'      => 1,
                        'default_value' => 1,
                        'min'           => 0.01,
                        'step'          => 0.01,
                        'parent'        => 'group_ml_pricing_factors',
                ]);

                // Makito: Feed-Preise sind Einkaufspreise (bestaetigt 29.09.2026)
                acf_add_local_field([
                        'key'           => 'field_ml_markup_factor_makito',
                        'label'         => 'Aufschlagsfaktor Makito',
                        'name'          => 'ml_markup_factor_makito',
                        'type'          => 'number',
                        'instructions'  => 'Verkaufspreis = Einkaufspreis (aus dem Makito-Feed) x dieser Faktor. Wirkt erst ab dem naechsten Sync-Lauf (php sync.php makito).',
                        'required'      => 1,
                        'default_value' => 1,
                        'min'           => 0.01,
                        'step'          => 0.01,
                        'parent'        => 'group_ml_pricing_factors',
                ]);
        }

        /* ------------------------------------------------------------------ *
         *  Interner Lagerstand (stock_inhouse) - editierbar im WP-Admin
         * ------------------------------------------------------------------ */

        /**
         * Feld in der Varianten-Zeile (Tab "Variationen"), dort wo auch
         * Preis/Lagerbestand des Lieferanten-Imports stehen.
         */
        public function render_stock_inhouse_variation_field($loop, $variation_data, $variation) {
                $value = get_post_meta($variation->ID, 'stock_inhouse', true);

                echo '<div class="form-row form-row-full">';
                woocommerce_wp_text_input([
                        'id'                => "stock_inhouse_{$loop}",
                        'name'              => "stock_inhouse[{$loop}]",
                        'value'             => $value,
                        'label'             => __('Interner Lagerstand', 'media-lab-ml-sku'),
                        'desc_tip'          => true,
                        'description'       => __('Physisch vorhandener Bestand im eigenen Lager (Inventur) - unabhängig vom Lieferantenbestand.', 'media-lab-ml-sku'),
                        'type'              => 'number',
                        'custom_attributes' => ['step' => '1', 'min' => '0'],
                ]);
                echo '</div>';
        }

        public function save_stock_inhouse_variation_field($variation_id, $loop) {
                if (!isset($_POST['stock_inhouse'][$loop])) return;

                $raw = wc_clean(wp_unslash($_POST['stock_inhouse'][$loop]));
                update_post_meta($variation_id, 'stock_inhouse', $raw === '' ? '' : absint($raw));
        }

        /**
         * Feld im "Lagerbestand"-Tab des Parent-Produkts - nur für einfache
         * Produkte relevant, Varianten haben ihr eigenes Feld (siehe oben).
         * Ohne diesen Guard würde bei variablen Produkten zusätzlich ein
         * verwirrendes, ungenutztes Parent-Feld erscheinen.
         */
        public function render_stock_inhouse_simple_field() {
                global $post;

                $product = wc_get_product($post->ID);
                if ($product && $product->is_type('variable')) return;

                woocommerce_wp_text_input([
                        'id'                => 'stock_inhouse',
                        'value'             => get_post_meta($post->ID, 'stock_inhouse', true),
                        'label'             => __('Interner Lagerstand', 'media-lab-ml-sku'),
                        'desc_tip'          => true,
                        'description'       => __('Physisch vorhandener Bestand im eigenen Lager (Inventur) - unabhängig vom Lieferantenbestand.', 'media-lab-ml-sku'),
                        'type'              => 'number',
                        'custom_attributes' => ['step' => '1', 'min' => '0'],
                ]);
        }

        public function save_stock_inhouse_simple_field($post_id) {
                if (!isset($_POST['stock_inhouse']) || is_array($_POST['stock_inhouse'])) return;

                $raw = wc_clean(wp_unslash($_POST['stock_inhouse']));
                update_post_meta($post_id, 'stock_inhouse', $raw === '' ? '' : absint($raw));
        }

        /**
         * Läuft einmal, wenn ein kompletter WP-All-Import-Lauf fertig ist.
         * Findet alle product_variation-Posts, deren SKU noch nicht im
         * ML-Format vorliegt (Symptom der oben beschriebenen Race Condition),
         * und korrigiert sie nachträglich über den bewährten Zuweisungspfad.
         */
        public function sweep_fix_stale_variation_skus($import_id) {
                global $wpdb;

                $staleVariationIds = $wpdb->get_col($wpdb->prepare(
                        "SELECT p.ID
                         FROM {$wpdb->posts} p
                         INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_sku'
                         WHERE p.post_type = 'product_variation'
                         AND p.post_status = 'publish'
                         AND (pm.meta_value = '' OR pm.meta_value NOT LIKE %s)",
                        self::SKU_PREFIX . '-%'
                ));

                if (empty($staleVariationIds)) {
                        error_log("[ML SKU SWEEP] Import {$import_id} abgeschlossen - keine veralteten Varianten-SKUs gefunden.");
                        return;
                }

                error_log("[ML SKU SWEEP] Import {$import_id} abgeschlossen - " . count($staleVariationIds) . " Varianten mit veralteter SKU gefunden, korrigiere...");

                $fixed = 0;
                foreach ($staleVariationIds as $variation_id) {
                        $this->process_variation_via_import((int) $variation_id);
                        $fixed++;
                }

                error_log("[ML SKU SWEEP] Sweep fertig - {$fixed} Varianten verarbeitet.");
        }

        /**
         * Setzt veroeffentlichte Produkte automatisch auf Entwurf, wenn kein
         * gueltiges Titelbild vorhanden ist (z.B. fehlgeschlagener Bild-
         * Download, siehe Cotton Classics: 9 GUIDs, die auf dem FTP nicht
         * existieren). Nur Lieferanten-Sync-Produkte (_ml_supplier_code
         * gesetzt) - manuell angelegte Admin-Produkte bleiben unberuehrt.
         * Re-Publish erfolgt ausschliesslich manuell, kein automatisches
         * Zurueck-Veroeffentlichen (01.10.2026).
         */
        public function sweep_draft_products_without_image($import_id) {
                global $wpdb;

                $productIds = $wpdb->get_col(
                        "SELECT p.ID
                         FROM {$wpdb->posts} p
                         INNER JOIN {$wpdb->postmeta} sc ON sc.post_id = p.ID AND sc.meta_key = '_ml_supplier_code'
                         LEFT JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = '_thumbnail_id'
                         WHERE p.post_type = 'product'
                         AND p.post_status = 'publish'
                         AND (t.meta_value IS NULL OR t.meta_value = '')"
                );

                if (empty($productIds)) {
                        error_log("[ML IMAGE SWEEP] Import {$import_id} abgeschlossen - keine Produkte ohne Bild gefunden.");
                        return;
                }

                error_log("[ML IMAGE SWEEP] Import {$import_id} abgeschlossen - " . count($productIds) . " veroeffentlichte Produkte ohne Bild gefunden, setze auf Entwurf...");

                $drafted = 0;
                foreach ($productIds as $product_id) {
                        wp_update_post([
                                'ID'          => (int) $product_id,
                                'post_status' => 'draft',
                        ]);
                        $drafted++;
                }

                error_log("[ML IMAGE SWEEP] Sweep fertig - {$drafted} Produkte auf Entwurf gesetzt.");
        }

        /**
         * Variationsmerkmale an variablen Eltern-Produkten sicherstellen (10/2026).
         * Auswahlfelder baut WooCommerce nur aus den Merkmalen des Elternprodukts ("fuer Variationen verwenden"),
         * die Importe liefern sie aber nicht verlaesslich (Cotton praktisch nie, MidOcean teilweise). Die Varianten
         * tragen attribute_pa_*, daraus werden Merkmale und Begriffe am Elternprodukt abgeleitet.
         * Nur ergaenzen: bestehende Merkmale bleiben, Begriffe werden nie neu angelegt, neue Merkmale sind
         * unsichtbar (kein Tab "Zusaetzliche Informationen"). Nur Lieferanten-Sync-Produkte (_ml_supplier_code).
         * Elternprodukte: die des abgeschlossenen Imports (WP All Import fuehrt sie in {prefix}pmxi_posts, bei
         * Variantenimporten ueber post_parent), sonst alle. Idempotent, Gegenstueck zu
         * supplier-sync/repair_variation_attributes.php (Einmal-Reparatur mit Trockenlauf).
         */
        public function sweep_variation_attributes($import_id) {
                global $wpdb;

                $log = function ($msg) {
                        error_log($msg);
                        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
                                WP_CLI::log($msg);
                        }
                };

                $suppressed = $wpdb->suppress_errors(true);
                $parents = $wpdb->get_col($wpdb->prepare(
                        "SELECT DISTINCT IF(p.post_type = 'product_variation', p.post_parent, p.ID)
                         FROM {$wpdb->prefix}pmxi_posts ip
                         INNER JOIN {$wpdb->posts} p ON p.ID = ip.post_id
                         WHERE ip.import_id = %d",
                        (int) $import_id
                ));
                $wpdb->suppress_errors($suppressed);

                if (empty($parents)) {
                        $parents = $wpdb->get_col(
                                "SELECT DISTINCT post_parent FROM {$wpdb->posts}
                                 WHERE post_type = 'product_variation' AND post_parent > 0"
                        );
                }
                $parents = array_filter(array_map('intval', (array) $parents));

                if (empty($parents)) {
                        $log("[ML ATTR SWEEP] Import {$import_id} abgeschlossen - keine Produkte mit Varianten gefunden.");
                        return;
                }

                $stats     = ['geprueft' => 0, 'ergaenzt' => 0, 'fehlende_begriffe' => 0];
                $termCache = [];

                foreach (array_chunk($parents, 400) as $chunk) {
                        $in    = implode(',', $chunk);
                        $chunk = array_map('intval', $wpdb->get_col(
                                "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_ml_supplier_code' AND post_id IN ($in)"
                        ));
                        if (empty($chunk)) {
                                continue;
                        }
                        $in   = implode(',', $chunk);
                        $rows = $wpdb->get_results(
                                "SELECT p.post_parent AS parent, m.meta_key AS k, m.meta_value AS v
                                 FROM {$wpdb->posts} p
                                 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
                                 WHERE p.post_type = 'product_variation'
                                   AND p.post_status IN ('publish','private')
                                   AND p.post_parent IN ($in)
                                   AND m.meta_key LIKE 'attribute\\_pa\\_%'
                                   AND m.meta_value <> ''"
                        );

                        $by = [];
                        foreach ($rows as $r) {
                                $tax = substr($r->k, strlen('attribute_'));   // attribute_pa_color -> pa_color
                                $by[(int) $r->parent][$tax][$r->v] = true;
                        }

                        update_meta_cache('post', $chunk);
                        update_object_term_cache($chunk, 'product');

                        foreach ($chunk as $pid) {
                                $stats['geprueft']++;
                                $taxSlugs = $by[$pid] ?? [];
                                if (!$taxSlugs) {
                                        continue;
                                }

                                $existing = get_post_meta($pid, '_product_attributes', true);
                                $existing = is_array($existing) ? $existing : [];
                                ksort($taxSlugs);

                                $new        = $existing;
                                $needed     = [];
                                $changed    = false;
                                $hasMissing = false;

                                foreach ($taxSlugs as $tax => $slugSet) {
                                        if (!taxonomy_exists($tax)) {
                                                continue;
                                        }
                                        $ids = [];
                                        foreach (array_keys($slugSet) as $slug) {
                                                $ck = $tax . '|' . $slug;
                                                if (!array_key_exists($ck, $termCache)) {
                                                        $term           = get_term_by('slug', $slug, $tax);
                                                        $termCache[$ck] = $term ? (int) $term->term_id : 0;
                                                }
                                                if ($termCache[$ck]) {
                                                        $ids[] = $termCache[$ck];
                                                } else {
                                                        $hasMissing = true;
                                                }
                                        }
                                        if (empty($ids)) {
                                                continue;
                                        }

                                        if (empty($existing[$tax]['is_variation'])) {
                                                $entry     = (isset($existing[$tax]) && is_array($existing[$tax])) ? $existing[$tax] : [];
                                                $new[$tax] = array_merge(
                                                        ['name' => $tax, 'value' => '', 'position' => count($new), 'is_visible' => 0, 'is_variation' => 1, 'is_taxonomy' => 1],
                                                        $entry,
                                                        ['name' => $tax, 'is_variation' => 1, 'is_taxonomy' => 1]
                                                );
                                                $changed = true;
                                        }

                                        $assigned = wp_get_object_terms($pid, $tax, ['fields' => 'ids']);
                                        $assigned = is_wp_error($assigned) ? [] : array_map('intval', $assigned);
                                        if (array_diff($ids, $assigned)) {
                                                $needed[$tax] = array_values(array_unique(array_merge($assigned, $ids)));
                                                $changed      = true;
                                        }
                                }

                                if ($hasMissing) {
                                        $stats['fehlende_begriffe']++;
                                }
                                if (!$changed) {
                                        continue;
                                }

                                foreach ($needed as $tax => $termIds) {
                                        wp_set_object_terms($pid, array_map('intval', $termIds), $tax);
                                }
                                update_post_meta($pid, '_product_attributes', $new);
                                if (function_exists('wc_delete_product_transients')) {
                                        wc_delete_product_transients($pid);
                                }
                                $stats['ergaenzt']++;
                        }
                }

                $log(sprintf(
                        '[ML ATTR SWEEP] Import %s abgeschlossen - %d Eltern geprueft, %d ergaenzt, %d mit fehlenden Begriffen.',
                        $import_id, $stats['geprueft'], $stats['ergaenzt'], $stats['fehlende_begriffe']
                ));
        }

        /**
         * Läuft garantiert NACH WooCommerce's eigener Produktdaten-Speicherung
         * (siehe Erklärung bei add_action('save_post', ...) oben).
         * Recursion-Guard nötig, da $product->save() intern wp_update_post()
         * aufruft, was wiederum 'save_post' erneut auslösen würde.
         */
        public function safety_net_after_woocommerce_save($post_id, $post, $update) {
                if ($this->isReprocessing) return;
                if (wp_is_post_revision($post_id)) return;
                if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;

                $post_type = get_post_type($post_id);
                if (!in_array($post_type, ['product', 'product_variation'], true)) return;

                $this->isReprocessing = true;

                if ($post_type === 'product') {
                        $this->process_parent($post_id);
                } else {
                        $this->process_variation_via_import($post_id);
                }

                $this->isReprocessing = false;
        }

        /* ------------------------------------------------------------------ *
         *  WP All Import hook
         * ------------------------------------------------------------------ */

        /**
         * Fires once per imported post (product OR variation), after XML/CSV
         * fields and custom fields have been fully written by WP All Import.
         */
        public function handle_import_saved_post($post_id) {
                $post_type = get_post_type($post_id);

                if ($post_type === 'product') {
                        $this->process_parent($post_id);
                } elseif ($post_type === 'product_variation') {
                        $this->process_variation_via_import($post_id);
                }
        }

        private function process_parent($post_id) {
                ml_sku_debug("[ML SKU DEBUG] process_parent() gestartet für Post {$post_id}");

                $product = wc_get_product($post_id);
                if (!$product) {
                        ml_sku_debug("[ML SKU DEBUG] wc_get_product() lieferte NICHTS für Post {$post_id} - Abbruch");
                        return;
                }

                $supplierCode = get_post_meta($post_id, '_ml_supplier_code', true);
                $supplierSku  = get_post_meta($post_id, '_ml_supplier_sku', true);

                ml_sku_debug("[ML SKU DEBUG] _ml_supplier_code = '{$supplierCode}', _ml_supplier_sku = '{$supplierSku}'");

                // Importer hasn't written supplier data (yet) -> nothing to do.
                if (!$supplierCode || !$supplierSku) {
                        ml_sku_debug("[ML SKU DEBUG] supplierCode oder supplierSku leer - Abbruch für Post {$post_id}");
                        return;
                }

                $token = $this->token_for_supplier($supplierCode);
                ml_sku_debug("[ML SKU DEBUG] token_for_supplier('{$supplierCode}') = " . var_export($token, true));

                if (!$token) {
                        // Unknown supplier code — don't silently assign a broken SKU.
                        error_log("[ML SKU] Unknown supplier code '{$supplierCode}' on product {$post_id}");
                        return;
                }

                $parentNumber = $this->ensure_parent_number($post_id, $token);
                ml_sku_debug("[ML SKU DEBUG] parentNumber = {$parentNumber}");

                // Assign SKU to parent if missing ODER falls die aktuelle SKU noch
                // nicht unserem ML-Format entspricht (z.B. eine temporäre
                // Import-SKU wie "DIM|AR1249", die WP All Import zur
                // Varianten-Zuordnung braucht, aber final ersetzt werden soll).
                $currentSku = $product->get_sku();
                ml_sku_debug("[ML SKU DEBUG] currentSku = '{$currentSku}'");

                if (!$currentSku || !str_starts_with($currentSku, self::SKU_PREFIX . '-')) {
                        $sku = $this->format_parent_sku($token, $parentNumber);
                        ml_sku_debug("[ML SKU DEBUG] Setze neue SKU: '{$sku}'");
                        $product->set_sku($sku);
                        $saveResult = $product->save();
                        ml_sku_debug("[ML SKU DEBUG] save() Ergebnis: " . var_export($saveResult, true));
                } else {
                        ml_sku_debug("[ML SKU DEBUG] currentSku beginnt schon mit ML- Prefix, keine Änderung");
                }

                // If it's a variable product, make sure any children already present
                // (e.g. re-import updating an existing variable product) also get SKUs.
                if ($product->is_type('variable')) {
                        foreach ($product->get_children() as $variation_id) {
                                $this->assign_variation_sku($variation_id, $post_id, $token, $parentNumber);
                        }
                }

                ml_sku_debug("[ML SKU DEBUG] process_parent() fertig für Post {$post_id}");
        }

        private function process_variation_via_import($variation_id) {
                ml_sku_debug("[ML SKU DEBUG] process_variation_via_import() gestartet für Variation {$variation_id}");

                $variation = wc_get_product($variation_id);
                if (!$variation || !$variation->is_type('variation')) {
                        ml_sku_debug("[ML SKU DEBUG] Post {$variation_id} ist keine gültige Variation - Abbruch");
                        return;
                }

                $parent_id = $variation->get_parent_id();
                ml_sku_debug("[ML SKU DEBUG] parent_id für Variation {$variation_id} = {$parent_id}");
                if (!$parent_id) return;

                $supplierCode = get_post_meta($parent_id, '_ml_supplier_code', true);
                ml_sku_debug("[ML SKU DEBUG] _ml_supplier_code des Parents {$parent_id} = '{$supplierCode}'");
                if (!$supplierCode) {
                        ml_sku_debug("[ML SKU DEBUG] Parent {$parent_id} hat keinen supplierCode - Abbruch (Parent noch nicht verarbeitet?)");
                        return;
                }

                $token = $this->token_for_supplier($supplierCode);
                if (!$token) return;

                $parentNumber = $this->ensure_parent_number($parent_id, $token);
                ml_sku_debug("[ML SKU DEBUG] parentNumber = {$parentNumber}, rufe assign_variation_sku auf");

                $this->assign_variation_sku($variation_id, $parent_id, $token, $parentNumber);

                ml_sku_debug("[ML SKU DEBUG] process_variation_via_import() fertig für Variation {$variation_id}, aktuelle SKU: " . $variation->get_sku());
        }

        /* ------------------------------------------------------------------ *
         *  Manual save fallback (wp-admin, no importer involved)
         * ------------------------------------------------------------------ */

        public function maybe_assign_skus_on_product_save($post_id, $post, $update) {
                if (wp_is_post_revision($post_id)) return;
                if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;

                $this->process_parent($post_id);
        }

        public function maybe_assign_sku_on_variation_save($post_id, $post, $update) {
                if (wp_is_post_revision($post_id)) return;
                if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;

                $this->process_variation_via_import($post_id);
        }

        /* ------------------------------------------------------------------ *
         *  SKU assignment helpers
         * ------------------------------------------------------------------ */

        private function assign_variation_sku($variation_id, $parent_id, $token, $parentNumber) {
                $variation = wc_get_product($variation_id);
                if (!$variation) return;

                $currentSku = $variation->get_sku();
                // Gleiche Logik wie beim Parent: überschreiben, außer die SKU hat
                // schon unser ML-Format. Nötig, weil WP All Import beim Varianten-
                // Import eine temporäre SKU (supplier_variant_sku) setzt, die wir
                // noch durch die finale ML-SKU ersetzen müssen.
                if ($currentSku && str_starts_with($currentSku, self::SKU_PREFIX . '-')) {
                        return; // schon final zugewiesen, nichts zu tun
                }

                $variantKey = $this->build_variant_key($variation);
                update_post_meta($variation_id, '_ml_variant_key', $variantKey);

                $varNumber = get_post_meta($variation_id, '_ml_variant_number', true);
                if (!$varNumber) {
                        $varNumber = $this->atomic_increment("ml_var_counter_parent_{$parent_id}");
                        update_post_meta($variation_id, '_ml_variant_number', $varNumber);
                }

                $sku = $this->format_variant_sku($token, $parentNumber, $varNumber);

                $variation->set_sku($sku);
                $variation->save();
        }

        private function ensure_parent_number($post_id, $token) {
                $parentNumber = get_post_meta($post_id, '_ml_parent_number', true);
                if (!$parentNumber) {
                        $parentNumber = $this->atomic_increment("ml_counter_{$token}");
                        update_post_meta($post_id, '_ml_parent_number', $parentNumber);
                }
                return (int) $parentNumber;
        }

        private function build_variant_key($variation) {
                $attrs = $variation->get_attributes(); // ['pa_color' => 'red', 'pa_size' => 'l', ...]
                ksort($attrs);

                $parts = [];
                foreach ($attrs as $k => $v) {
                        $parts[] = "{$k}={$v}";
                }
                return implode('|', $parts);
        }

        private function token_for_supplier($supplierCode) {
                // supplierCode may already be the token (DIM/LCC/TKM) or a logical code (midocean, etc.)
                if (in_array($supplierCode, ['DIM', 'LCC', 'TKM'], true)) return $supplierCode;
                return $this->supplierTokens[$supplierCode] ?? null;
        }

        private function format_parent_sku($token, $parentNumber) {
                $num = str_pad((string) $parentNumber, self::PARENT_PAD, '0', STR_PAD_LEFT);
                return self::SKU_PREFIX . '-' . $token . '-' . $num;
        }

        private function format_variant_sku($token, $parentNumber, $varNumber) {
                $pnum = str_pad((string) $parentNumber, self::PARENT_PAD, '0', STR_PAD_LEFT);
                $vnum = str_pad((string) $varNumber, self::VAR_PAD, '0', STR_PAD_LEFT);
                return self::SKU_PREFIX . '-' . $token . '-' . $pnum . '-' . $vnum;
        }

        /**
         * Atomic counter increment using a single UPSERT statement,
         * safe against concurrent requests (unlike get_option/update_option).
         * Requires option_name to have a UNIQUE index — true for wp_options by default.
         */
        private function atomic_increment($optionKey) {
                global $wpdb;

                $wpdb->query($wpdb->prepare(
                        "INSERT INTO {$wpdb->options} (option_name, option_value, autoload)
                         VALUES (%s, '1', 'no')
                         ON DUPLICATE KEY UPDATE option_value = option_value + 1",
                        $optionKey
                ));

                return (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
                        $optionKey
                ));
        }
}

add_action('plugins_loaded', function () {
        if (!class_exists('WooCommerce')) return;
        $gen = new MediaLab_ML_SKU_Generator();
        $gen->init();
});

/* ============================================================
 * Frontend-Verfügbarkeitslogik (ab 30.09.2026)
 *
 * Dreistufig:
 *   1. stock_inhouse > 0            -> "Kurzfristig lieferbar" (eigener Lagerbestand)
 *   2. sonst Lieferantenbestand > 0 -> "Lieferbar" (+ Datum aus
 *                                      _ml_lead_time_text, falls vorhanden -
 *                                      aktuell nur bei Makito teilweise befüllt)
 *   3. sonst                        -> WooCommerce-Standardverhalten unverändert
 *                                      ("Nicht vorrätig" o.ä.)
 * ============================================================ */

/**
 * @param WC_Product|WC_Product_Variation $product
 * @return array{status:string,label:string,badge_class:string}|null
 *         null = Fall 3, WooCommerce-Standard beibehalten
 */
function ml_get_product_availability( $product ): ?array {
    if ( ! $product instanceof WC_Product ) {
        return null;
    }

    $product_id = $product->get_id();

    $stock_inhouse = (int) get_post_meta( $product_id, 'stock_inhouse', true );
    if ( $stock_inhouse > 0 ) {
        return [
            'status'      => 'in_house',
            'label'       => __( 'Kurzfristig lieferbar', 'media-lab-ml-sku' ),
            'badge_class' => 'ml-availability--in-house',
        ];
    }

    if ( $product->is_in_stock() ) {
        $label = __( 'Lieferbar', 'media-lab-ml-sku' );

        $lead_time_raw = get_post_meta( $product_id, '_ml_lead_time_text', true );
        if ( $lead_time_raw ) {
            // Format TT-MM-JJJJ (Makito). Bei unbekanntem Format wird das
            // Datum stillschweigend ignoriert, Label bleibt "Lieferbar".
            // Ein Datum von heute oder aus der Vergangenheit sagt nichts mehr ueber
            // eine Lieferung aus ("Lieferbar ab 30.09." waere falsch): dann bleibt es bei "Lieferbar".
            $date  = DateTime::createFromFormat( '!d-m-Y', trim( (string) $lead_time_raw ), wp_timezone() );
            $today = new DateTime( 'today', wp_timezone() );
            if ( $date instanceof DateTime && $date > $today ) {
                $label = sprintf(
                    /* translators: %s: Datum im Format TT.MM. */
                    __( 'Lieferbar ab %s', 'media-lab-ml-sku' ),
                    $date->format( 'd.m.' )
                );
            }
        }

        return [
            'status'      => 'supplier',
            'label'       => $label,
            'badge_class' => 'ml-availability--supplier',
        ];
    }

    // Fall 3: kein Bestand. Mit hinterlegtem Text ("Lieferzeit auf Anfrage") statt "Nicht vorrätig".
    return ml_get_on_request_availability( $product );
}

/**
 * Hinweistext fuer Produkte ohne Bestand (Einstellung "Verfügbarkeit: ohne Bestand", pro Sprache pflegbar).
 * null = kein Text hinterlegt: WooCommerce-Standard ("Nicht vorrätig") bleibt.
 * Filter ml_availability_on_request_text( $text, $product ) erlaubt Ausnahmen (leerer Text = Standard).
 *
 * @param WC_Product $product
 */
function ml_get_on_request_availability( $product ): ?array {
    if ( ! $product instanceof WC_Product || ! class_exists( 'MediaLab_Inquiry_Settings' ) ) {
        return null;
    }

    // Restposten (Auslaufware): kein "Lieferzeit auf Anfrage", es bleibt beim WooCommerce-Standard ("Nicht vorrätig")
    $badge_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
    if ( function_exists( 'ml_get_product_badge' ) ) {
        $badge = ml_get_product_badge( $badge_id );
        if ( $badge && $badge['value'] === 'restposten' ) {
            return null;
        }
    }

    $label = trim( (string) apply_filters( 'ml_availability_on_request_text', MediaLab_Inquiry_Settings::wording( 'availability_on_request' ), $product ) );
    if ( $label === '' ) {
        return null;
    }

    return [
        'status'      => 'on_request',
        'label'       => $label,
        'badge_class' => 'ml-availability--on-request',
    ];
}

/**
 * Einzelproduktseite: überschreibt WooCommerce's Standard-Lagerstatustext
 * ("Vorrätig" / "X auf Lager"). Feuert sowohl für einfache Produkte als
 * auch für jede Variante einzeln (beim Variantenwechsel via AJAX,
 * WC_AJAX::get_variation()) - Varianten-Ebene ist damit automatisch
 * mit abgedeckt, ohne zusätzlichen Hook.
 */
add_filter( 'woocommerce_get_availability', function( $availability, $product ) {
    $override = ml_get_product_availability( $product );
    if ( $override === null ) {
        return $availability;
    }

    $availability['availability'] = $override['label'];
    $availability['class']        = $override['badge_class'];

    return $availability;
}, 10, 2 );

/**
 * Wie ml_get_product_availability(), aber für variable Parent-Produkte:
 * prüft stock_inhouse über ALLE Varianten (nicht nur den Parent selbst,
 * der ja gar keinen eigenen stock_inhouse-Wert trägt). Wird nur im
 * Shop-Grid gebraucht, wo WooCommerce mit der Parent-ID arbeitet, nicht
 * auf der Einzelproduktseite (dort übernimmt der jeweils aktive
 * Varianten-Kontext das automatisch, siehe woocommerce_get_availability).
 */
function ml_get_grid_availability( WC_Product $product ): ?array {
    if ( $product->is_type( 'variable' ) ) {
        global $wpdb;
        $has_stock_variation = $wpdb->get_var( $wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p
             JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
             WHERE p.post_parent = %d AND p.post_type = 'product_variation'
             AND m.meta_key = 'stock_inhouse' AND CAST(m.meta_value AS UNSIGNED) > 0
             LIMIT 1",
            $product->get_id()
        ) );

        if ( $has_stock_variation ) {
            return [
                'status'      => 'in_house',
                'label'       => __( 'Kurzfristig lieferbar', 'media-lab-ml-sku' ),
                'badge_class' => 'ml-availability--in-house',
            ];
        }

        if ( $product->is_in_stock() ) {
            return [
                'status'      => 'supplier',
                'label'       => __( 'Lieferbar', 'media-lab-ml-sku' ),
                'badge_class' => 'ml-availability--supplier',
            ];
        }

        return ml_get_on_request_availability( $product );
    }

    return ml_get_product_availability( $product );
}

/**
 * Shop-Grid: WooCommerce zeigt dort standardmäßig KEINEN Lagerstatus-Text
 * (anders als auf der Einzelproduktseite) - wird hier komplett neu
 * ausgegeben, direkt über dem Produkttitel.
 */
add_action( 'woocommerce_before_shop_loop_item_title', function() {
    global $product;
    if ( ! $product instanceof WC_Product ) {
        return;
    }

    $availability = ml_get_grid_availability( $product );
    if ( $availability === null ) {
        return;
    }

    printf(
        '<span class="ml-availability-badge %s">%s</span>',
        esc_attr( $availability['badge_class'] ),
        esc_html( $availability['label'] )
    );
}, 9 ); // Priorität 9: vor dem Standard-Sale-Badge (Prio 10), damit beide nebeneinander Platz finden

/* ============================================================
 * Frontend-Anzeige des Lieferanten-Status-Badges (ab 01.10.2026)
 *
 * product_badge (ACF, group_product_additional) lebt nur auf
 * Parent-Ebene. Unabhaengig von der Verfuegbarkeits-Logik oben -
 * ein Produkt kann beides, eins von beiden oder keins haben.
 * ============================================================ */

function ml_get_product_badge( int $product_id ): ?array {
    $value = get_field( 'product_badge', $product_id );
    if ( empty( $value ) ) {
        return null;
    }

    $labels = [
        'new'        => __( 'Neu', 'media-lab-ml-sku' ),
        'restposten' => __( 'Restposten', 'media-lab-ml-sku' ),
        'bestseller' => __( 'Bestseller', 'media-lab-ml-sku' ),
        'limited'    => __( 'Limitiert', 'media-lab-ml-sku' ),
        'eco'        => __( 'Umweltfreundlich', 'media-lab-ml-sku' ),
    ];

    if ( ! isset( $labels[ $value ] ) ) {
        return null;
    }

    return [
        'value' => $value,
        'label' => $labels[ $value ],
        'class' => 'ml-product-badge--' . $value,
    ];
}

/**
 * Shop-Grid. $product->get_id() reicht ohne Sonderbehandlung - anders
 * als stock_inhouse lebt product_badge direkt am Parent.
 */
add_action( 'woocommerce_before_shop_loop_item_title', function() {
    global $product;
    if ( ! $product instanceof WC_Product ) {
        return;
    }

    $badge = ml_get_product_badge( $product->get_id() );
    if ( $badge === null ) {
        return;
    }

    printf(
        '<span class="ml-product-badge %s">%s</span>',
        esc_attr( $badge['class'] ),
        esc_html( $badge['label'] )
    );
}, 9 );

/**
 * Einzelproduktseite, vor dem Titel (WooCommerce-Standard fuer den
 * Titel selbst ist Prioritaet 5).
 */
add_action( 'woocommerce_single_product_summary', function() {
    global $product;
    if ( ! $product instanceof WC_Product ) {
        return;
    }

    $badge = ml_get_product_badge( $product->get_id() );
    if ( $badge === null ) {
        return;
    }

    printf(
        '<span class="ml-product-badge ml-product-badge--inline %s">%s</span>',
        esc_attr( $badge['class'] ),
        esc_html( $badge['label'] )
    );
}, 4 );

/* ============================================================
 * Projektspezifische Erweiterungen fuer das zentral verwaltete
 * Starter-Kit-Plugin media-lab-woocommerce (ab 01.10.2026)
 *
 * Bewusst HIER statt dort gepflegt: media-lab-woocommerce wird zentral
 * im Starter-Kit-Repo verwaltet und auf alle Projekte ausgerollt -
 * projektspezifische Logik (stock_inhouse, product_badge) gehoert ins
 * Projekt-Plugin, nicht in die geteilte Codebasis.
 * ============================================================ */

add_filter( 'media_lab_ajax_search_result', function( $result, $post_id, $post_type ) {
    if ( $post_type !== 'product' || ! function_exists( 'wc_get_product' ) ) {
        return $result;
    }

    $product = wc_get_product( $post_id );
    if ( ! $product ) {
        return $result;
    }

    $availability = ml_get_grid_availability( $product );
    $result['availability_badge'] = ( $availability && $availability['status'] === 'in_house' )
        ? $availability['label']
        : null;

    $product_badge = ml_get_product_badge( $post_id );
    $result['product_badge_label'] = $product_badge['label'] ?? null;
    $result['product_badge_class'] = $product_badge['class'] ?? null;

    return $result;
}, 20, 3 );


/* ============================================================
 * Mengenstaffel-Anzeige für Cotton Classics (ab 02.10.2026)
 *
 * tier_pricing (ACF, Konfigurator-Feldgruppe) ist zwar an die
 * is_configurable-Bedingung gebunden - aber nur in der ADMIN-UI
 * (conditional_logic), nicht programmatisch. get_field()/update_field()
 * funktionieren unabhaengig davon, siehe class-price-calculator.php::
 * get_all_tiers() (liest einfach get_field('tier_pricing', ...) ohne
 * weitere Pruefung). Wir nutzen hier bewusst NICHT dieses Feld (lebt auf
 * Parent-Ebene, Cotton Classics hat aber Preise PRO VARIANTE - 29% der
 * Styles haben abweichende Preise zwischen Farben/Groessen, siehe
 * Notion), sondern bauen eine eigene, Varianten-genaue Anzeige:
 *
 * - woocommerce_available_variation haengt price_tiers (aus dem Custom
 *   Field _ml_price_tiers_raw, importiert von WP All Import Import 13)
 *   in das ohnehin pro Variante an den Browser ausgelieferte JSON-Paket.
 * - Kein neuer AJAX-Call noetig: found_variation (von WooCommerce's
 *   eigenem Variantenformular gefeuert) liest direkt aus diesem bereits
 *   geladenen Paket, exakt wie der Preis selbst beim Variantenwechsel.
 * - Simple Produkte (272 Cotton-Classics-Artikel ohne Varianten) haben
 *   keine Variantenauswahl - dort direkt aus dem Parent-Feld.
 */

/**
 * Staffel-Rohdaten (_ml_price_tiers_raw) einer Variante bzw. eines Produkts. Hat eine Variante keine eigene Staffel, gilt die
 * des Eltern-Produkts: Makito liefert die Staffel je Produkt (nicht je Variante wie Cotton Classics), die Varianten erben sie.
 */
function ml_price_tiers_raw_for( int $post_id ): string {
    $raw = (string) get_post_meta( $post_id, '_ml_price_tiers_raw', true );
    if ( $raw === '' && get_post_type( $post_id ) === 'product_variation' ) {
        $parent = (int) wp_get_post_parent_id( $post_id );
        if ( $parent > 0 ) {
            $raw = (string) get_post_meta( $parent, '_ml_price_tiers_raw', true );
        }
    }
    return $raw;
}

add_filter( 'woocommerce_available_variation', function( $data, $product, $variation ) {
    $raw = ml_price_tiers_raw_for( $variation->get_id() );
    if ( $raw ) {
        $decoded = json_decode( $raw, true );
        $data['ml_price_tiers'] = is_array( $decoded ) ? $decoded : null;
    }
    return $data;
}, 10, 3 );

/**
 * Liefert die Mengenstaffel für ein Simple-Produkt (kein Varianten-
 * Kontext, daher kein Variantenwechsel-Event moeglich) oder null, wenn
 * keine Daten vorliegen.
 */
function ml_get_simple_product_price_tiers( int $product_id ): ?array {
    $raw = get_post_meta( $product_id, '_ml_price_tiers_raw', true );
    if ( ! $raw ) {
        return null;
    }
    $decoded = json_decode( $raw, true );
    return is_array( $decoded ) ? $decoded : null;
}

/**
 * Eine Staffel ist nur sinnvoll, wenn mindestens eine Stufe einen Rabatt hat.
 * Sonst stuende dieselbe Zahl mehrfach untereinander (z. B. Produkte ohne Mengenrabatt).
 */
function ml_price_tiers_have_discount( array $tiers ): bool {
    foreach ( $tiers as $tier ) {
        if ( (float) ( $tier['discount_percent'] ?? 0 ) > 0 ) {
            return true;
        }
    }
    return false;
}

/**
 * Mengenstaffel in der Wunschliste (media-lab-woocommerce ab 2.12.0, Filter mlw_wishlist_unit_price):
 * Stueckpreis nach Menge, gleiche Rechnung wie die Tabelle auf der Produktseite. Einfache Produkte und
 * Varianten tragen die Staffel in _ml_price_tiers_raw. $source ist die Variante bzw. das einfache Produkt.
 */
add_filter( 'mlw_wishlist_unit_price', function ( $price, $item, $source, $quantity ) {
    if ( $price === null || ! $source instanceof WC_Product ) {
        return $price;
    }
    $raw   = ml_price_tiers_raw_for( $source->get_id() );
    $tiers = $raw ? json_decode( $raw, true ) : null;
    if ( ! is_array( $tiers ) || ! ml_price_tiers_have_discount( $tiers ) ) {
        return $price;
    }
    $discount = 0.0;
    $best_min = -1;
    foreach ( $tiers as $tier ) {
        $min = (int) ( $tier['min_quantity'] ?? 0 );
        if ( (int) $quantity >= $min && $min > $best_min ) {
            $best_min = $min;
            $discount = (float) ( $tier['discount_percent'] ?? 0 );
        }
    }
    return $discount > 0 ? round( (float) $price * ( 1 - $discount / 100 ), 2 ) : $price;
}, 10, 4 );

/**
 * Mengenstaffel fuer die Groessenmatrix (media-lab-woocommerce ab 2.43.2, Filter mlw_variation_size_matrix_extra):
 * Die Staffel der Variante geht als Zusatzdaten an den Browser (ctx.variation.ml_price_tiers im Haken
 * mlwUnitPriceFilters, siehe price-tiers.js im Theme). Damit rechnet die Summe auf der Produktseite mit demselben
 * Rabatt wie die Wunschliste, und die Staffel-Tabelle laesst sich auch ohne Variantenwahl anzeigen.
 */
add_filter( 'mlw_variation_size_matrix_extra', function ( $extra, $variation ) {
    if ( ! $variation instanceof WC_Product ) {
        return $extra;
    }
    $raw   = ml_price_tiers_raw_for( $variation->get_id() );
    $tiers = $raw ? json_decode( $raw, true ) : null;
    if ( is_array( $tiers ) && ml_price_tiers_have_discount( $tiers ) ) {
        $extra['ml_price_tiers'] = $tiers;
    }
    return $extra;
}, 10, 2 );

/**
 * Mengeneinheit hinter der Zahl im Lagertext ("1.250 Stück vorrätig", media-lab-woocommerce ab 2.13.0,
 * Filter mlw_stock_unit). Die Lieferanten-Feeds liefern keine Einheit, die Produkte werden stückweise verkauft.
 * Eine Einheit am Produkt (z. B. aus Germanized, falls einmal im Einsatz) hat Vorrang.
 */
add_filter( 'mlw_stock_unit', function ( $unit ) {
    return $unit !== '' ? $unit : 'Stück';
} );

/**
 * Container fuer die Mengenstaffel-Tabelle auf der Einzelproduktseite.
 * Prioritaet 15: nach dem Preis (10), vor der Kurzbeschreibung (20).
 * Simple Produkte: Tabelle sofort serverseitig gerendert.
 * Variable Produkte: leerer Platzhalter, JS befuellt bei found_variation
 * (siehe woocommerce_available_variation-Filter oben, liefert die Daten
 * bereits im initialen Varianten-JSON mit, kein AJAX-Nachladen noetig).
 */
/**
 * Inhalt des Tabs "Preisstaffel" (Markup). Leer, wenn es nichts anzuzeigen gibt.
 * Einfache und variable Produkte: Tabelle serverseitig gerendert, immer sichtbar (bei variablen Produkten Preisspanne je Stufe
 * ueber alle Varianten). price-tiers.js (Theme) markiert nur die aktive Stufe.
 */
function ml_price_tiers_accordion_html( $product ): string {
    if ( ! $product instanceof WC_Product ) {
        return '';
    }

    // Überschrift wie "Veredelung wählen" im Tab daneben (gleiche Klasse mld__h aus media-lab-ml-decoration: Schrift, Größe, Farbe)
    $intro = '<h3 class="mld__h ml-price-tiers__intro">' . esc_html__( 'Stückpreis nach Gesamtmenge', 'media-lab-ml-sku' ) . '</h3>';

    if ( $product->is_type( 'simple' ) ) {
        $tiers = ml_get_simple_product_price_tiers( $product->get_id() );
        if ( ! $tiers || ! ml_price_tiers_have_discount( $tiers ) ) {
            return '';
        }
        // Konfigurierbare Produkte haben im Wizard eine eigene Staffel-Tabelle (Schritt Menge): nicht doppelt ausgeben
        if ( function_exists( 'get_field' ) && get_field( 'is_configurable', $product->get_id() ) ) {
            return '';
        }
        // Staffel und Einzelpreis fuer price-tiers.js: der Preis oben passt sich der Menge im Mengenfeld an
        $basePrice = (float) $product->get_price();
        $html  = sprintf( '<div class="ml-price-tiers" data-ml-base="%s" data-ml-tiers="%s">', esc_attr( (string) $basePrice ), esc_attr( wp_json_encode( $tiers ) ) );
        $html .= $intro . '<table class="ml-price-tiers__table"><tbody>';
        foreach ( $tiers as $tier ) {
            $tierPrice = round( $basePrice * ( 1 - ( $tier['discount_percent'] ?? 0 ) / 100 ), 2 );
            $html .= sprintf(
                '<tr><td>%s %d</td><td>%s</td></tr>',
                esc_html__( 'ab', 'media-lab-ml-sku' ),
                (int) $tier['min_quantity'],
                wc_price( $tierPrice )
            );
        }
        return $html . '</tbody></table></div>';
    }

    if ( $product->is_type( 'variable' ) ) {
        $rows = ml_price_tiers_variable_rows( $product );
        if ( ! $rows ) {
            return '';
        }
        // Immer sichtbar und serverseitig gerendert: unabhängig von Farbe und Menge (price-tiers.js markiert nur die aktive Stufe)
        $html = '<div class="ml-price-tiers ml-price-tiers--variable">' . $intro . '<table class="ml-price-tiers__table"><tbody>';
        foreach ( $rows as $row ) {
            $html .= '<tr><td>' . esc_html( $row['label'] ) . '</td><td>' . $row['price'] . '</td><td>' . esc_html( $row['rate'] ) . '</td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    return '';
}

/**
 * Zeilen der Staffel-Tabelle bei variablen Produkten: je Stufe Mindestmenge, Stückpreis (kleinster bis größter Preis über alle
 * Varianten, jede Variante mit ihrer eigenen Staffel) und Rabatt. Stufen aus der ersten Variante mit Staffel (aufsteigende ID),
 * dieselbe Regel wie matrixTiers() in price-tiers.js. Leer, wenn keine Variante eine Rabatt-Staffel hat.
 */
function ml_price_tiers_variable_rows( WC_Product $product ): array {
    static $cache = [];
    $cache_key = $product->get_id();
    if ( isset( $cache[ $cache_key ] ) ) {
        return $cache[ $cache_key ];
    }

    $ids = $product->get_children();
    sort( $ids, SORT_NUMERIC );

    $items = [];
    $ref   = null;
    foreach ( $ids as $variation_id ) {
        $variation = wc_get_product( $variation_id );
        if ( ! $variation || ! $variation->variation_is_visible() ) {
            continue;
        }
        $price = wc_get_price_to_display( $variation );
        if ( $price === '' || $price === null ) {
            continue;
        }
        $raw   = ml_price_tiers_raw_for( (int) $variation_id );
        $tiers = $raw ? json_decode( $raw, true ) : null;
        $tiers = ( is_array( $tiers ) && ml_price_tiers_have_discount( $tiers ) ) ? $tiers : null;
        if ( $ref === null && $tiers ) {
            $ref = $tiers;
        }
        $items[] = [ (float) $price, $tiers ];
    }

    $rows = [];
    if ( $ref && $items ) {
        $money = static function ( float $value ): string {
            return wc_price( $value );
        };
        foreach ( $ref as $tier ) {
            $min  = (int) ( $tier['min_quantity'] ?? 0 );
            $low  = null;
            $high = null;
            foreach ( $items as [ $base, $own ] ) {
                $discount = 0.0;
                $best     = -1;
                foreach ( (array) $own as $t ) {
                    $t_min = (int) ( $t['min_quantity'] ?? 0 );
                    if ( $min >= $t_min && $t_min > $best ) {
                        $best     = $t_min;
                        $discount = (float) ( $t['discount_percent'] ?? 0 );
                    }
                }
                $unit = round( $base * ( 1 - $discount / 100 ), 2 );
                $low  = $low === null ? $unit : min( $low, $unit );
                $high = $high === null ? $unit : max( $high, $unit );
            }
            if ( $low === null ) {
                continue;
            }
            if ( $low === $high ) {
                $price_html = $money( $low );
            } elseif ( function_exists( 'wc_format_price_range' ) ) {
                $price_html = wc_format_price_range( $low, $high );
            } else {
                $price_html = $money( $low ) . ' – ' . $money( $high );
            }
            $rate  = (float) ( $tier['discount_percent'] ?? 0 );
            $rows[] = [
                'label' => sprintf( /* translators: %d: Mindestmenge */ __( 'ab %d Stück', 'media-lab-ml-sku' ), $min ),
                'price' => $price_html,
                'rate'  => $rate > 0 ? '−' . rtrim( rtrim( number_format( $rate, 2, ',', '' ), '0' ), ',' ) . ' %' : '',
            ];
        }
    }

    $cache[ $cache_key ] = $rows;
    return $rows;
}

/**
 * Gibt es auf dieser Produktseite eine Mengenstaffel anzuzeigen? Einfache Produkte: Staffel mit Rabatt (nicht konfigurierbar);
 * variable Produkte: mindestens eine Variante mit Rabatt-Staffel. Ohne Staffel gibt es den Tab nicht.
 */
function ml_price_tiers_on_page( $product ): bool {
    if ( ! $product instanceof WC_Product ) {
        return false;
    }
    return ml_price_tiers_accordion_html( $product ) !== '';
}

/**
 * Tab "Preisstaffel" direkt hinter dem Tab "Veredelung" (media-lab-ml-decoration, Prio 5); weitere Tabs folgen danach
 * (Zusaetzliche Informationen 20, Bewertungen 30). Entscheidung Markus 04.12.2026.
 */
add_filter( 'woocommerce_product_tabs', function ( $tabs ) {
    global $product;
    if ( ! ml_price_tiers_on_page( $product ) ) {
        return $tabs;
    }
    $tabs['ml_price_tiers'] = [
        'title'    => __( 'Preisstaffel', 'media-lab-ml-sku' ),
        'priority' => 6,
        'callback' => static function () {
            global $product;
            echo ml_price_tiers_accordion_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput -- Markup oben escaped
        },
    ];
    return $tabs;
}, 20 );

// ── Anbindung an media-lab-woocommerce ab 2.10.0 (Einzelprodukt-Layout, Produktkarten) ──────────
// Layout, Beschreibung, Mengenfeld, Marke und Preisreihenfolge kommen aus dem Starter-Kit (Filter im
// Theme, siehe functions.php). Projektspezifisch bleibt die dreistufige Verfuegbarkeit:
add_filter( 'mlw_loop_availability', function ( $data, $product ) {
    if ( ! $product instanceof WC_Product || ! function_exists( 'ml_get_grid_availability' ) ) { return $data; }
    $av = ml_get_grid_availability( $product );
    return is_array( $av ) ? [ 'label' => $av['label'], 'status' => $av['status'] ] : $data;
}, 10, 2 );

/* ============================================================
 * Ausverkaufte Restposten aus Katalog und Suche ausblenden (ab 09.10.2026)
 *
 * Restposten (product_badge = restposten) ohne Bestand bekommen die WooCommerce-
 * Sichtbarkeit "versteckt" (exclude-from-catalog + exclude-from-search). Die
 * Produktseite bleibt unter ihrer Adresse erreichbar (Links, Google, Wunschlisten),
 * zeigt "Nicht vorrätig" und die ähnlichen Produkte. Wird ein Restposten wieder
 * lieferbar oder verliert das Badge, wird er wieder eingeblendet.
 *
 * Nur was dieser Sweep selbst ausgeblendet hat (Marker _ml_auto_hidden) wird auch
 * wieder eingeblendet. Von Hand versteckte Produkte bleiben unberührt.
 * Läuft nach jedem WP-All-Import (pmxi_import_complete). Manuell/Trockenlauf:
 *   wp eval 'var_dump( ml_sweep_clearance_visibility( true ) );'
 *
 * @param bool $dry_run true = nur zählen, nichts ändern
 * @return array{hidden:int[],restored:int[],kept_manual:int}
 * ============================================================ */
function ml_sweep_clearance_visibility( bool $dry_run = false ): array {
    global $wpdb;

    $terms  = [ 'exclude-from-catalog', 'exclude-from-search' ];
    $result = [ 'hidden' => [], 'restored' => [], 'kept_manual' => 0 ];

    $base = "FROM {$wpdb->posts} p
             JOIN {$wpdb->postmeta} b ON b.post_id = p.ID AND b.meta_key = 'product_badge' AND b.meta_value = 'restposten'
             JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_stock_status' AND s.meta_value = 'outofstock'
             WHERE p.post_type = 'product' AND p.post_status = 'publish'";

    // Auszublenden: ausverkaufte Restposten, die dieser Sweep noch nicht ausgeblendet hat
    $to_hide = $wpdb->get_col(
        "SELECT p.ID $base AND NOT EXISTS (
            SELECT 1 FROM {$wpdb->postmeta} h WHERE h.post_id = p.ID AND h.meta_key = '_ml_auto_hidden'
        )"
    );

    // Wieder einzublenden: von diesem Sweep ausgeblendet, aber kein ausverkaufter Restposten mehr
    $to_restore = $wpdb->get_col(
        "SELECT h.post_id FROM {$wpdb->postmeta} h
         WHERE h.meta_key = '_ml_auto_hidden' AND h.post_id NOT IN ( SELECT p.ID $base )"
    );

    if ( ! $dry_run ) {
        wp_defer_term_counting( true );
    }

    foreach ( (array) $to_hide as $id ) {
        $id = (int) $id;
        if ( has_term( $terms, 'product_visibility', $id ) ) {
            $result['kept_manual']++; // schon (teilweise) von Hand versteckt: nicht anfassen
            continue;
        }
        $result['hidden'][] = $id;
        if ( ! $dry_run ) {
            wp_set_object_terms( $id, $terms, 'product_visibility', true );
            update_post_meta( $id, '_ml_auto_hidden', 1 );
            if ( function_exists( 'wc_delete_product_transients' ) ) {
                wc_delete_product_transients( $id );
            }
        }
    }

    foreach ( (array) $to_restore as $id ) {
        $id = (int) $id;
        $result['restored'][] = $id;
        if ( ! $dry_run ) {
            wp_remove_object_terms( $id, $terms, 'product_visibility' );
            delete_post_meta( $id, '_ml_auto_hidden' );
            if ( function_exists( 'wc_delete_product_transients' ) ) {
                wc_delete_product_transients( $id );
            }
        }
    }

    if ( ! $dry_run ) {
        wp_defer_term_counting( false );

        if ( ( $result['hidden'] || $result['restored'] ) && function_exists( 'wc_get_logger' ) ) {
            wc_get_logger()->info(
                sprintf(
                    'Restposten-Sichtbarkeit: %d ausgeblendet, %d wieder eingeblendet, %d von Hand versteckt (unberührt)',
                    count( $result['hidden'] ),
                    count( $result['restored'] ),
                    $result['kept_manual']
                ),
                [ 'source' => 'ml-sku' ]
            );
        }
    }

    return $result;
}

// WP All Import Pro feuert 'pmxi_after_xml_import', nicht 'pmxi_import_complete': beide Hooks bedienen.
foreach ( array( 'pmxi_import_complete', 'pmxi_after_xml_import' ) as $ml_import_done_hook ) {
    add_action( $ml_import_done_hook, function () {
        ml_sweep_clearance_visibility();
    }, 99 );
}
unset( $ml_import_done_hook );

/**
 * Suchkarte (Starter-Kit result-card.php): Artikelnummer und Verfügbarkeit
 * statt Datum, Link-Text "Zum Produkt".
 */
add_filter( 'ml_search_card_meta', function ( $meta, $post_type, $post_id ) {
    if ( $post_type !== 'product' || ! function_exists( 'wc_get_product' ) ) {
        return $meta;
    }
    $product = wc_get_product( $post_id );
    if ( ! $product instanceof WC_Product ) {
        return $meta;
    }

    $sku = $product->get_sku();
    if ( $sku !== '' ) {
        $meta[] = [ 'label' => __( 'Art.-Nr.', 'media-lab-ml-sku' ), 'value' => $sku ];
    }

    $availability = function_exists( 'ml_get_grid_availability' ) ? ml_get_grid_availability( $product ) : null;
    if ( $availability ) {
        $meta[] = [ 'label' => __( 'Verfügbarkeit', 'media-lab-ml-sku' ), 'value' => $availability['label'] ];
    }

    return $meta;
}, 10, 3 );

add_filter( 'ml_search_card_link_label', function ( $label, $post_type ) {
    return $post_type === 'product' ? __( 'Zum Produkt', 'media-lab-ml-sku' ) : $label;
}, 10, 2 );

// ML-KONFIG-SYNC v2 (19.10.2026): Konfigurator-Schritte aus Rohdaten UND veröffentlichten Varianten in die
// ACF-Wiederholfelder config_steps / tier_pricing schreiben. Import 5 fasst diese Felder nicht an (nur is_configurable,
// config_type, show_tier_table), und WP All Import kann JSON nicht in Wiederholfelder umsetzen.
// Marker: _ml_config_synced_hash. Opt-out je Produkt: _ml_config_manual = 1.
if ( ! function_exists( 'ml_configurator_terms' ) ) {
    function ml_configurator_terms( $tax ) {
        static $cache = array();
        if ( ! isset( $cache[ $tax ] ) ) {
            $cache[ $tax ] = array();
            $terms         = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'number' => 0 ) );
            if ( is_array( $terms ) ) {
                foreach ( $terms as $t ) {
                    $cache[ $tax ][ $t->slug ] = array(
                        'name'  => html_entity_decode( $t->name, ENT_QUOTES ),
                        'order' => (int) get_term_meta( $t->term_id, 'order', true ),
                    );
                }
            }
        }
        return $cache[ $tax ];
    }
}
if ( ! function_exists( 'ml_configurator_options' ) ) {
    function ml_configurator_options( $tax, array $slugs ) {
        $terms = ml_configurator_terms( $tax );
        $list  = array();
        foreach ( $slugs as $slug ) {
            $slug   = (string) $slug;
            $list[] = array(
                'value' => $slug,
                'label' => isset( $terms[ $slug ] ) ? $terms[ $slug ]['name'] : $slug,
                'order' => isset( $terms[ $slug ] ) ? $terms[ $slug ]['order'] : 0,
            );
        }
        usort( $list, function ( $a, $b ) use ( $tax ) {
            if ( $tax === 'pa_size' && $a['order'] !== $b['order'] ) {
                return $a['order'] <=> $b['order'];
            }
            return strnatcasecmp( $a['label'], $b['label'] );
        } );
        return $list;
    }
}
if ( ! function_exists( 'ml_configurator_variant_attrs' ) ) {
    function ml_configurator_variant_attrs( array $parent_ids ) {
        global $wpdb;
        $out = array();
        foreach ( array_chunk( array_map( 'intval', $parent_ids ), 1000 ) as $chunk ) {
            $rows = $wpdb->get_results(
                "SELECT v.post_parent AS parent, pm.meta_key AS k, pm.meta_value AS val
                 FROM {$wpdb->posts} v JOIN {$wpdb->postmeta} pm ON pm.post_id = v.ID
                 WHERE v.post_type = 'product_variation' AND v.post_status = 'publish'
                   AND pm.meta_key IN ('attribute_pa_color','attribute_pa_size') AND pm.meta_value <> ''
                   AND v.post_parent IN (" . implode( ',', $chunk ) . ')'
            );
            foreach ( (array) $rows as $r ) {
                $out[ (int) $r->parent ][ substr( $r->k, 10 ) ][ $r->val ] = 1;
            }
        }
        return $out;
    }
}
if ( ! function_exists( 'ml_configurator_plan' ) ) {
    function ml_configurator_plan( $post_id, $attrs = null ) {
        $post_id   = (int) $post_id;
        $raw_steps = (string) get_post_meta( $post_id, '_config_steps_raw', true );
        if ( $raw_steps === '' || get_post_meta( $post_id, 'is_configurable', true ) !== '1' || get_post_meta( $post_id, '_ml_config_manual', true ) ) {
            return null;
        }
        $raw_tiers = (string) get_post_meta( $post_id, '_ml_price_tiers_raw', true );
        $steps_in  = json_decode( $raw_steps, true );
        $tiers_in  = $raw_tiers === '' ? array() : json_decode( $raw_tiers, true );
        if ( ! is_array( $steps_in ) || ! $steps_in || ! is_array( $tiers_in ) ) {
            return null;
        }
        if ( $attrs === null ) {
            $all   = ml_configurator_variant_attrs( array( $post_id ) );
            $attrs = isset( $all[ $post_id ] ) ? $all[ $post_id ] : array();
        }
        $type   = (string) get_post_meta( $post_id, 'config_type', true );
        $colors = ml_configurator_options( 'pa_color', isset( $attrs['pa_color'] ) ? array_keys( $attrs['pa_color'] ) : array() );
        $sizes  = ml_configurator_options( 'pa_size', isset( $attrs['pa_size'] ) ? array_keys( $attrs['pa_size'] ) : array() );
        $hash   = md5( $raw_steps . '|' . $raw_tiers );
        if ( $colors || $sizes ) {
            $hash = md5( $hash . '|v3|' . wp_json_encode( array( $type, $colors, $sizes ) ) );
        }
        $to_rows = function ( array $list ) {
            return array_map( function ( $o ) {
                return array( 'value' => $o['value'], 'label' => $o['label'], 'price_modifier' => 0, 'available' => 1 );
            }, $list );
        };
        $base     = array( 'required' => 1, 'show_in_summary' => 1, 'use_as_filter' => 0 );
        $rows     = array();
        $quantity = true;
        if ( count( $colors ) > 1 ) {
            $rows[] = $base + array( 'step_id' => 'color', 'step_label' => 'Farbe', 'step_type' => 'color_picker', 'options' => $to_rows( $colors ) );
        }
        if ( count( $sizes ) > 1 ) {
            if ( $type === 'textile' ) {
                $rows[]   = $base + array( 'step_id' => 'sizes', 'step_label' => 'Größen', 'step_type' => 'size_matrix', 'options' => $to_rows( $sizes ) );
                $quantity = false;
            } else {
                $rows[] = $base + array( 'step_id' => 'size', 'step_label' => 'Größe', 'step_type' => 'radio', 'options' => $to_rows( $sizes ) );
            }
        }
        if ( $quantity ) {
            foreach ( $steps_in as $s ) {
                $r = array(
                    'step_id'         => (string) ( $s['step_id'] ?? '' ),
                    'step_label'      => (string) ( $s['step_label'] ?? '' ),
                    'step_type'       => (string) ( $s['step_type'] ?? 'number' ),
                    'required'        => (int) ( $s['required'] ?? 0 ),
                    'show_in_summary' => 1,
                    'use_as_filter'   => 0,
                );
                foreach ( array( 'min_value', 'max_value' ) as $k ) {
                    if ( isset( $s[ $k ] ) ) {
                        $r[ $k ] = $s[ $k ];
                    }
                }
                $rows[] = $r;
            }
        }
        // Kontaktschritt: Die Anfrage-Engine verlangt Name, E-Mail (und je nach Einstellung Telefon). Der Wizard zeigt diese Felder
        // nur als Schritt vom Typ contact_form (templates/configurator/fields/contact-form.php). Ohne ihn meldet der Server
        // "Bitte geben Sie Ihren Namen an". Filter ml_configurator_contact_step: Schritt anpassen oder false zurückgeben.
        $contact = apply_filters( 'ml_configurator_contact_step', array(
            'step_id'         => 'contact',
            'step_label'      => 'Ihre Kontaktdaten',
            'step_type'       => 'contact_form',
            'required'        => 1,
            'show_in_summary' => 0,
            'use_as_filter'   => 0,
        ), $post_id );
        if ( is_array( $contact ) && $contact ) {
            $rows[] = $contact;
        }
        $hash = md5( $hash . '|kontakt|' . wp_json_encode( $contact ) );

        $tier_rows = array();
        foreach ( $tiers_in as $t ) {
            $tier_rows[] = array(
                'min_quantity'     => (int) ( $t['min_quantity'] ?? 0 ),
                'discount_percent' => (float) ( $t['discount_percent'] ?? 0 ),
            );
        }
        $n_opts = 0;
        foreach ( $rows as $r ) {
            $n_opts += isset( $r['options'] ) ? count( $r['options'] ) : 0;
        }
        return array( 'hash' => $hash, 'steps' => $rows, 'tiers' => $tier_rows, 'options' => $n_opts );
    }
}
if ( ! function_exists( 'ml_configurator_write' ) ) {
    function ml_configurator_write( $post_id, array $plan ) {
        update_field( 'field_config_steps', $plan['steps'], $post_id );
        update_field( 'field_tier_pricing', $plan['tiers'], $post_id );
        update_post_meta( $post_id, '_ml_config_synced_hash', $plan['hash'] );
    }
}
if ( ! function_exists( 'ml_sync_configurator_fields' ) ) {
    function ml_sync_configurator_fields( $post_id, $force = false ) {
        if ( ! function_exists( 'update_field' ) ) {
            return false;
        }
        $plan = ml_configurator_plan( $post_id );
        if ( ! $plan ) {
            return false;
        }
        if ( ! $force && (string) get_post_meta( $post_id, '_ml_config_synced_hash', true ) === $plan['hash'] ) {
            return false;
        }
        ml_configurator_write( (int) $post_id, $plan );
        return true;
    }
}
if ( ! function_exists( 'ml_sync_configurator_all' ) ) {
    // Alle Produkte mit Rohdaten durchgehen. $apply = false: nur zählen. $limit > 0: nach so vielen zu schreibenden Produkten stoppen.
    function ml_sync_configurator_all( $apply = true, $limit = 0 ) {
        global $wpdb;
        if ( ! function_exists( 'update_field' ) ) {
            return array();
        }
        if ( function_exists( 'set_time_limit' ) ) {
            @set_time_limit( 600 );
        }
        $ids  = array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_config_steps_raw' AND meta_value <> ''" ) );
        $stat = array( 'mit Rohdaten' => count( $ids ), 'ohne Plan' => 0, 'aktuell' => 0, 'zu schreiben' => 0, 'geschrieben' => 0, 'Optionen' => 0 );
        $lay  = array();
        foreach ( array_chunk( $ids, 500 ) as $chunk ) {
            update_meta_cache( 'post', $chunk );
            $attrs = ml_configurator_variant_attrs( $chunk );
            foreach ( $chunk as $id ) {
                $plan = ml_configurator_plan( $id, isset( $attrs[ $id ] ) ? $attrs[ $id ] : array() );
                if ( ! $plan ) {
                    $stat['ohne Plan']++;
                    continue;
                }
                if ( (string) get_post_meta( $id, '_ml_config_synced_hash', true ) === $plan['hash'] ) {
                    $stat['aktuell']++;
                    continue;
                }
                $stat['zu schreiben']++;
                $stat['Optionen'] += $plan['options'];
                $key         = implode( '+', array_column( $plan['steps'], 'step_id' ) );
                $lay[ $key ] = ( isset( $lay[ $key ] ) ? $lay[ $key ] : 0 ) + 1;
                if ( $apply ) {
                    ml_configurator_write( $id, $plan );
                    $stat['geschrieben']++;
                }
                if ( $limit && $stat['zu schreiben'] >= $limit ) {
                    break 2;
                }
            }
        }
        arsort( $lay );
        return array( 'stat' => $stat, 'schritte' => $lay );
    }
}
add_action( 'pmxi_saved_post', function ( $post_id ) {
    ml_sync_configurator_fields( $post_id );
}, 99, 1 );
// Am Ende eines Imports alle Produkte abgleichen (Varianten und Begriffe sind dann vollständig). WP All Import Pro feuert
// 'pmxi_after_xml_import'; beide Hooks bedienen, einmal pro Request.
// Sweep am Ende eines Imports: alle Produkte mit Rohdaten abgleichen. Beide Hooks bedienen, aber nur einmal pro Request:
// das static steht in einer benannten Funktion (in einer Closure hätte jeder Hook sein eigenes).
if ( ! function_exists( 'ml_configurator_sweep_after_import' ) ) {
    function ml_configurator_sweep_after_import( $import_id = 0 ) {
        static $done = false;
        if ( $done ) {
            return;
        }
        $done = true;
        $r = ml_sync_configurator_all( true );
        if ( ! empty( $r['stat'] ) ) {
            $st = $r['stat'];
            error_log( sprintf(
                '[ML KONFIG SWEEP] Import %s abgeschlossen - %d Produkte mit Rohdaten, %d geschrieben, %d Optionen, %d ohne Plan.',
                ( is_scalar( $import_id ) && $import_id ) ? $import_id : '?',
                $st['mit Rohdaten'],
                $st['geschrieben'],
                $st['Optionen'],
                $st['ohne Plan']
            ) );
        }
    }
}
foreach ( array( 'pmxi_after_xml_import', 'pmxi_import_complete' ) as $ml_cfg_done_hook ) {
    add_action( $ml_cfg_done_hook, 'ml_configurator_sweep_after_import', 99, 1 );
}

// ML-KONFIG-FARBEN v1 (22.10.2026): CSS-Werte für die Farbfelder des Konfigurators (Schritt-Typ color_picker).
// Schlüssel ist der Slug des Begriffs in pa_color. Was hier nicht steht (Formen, Motive, Sorten, Länder),
// bekommt keinen erfundenen Farbton und bleibt ein Button mit dem Namen. Das sind Produktfarben, keine Theme-Farben.
if ( ! function_exists( 'ml_configurator_color_css' ) ) {
    function ml_configurator_color_css( $slug, $label = '' ) {
        static $solid = null, $special = null, $pairs = null;
        if ( $solid === null ) {
            $solid   = array(
                'schwarz'         => '#111111',
                'weiss'           => '#ffffff',
                'rot'             => '#d71920',
                'blau'            => '#1e50c8',
                'gruen'           => '#2e9e4a',
                'gelb'            => '#f7d417',
                'orange'          => '#f28a1c',
                'grau'            => '#8c8c8c',
                'fuchsie'         => '#d6247f',
                'marineblau'      => '#14213d',
                'navy-blue-dark'  => '#0f1b3a',
                'hellblau'        => '#7ec8ee',
                'himmelblau'      => '#87ceeb',
                'koenigsblau'     => '#1a3fa8',
                'hellgruen'       => '#8fd27a',
                'dunkelgruen'     => '#14532d',
                'gruen-bottle'    => '#0b4f33',
                'militaergruen'   => '#4b5320',
                'mintgruen'       => '#98e0c0',
                'verde-aguamarina' => '#5fd3b4',
                'tuerkis'         => '#1fb5ad',
                'rosa'            => '#f4a6c0',
                'lila'            => '#7b3fa0',
                'bordeaux'        => '#6d1a2b',
                'braun'           => '#6b4226',
                'beige'           => '#e8d9b5',
                'sand'            => '#d8c39a',
                'dunkelsand'      => '#b8a27a',
                'kaki'            => '#9c9560',
                'naturfarbe'      => '#d9c7a3',
                'hellnaturfarbe'  => '#ece0c8',
                'mostaza'         => '#e1ad01',
                'salmon'          => '#f49a82',
                'hellgrau'        => '#cfcfcf',
                'dunkelgrau'      => '#4a4a4a',
                'silber'          => '#b8b8b8',
                'matt-silber'     => '#b5b5b5',
                'gold'            => '#d4af37',
                'bronze'          => '#b0733a',
                'fluor-gelb'      => '#e6ff00',
                'fluor-orange'    => '#ff6a13',
                'fluor-gruen'     => '#39e639',
                'fluor-fuchsie'   => '#ff2bb0',
                'fluor-blau'      => '#1e7bff',
                'neonrosa'        => '#ff4fa3',
                'pastellblau'     => '#b7d4f0',
                'pastellgruen'    => '#b9e3c6',
                'pastellrosa'     => '#f8cddd',
                'pastellbeige'    => '#efe4cf',
                'pastellgelb'     => '#faf0a8',
            );
            $special = array(
                'silber'       => 'linear-gradient(135deg, #f2f2f2, #a8a8a8 50%, #e6e6e6)',
                'dunkelsilber' => 'linear-gradient(135deg, #cfcfcf, #7d7d7d 50%, #bdbdbd)',
                'vergoldet'    => 'linear-gradient(135deg, #f5e6a8, #c9a227 50%, #ecd98a)',
                'transparent'  => 'conic-gradient(#d9d9d9 25%, #ffffff 0 50%, #d9d9d9 0 75%, #ffffff 0) 0 0 / 0.6rem 0.6rem',
                'multicolor'   => 'conic-gradient(#d71920, #f7d417, #2e9e4a, #1e50c8, #7b3fa0, #d71920)',
                'rainbow'      => 'conic-gradient(#d71920, #f28a1c, #f7d417, #2e9e4a, #1e50c8, #7b3fa0, #d71920)',
                'tarnfarbe'    => 'conic-gradient(#4b5320 0 33%, #7a6a3a 0 66%, #2d3a1e 0)',
            );
            // Zweifarbige Begriffe: linke und rechte Hälfte
            $pairs   = array(
                'weiss-rot'       => array( 'weiss', 'rot' ),
                'rot-weiss'       => array( 'rot', 'weiss' ),
                'weiss-blau'      => array( 'weiss', 'blau' ),
                'blau-weiss'      => array( 'blau', 'weiss' ),
                'gruen-weiss'     => array( 'gruen', 'weiss' ),
                'weiss-gruen'     => array( 'weiss', 'gruen' ),
                'weiss-gelb'      => array( 'weiss', 'gelb' ),
                'gelb-weiss'      => array( 'gelb', 'weiss' ),
                'weiss-orange'    => array( 'weiss', 'orange' ),
                'orange-weiss'    => array( 'orange', 'weiss' ),
                'weiss-fuchsie'   => array( 'weiss', 'fuchsie' ),
                'weiss-schwarz'   => array( 'weiss', 'schwarz' ),
                'schwarz-weiss'   => array( 'schwarz', 'weiss' ),
                'schwarz-blau'    => array( 'schwarz', 'blau' ),
                'schwarz-rot'     => array( 'schwarz', 'rot' ),
                'grau-schwarz'    => array( 'grau', 'schwarz' ),
                'rot-gelb'        => array( 'rot', 'gelb' ),
                'rot-gold'        => array( 'rot', 'gold' ),
                'rot-silber'      => array( 'rot', 'silber' ),
                'rot-bronze'      => array( 'rot', 'bronze' ),
            );
        }
        $slug = (string) $slug;
        if ( isset( $special[ $slug ] ) ) {
            return $special[ $slug ];
        }
        if ( $slug === 'schwarz-schwarz' ) {
            $slug = 'schwarz';
        }
        if ( isset( $solid[ $slug ] ) ) {
            return $solid[ $slug ];
        }
        if ( isset( $pairs[ $slug ] ) ) {
            return 'linear-gradient(90deg, ' . $solid[ $pairs[ $slug ][0] ] . ' 50%, ' . $solid[ $pairs[ $slug ][1] ] . ' 50%)';
        }
        // "<farbe>-lichtdurchlaessig": Grundfarbe halbtransparent
        if ( preg_match( '/^(.+)-lichtdurchlaessig$/', $slug, $m ) && isset( $solid[ $m[1] ] ) ) {
            return 'color-mix(in srgb, ' . $solid[ $m[1] ] . ' 55%, transparent)';
        }
        // Nicht in der Liste: Farbton aus den Wörtern des Begriffs ableiten (v2, siehe ml_configurator_color_guess)
        return ml_configurator_color_guess( $slug, $label );
    }
}

// ML-KONFIG-FARBEN v2 (04.12.2026): Farbton aus den Wörtern eines Begriffs (englisch und deutsch), wenn die Liste oben ihn nicht
// kennt. Erkannt werden nur Farbwörter. Begriffe ohne erkanntes Farbwort (Formen, Motive, Sorten, Länder, Fantasienamen wie
// "blaze") bekommen weiterhin keinen Farbton und bleiben ein Button mit dem Namen. Zusätze: hell/dunkel mischen den Grundton mit
// Weiß/Schwarz, melange/heather hellen auf, fluor/neon nehmen die Leuchtfarbe, "a/b" im Namen ergibt zwei Hälften. Die Grundtöne
// kommen ausschließlich aus ml_configurator_color_css() (Schlüssel der Liste), hier stehen keine Farbwerte.
if ( ! function_exists( 'ml_configurator_color_guess' ) ) {
    function ml_configurator_color_guess( $slug, $label = '' ) {
        static $generic = null, $alone = null, $shade = null, $suffix = null, $light = null, $dark = null, $fluor = null, $melange = null;
        if ( $generic === null ) {
            // Grundfarben: Wort => Schlüssel in ml_configurator_color_css()
            $generic = array(
                'black' => 'schwarz', 'schwarz' => 'schwarz', 'white' => 'weiss', 'weiss' => 'weiss',
                'red' => 'rot', 'rot' => 'rot', 'blue' => 'blau', 'blau' => 'blau', 'green' => 'gruen', 'gruen' => 'gruen',
                'yellow' => 'gelb', 'gelb' => 'gelb', 'orange' => 'orange', 'grey' => 'grau', 'gray' => 'grau', 'grau' => 'grau',
                'pink' => 'rosa', 'rosa' => 'rosa', 'purple' => 'lila', 'lila' => 'lila', 'violet' => 'lila', 'violett' => 'lila',
                'brown' => 'braun', 'braun' => 'braun', 'graue' => 'grau', 'blaue' => 'blau', 'gruene' => 'gruen', 'rote' => 'rot',
            );
            // Eigene Farbnamen, die auch allein eine Farbe sind
            $alone = array(
                'navy' => 'marineblau', 'marine' => 'marineblau', 'marineblau' => 'marineblau', 'royal' => 'koenigsblau',
                'denim' => 'blau', 'azure' => 'himmelblau', 'lime' => 'hellgruen', 'limette' => 'hellgruen',
                'olive' => 'militaergruen', 'khaki' => 'kaki', 'mint' => 'mintgruen', 'gold' => 'gold', 'golden' => 'gold',
                'mustard' => 'mostaza', 'charcoal' => 'dunkelgrau', 'graphite' => 'dunkelgrau', 'anthracite' => 'dunkelgrau',
                'anthrazit' => 'dunkelgrau', 'carbon' => 'dunkelgrau', 'ash' => 'hellgrau', 'silver' => 'silber',
                'silber' => 'silber', 'mattsilber' => 'matt-silber', 'fuchsia' => 'fuchsie', 'fuchsie' => 'fuchsie',
                'magenta' => 'fuchsie', 'salmon' => 'salmon', 'coral' => 'salmon', 'rose' => 'rosa', 'lilac' => 'lila',
                'plum' => 'lila', 'chocolate' => 'braun', 'coffee' => 'braun', 'cognac' => 'braun', 'sand' => 'sand',
                'beige' => 'beige', 'natural' => 'naturfarbe', 'nature' => 'naturfarbe', 'holz' => 'dunkelsand',
                'rope' => 'sand', 'taupe' => 'sand', 'burgundy' => 'bordeaux', 'bordeaux' => 'bordeaux', 'wine' => 'bordeaux',
                'maroon' => 'bordeaux', 'turquoise' => 'tuerkis', 'tuerkis' => 'tuerkis', 'teal' => 'tuerkis', 'cyan' => 'tuerkis',
                'aqua' => 'tuerkis', 'petrol' => 'tuerkis', 'ivory' => 'hellnaturfarbe', 'cream' => 'hellnaturfarbe',
                'creme' => 'hellnaturfarbe', 'ecru' => 'hellnaturfarbe', 'elfenbein' => 'hellnaturfarbe',
                'lemon' => 'gelb', 'camel' => 'sand', 'multicolour' => 'multicolor', 'multicolor' => 'multicolor', 'rainbow' => 'rainbow',
            );
            // Abstufungen, die nur zusammen mit einer Grundfarbe zählen ("sky blue", "forest green"); sie ersetzen deren Ton
            $shade = array(
                'sky' => 'himmelblau', 'night' => 'marineblau', 'forest' => 'dunkelgruen', 'bottle' => 'dunkelgruen',
                'kelly' => 'gruen', 'apple' => 'hellgruen', 'army' => 'militaergruen', 'military' => 'militaergruen',
                'sage' => 'mintgruen', 'stone' => 'hellgrau', 'steel' => 'grau',
            );
            // Zusammengesetzte deutsche Wörter ("anthrazitgrau", "babyblau"): Endung = Grundfarbe
            $suffix = array(
                'grau' => 'grau', 'blau' => 'blau', 'gruen' => 'gruen', 'rot' => 'rot', 'gelb' => 'gelb', 'rosa' => 'rosa',
                'braun' => 'braun', 'lila' => 'lila',
            );
            $light   = array( 'light', 'hell', 'pastel', 'pastell', 'baby', 'pale', 'soft' );
            $dark    = array( 'dark', 'dunkel', 'deep' );
            $fluor   = array( 'fluo', 'fluor', 'fluorescent', 'neon' );
            $melange = array( 'melange', 'heather', 'meliert', 'mel' );
        }
        $slug  = (string) $slug;
        $label = (string) $label;
        // Zwei Farben stehen im Namen mit "/" ("black/white"); der Slug allein kann das nicht unterscheiden von "royal blue"
        $parts = strpos( $label, '/' ) !== false ? preg_split( '#\s*/\s*#', $label ) : array( $slug !== '' ? $slug : $label );
        $css   = array();
        foreach ( array_slice( $parts, 0, 3 ) as $part ) {
            $part   = strtr( function_exists( 'mb_strtolower' ) ? mb_strtolower( $part ) : strtolower( $part ), array( 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss' ) );
            $tokens = array_values( array_filter( explode( '-', sanitize_title( $part ) ) ) );
            if ( ! $tokens ) {
                continue;
            }
            $own       = '';   // eigener Farbname ("royal", "navy"): gewinnt gegen eine Grundfarbe im selben Begriff ("royal blue")
            $gen       = '';   // Grundfarbe
            $shade_key = '';   // Abstufung ("sky", "forest"): ersetzt den Ton der Grundfarbe
            $mods      = array( 'light' => false, 'dark' => false, 'fluor' => false, 'melange' => false );
            foreach ( $tokens as $t ) {
                // "hellblau", "dunkelgruen", "babyrosa": Vorsilbe abtrennen
                if ( ! isset( $generic[ $t ] ) && ! isset( $alone[ $t ] ) && preg_match( '/^(hell|dunkel|baby|pastell)(.+)$/', $t, $m ) ) {
                    $mods[ $m[1] === 'dunkel' ? 'dark' : 'light' ] = true;
                    $t = $m[2];
                }
                if ( isset( $generic[ $t ] ) ) {
                    $gen = $generic[ $t ];
                } elseif ( isset( $alone[ $t ] ) ) {
                    $own = $alone[ $t ];
                } elseif ( isset( $shade[ $t ] ) ) {
                    $shade_key = $shade[ $t ];
                } elseif ( in_array( $t, $light, true ) ) {
                    $mods['light'] = true;
                } elseif ( in_array( $t, $dark, true ) ) {
                    $mods['dark'] = true;
                } elseif ( in_array( $t, $fluor, true ) ) {
                    $mods['fluor'] = true;
                } elseif ( in_array( $t, $melange, true ) ) {
                    $mods['melange'] = true;
                } elseif ( preg_match( '/(grau|blau|gruen|rot|gelb|rosa|braun|lila)$/', $t, $m ) ) {
                    $gen = $suffix[ $m[1] ];   // "anthrazitgrau", "mausgrau"
                }
            }
            if ( $own !== '' ) {
                $key = $own;
            } elseif ( $gen !== '' ) {
                $key = $shade_key !== '' ? $shade_key : $gen;
            } else {
                continue;   // kein Farbwort erkannt
            }
            $value = ml_configurator_color_css( $key );
            if ( $value === '' ) {
                continue;
            }
            $plain = strpos( $value, 'gradient' ) === false;   // Verläufe nicht mischen
            if ( $plain ) {
                if ( $mods['fluor'] ) {
                    $fl = array( 'gelb' => 'fluor-gelb', 'orange' => 'fluor-orange', 'gruen' => 'fluor-gruen', 'fuchsie' => 'fluor-fuchsie', 'rosa' => 'neonrosa', 'blau' => 'fluor-blau' );
                    if ( isset( $fl[ $key ] ) ) {
                        $value = ml_configurator_color_css( $fl[ $key ] );
                    }
                } elseif ( $mods['light'] ) {
                    $value = 'color-mix(in srgb, ' . $value . ' 55%, white)';
                } elseif ( $mods['dark'] ) {
                    $value = 'color-mix(in srgb, ' . $value . ' 65%, black)';
                }
                if ( $mods['melange'] && ! $mods['light'] && ! $mods['fluor'] ) {
                    $value = 'color-mix(in srgb, ' . $value . ' 70%, white)';
                }
            }
            $css[] = $value;
        }
        $css = array_values( array_unique( $css ) );
        if ( ! $css ) {
            return '';
        }
        if ( count( $css ) === 1 ) {
            return $css[0];
        }
        if ( count( $css ) === 2 ) {
            return 'linear-gradient(90deg, ' . $css[0] . ' 50%, ' . $css[1] . ' 50%)';
        }
        return 'linear-gradient(90deg, ' . $css[0] . ' 33.4%, ' . $css[1] . ' 33.4% 66.7%, ' . $css[2] . ' 66.7%)';
    }
}
add_filter( 'mlw_configurator_color_value', function ( $value, $option ) {
    if ( $value !== '' ) {
        return $value;
    }
    return ml_configurator_color_css( isset( $option['value'] ) ? $option['value'] : '', isset( $option['label'] ) ? $option['label'] : '' );
}, 10, 2 );

// Farbkreise im Variationsformular aller variablen Produkte (media-lab-woocommerce 2.41.0, Standard dort aus). Die Farbwerte kommen
// über den Filter des Konfigurators aus ml_configurator_color_css() oben, damit alle Lieferanten dieselbe Zuordnung nutzen.
add_filter( 'mlw_variation_swatches', '__return_true' );

// Größenmatrix statt Größen-Auswahlliste (media-lab-woocommerce 2.42.0, Standard dort aus): Menge je Größe der gewählten Farbe,
// Mengen aller Farben in einem Klick in die Anfrage. Gilt für variable Produkte mit genau Farbe und Größe als Variationsattribute;
// alle anderen behalten das normale Formular. Zum Abschalten diese Zeile entfernen.
add_filter( 'mlw_variation_size_matrix', '__return_true' );

// Farbmatrix (media-lab-woocommerce ab 2.44.0, Standard dort aus): Produkte mit nur einer Farbe als Variationsattribut (Werbemittel,
// vor allem Makito) zeigen alle Farben als Kacheln mit je einem Mengenfeld. Entscheidung Markus 04.12.2026 (Variante B).
add_filter( 'mlw_variation_color_matrix', '__return_true' );

/**
 * Konfigurator-Wizard (Makito) ausschalten, ohne Daten zu ändern (Entscheidung Markus 04.12.2026, Variante B).
 *
 * Der Wizard hängt am ACF-Feld is_configurable. Ist er aus, meldet get_field( 'is_configurable' ) im Frontend 0: Die Produkte zeigen
 * die normale Produktseite (Mengenfeld oder Farbmatrix, Staffel-Tab, Veredelung, "Zur Anfrage hinzufügen"). Die Felder in der
 * Datenbank bleiben unverändert, der Wizard-Code bleibt im Starter Kit (Tag wizard-stand-2026-12-04). Im Backend, in WP-CLI und im
 * Cron (Importe) gilt weiter der echte Wert.
 *
 * Standard: nur auf lokalen Entwicklungsseiten (Host endet auf .localdev). AUF DEM LIVE-SYSTEM BLEIBT DER WIZARD AN, bis Markus es
 * ausdrücklich freigibt; dann entweder den Filter auf true setzen oder die Bedingung in ml_sku_wizard_disabled() ändern:
 *   add_filter( 'ml_sku_wizard_disabled', '__return_true' );
 * Zurück zum Wizard: Filter auf false (oder die Zeile entfernen).
 */
function ml_sku_wizard_disabled(): bool {
    $host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
    $local = $host !== '' && substr( $host, -9 ) === '.localdev';
    return (bool) apply_filters( 'ml_sku_wizard_disabled', $local );
}

add_filter( 'acf/load_value/name=is_configurable', function ( $value ) {
    if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
        return $value;
    }
    return ml_sku_wizard_disabled() ? 0 : $value;
}, 20 );

// Mengenstaffel (Textil) und Veredelung rechnen mit der Gesamtmenge des Produkts (alle Farben und Größen), nicht je Eintrag
add_filter( 'mlw_wishlist_price_by_product_quantity', '__return_true' );


// ML-SUCHE-DATUM (23.10.2026): Live-Suche zeigt bei Produkten kein Datum (ein Erscheinungsdatum sagt bei Katalogprodukten nichts).
// Beiträge und Seiten behalten es, die Einstellung "Datum" in Agency Core (Suche / Live-Suche) bleibt unberührt. Leerer Text statt
// entferntem Feld, damit das JS nichts Undefiniertes ausgibt.
add_filter( 'media_lab_ajax_search_result', function ( $result, $post_id, $post_type ) {
    if ( $post_type === 'product' && is_array( $result ) ) {
        $result['date'] = '';
    }
    return $result;
}, 30, 3 );


// ML-SKU-DEBUG-SCHALTER (24.10.2026): Die Debug-Ausgaben von process_parent() und process_variation_via_import() schrieben bei jedem
// Import mehrere Zeilen pro Produkt ins Log (rund 84 % der letzten 20.000 Zeilen). Jetzt nur noch bei gesetzter Konstante, in der
// wp-config.php: define( 'ML_SKU_DEBUG', true );
if ( ! function_exists( 'ml_sku_debug' ) ) {
    function ml_sku_debug( $message ) {
        if ( defined( 'ML_SKU_DEBUG' ) && ML_SKU_DEBUG ) {
            error_log( $message );
        }
    }
}

// Farbfamilien (10/2026): Lieferantenfarben auf 17 Farbfamilien abbilden, siehe inc/farbfamilien.php
require_once __DIR__ . '/inc/farbfamilien.php';

// Größenfilter (11/2026): Lieferantengrößen auf normalisierte Werte in Gruppen abbilden, siehe inc/groessen.php
require_once __DIR__ . '/inc/groessen.php';
// Schreibweise der Konfektionsgrößen (12/2026): s -> S, xxl -> XXL (neue Begriffe automatisch, bestehende per wp ml-groessen-namen), siehe inc/groessen-namen.php
require_once __DIR__ . '/inc/groessen-namen.php';

// Kategorien (11/2026): Zielbaum mit 12 Hauptkategorien und Kollektionen, siehe inc/kategorien.php
require_once __DIR__ . '/inc/kategorien.php';

// Geschlechtsfilter (11/2026): Herren, Damen, Unisex, Kinder aus Titel, Kategorie, Größe und Beschreibung, siehe inc/geschlecht.php
require_once __DIR__ . '/inc/geschlecht.php';

// Konfigurator: Bildwechsel mit der Farbauswahl (11/2026), siehe inc/konfigurator-bilder.php
require_once __DIR__ . '/inc/konfigurator-bilder.php';

// Farbauswahl unter der Galerie (12/2026), siehe inc/farbe-links.php
require_once __DIR__ . '/inc/farbe-links.php';

// Einheitliche Preisanzeige (Summe statt Stückpreis) für alle Produkttypen (12/2026), siehe inc/preisanzeige.php
require_once __DIR__ . '/inc/preisanzeige.php';

// Kategorie-Filter im Shop und Gruppen in der Filterleiste (11/2026), siehe inc/kategorie-filter.php
require_once __DIR__ . '/inc/kategorie-filter.php';
