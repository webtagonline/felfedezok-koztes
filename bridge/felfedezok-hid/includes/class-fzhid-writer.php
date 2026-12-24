<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Amit a köztes rendszer az oldalon módosíthat – mindegyik csak a hozzá tartozó, külön kapcsolható funkcióval él:
 *
 *  - upsert_product („Lefordított túrák fogadása”): a társoldal túrájának lefordított változata, VÁZLATKÉNT és ár nélkül.
 *    Létrehozás után a címhez, a leíráshoz és az árhoz csak megerősített újrafordítás nyúl; a dátum, a képek és a
 *    készlet maguktól követik a társoldalt.
 *  - set_stock („Készlet módosítása”): a túratermék készlete a közös szabad helyszámra áll.
 *  - set_link („Túrák továbbküldése fordításra”): a társoldali termék linkje és a fordítás állapota a termékre kerül.
 */
class FZHID_Writer
{
    const IMAGES_HOOK = 'fzhid_import_images';

    public static function boot()
    {
        add_action(self::IMAGES_HOOK, [__CLASS__, 'import_images'], 10, 1);
    }

    private static function disabled($feature)
    {
        return new WP_Error(
            'fzhid_disabled',
            'Ez a funkció ezen az oldalon ki van kapcsolva: „' . FZHID_Settings::FEATURES[$feature][0] . '” (WooCommerce > Felfedezők híd).',
            ['status' => 403]
        );
    }

    /* ---------- Lefordított túra fogadása ---------- */

    public static function upsert_product(array $data)
    {
        if (! FZHID_Settings::enabled('receive')) {
            return self::disabled('receive');
        }
        if (! function_exists('wc_get_product')) {
            return new WP_Error('fzhid_no_woocommerce', 'A WooCommerce nincs bekapcsolva.', ['status' => 503]);
        }

        $source = isset($data['source']) && is_array($data['source']) ? $data['source'] : [];
        $source_id = isset($source['product_id']) ? (int) $source['product_id'] : 0;
        $source_site = isset($source['site']) ? sanitize_text_field($source['site']) : '';
        if ($source_id <= 0 || $source_site === '') {
            return new WP_Error('fzhid_bad_request', 'Hiányzik a forrástermék azonosítója.', ['status' => 422]);
        }

        $mode = isset($data['mode']) && in_array($data['mode'], ['create', 'retranslate', 'sync'], true) ? $data['mode'] : 'sync';
        $content = isset($data['content']) && is_array($data['content']) ? $data['content'] : [];
        $product = self::find_by_source($source_site, $source_id);
        $created = false;

        if (! $product) {
            if ($mode === 'sync' || empty($content['title'])) {
                return new WP_Error('fzhid_not_found', 'A túra lefordított változata nincs meg ezen az oldalon (törölték?). Küldd újra fordításra.', ['status' => 404]);
            }

            $variable = ! empty($data['variations']) && ! empty($data['attributes']);
            $product = $variable ? new WC_Product_Variable() : new WC_Product_Simple();
            $product->set_status('draft');
            $product->set_slug(sanitize_title(! empty($content['slug']) ? $content['slug'] : $content['title']));
            $created = true;
            $mode = 'create';
        }

        // Szöveg: csak létrehozáskor és megerősített újrafordításkor (az itt szerkesztett szöveget a frissítés nem bántja).
        if ($mode !== 'sync') {
            $product->set_name(sanitize_text_field($content['title']));
            $product->set_description(wp_kses_post(isset($content['description']) ? $content['description'] : ''));
            $product->set_short_description(wp_kses_post(isset($content['short_description']) ? $content['short_description'] : ''));

            $seo_title = sanitize_text_field(isset($content['seo_title']) ? $content['seo_title'] : '');
            $seo_description = sanitize_text_field(isset($content['seo_description']) ? $content['seo_description'] : '');
            $product->update_meta_data('_fzhid_seo_title', $seo_title);
            $product->update_meta_data('_fzhid_seo_description', $seo_description);
            // Ha van keresőoptimalizáló bővítmény, annak a mezőibe is bekerül (ott szerkeszthető tovább).
            if (defined('WPSEO_VERSION')) {
                $product->update_meta_data('_yoast_wpseo_title', $seo_title);
                $product->update_meta_data('_yoast_wpseo_metadesc', $seo_description);
            }
            if (class_exists('RankMath')) {
                $product->update_meta_data('rank_math_title', $seo_title);
                $product->update_meta_data('rank_math_description', $seo_description);
            }
        }

        // Forrás, dátum, jelzők: mindig frissül.
        $product->update_meta_data('_fzhid_source_site', $source_site);
        $product->update_meta_data('_fzhid_source_id', $source_id);
        $product->update_meta_data('_fzhid_source', [
            'site'     => $source_site,
            'id'       => $source_id,
            'name'     => sanitize_text_field(isset($source['name']) ? $source['name'] : ''),
            'edit_url' => self::partner_url(isset($source['edit_url']) ? $source['edit_url'] : '', $source_site),
            'view_url' => self::partner_url(isset($source['view_url']) ? $source['view_url'] : '', $source_site),
        ]);

        $tour = isset($data['tour']) && is_array($data['tour']) ? $data['tour'] : [];
        foreach (['start_date', 'end_date'] as $key) {
            $value = isset($tour[$key]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $tour[$key]) ? $tour[$key] : '';
            $product->update_meta_data('_fzhid_' . $key, $value);
        }
        $product->update_meta_data('_fzhid_level', sanitize_key(isset($tour['level']) ? $tour['level'] : ''));
        $product->update_meta_data('_fzhid_source_changed', ! empty($data['source_changed']) ? 1 : 0);
        if ($mode !== 'sync') {
            $product->update_meta_data('_fzhid_translated_at', time());
        }

        if ($created) {
            $category = get_term_by('slug', (string) FZHID_Settings::get('category', ''), 'product_cat');
            if ($category && ! is_wp_error($category)) {
                $product->set_category_ids([(int) $category->term_id]);
            }
        }

        $product_id = $product->save();

        if ($mode !== 'sync' && $product->is_type('variable') && ! empty($data['attributes']) && ! empty($data['variations'])) {
            self::apply_variations($product, (array) $data['attributes'], (array) $data['variations']);
        }

        // Képek: a letöltés a háttérben megy (egyenként több másodperc), a válasz nem várja meg.
        $pending = 0;
        if (isset($data['images']) && is_array($data['images'])) {
            $pending = self::queue_images($product_id, $data['images']);
        }

        if (array_key_exists('stock', $data) && $data['stock'] !== null && FZHID_Settings::enabled('stock_write')) {
            self::apply_stock($product_id, (int) $data['stock'], []);
        }

        $product = wc_get_product($product_id);

        return [
            'id'             => $product_id,
            'created'        => $created,
            'mode'           => $mode,
            'status'         => $product->get_status(),
            'edit_url'       => admin_url('post.php?post=' . $product_id . '&action=edit'),
            'view_url'       => get_permalink($product_id),
            'images_pending' => $pending,
        ];
    }

    /** A társoldal termékének itteni változata (a kukában lévő nem számít). */
    public static function find_by_source($site, $source_id)
    {
        $ids = get_posts([
            'post_type'      => 'product',
            'post_status'    => ['publish', 'draft', 'pending', 'private', 'future'],
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'orderby'        => 'ID',
            'order'          => 'ASC',
            'no_found_rows'  => true,
            'meta_query'     => [
                ['key' => '_fzhid_source_id', 'value' => (int) $source_id],
                ['key' => '_fzhid_source_site', 'value' => (string) $site],
            ],
        ]);

        return $ids ? wc_get_product((int) $ids[0]) : null;
    }

    /**
     * A változatok (pl. Deposit / Full tour fee) létrehozása vagy – újrafordításnál – a felirataik frissítése.
     * Az árhoz nem nyúl: az új változat ár nélkül jön létre, a meglévő ára megmarad.
     */
    private static function apply_variations(WC_Product $product, array $attributes, array $variations)
    {
        $objects = [];
        $keys = [];
        foreach (array_values($attributes) as $i => $attribute) {
            $name = sanitize_text_field(isset($attribute['name']) ? $attribute['name'] : '');
            $name = $name !== '' ? $name : 'Options';
            $options = array_values(array_unique(array_filter(array_map('sanitize_text_field', isset($attribute['options']) ? (array) $attribute['options'] : []), 'strlen')));

            $object = new WC_Product_Attribute();
            $object->set_id(0);
            $object->set_name($name);
            $object->set_options($options);
            $object->set_position($i);
            $object->set_visible(true);
            $object->set_variation(true);

            $objects[] = $object;
            $keys[$i] = sanitize_title($name);
        }
        $product->set_attributes($objects);
        $product->save();

        $existing = [];
        foreach ($product->get_children() as $child_id) {
            $source_variation = (int) get_post_meta($child_id, '_fzhid_source_variation', true);
            if ($source_variation) {
                $existing[$source_variation] = $child_id;
            }
        }

        foreach ($variations as $order => $row) {
            $source_variation = isset($row['source_id']) ? (int) $row['source_id'] : 0;
            if ($source_variation <= 0) {
                continue;
            }

            $is_new = ! isset($existing[$source_variation]);
            $variation = $is_new ? new WC_Product_Variation() : wc_get_product($existing[$source_variation]);
            if (! $variation) {
                continue;
            }

            $values = [];
            foreach ($keys as $i => $key) {
                $values[$key] = sanitize_text_field(isset($row['options'][$i]) ? (string) $row['options'][$i] : '');
            }

            $variation->set_parent_id($product->get_id());
            $variation->set_attributes($values);
            if ($is_new) {
                $variation->set_status('publish');
                $variation->set_menu_order((int) $order);
                $variation->set_manage_stock(false);
                $variation->set_stock_status('instock');
            }
            $type = isset($row['payment_type']) && in_array($row['payment_type'], ['eloleg', 'reszlet', 'teljes'], true) ? $row['payment_type'] : 'teljes';
            $variation->update_meta_data('_fzhid_source_variation', $source_variation);
            $variation->update_meta_data('_fzhid_payment_type', $type);
            $variation->save();
        }

        WC_Product_Variable::sync($product->get_id());
        wc_delete_product_transients($product->get_id());
    }

    /* ---------- Képek ---------- */

    /**
     * A kért képlista rögzítése és a háttérletöltés ütemezése. Csak akkor dolgozik, ha a lista változott
     * (így az itt kézzel átrendezett galériát a változatlan forrás nem írja felül).
     *
     * @return int ennyi kép vár még letöltésre
     */
    private static function queue_images($product_id, array $images)
    {
        $wanted = [];
        foreach ($images as $image) {
            $url = isset($image['url']) ? esc_url_raw($image['url']) : '';
            if ($url === '') {
                continue;
            }
            $wanted[] = [
                'url'      => $url,
                'alt'      => sanitize_text_field(isset($image['alt']) ? $image['alt'] : ''),
                'featured' => ! empty($image['featured']),
            ];
        }

        $hash = md5(wp_json_encode(wp_list_pluck($wanted, 'url')));
        if ($hash === get_post_meta($product_id, '_fzhid_images_hash', true)) {
            return 0;
        }

        update_post_meta($product_id, '_fzhid_images', $wanted);
        update_post_meta($product_id, '_fzhid_images_hash', $hash);
        update_post_meta($product_id, '_fzhid_images_pending', count($wanted));
        self::schedule_images($product_id);

        return count($wanted);
    }

    private static function schedule_images($product_id)
    {
        if (function_exists('as_schedule_single_action')) {
            if (! as_next_scheduled_action(self::IMAGES_HOOK, [(int) $product_id], 'fzhid')) {
                as_schedule_single_action(time(), self::IMAGES_HOOK, [(int) $product_id], 'fzhid');
            }
        } elseif (! wp_next_scheduled(self::IMAGES_HOOK, [(int) $product_id])) {
            wp_schedule_single_event(time(), self::IMAGES_HOOK, [(int) $product_id]);
        }
    }

    /** Háttérfeladat: a hiányzó képek letöltése a társoldalról a médiatárba, majd a kiemelt kép és a galéria beállítása. */
    public static function import_images($product_id)
    {
        $product_id = (int) $product_id;
        $product = function_exists('wc_get_product') ? wc_get_product($product_id) : null;
        $wanted = get_post_meta($product_id, '_fzhid_images', true);
        if (! $product || ! is_array($wanted)) {
            return;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $site = (string) $product->get_meta('_fzhid_source_site');
        $started = time();
        $budget = (int) apply_filters('fzhid_image_import_seconds', 20);
        $featured = 0;
        $gallery = [];
        $pending = 0;

        foreach ($wanted as $image) {
            $attachment_id = self::attachment_for($image['url']);

            if (! $attachment_id) {
                if (time() - $started >= $budget) {
                    $pending++;
                    continue;
                }
                if (! self::partner_url($image['url'], $site)) {
                    continue; // Csak a társoldalról fogad el képet.
                }

                $attachment_id = media_sideload_image($image['url'], $product_id, $image['alt'] !== '' ? $image['alt'] : null, 'id');
                if (is_wp_error($attachment_id)) {
                    update_post_meta($product_id, '_fzhid_images_error', $attachment_id->get_error_message());
                    continue;
                }
                update_post_meta($attachment_id, '_fzhid_source_url', $image['url']);
            }

            if ($image['alt'] !== '' && get_post_meta($attachment_id, '_wp_attachment_image_alt', true) === '') {
                update_post_meta($attachment_id, '_wp_attachment_image_alt', $image['alt']);
            }

            if (! empty($image['featured']) && ! $featured) {
                $featured = (int) $attachment_id;
            } else {
                $gallery[] = (int) $attachment_id;
            }
        }

        if (! $featured && $gallery) {
            $featured = array_shift($gallery);
        }

        if ($featured) {
            $product->set_image_id($featured);
        }
        $product->set_gallery_image_ids(array_values(array_unique($gallery)));
        $product->save();

        update_post_meta($product_id, '_fzhid_images_pending', $pending);
        if ($pending > 0) {
            self::schedule_images($product_id);
        }
    }

    private static function attachment_for($url)
    {
        $ids = get_posts([
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_query'     => [['key' => '_fzhid_source_url', 'value' => (string) $url]],
        ]);

        return $ids ? (int) $ids[0] : 0;
    }

    /**
     * Csak a társoldalra mutató cím fogadható el (link a szerkesztőben, letöltendő kép): a beállított társoldal
     * vagy a kérésben megnevezett forrásoldal gépneve. Minden más címre üres választ ad.
     */
    public static function partner_url($url, $site = '')
    {
        $url = esc_url_raw((string) $url);
        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        if ($url === '' || $host === '') {
            return '';
        }

        $allowed = [];
        foreach ([FZHID_Settings::partner(), $site] as $candidate) {
            $candidate = strtolower(trim((string) $candidate));
            if ($candidate === '') {
                continue;
            }
            $candidate_host = strpos($candidate, '://') !== false ? (string) wp_parse_url($candidate, PHP_URL_HOST) : preg_replace('/[:\/].*$/', '', $candidate);
            if ($candidate_host !== '') {
                $allowed[] = $candidate_host;
                $allowed[] = 'www.' . $candidate_host;
                $allowed[] = preg_replace('/^www\./', '', $candidate_host);
            }
        }

        return in_array($host, $allowed, true) ? $url : '';
    }

    /* ---------- Készlet ---------- */

    public static function set_stock(array $data)
    {
        if (! FZHID_Settings::enabled('stock_write')) {
            return self::disabled('stock_write');
        }
        if (! function_exists('wc_get_product')) {
            return new WP_Error('fzhid_no_woocommerce', 'A WooCommerce nincs bekapcsolva.', ['status' => 503]);
        }

        $results = [];
        foreach (isset($data['items']) && is_array($data['items']) ? array_slice($data['items'], 0, 200) : [] as $item) {
            $product_id = isset($item['product_id']) ? (int) $item['product_id'] : 0;
            if ($product_id <= 0 || ! isset($item['stock']) || ! is_numeric($item['stock'])) {
                continue;
            }
            $skip = isset($item['skip_variations']) && is_array($item['skip_variations']) ? array_map('intval', $item['skip_variations']) : [];
            $results[] = ['product_id' => $product_id, 'result' => self::apply_stock($product_id, max(0, (int) $item['stock']), $skip)];
        }

        return ['ok' => true, 'items' => $results];
    }

    /**
     * A szabad helyek száma a terméken. Ahol a webshop darabszámot kezel (terméken vagy változaton), ott a darabszámot
     * állítja; ahol nem, ott csak azt, hogy kapható-e. A további részletek változatai (2., 3. részlet) nem foglalnak
     * helyet, ezért betelt túránál is megvehetők maradnak.
     *
     * @return string updated | unchanged | missing | not_tour
     */
    private static function apply_stock($product_id, $stock, array $skip_variations)
    {
        $product = wc_get_product($product_id);
        if (! $product || $product->is_type('variation')) {
            return 'missing';
        }
        if (! FZHID_Seats::is_tour($product)) {
            return 'not_tour'; // Csak túratermékhez nyúl, akkor is, ha a köztes rendszer mást kérne.
        }

        $changed = false;
        if ((string) $product->get_meta('_fzhid_free') !== (string) $stock) {
            $product->update_meta_data('_fzhid_free', $stock);
            $changed = true;
        }

        $targets = [];
        if ($product->is_type('variable') && ! $product->get_manage_stock()) {
            foreach ($product->get_children() as $child_id) {
                $variation = wc_get_product($child_id);
                if (! $variation || in_array((int) $child_id, $skip_variations, true) || $variation->get_meta('_fzhid_payment_type') === 'reszlet') {
                    continue;
                }
                $targets[] = $variation;
            }
        } else {
            $targets[] = $product;
        }

        foreach ($targets as $target) {
            if ($target->get_manage_stock() === true) {
                if ((int) $target->get_stock_quantity() !== $stock) {
                    $target->set_stock_quantity($stock);
                    $changed = true;
                }
            } else {
                $status = $stock > 0 ? 'instock' : 'outofstock';
                if ($target->get_stock_status() !== $status) {
                    $target->set_stock_status($status);
                    $changed = true;
                }
            }
            if ($target->get_id() !== $product->get_id() && $target->get_changes()) {
                $target->save();
            }
        }

        if ($changed) {
            $product->save();
            if ($product->is_type('variable')) {
                WC_Product_Variable::sync($product->get_id());
            }
        }

        return $changed ? 'updated' : 'unchanged';
    }

    /* ---------- A társoldali termék linkje ---------- */

    public static function set_link(array $data)
    {
        if (! FZHID_Settings::enabled('translate')) {
            return self::disabled('translate');
        }

        $product_id = isset($data['product_id']) ? (int) $data['product_id'] : 0;
        $target = isset($data['target']) && is_array($data['target']) ? $data['target'] : [];
        if ($product_id <= 0 || get_post_type($product_id) !== 'product') {
            return new WP_Error('fzhid_not_found', 'Nincs ilyen termék.', ['status' => 404]);
        }

        $site = sanitize_text_field(isset($target['site']) ? $target['site'] : '');
        $warnings = [];
        foreach (isset($target['warnings']) && is_array($target['warnings']) ? array_slice($target['warnings'], 0, 10) : [] as $warning) {
            $warnings[] = sanitize_text_field((string) $warning);
        }

        $previous = get_post_meta($product_id, '_fzhid_target', true);
        $previous = is_array($previous) ? $previous : [];

        update_post_meta($product_id, '_fzhid_target', array_merge($previous, [
            'site'           => $site,
            'product_id'     => isset($target['product_id']) ? (int) $target['product_id'] : 0,
            'status'         => sanitize_key(isset($target['status']) ? $target['status'] : ''),
            'remote_status'  => sanitize_key(isset($target['remote_status']) ? $target['remote_status'] : ''),
            'label'          => sanitize_text_field(isset($target['label']) ? $target['label'] : ''),
            'edit_url'       => self::partner_url(isset($target['edit_url']) ? $target['edit_url'] : '', $site),
            'view_url'       => self::partner_url(isset($target['view_url']) ? $target['view_url'] : '', $site),
            'error'          => sanitize_text_field(isset($target['error']) ? (string) $target['error'] : ''),
            'warnings'       => $warnings,
            'source_changed' => ! empty($target['source_changed']) ? 1 : 0,
            'translated_at'  => sanitize_text_field(isset($target['translated_at']) ? (string) $target['translated_at'] : ''),
            'updated'        => time(),
        ]));

        return ['ok' => true, 'product_id' => $product_id];
    }
}
