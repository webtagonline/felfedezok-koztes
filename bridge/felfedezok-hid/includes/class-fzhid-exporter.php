<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Az adatok egységes alakja, ahogy a köztes rendszer kapja. Csak olvas; az oldalon semmit nem változtat
 * (az írás külön osztályban van: FZHID_Writer, és csak bekapcsolt funkcióval él).
 * Minden lista oldalakra bontva jön: data, page, per_page, total, total_pages, server_time.
 */
class FZHID_Exporter
{
    const MAX_PER_PAGE = 200;

    /* ---------- Segédek ---------- */

    private static function per_page($value, $default = 100)
    {
        $value = (int) $value ?: $default;

        return max(1, min(self::MAX_PER_PAGE, $value));
    }

    private static function date($value)
    {
        if (! $value) {
            return null;
        }
        if ($value instanceof WC_DateTime || $value instanceof DateTimeInterface) {
            return $value->format('c');
        }
        if (is_numeric($value)) {
            return gmdate('c', (int) $value);
        }

        $ts = strtotime($value);

        return $ts ? gmdate('c', $ts) : null;
    }

    private static function page_result(array $data, $page, $per_page, $total)
    {
        return [
            'data'        => $data,
            'page'        => (int) $page,
            'per_page'    => (int) $per_page,
            'total'       => (int) $total,
            'total_pages' => (int) ($per_page ? ceil($total / $per_page) : 0),
            'server_time' => gmdate('c'),
        ];
    }

    private static function terms($post_id, $taxonomy)
    {
        $terms = get_the_terms($post_id, $taxonomy);
        if (! $terms || is_wp_error($terms)) {
            return [];
        }

        return array_values(array_map(static function ($term) {
            return ['id' => (int) $term->term_id, 'name' => $term->name, 'slug' => $term->slug, 'parent' => (int) $term->parent];
        }, $terms));
    }

    /* ---------- Állapot ---------- */

    public static function status()
    {
        global $wpdb;

        return [
            'site'          => FZHID_Settings::site(),
            'plugin'        => FZHID_VERSION,
            'wordpress'     => get_bloginfo('version'),
            'woocommerce'   => defined('WC_VERSION') ? WC_VERSION : null,
            'mailster'      => self::has_mailster(),
            'rendeles'      => self::has_rendeles(),
            'rendeles_rows' => self::has_rendeles() ? (int) $wpdb->get_var('SELECT COUNT(*) FROM rendeles') : 0,
            'timezone'      => wp_timezone_string(),
            'server_time'   => gmdate('c'),
        ];
    }

    /* ---------- Termékek (túrák és minden más termék) ---------- */

    public static function products(array $args)
    {
        if (! function_exists('wc_get_products')) {
            return self::page_result([], 1, 1, 0);
        }

        $page = max(1, (int) ($args['page'] ?? 1));
        $per_page = self::per_page($args['per_page'] ?? 100);

        $query = [
            'status'   => ['publish', 'private', 'draft', 'pending', 'future'],
            'type'     => ['simple', 'variable', 'grouped', 'external'],
            'limit'    => $per_page,
            'page'     => $page,
            'paginate' => true,
            'orderby'  => 'modified',
            'order'    => 'ASC',
        ];
        if (! empty($args['modified_after'])) {
            $query['date_modified'] = '>' . (int) $args['modified_after'];
        }
        if (! empty($args['ids'])) {
            $query['include'] = array_map('intval', explode(',', $args['ids']));
        }

        $result = wc_get_products($query);
        $data = array_map([__CLASS__, 'product'], $result->products);

        return self::page_result($data, $page, $per_page, $result->total);
    }

    public static function product(WC_Product $product)
    {
        $variations = [];
        if ($product->is_type('variable')) {
            foreach ($product->get_children() as $child_id) {
                $variation = wc_get_product($child_id);
                if (! $variation) {
                    continue;
                }
                $variations[] = [
                    'id'             => $variation->get_id(),
                    'attributes'     => $variation->get_attributes(),
                    'label'          => wc_get_formatted_variation($variation, true, false, false),
                    'price'          => $variation->get_price(),
                    'regular_price'  => $variation->get_regular_price(),
                    // Csak akkor szám, ha a változat maga kezeli a készletét (nem a terméktől örökli).
                    'stock_quantity' => $variation->get_manage_stock() === true ? $variation->get_stock_quantity() : null,
                    'stock_status'   => $variation->get_stock_status(),
                    'status'         => $variation->get_status(),
                    // A társoldalra feltöltött változat típusa (eloleg / reszlet / teljes); a saját termékeknél üres.
                    'payment_type'   => (string) $variation->get_meta('_fzhid_payment_type'),
                ];
            }
        }

        return [
            'id'             => $product->get_id(),
            'name'           => $product->get_name(),
            'slug'           => $product->get_slug(),
            'status'         => $product->get_status(),
            'type'           => $product->get_type(),
            'permalink'      => get_permalink($product->get_id()),
            'sku'            => $product->get_sku(),
            'price'          => $product->get_price(),
            'regular_price'  => $product->get_regular_price(),
            'manage_stock'   => $product->get_manage_stock(),
            'stock_quantity' => $product->get_stock_quantity(),
            'stock_status'   => $product->get_stock_status(),
            'categories'     => self::terms($product->get_id(), 'product_cat'),
            'tags'           => self::terms($product->get_id(), 'product_tag'),
            'image'          => wp_get_attachment_image_url($product->get_image_id(), 'medium') ?: null,
            'date_created'   => self::date($product->get_date_created()),
            'date_modified'  => self::date($product->get_date_modified()),
            'variations'     => $variations,
            // Lenyomatok: a köztes rendszer ebből látja, hogy a szöveg vagy a képek változtak-e (a készlet nem számít bele).
            'text_hash'      => self::text_hash($product),
            'content_hash'   => md5(self::text_hash($product) . '|' . $product->get_image_id() . '|' . implode(',', $product->get_gallery_image_ids())),
            // Ha ez a termék a társoldal túrájának lefordított változata: a forrása.
            'source'         => $product->get_meta('_fzhid_source_id') ? [
                'site'       => (string) $product->get_meta('_fzhid_source_site'),
                'product_id' => (int) $product->get_meta('_fzhid_source_id'),
            ] : null,
        ];
    }

    private static function text_hash(WC_Product $product)
    {
        return md5($product->get_name() . '|' . $product->get_description() . '|' . $product->get_short_description());
    }

    /**
     * Egy termék minden adata a fordításhoz: leírások, képek (teljes méretű címmel), a változatokat adó jellemzők
     * és a keresőoptimalizáló bővítmény címe / leírása.
     */
    public static function product_full($product_id)
    {
        $product = function_exists('wc_get_product') ? wc_get_product((int) $product_id) : null;
        if (! $product || $product->is_type('variation')) {
            return new WP_Error('fzhid_not_found', 'Nincs ilyen termék.', ['status' => 404]);
        }

        $data = self::product($product);
        $data['description'] = $product->get_description();
        $data['short_description'] = $product->get_short_description();
        $data['edit_url'] = admin_url('post.php?post=' . $product->get_id() . '&action=edit');

        // A változatokat adó jellemzők, olvasható nevekkel (a változat „attributes” mezője ezek kulcsaira hivatkozik).
        $attributes = [];
        foreach ($product->get_attributes() as $attribute) {
            if (! $attribute instanceof WC_Product_Attribute || ! $attribute->get_variation()) {
                continue;
            }

            $options = [];
            if ($attribute->is_taxonomy()) {
                foreach ($attribute->get_terms() ?: [] as $term) {
                    $options[] = ['key' => $term->slug, 'label' => $term->name];
                }
            } else {
                foreach ($attribute->get_options() as $option) {
                    $options[] = ['key' => (string) $option, 'label' => (string) $option];
                }
            }

            $attributes[] = [
                'key'     => sanitize_title($attribute->get_name()),
                'name'    => wc_attribute_label($attribute->get_name(), $product),
                'options' => $options,
            ];
        }
        $data['attributes'] = $attributes;

        $images = [];
        $image_ids = array_values(array_unique(array_filter(array_merge([(int) $product->get_image_id()], array_map('intval', $product->get_gallery_image_ids())))));
        foreach ($image_ids as $image_id) {
            $url = wp_get_attachment_url($image_id);
            if (! $url) {
                continue;
            }
            $images[] = [
                'id'       => $image_id,
                'url'      => $url,
                'alt'      => (string) get_post_meta($image_id, '_wp_attachment_image_alt', true),
                'featured' => $image_id === (int) $product->get_image_id(),
            ];
        }
        $data['images'] = $images;

        $id = $product->get_id();
        $data['seo'] = [
            'title'       => (string) (get_post_meta($id, '_yoast_wpseo_title', true) ?: get_post_meta($id, 'rank_math_title', true)),
            'description' => (string) (get_post_meta($id, '_yoast_wpseo_metadesc', true) ?: get_post_meta($id, 'rank_math_description', true)),
        ];

        return $data;
    }

    /* ---------- Rendelések ---------- */

    public static function orders(array $args)
    {
        if (! function_exists('wc_get_orders')) {
            return self::page_result([], 1, 1, 0);
        }

        $page = max(1, (int) ($args['page'] ?? 1));
        $per_page = self::per_page($args['per_page'] ?? 50);

        // Megadott rendelések (értesítés után): egyenként, így a HPOS-tárolással is működik.
        if (! empty($args['ids'])) {
            $orders = array_filter(array_map('wc_get_order', array_slice(array_map('intval', explode(',', $args['ids'])), 0, self::MAX_PER_PAGE)));
            $orders = array_filter($orders, static function ($order) {
                return $order instanceof WC_Order && ! $order instanceof WC_Order_Refund;
            });

            return self::page_result(array_values(array_map([__CLASS__, 'order'], $orders)), 1, $per_page, count($orders));
        }

        $query = [
            'type'     => 'shop_order',
            'status'   => array_keys(wc_get_order_statuses()),
            'limit'    => $per_page,
            'page'     => $page,
            'paginate' => true,
            'orderby'  => 'modified',
            'order'    => 'ASC',
        ];
        if (! empty($args['modified_after'])) {
            $query['date_modified'] = '>' . (int) $args['modified_after'];
        }
        $result = wc_get_orders($query);
        $data = array_map([__CLASS__, 'order'], $result->orders);

        return self::page_result($data, $page, $per_page, $result->total);
    }

    public static function order(WC_Order $order)
    {
        $items = [];
        foreach ($order->get_items() as $item_id => $item) {
            if (! $item instanceof WC_Order_Item_Product) {
                continue;
            }

            // A változat jellemzői (pl. „Ezek közül a fizetési opciók közül választhatsz: Előleg”), olvasható formában.
            $attributes = [];
            foreach ($item->get_formatted_meta_data('_', true) as $meta) {
                $attributes[wp_strip_all_tags($meta->display_key)] = wp_strip_all_tags($meta->display_value);
            }

            $items[] = [
                'id'           => (int) $item_id,
                'product_id'   => (int) $item->get_product_id(),
                'variation_id' => (int) $item->get_variation_id(),
                // A társoldalra feltöltött változat típusa (eloleg / reszlet / teljes); a saját termékeknél üres.
                'payment_type' => $item->get_variation_id() ? (string) get_post_meta($item->get_variation_id(), '_fzhid_payment_type', true) : '',
                'name'         => $item->get_name(),
                'quantity'     => (int) $item->get_quantity(),
                'subtotal'     => (float) $item->get_subtotal(),
                'total'        => (float) $item->get_total(),
                'total_tax'    => (float) $item->get_total_tax(),
                'attributes'   => $attributes,
            ];
        }

        $refunds = [];
        foreach ($order->get_refunds() as $refund) {
            $refunds[] = [
                'id'     => (int) $refund->get_id(),
                'amount' => (float) $refund->get_amount(),
                'reason' => $refund->get_reason(),
                'date'   => self::date($refund->get_date_created()),
            ];
        }

        // A számlázó bővítmény (Billingo) adatai: minden „billingo” nevű meta, ahogy van.
        $invoice_meta = [];
        foreach ($order->get_meta_data() as $meta) {
            $data = $meta->get_data();
            if (stripos($data['key'], 'billingo') !== false && is_scalar($data['value'])) {
                $invoice_meta[$data['key']] = (string) $data['value'];
            }
        }

        return [
            'id'                   => $order->get_id(),
            'number'               => $order->get_order_number(),
            'status'               => $order->get_status(),
            'currency'             => $order->get_currency(),
            'total'                => (float) $order->get_total(),
            'total_refunded'       => (float) $order->get_total_refunded(),
            'discount_total'       => (float) $order->get_discount_total(),
            'payment_method'       => $order->get_payment_method(),
            'payment_method_title' => $order->get_payment_method_title(),
            'transaction_id'       => $order->get_transaction_id(),
            'customer_id'          => (int) $order->get_customer_id(),
            'customer_note'        => $order->get_customer_note(),
            'created_via'          => $order->get_created_via(),
            'date_created'         => self::date($order->get_date_created()),
            'date_modified'        => self::date($order->get_date_modified()),
            'date_paid'            => self::date($order->get_date_paid()),
            'date_completed'       => self::date($order->get_date_completed()),
            'billing'              => [
                'first_name' => $order->get_billing_first_name(),
                'last_name'  => $order->get_billing_last_name(),
                'company'    => $order->get_billing_company(),
                'email'      => $order->get_billing_email(),
                'phone'      => $order->get_billing_phone(),
                'postcode'   => $order->get_billing_postcode(),
                'city'       => $order->get_billing_city(),
                'address_1'  => $order->get_billing_address_1(),
                'country'    => $order->get_billing_country(),
            ],
            'coupons'              => array_values($order->get_coupon_codes()),
            // A rendelésben használt kuponok mostani állapota, és a rendelésből generált kuponok (Smart Coupons).
            'used_coupons'         => array_values(array_filter(array_map([__CLASS__, 'coupon_state'], $order->get_coupon_codes()))),
            'generated_coupons'    => self::generated_coupons($order),
            // Közös helykezelés: a pénztárban kapott zárolás azonosítója, vagy az, hogy ellenőrzés nélkül ment át.
            'hid_hold'             => (string) $order->get_meta('_fzhid_hold'),
            'hid_unchecked'        => (bool) $order->get_meta('_fzhid_unchecked'),
            'items'                => $items,
            'refunds'              => $refunds,
            'invoice_meta'         => $invoice_meta,
        ];
    }

    /* ---------- Kuponok (Smart Coupons: ajándékutalvány, bérletalkalom) ---------- */

    private static function coupon_code($code)
    {
        return function_exists('wc_format_coupon_code') ? (string) wc_format_coupon_code((string) $code) : strtolower(trim((string) $code));
    }

    /** A kupon mostani állapota a webshopban; ha már nincs meg (törölték), csak ennyit jelez. */
    public static function coupon_state($code)
    {
        $code = self::coupon_code($code);
        if ($code === '' || ! function_exists('wc_get_coupon_id_by_code')) {
            return null;
        }

        $id = (int) wc_get_coupon_id_by_code($code);
        if (! $id) {
            return ['code' => $code, 'exists' => false];
        }

        $coupon = new WC_Coupon($id);

        return [
            'code'          => $code,
            'exists'        => true,
            'discount_type' => (string) $coupon->get_discount_type(),
            'balance'       => (float) $coupon->get_amount(),
            'usage_limit'   => (int) $coupon->get_usage_limit(),
            'usage_count'   => (int) $coupon->get_usage_count(),
            'date_expires'  => self::date($coupon->get_date_expires()),
        ];
    }

    /** A megadott rendelésből generált kuponok azonosítói (a Smart Coupons a kuponon jelöli a rendelést). */
    private static function generated_coupon_ids($order_id)
    {
        global $wpdb;

        return array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
            "SELECT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = 'generated_from_order_id' AND pm.meta_value = %s AND p.post_type = 'shop_coupon'",
            (string) (int) $order_id
        )));
    }

    /**
     * A rendelésből a Smart Coupons által generált kuponok: a kód, a vásárláskori érték, a címzett és a kupon
     * mostani állapota. A köztes rendszer ebből mutatja a vevőnél az utalványt, és hogy beváltották-e.
     */
    private static function generated_coupons(WC_Order $order)
    {
        $rows = [];

        // A rendelésen tárolt lista: itt van meg a vásárláskori érték és a címzett.
        $details = $order->get_meta('sc_coupon_receiver_details');
        foreach (is_array($details) ? $details : [] as $detail) {
            if (! is_array($detail) || empty($detail['code'])) {
                continue;
            }
            $rows[self::coupon_code($detail['code'])] = [
                'amount' => isset($detail['amount']) && is_numeric($detail['amount']) ? (float) $detail['amount'] : null,
                'email'  => isset($detail['email']) ? (string) $detail['email'] : '',
            ];
        }

        // Ami a listából hiányzik, de a kuponon ez a rendelés áll.
        foreach (self::generated_coupon_ids($order->get_id()) as $coupon_id) {
            $code = self::coupon_code(function_exists('wc_get_coupon_code_by_id') ? wc_get_coupon_code_by_id($coupon_id) : get_the_title($coupon_id));
            if ($code !== '' && ! isset($rows[$code])) {
                $rows[$code] = ['amount' => null, 'email' => ''];
            }
        }

        $coupons = [];
        foreach ($rows as $code => $row) {
            $state = self::coupon_state($code);
            if (! $state) {
                continue;
            }
            if ($row['amount'] === null) {
                $row['amount'] = isset($state['balance']) ? $state['balance'] : 0.0;
            }
            $coupons[] = $state + ['amount' => (float) $row['amount'], 'email' => $row['email']];
        }

        return $coupons;
    }

    /** Azok a rendelések, amelyekből kupon keletkezett (a korábbi utalványok egyszeri átvételéhez). */
    public static function coupon_orders()
    {
        global $wpdb;

        $ids = (array) $wpdb->get_col(
            "SELECT DISTINCT pm.meta_value FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = 'generated_from_order_id' AND p.post_type = 'shop_coupon'"
        );
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        sort($ids);

        return ['ids' => $ids, 'total' => count($ids)];
    }

    /* ---------- Résztvevői adatlapok (rendeles tábla) ---------- */

    public static function has_rendeles()
    {
        global $wpdb;
        static $exists = null;
        if ($exists === null) {
            $exists = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', 'rendeles'));
        }

        return $exists;
    }

    public static function participants(array $args)
    {
        global $wpdb;

        $per_page = max(1, min(500, (int) ($args['per_page'] ?? 200)));
        if (! self::has_rendeles()) {
            return self::page_result([], 1, $per_page, 0);
        }

        $where = ['1=1'];
        $params = [];

        if (! empty($args['ids'])) {
            $ids = array_filter(array_map('intval', explode(',', $args['ids'])));
            $where[] = 'id IN (' . implode(',', $ids ?: [0]) . ')';
        }
        if (! empty($args['order_ids'])) {
            $ids = array_filter(array_map('intval', explode(',', $args['order_ids'])));
            $where[] = 'rendelesszam IN (' . implode(',', $ids ?: [0]) . ')';
        }
        if (isset($args['after_id']) && $args['after_id'] !== '') {
            $where[] = 'id > %d';
            $params[] = (int) $args['after_id'];
        }

        $sql = 'SELECT * FROM rendeles WHERE ' . implode(' AND ', $where) . ' ORDER BY id ASC LIMIT ' . (int) $per_page;
        $rows = $params ? $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A) : $wpdb->get_results($sql, ARRAY_A);

        $total = (int) $wpdb->get_var('SELECT COUNT(*) FROM rendeles');
        $last_id = $rows ? (int) end($rows)['id'] : null;

        $result = self::page_result($rows ?: [], 1, $per_page, $total);
        $result['last_id'] = $last_id;
        $result['has_more'] = count($rows) === $per_page;

        return $result;
    }

    /* ---------- Vásárlók ---------- */

    public static function customers(array $args)
    {
        $page = max(1, (int) ($args['page'] ?? 1));
        $per_page = self::per_page($args['per_page'] ?? 200);

        $query = new WP_User_Query([
            'role__in'    => ['customer', 'subscriber'],
            'number'      => $per_page,
            'paged'       => $page,
            'orderby'     => 'ID',
            'order'       => 'ASC',
            'count_total' => true,
        ]);

        $data = [];
        foreach ($query->get_results() as $user) {
            $data[] = [
                'id'         => (int) $user->ID,
                'email'      => $user->user_email,
                'first_name' => get_user_meta($user->ID, 'billing_first_name', true) ?: $user->first_name,
                'last_name'  => get_user_meta($user->ID, 'billing_last_name', true) ?: $user->last_name,
                'phone'      => get_user_meta($user->ID, 'billing_phone', true),
                'registered' => self::date($user->user_registered),
                'roles'      => array_values($user->roles),
            ];
        }

        return self::page_result($data, $page, $per_page, $query->get_total());
    }

    /* ---------- Mailster ---------- */

    public static function has_mailster()
    {
        global $wpdb;

        return function_exists('mailster') || (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->prefix . 'mailster_subscribers'));
    }

    public static function mailster_lists()
    {
        global $wpdb;
        if (! self::has_mailster()) {
            return self::page_result([], 1, 1, 0);
        }

        $rows = $wpdb->get_results(
            "SELECT l.ID AS id, l.parent_id, l.name, l.slug, l.description, l.added, l.updated,
                    (SELECT COUNT(*) FROM {$wpdb->prefix}mailster_lists_subscribers ls
                       JOIN {$wpdb->prefix}mailster_subscribers s ON s.ID = ls.subscriber_id AND s.status = 1
                      WHERE ls.list_id = l.ID) AS subscribers
               FROM {$wpdb->prefix}mailster_lists l ORDER BY l.ID",
            ARRAY_A
        );

        foreach ($rows as &$row) {
            $row['added'] = self::date((int) $row['added']);
            $row['updated'] = self::date((int) $row['updated']);
        }

        return self::page_result($rows, 1, count($rows), count($rows));
    }

    public static function mailster_subscribers(array $args)
    {
        global $wpdb;
        if (! self::has_mailster()) {
            return self::page_result([], 1, 1, 0);
        }

        $per_page = max(1, min(500, (int) ($args['per_page'] ?? 500)));
        $after_id = (int) ($args['after_id'] ?? 0);
        $since = (int) ($args['modified_after'] ?? 0);

        $id_filter = '';
        if (! empty($args['ids'])) {
            $ids = array_filter(array_map('intval', explode(',', $args['ids'])));
            $id_filter = ' AND ID IN (' . implode(',', $ids ?: [0]) . ')';
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT ID AS id, email, wp_id, status, added, updated, signup, confirm
               FROM {$wpdb->prefix}mailster_subscribers
              WHERE ID > %d AND GREATEST(updated, added) >= %d{$id_filter}
              ORDER BY ID ASC LIMIT %d",
            $after_id,
            $since,
            $per_page
        ), ARRAY_A);

        if ($rows) {
            $ids = implode(',', array_map('intval', wp_list_pluck($rows, 'id')));

            $fields = [];
            foreach ($wpdb->get_results("SELECT subscriber_id, meta_key, meta_value FROM {$wpdb->prefix}mailster_subscriber_fields WHERE subscriber_id IN ($ids)", ARRAY_A) as $f) {
                $fields[$f['subscriber_id']][$f['meta_key']] = $f['meta_value'];
            }

            $lists = [];
            foreach ($wpdb->get_results("SELECT subscriber_id, list_id FROM {$wpdb->prefix}mailster_lists_subscribers WHERE subscriber_id IN ($ids)", ARRAY_A) as $l) {
                $lists[$l['subscriber_id']][] = (int) $l['list_id'];
            }

            foreach ($rows as &$row) {
                $row['id'] = (int) $row['id'];
                $row['status'] = (int) $row['status'];
                $row['wp_id'] = (int) $row['wp_id'];
                $row['fields'] = isset($fields[$row['id']]) ? $fields[$row['id']] : [];
                $row['lists'] = isset($lists[$row['id']]) ? $lists[$row['id']] : [];
                foreach (['added', 'updated', 'signup', 'confirm'] as $key) {
                    $row[$key] = $row[$key] ? self::date((int) $row[$key]) : null;
                }
            }
        }

        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}mailster_subscribers");
        $result = self::page_result($rows ?: [], 1, $per_page, $total);
        $result['last_id'] = $rows ? end($rows)['id'] : null;
        $result['has_more'] = count($rows) === $per_page;

        return $result;
    }

    public static function mailster_campaigns(array $args)
    {
        if (! self::has_mailster()) {
            return self::page_result([], 1, 1, 0);
        }

        $page = max(1, (int) ($args['page'] ?? 1));
        $per_page = self::per_page($args['per_page'] ?? 50);

        $query = new WP_Query([
            'post_type'      => 'newsletter',
            'post_status'    => 'any',
            'posts_per_page' => $per_page,
            'paged'          => $page,
            'orderby'        => 'modified',
            'order'          => 'ASC',
            'post__in'       => ! empty($args['ids']) ? array_map('intval', explode(',', $args['ids'])) : [],
            'date_query'     => ! empty($args['modified_after'])
                ? [['column' => 'post_modified_gmt', 'after' => gmdate('Y-m-d H:i:s', (int) $args['modified_after'])]]
                : [],
        ]);

        $campaigns = function_exists('mailster') ? mailster('campaigns') : null;
        $stat = static function ($method, $id) use ($campaigns) {
            return $campaigns && method_exists($campaigns, $method) ? (int) $campaigns->{$method}($id) : null;
        };

        $data = [];
        foreach ($query->posts as $post) {
            $meta = $campaigns && method_exists($campaigns, 'meta') ? (array) $campaigns->meta($post->ID) : [];
            $data[] = [
                'id'            => (int) $post->ID,
                'title'         => $post->post_title,
                'status'        => $post->post_status,
                'subject'       => isset($meta['subject']) ? $meta['subject'] : get_post_meta($post->ID, '_mailster_subject', true),
                'lists'         => isset($meta['lists']) ? array_map('intval', (array) $meta['lists']) : [],
                'timestamp'     => isset($meta['timestamp']) && $meta['timestamp'] ? self::date((int) $meta['timestamp']) : null,
                'finished'      => isset($meta['finished']) && $meta['finished'] ? self::date((int) $meta['finished']) : null,
                'date_modified' => self::date($post->post_modified_gmt . ' UTC'),
                'stats'         => [
                    'sent'         => $stat('get_sent', $post->ID),
                    'opens'        => $stat('get_opens', $post->ID),
                    'clicks'       => $stat('get_clicks', $post->ID),
                    'unsubscribes' => $stat('get_unsubscribes', $post->ID),
                    'bounces'      => $stat('get_bounces', $post->ID),
                ],
                'url'           => get_permalink($post->ID),
            ];
        }

        return self::page_result($data, $page, $per_page, (int) $query->found_posts);
    }
}
