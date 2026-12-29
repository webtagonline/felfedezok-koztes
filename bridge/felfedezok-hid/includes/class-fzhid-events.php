<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Azonnali értesítés a köztes rendszernek: csak azt küldi el, hogy mi változott (pl. „order 1234”),
 * az adatot a köztes rendszer aláírt kéréssel kéri le. Ha a köztes rendszer nem érhető el, az értesítés
 * sorba kerül, és a WP-cron ötpercenként újrapróbálja. Az oldal betöltését nem lassítja.
 */
class FZHID_Events
{
    const CRON_HOOK = 'fzhid_flush_queue';
    const QUEUE_OPTION = 'fzhid_queue';
    const QUEUE_LIMIT = 2000;
    const PATH = '/api/hid/events';
    const ACCEPTS_OPTION = 'fzhid_accepts';

    /** @var array<string, array> */
    private static $pending = [];

    public static function boot()
    {
        add_action(self::CRON_HOOK, [__CLASS__, 'flush']);

        if (! FZHID_Settings::get('push')) {
            return;
        }

        // WooCommerce: rendelés és termék
        add_action('woocommerce_new_order', [__CLASS__, 'order'], 20);
        add_action('woocommerce_update_order', [__CLASS__, 'order'], 20);
        add_action('woocommerce_order_status_changed', [__CLASS__, 'order'], 20);
        add_action('woocommerce_order_refunded', [__CLASS__, 'order'], 20);
        add_action('woocommerce_payment_complete', [__CLASS__, 'order_paid'], 20);
        add_action('woocommerce_new_product', [__CLASS__, 'product'], 20);
        add_action('woocommerce_update_product', [__CLASS__, 'product'], 20);
        add_action('woocommerce_update_product_variation', [__CLASS__, 'variation'], 20);
        add_action('before_delete_post', [__CLASS__, 'deleted'], 20);

        // Résztvevői adatlap: a „Túráim” oldalon mentett űrlap (turaim_submit) a rendeles tábla egy sorát írja.
        add_action('init', [__CLASS__, 'watch_participant_form']);

        // Mailster
        add_action('mailster_add_subscriber', [__CLASS__, 'subscriber'], 20);
        add_action('mailster_update_subscriber', [__CLASS__, 'subscriber'], 20);
        add_action('mailster_unsubscribe', [__CLASS__, 'subscriber'], 20);
        add_action('mailster_finish_campaign', [__CLASS__, 'campaign'], 20);
        add_action('save_post_newsletter', [__CLASS__, 'campaign'], 20);

        add_action('shutdown', [__CLASS__, 'dispatch'], 100);
    }

    /* ---------- Események ---------- */

    public static function add($event, $id)
    {
        $id = (int) $id;
        if ($id <= 0 && $event !== 'ping') {
            return;
        }
        // Amiről a köztes rendszer ettől az oldaltól nem kér értesítést (pl. a bolt termékmentései), azt nem küldjük.
        $accepts = self::accepts();
        if ($accepts !== null && $event !== 'ping' && ! in_array($event, $accepts, true)) {
            return;
        }
        self::$pending[$event . ':' . $id] = ['event' => $event, 'id' => $id, 'at' => gmdate('c')];
    }

    /**
     * Mely értesítéseket kéri a köztes rendszer ettől az oldaltól: a válaszaiban küldi, itt megjegyezzük.
     * Amíg nem tudjuk (első kapcsolat előtt, régebbi köztes rendszer), null: mindenről szólunk.
     *
     * @return string[]|null
     */
    public static function accepts()
    {
        $accepts = get_option(self::ACCEPTS_OPTION, null);

        return is_array($accepts) && $accepts ? $accepts : null;
    }

    private static function remember_accepts($response)
    {
        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        if (! is_array($data) || ! isset($data['accepts']) || ! is_array($data['accepts'])) {
            return;
        }
        $accepts = array_values(array_unique(array_filter(array_map('strval', $data['accepts']))));
        if ($accepts && $accepts !== self::accepts()) {
            update_option(self::ACCEPTS_OPTION, $accepts, false);
        }
    }

    public static function order($order_id)
    {
        if (is_object($order_id) && method_exists($order_id, 'get_id')) {
            $order_id = $order_id->get_id();
        }
        if (get_post_type($order_id) === 'shop_order_refund') {
            $order_id = wp_get_post_parent_id($order_id);
        }
        self::add('order', $order_id);
    }

    /** Fizetés után a rendeles táblába új sorok kerülnek (10-es prioritás); ezért 20-on a rendelés résztvevőit is jelezzük. */
    public static function order_paid($order_id)
    {
        self::add('order', $order_id);
        self::add('participants_of_order', $order_id);
    }

    public static function product($product_id)
    {
        self::add('product', $product_id);
    }

    public static function variation($variation_id)
    {
        self::add('product', wp_get_post_parent_id($variation_id));
    }

    public static function deleted($post_id)
    {
        $type = get_post_type($post_id);
        if ($type === 'product') {
            self::add('product', $post_id);
        } elseif ($type === 'shop_order') {
            self::add('order', $post_id);
        }
    }

    public static function watch_participant_form()
    {
        if (empty($_POST['turaim_submit']) || empty($_POST['azon']) || ! is_user_logged_in()) {
            return;
        }
        // Az űrlapot a sablon dolgozza fel az oldal kirajzolásakor; a shutdownkor már a mentett sort kéri le a köztes rendszer.
        self::add('participant', absint($_POST['azon']));
    }

    public static function subscriber($subscriber_id)
    {
        self::add('subscriber', is_array($subscriber_id) ? reset($subscriber_id) : $subscriber_id);
    }

    public static function campaign($campaign_id)
    {
        if (wp_is_post_revision($campaign_id)) {
            return;
        }
        self::add('campaign', $campaign_id);
    }

    /* ---------- Küldés és sor ---------- */

    public static function dispatch()
    {
        if (! self::$pending) {
            return;
        }

        $queue = array_merge(get_option(self::QUEUE_OPTION, []), array_values(self::$pending));
        self::$pending = [];

        // Ugyanarra a tételre csak egyszer szólunk.
        $unique = [];
        foreach ($queue as $item) {
            $unique[$item['event'] . ':' . $item['id']] = $item;
        }
        $queue = array_slice(array_values($unique), -self::QUEUE_LIMIT);
        update_option(self::QUEUE_OPTION, $queue, false);

        // Ha a köztes rendszer az imént nem válaszolt (a pénztár helyellenőrzése jelezte), most nem próbálkozunk:
        // az értesítés a sorban marad, a WP-cron öt percen belül újraküldi.
        if (get_transient('fzhid_koztes_down')) {
            return;
        }

        // A látogató már megkapta az oldalt, ezután küldünk (PHP-FPM és LiteSpeed alatt is).
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }

        self::flush();
    }

    public static function flush()
    {
        $queue = get_option(self::QUEUE_OPTION, []);
        if (! $queue) {
            return;
        }

        foreach (array_chunk($queue, 100) as $chunk) {
            $result = self::send($chunk);
            if ($result !== true) {
                return; // A maradék a sorban marad, a cron újrapróbálja.
            }
            $queue = array_slice($queue, count($chunk));
            update_option(self::QUEUE_OPTION, $queue, false);
        }

        delete_option('fzhid_last_error');
    }

    /**
     * @return true|string true siker esetén, egyébként a hiba szövege
     */
    public static function send(array $events)
    {
        $endpoint = FZHID_Settings::get('endpoint');
        $secret = FZHID_Settings::get('secret');
        if (! $endpoint || ! $secret) {
            return 'Nincs megadva a köztes rendszer címe vagy a titkos kulcs.';
        }

        $body = wp_json_encode(['site' => FZHID_Settings::site(), 'events' => array_values($events)]);
        $timestamp = time();

        $response = wp_remote_post($endpoint . self::PATH, [
            // Rövid várakozás: ha a köztes rendszer nem érhető el, a sorból a cron küldi el később.
            'timeout' => 3,
            'headers' => [
                'Content-Type'     => 'application/json',
                'Accept'           => 'application/json',
                'X-Hid-Site'       => FZHID_Settings::site(),
                'X-Hid-Timestamp'  => (string) $timestamp,
                'X-Hid-Signature'  => FZHID_Signature::sign('POST', self::PATH, [], $timestamp, $body, $secret),
            ],
            'body'    => $body,
        ]);

        if (is_wp_error($response)) {
            $error = $response->get_error_message();
        } elseif (wp_remote_retrieve_response_code($response) >= 300) {
            $error = 'HTTP ' . wp_remote_retrieve_response_code($response) . ' ' . substr(wp_remote_retrieve_body($response), 0, 200);
        } else {
            self::remember_accepts($response);
            // Sikeres küldés után a korábbi hiba már nem érvényes: ne maradjon kint a beállítóoldalon.
            if (get_option('fzhid_last_error', '') !== '') {
                delete_option('fzhid_last_error');
            }

            return true;
        }

        update_option('fzhid_last_error', (function_exists('wp_date') ? wp_date('Y-m-d H:i') : gmdate('Y-m-d H:i')) . ' – ' . $error, false);

        return $error;
    }
}
