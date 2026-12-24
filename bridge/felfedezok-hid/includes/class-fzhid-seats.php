<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * „Szabad helyek lekérdezése rendeléskor” (külön kapcsolható).
 *
 * A megrendelés gomb megnyomásakor, még a rendelés létrejötte előtt megkérdezi a köztes rendszert, van-e elég hely
 * a kosárban lévő túrákon, és a fizetés idejére lefoglalja.
 *  - Van hely: a rendelés megkapja a foglalás azonosítóját (a köztes rendszer ebből tudja, melyik zárolás lett jelentkezés).
 *  - Nincs elég hely: a vevő hibaüzenetet kap, rendelés és fizetés nem indul.
 *  - Nincs kapcsolat (időtúllépés, hiba): a rendelés ÁTMEGY, megjegyzés kerül rá, és figyelmeztető e-mail megy az adminnak.
 *
 * Csak túrát tartalmazó kosárnál kérdez; más termékek rendelését nem lassítja és nem érinti.
 */
class FZHID_Seats
{
    const PATH = '/api/hid/seats/hold';
    const DOWN_TRANSIENT = 'fzhid_koztes_down';

    /** @var array|null Az aktuális kérésben végzett ellenőrzés eredménye. */
    private static $result = null;

    public static function boot()
    {
        if (! FZHID_Settings::enabled('stock_check')) {
            return;
        }

        // Hagyományos pénztár.
        add_action('woocommerce_after_checkout_validation', [__CLASS__, 'validate'], 50, 2);
        add_action('woocommerce_checkout_create_order', [__CLASS__, 'stamp'], 20, 1);
        add_action('woocommerce_checkout_order_processed', [__CLASS__, 'processed'], 20, 3);

        // Blokkos pénztár (Store API).
        add_action('woocommerce_store_api_checkout_update_order_from_request', [__CLASS__, 'validate_block'], 20, 1);
        add_action('woocommerce_store_api_checkout_order_processed', [__CLASS__, 'alert_if_unchecked'], 20, 1);
    }

    /* ---------- Melyik termék túra? ---------- */

    /**
     * Túra: a társoldalról fogadott termék, vagy amelyiknek a neve dátummal kezdődik („2027.08.27-09.01: …”),
     * ahogy a köztes rendszer is felismeri. A fzhid_is_tour_product szűrővel felülírható.
     *
     * @param WC_Product|int $product
     */
    public static function is_tour($product)
    {
        $product = is_object($product) ? $product : (function_exists('wc_get_product') ? wc_get_product((int) $product) : null);
        if (! $product) {
            return false;
        }
        if ($product->is_type('variation')) {
            $product = wc_get_product($product->get_parent_id());
            if (! $product) {
                return false;
            }
        }

        $is_tour = (bool) $product->get_meta('_fzhid_source_id')
            || (bool) preg_match('/^\s*(19|20)\d\d\.\s?\d{1,2}\./u', (string) $product->get_name());

        return (bool) apply_filters('fzhid_is_tour_product', $is_tour, $product);
    }

    /** A kosár túratételei abban az alakban, ahogy a köztes rendszer kéri. */
    private static function cart_items()
    {
        if (! function_exists('WC') || ! WC()->cart) {
            return [];
        }

        $items = [];
        foreach (WC()->cart->get_cart() as $cart_item) {
            $product = isset($cart_item['data']) ? $cart_item['data'] : null;
            if (! $product instanceof WC_Product || ! self::is_tour($product)) {
                continue;
            }

            $variation_id = isset($cart_item['variation_id']) ? (int) $cart_item['variation_id'] : 0;
            $parent = $variation_id ? wc_get_product((int) $cart_item['product_id']) : $product;

            $items[] = [
                'product_id'   => (int) $cart_item['product_id'],
                'variation_id' => $variation_id,
                'quantity'     => (int) $cart_item['quantity'],
                'name'         => $parent ? $parent->get_name() : $product->get_name(),
                // A változat felirata (pl. „Fizetési opciók: Előleg”): ebből látszik, foglal-e új helyet.
                'label'        => $variation_id ? wc_get_formatted_variation($product, true, false, false) : '',
                'payment_type' => $variation_id ? (string) $product->get_meta('_fzhid_payment_type') : '',
            ];
        }

        return $items;
    }

    /* ---------- Ellenőrzés ---------- */

    /**
     * @return array{state: string, token?: string, reason?: string, messages?: string[]}
     *               state: none (nincs túra a kosárban) | held | short | unchecked
     */
    private static function check()
    {
        $items = self::cart_items();
        if (! $items) {
            return ['state' => 'none'];
        }

        // Ha az imént nem válaszolt, egy percig nem várakoztatjuk vele a vevőket: a rendelés ellenőrzés nélkül megy át.
        if (get_transient(self::DOWN_TRANSIENT)) {
            return ['state' => 'unchecked', 'reason' => 'A köztes rendszer az előző próbálkozáskor nem válaszolt: ' . get_transient(self::DOWN_TRANSIENT)];
        }

        $response = FZHID_Client::post(self::PATH, [
            'session' => self::session_key(),
            'items'   => $items,
        ], (int) apply_filters('fzhid_seat_check_timeout', 3));

        if (! $response['ok'] || ! isset($response['data']['ok'])) {
            $reason = $response['error'] !== '' ? $response['error'] : 'Értelmezhetetlen válasz.';
            set_transient(self::DOWN_TRANSIENT, $reason, MINUTE_IN_SECONDS);

            return ['state' => 'unchecked', 'reason' => $reason];
        }

        if ($response['data']['ok']) {
            return ['state' => 'held', 'token' => isset($response['data']['token']) ? (string) $response['data']['token'] : ''];
        }

        $names = wp_list_pluck($items, 'name', 'product_id');
        $messages = [];
        foreach (isset($response['data']['items']) && is_array($response['data']['items']) ? $response['data']['items'] : [] as $line) {
            if (! empty($line['ok'])) {
                continue;
            }
            $product_id = isset($line['product_id']) ? (int) $line['product_id'] : 0;
            $messages[] = self::message(isset($names[$product_id]) ? $names[$product_id] : '', isset($line['free']) ? (int) $line['free'] : 0);
        }

        return ['state' => 'short', 'messages' => $messages ?: [self::message('', 0)]];
    }

    /** A vevőnek szóló üzenet az oldal nyelvén (magyar oldalon magyarul, egyébként angolul). */
    private static function message($name, $free)
    {
        $hungarian = strpos((string) get_locale(), 'hu') === 0;
        $name = wp_strip_all_tags((string) $name);

        if ($free <= 0) {
            $text = $hungarian
                ? ($name !== '' ? sprintf('Sajnáljuk, a(z) „%s” túra időközben betelt.', $name) : 'Sajnáljuk, a túra időközben betelt.')
                : ($name !== '' ? sprintf('Sorry, “%s” is now fully booked.', $name) : 'Sorry, this tour is now fully booked.');
        } else {
            $text = $hungarian
                ? sprintf('Sajnáljuk, a(z) „%s” túrán már csak %d szabad hely van. Kérjük, csökkentsd a létszámot.', $name, $free)
                : sprintf(_n('Sorry, only %2$d place is left on “%1$s”. Please reduce the number of participants.', 'Sorry, only %2$d places are left on “%1$s”. Please reduce the number of participants.', $free, 'felfedezok-hid'), $name, $free);
        }

        return (string) apply_filters('fzhid_seats_message', $text, $name, $free);
    }

    /** Ugyanannak a vevőnek az újabb próbálkozása (pl. sikertelen fizetés után) a korábbi foglalását váltja. */
    private static function session_key()
    {
        $customer = function_exists('WC') && WC()->session ? (string) WC()->session->get_customer_id() : '';

        return $customer !== '' ? substr(hash('sha256', $customer . '|' . wp_salt('nonce')), 0, 40) : '';
    }

    /* ---------- Hagyományos pénztár ---------- */

    public static function validate($data, $errors)
    {
        // Ha az űrlap amúgy is hibás, nem foglalunk helyet.
        if ($errors instanceof WP_Error && $errors->get_error_codes()) {
            return;
        }

        self::$result = self::check();

        if (self::$result['state'] === 'short' && $errors instanceof WP_Error) {
            foreach (self::$result['messages'] as $message) {
                $errors->add('fzhid_seats', esc_html($message));
            }
        }
    }

    /** A rendelés mentése előtt: a foglalás azonosítója, vagy a jelzés, hogy ellenőrzés nélkül ment át. */
    public static function stamp($order)
    {
        if (! $order instanceof WC_Order || ! is_array(self::$result)) {
            return;
        }

        self::apply_result($order, self::$result);
    }

    private static function apply_result(WC_Order $order, array $result)
    {
        if ($result['state'] === 'held') {
            $order->update_meta_data('_fzhid_hold', $result['token']);
            $order->delete_meta_data('_fzhid_unchecked');
        } elseif ($result['state'] === 'unchecked') {
            $order->update_meta_data('_fzhid_unchecked', $result['reason']);
            $order->delete_meta_data('_fzhid_hold');
        }
    }

    public static function processed($order_id, $posted_data = [], $order = null)
    {
        $order = $order instanceof WC_Order ? $order : wc_get_order($order_id);
        if ($order) {
            self::alert_if_unchecked($order);
        }
    }

    /* ---------- Blokkos pénztár ---------- */

    public static function validate_block($order)
    {
        if (! $order instanceof WC_Order) {
            return;
        }

        $result = self::check();

        if ($result['state'] === 'short') {
            $message = implode(' ', $result['messages']);
            if (class_exists('\Automattic\WooCommerce\StoreApi\Exceptions\RouteException')) {
                throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException('fzhid_seats', $message, 409);
            }
            throw new Exception($message);
        }

        self::apply_result($order, $result);
    }

    /* ---------- Figyelmeztetés ---------- */

    /** Ha a rendelés a köztes rendszer ellenőrzése nélkül ment át: megjegyzés a rendelésre és e-mail az adminnak (rendelésenként egyszer). */
    public static function alert_if_unchecked($order)
    {
        if (! $order instanceof WC_Order) {
            return;
        }

        $reason = (string) $order->get_meta('_fzhid_unchecked');
        if ($reason === '' || $order->get_meta('_fzhid_alerted')) {
            return;
        }

        $lines = [];
        foreach ($order->get_items() as $item) {
            if ($item instanceof WC_Order_Item_Product && self::is_tour($item->get_product_id())) {
                $lines[] = '  - ' . $item->get_name() . ' × ' . $item->get_quantity();
            }
        }

        $site = FZHID_Settings::site();
        $subject = sprintf('[%s] Rendelés a szabad helyek ellenőrzése nélkül: #%s', $site, $order->get_order_number());
        $body = implode("\n", [
            'A köztes rendszer nem volt elérhető, ezért az alábbi rendelés a szabad helyek ellenőrzése és lefoglalása nélkül ment át.',
            'A rendelés érvényes, de előfordulhat, hogy a túra közben betelt: kérjük, ellenőrizd a létszámot.',
            '',
            'Rendelés: #' . $order->get_order_number() . ' (' . $site . ')',
            'Időpont: ' . wp_date('Y. m. d. H:i'),
            'Túrák:',
            implode("\n", $lines ?: ['  (nincs túratétel)']),
            '',
            'A hiba oka: ' . $reason,
            '',
            'A rendelés: ' . admin_url('post.php?post=' . $order->get_id() . '&action=edit'),
            'A köztes rendszer: ' . (string) FZHID_Settings::get('endpoint', ''),
        ]);

        $sent = wp_mail(FZHID_Settings::alert_email(), $subject, $body);

        $order->add_order_note('Felfedezők híd: a köztes rendszer nem volt elérhető, a rendelés a szabad helyek ellenőrzése nélkül ment át'
            . ($sent ? ' (figyelmeztető e-mail elküldve: ' . FZHID_Settings::alert_email() . ').' : ' (a figyelmeztető e-mailt nem sikerült elküldeni).')
            . ' Ok: ' . $reason);
        $order->update_meta_data('_fzhid_alerted', time());
        $order->save();
    }
}
