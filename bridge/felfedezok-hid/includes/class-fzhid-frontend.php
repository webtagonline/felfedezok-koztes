<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * A társoldalról fogadott túrák megjelenítése a látogatóknak („Lefordított túrák fogadása” bekapcsolva):
 *  - a túra időpontja a cím alatt (a címben nincs dátum: külön mezőben van, és magától követi a társoldalt);
 *  - keresőcím és keresőleírás, ha az oldalon nincs keresőoptimalizáló bővítmény.
 * Csak a fogadott termékeken jelenik meg; a többi termék oldala változatlan.
 */
class FZHID_Frontend
{
    public static function boot()
    {
        add_shortcode('fzhid_tour_date', [__CLASS__, 'shortcode']);

        if (! FZHID_Settings::enabled('receive')) {
            return;
        }

        if (FZHID_Settings::get('show_date', 1)) {
            add_action('woocommerce_single_product_summary', [__CLASS__, 'single_date'], 6);
            add_action('woocommerce_after_shop_loop_item_title', [__CLASS__, 'loop_date'], 4);
        }

        if (! self::has_seo_plugin()) {
            add_filter('pre_get_document_title', [__CLASS__, 'document_title'], 20);
            add_action('wp_head', [__CLASS__, 'meta_description'], 2);
        }
    }

    /* ---------- Időpont ---------- */

    /** A túra időpontja az oldal nyelvén: „27 August – 1 September 2027”, „19–26 September 2027”. */
    public static function date_range($start, $end = '')
    {
        $from = strtotime((string) $start . ' 12:00:00');
        if (! $from) {
            return '';
        }
        $to = $end !== '' && $end !== null ? strtotime((string) $end . ' 12:00:00') : $from;
        $to = $to && $to > $from ? $to : $from;

        if (strpos((string) get_locale(), 'hu') === 0) {
            if ($to === $from) {
                return wp_date('Y. F j.', $from);
            }

            return wp_date('Y', $from) === wp_date('Y', $to)
                ? wp_date('Y. F j.', $from) . ' – ' . (wp_date('n', $from) === wp_date('n', $to) ? wp_date('j.', $to) : wp_date('F j.', $to))
                : wp_date('Y. F j.', $from) . ' – ' . wp_date('Y. F j.', $to);
        }

        if ($to === $from) {
            return wp_date('j F Y', $from);
        }
        if (wp_date('Y', $from) !== wp_date('Y', $to)) {
            return wp_date('j F Y', $from) . ' – ' . wp_date('j F Y', $to);
        }
        if (wp_date('n', $from) !== wp_date('n', $to)) {
            return wp_date('j F', $from) . ' – ' . wp_date('j F Y', $to);
        }

        return wp_date('j', $from) . '–' . wp_date('j F Y', $to);
    }

    private static function product_date($product_id)
    {
        $start = (string) get_post_meta($product_id, '_fzhid_start_date', true);

        return $start !== '' ? self::date_range($start, (string) get_post_meta($product_id, '_fzhid_end_date', true)) : '';
    }

    public static function single_date()
    {
        $date = self::product_date(get_the_ID());
        if ($date !== '') {
            echo '<p class="fzhid-tour-date" style="font-weight:600;margin:0 0 .75em">' . esc_html($date) . '</p>';
        }
    }

    public static function loop_date()
    {
        $date = self::product_date(get_the_ID());
        if ($date !== '') {
            echo '<span class="fzhid-tour-date" style="display:block;font-size:.9em">' . esc_html($date) . '</span>';
        }
    }

    /** [fzhid_tour_date] vagy [fzhid_tour_date id="123"]: az időpont bárhová betehető. */
    public static function shortcode($atts)
    {
        $atts = shortcode_atts(['id' => 0], $atts);

        return esc_html(self::product_date($atts['id'] ? absint($atts['id']) : get_the_ID()));
    }

    /* ---------- Keresőcím és -leírás ---------- */

    private static function has_seo_plugin()
    {
        return defined('WPSEO_VERSION') || class_exists('RankMath') || defined('SEOPRESS_VERSION') || defined('AIOSEO_VERSION');
    }

    public static function document_title($title)
    {
        if (function_exists('is_product') && is_product()) {
            $seo = (string) get_post_meta(get_queried_object_id(), '_fzhid_seo_title', true);
            if ($seo !== '') {
                return $seo . ' – ' . get_bloginfo('name');
            }
        }

        return $title;
    }

    public static function meta_description()
    {
        if (function_exists('is_product') && is_product()) {
            $seo = (string) get_post_meta(get_queried_object_id(), '_fzhid_seo_description', true);
            if ($seo !== '') {
                echo '<meta name="description" content="' . esc_attr($seo) . '">' . "\n";
            }
        }
    }
}
