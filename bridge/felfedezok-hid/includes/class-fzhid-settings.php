<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Beállítások: a köztes rendszer címe, a közös titkos kulcs, az oldal azonosítója és a külön kapcsolható funkciók.
 * WooCommerce > Felfedezők híd.
 */
class FZHID_Settings
{
    const OPTION = 'fzhid_settings';

    /**
     * Külön kapcsolható funkciók; alapból mind ki van kapcsolva (a bővítmény ekkor csak olvas és értesít).
     * A wp-config.php-ban is rögzíthetők: define('FZHID_STOCK_CHECK', false) – ez felülírja a beállítást.
     */
    const FEATURES = [
        'stock_check' => [
            'Szabad helyek lekérdezése rendeléskor',
            'A megrendelés gomb megnyomásakor megkérdezi a köztes rendszert, van-e még hely a túrán, és a fizetés idejére lefoglalja. Ha nincs elég hely, a vevő még fizetés előtt üzenetet kap. Ha a köztes rendszer nem érhető el, a rendelés átmegy, és figyelmeztető e-mail megy az alább megadott címre.',
        ],
        'stock_write' => [
            'Készlet módosítása a köztes rendszerből',
            'A köztes rendszer átírhatja a túratermékek készletét a közös szabad helyszámra (betelt túránál „elfogyott”). Más termékhez nem nyúl.',
        ],
        'translate' => [
            'Túrák továbbküldése fordításra',
            'A termék szerkesztőjében megjelenik a „Küldés fordításra” gomb: a köztes rendszer lefordítja a túrát, és vázlatként feltölti a társoldalra. Ha elkészült, itt jelenik meg a társoldali termék linkje.',
        ],
        'receive' => [
            'Lefordított túrák fogadása',
            'A köztes rendszer vázlatként, ár nélkül létrehozhatja ezen az oldalon a társoldal túráinak lefordított változatát (szöveg, képek, változatok). A szöveget és az árat utána itt szerkesztitek; a bővítmény a címhez, a leíráshoz és az árhoz többé nem nyúl.',
        ],
    ];

    public static function boot()
    {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_init', [__CLASS__, 'register']);
        add_action('admin_post_fzhid_test', [__CLASS__, 'handle_test']);
        add_action('admin_post_fzhid_flush', [__CLASS__, 'handle_flush']);
    }

    public static function get($key, $default = null)
    {
        $settings = get_option(self::OPTION, []);

        // A wp-config.php-ban megadott érték elsőbbséget kap (pl. FZHID_SECRET), így a titok adatbázison kívül is tartható.
        $constant = 'FZHID_' . strtoupper($key);
        if (defined($constant)) {
            return constant($constant);
        }

        return isset($settings[$key]) && $settings[$key] !== '' ? $settings[$key] : $default;
    }

    /** Be van-e kapcsolva egy külön kapcsolható funkció (stock_check, stock_write, translate, receive). */
    public static function enabled($feature)
    {
        return isset(self::FEATURES[$feature]) && (bool) self::get($feature);
    }

    /** A társoldal címe (a magyar oldalon az angol, az angolon a magyar), a végén perjel nélkül. */
    public static function partner()
    {
        return rtrim((string) self::get('partner', ''), '/');
    }

    /** Ide megy a figyelmeztetés, ha egy rendelés a köztes rendszer ellenőrzése nélkül ment át. */
    public static function alert_email()
    {
        $email = (string) self::get('alert_email', '');

        return is_email($email) ? $email : (string) get_option('admin_email');
    }

    public static function site()
    {
        return self::get('site', wp_parse_url(home_url(), PHP_URL_HOST));
    }

    public static function ensure_secret()
    {
        $settings = get_option(self::OPTION, []);
        if (empty($settings['secret'])) {
            $settings['secret'] = wp_generate_password(64, false, false);
            update_option(self::OPTION, $settings, false);
        }
    }

    public static function menu()
    {
        $parent = class_exists('WooCommerce') ? 'woocommerce' : 'options-general.php';
        add_submenu_page($parent, 'Felfedezők híd', 'Felfedezők híd', 'manage_woocommerce', 'fzhid', [__CLASS__, 'page']);
    }

    public static function register()
    {
        register_setting('fzhid', self::OPTION, [
            'type'              => 'array',
            'sanitize_callback' => [__CLASS__, 'sanitize'],
        ]);
    }

    public static function sanitize($input)
    {
        $old = get_option(self::OPTION, []);

        $clean = [
            'endpoint'    => esc_url_raw(rtrim(isset($input['endpoint']) ? trim($input['endpoint']) : '', '/')),
            'site'        => sanitize_text_field(isset($input['site']) ? $input['site'] : ''),
            'secret'      => ! empty($input['secret']) ? sanitize_text_field($input['secret']) : (isset($old['secret']) ? $old['secret'] : ''),
            'push'        => ! empty($input['push']) ? 1 : 0,
            'partner'     => esc_url_raw(rtrim(isset($input['partner']) ? trim($input['partner']) : '', '/')),
            'alert_email' => isset($input['alert_email']) && is_email(trim($input['alert_email'])) ? sanitize_email(trim($input['alert_email'])) : '',
            'category'    => sanitize_title(isset($input['category']) ? $input['category'] : ''),
            'show_date'   => ! empty($input['show_date']) ? 1 : 0,
        ];

        foreach (array_keys(self::FEATURES) as $feature) {
            $clean[$feature] = ! empty($input[$feature]) ? 1 : 0;
        }

        return $clean;
    }

    public static function page()
    {
        if (! current_user_can('manage_woocommerce')) {
            return;
        }

        $settings = get_option(self::OPTION, []);
        $queue = get_option('fzhid_queue', []);
        $last_error = get_option('fzhid_last_error', '');
        $notice = isset($_GET['fzhid_notice']) ? sanitize_text_field(wp_unslash($_GET['fzhid_notice'])) : '';
        ?>
        <div class="wrap">
            <h1>Felfedezők híd</h1>
            <p>A bővítmény a köztes rendszer felé ad adatot: a köztes rendszer aláírt kérésekkel olvassa a túrákat, rendeléseket,
                résztvevői adatlapokat, vásárlókat és a Mailster-adatokat, a bővítmény pedig minden változásnál azonnal szól neki.
                Alapból az oldalon semmit nem módosít; a lenti <a href="#fzhid-funkciok">funkciók</a> külön kapcsolhatók.</p>

            <?php if ($notice) : ?>
                <div class="notice notice-info"><p><?php echo esc_html($notice); ?></p></div>
            <?php endif; ?>

            <form method="post" action="options.php">
                <?php settings_fields('fzhid'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="fzhid_endpoint">A köztes rendszer címe</label></th>
                        <td><input type="url" class="regular-text" id="fzhid_endpoint" name="<?php echo esc_attr(self::OPTION); ?>[endpoint]"
                                   value="<?php echo esc_attr(isset($settings['endpoint']) ? $settings['endpoint'] : ''); ?>"
                                   placeholder="https://kikoto.felfedezok.hu"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="fzhid_site">Az oldal azonosítója</label></th>
                        <td><input type="text" class="regular-text" id="fzhid_site" name="<?php echo esc_attr(self::OPTION); ?>[site]"
                                   value="<?php echo esc_attr(isset($settings['site']) ? $settings['site'] : ''); ?>"
                                   placeholder="<?php echo esc_attr(wp_parse_url(home_url(), PHP_URL_HOST)); ?>">
                            <p class="description">felfedezok.hu, explorersshop.hu vagy explorerskayaking.com – ugyanaz, mint a köztes rendszer .env fájljában.</p></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="fzhid_secret">Közös titkos kulcs</label></th>
                        <td>
                            <?php if (defined('FZHID_SECRET')) : ?>
                                <p>A kulcs a wp-config.php-ban van megadva (FZHID_SECRET).</p>
                            <?php else : ?>
                                <input type="password" class="regular-text" id="fzhid_secret" name="<?php echo esc_attr(self::OPTION); ?>[secret]" value="" autocomplete="new-password"
                                       placeholder="<?php echo empty($settings['secret']) ? 'nincs megadva' : 'meg van adva – üresen hagyva marad'; ?>">
                                <p class="description">Ugyanaz a kulcs kell a köztes rendszer .env fájljába (HID_FELFEDEZOK_SECRET / HID_EXPLORERSSHOP_SECRET / HID_EXPLORERSKAYAKING_SECRET).
                                    Aktiváláskor véletlen kulcs készül; a köztes rendszerbe a szerveren, a wp-config.php-ból vagy innen újra megadva kerül át.</p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Azonnali értesítés</th>
                        <td><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[push]" value="1" <?php checked(! empty($settings['push'])); ?>>
                                Változáskor szóljon a köztes rendszernek</label>
                            <p class="description">Kikapcsolva is működik az összekötés, csak lassabban: a köztes rendszer negyedóránként maga kérdez rá a változásokra.</p></td>
                    </tr>
                </table>

                <h2 id="fzhid-funkciok">Funkciók</h2>
                <p>Mindegyik külön be- és kikapcsolható; kikapcsolva a bővítmény azt a részt egyáltalán nem futtatja.</p>
                <table class="form-table" role="presentation">
                    <?php foreach (self::FEATURES as $feature => $text) : $locked = defined('FZHID_' . strtoupper($feature)); ?>
                        <tr>
                            <th scope="row"><?php echo esc_html($text[0]); ?></th>
                            <td><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[<?php echo esc_attr($feature); ?>]" value="1"
                                        <?php checked(self::enabled($feature)); ?> <?php disabled($locked); ?>> Bekapcsolva</label>
                                <?php if ($locked) : ?><input type="hidden" name="<?php echo esc_attr(self::OPTION); ?>[<?php echo esc_attr($feature); ?>]" value="<?php echo ! empty($settings[$feature]) ? 1 : 0; ?>">
                                    <em>(a wp-config.php rögzíti)</em><?php endif; ?>
                                <p class="description"><?php echo esc_html($text[1]); ?></p></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr>
                        <th scope="row"><label for="fzhid_alert_email">Figyelmeztető e-mail címe</label></th>
                        <td><input type="email" class="regular-text" id="fzhid_alert_email" name="<?php echo esc_attr(self::OPTION); ?>[alert_email]"
                                   value="<?php echo esc_attr(isset($settings['alert_email']) ? $settings['alert_email'] : ''); ?>"
                                   placeholder="<?php echo esc_attr(get_option('admin_email')); ?>">
                            <p class="description">Ide megy a levél, ha egy rendelés a köztes rendszer elérhetetlensége miatt a szabad helyek ellenőrzése nélkül ment át. Üresen az oldal admin címe.</p></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="fzhid_partner">A társoldal címe</label></th>
                        <td><input type="url" class="regular-text" id="fzhid_partner" name="<?php echo esc_attr(self::OPTION); ?>[partner]"
                                   value="<?php echo esc_attr(isset($settings['partner']) ? $settings['partner'] : ''); ?>"
                                   placeholder="https://explorerskayaking.com">
                            <p class="description">A magyar oldalon az angol oldal címe, az angol oldalon a magyaré. A termékek közötti linkek és az átvett képek csak erről a címről fogadhatók el.</p></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="fzhid_category">Fogadott túrák kategóriája</label></th>
                        <td><input type="text" class="regular-text" id="fzhid_category" name="<?php echo esc_attr(self::OPTION); ?>[category]"
                                   value="<?php echo esc_attr(isset($settings['category']) ? $settings['category'] : ''); ?>" placeholder="trip">
                            <p class="description">Csak a „Lefordított túrák fogadása” funkcióhoz: a létrehozott termék ebbe a termékkategóriába kerül (a kategória keresőbarát neve). Üresen kategória nélkül jön létre.</p></td>
                    </tr>
                    <tr>
                        <th scope="row">Túra dátuma a termékoldalon</th>
                        <td><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[show_date]" value="1" <?php checked(! isset($settings['show_date']) || ! empty($settings['show_date'])); ?>>
                                A fogadott túrák időpontja jelenjen meg a cím alatt</label>
                            <p class="description">A fogadott túrák címében nincs dátum: az időpont külön mezőben van, és magától követi a társoldalt.</p></td>
                    </tr>
                </table>
                <?php submit_button('Mentés'); ?>
            </form>

            <h2>Állapot</h2>
            <p>Elküldésre váró értesítések: <strong><?php echo (int) count($queue); ?></strong>
                <?php $accepts = FZHID_Events::accepts(); if ($accepts) : ?><br>A köztes rendszer ettől az oldaltól ezekről kér értesítést:
                <code><?php echo esc_html(implode(', ', $accepts)); ?></code><?php endif; ?>
                <?php if ($last_error) : ?><br>Utolsó hiba: <code><?php echo esc_html($last_error); ?></code><?php endif; ?></p>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;margin-right:8px">
                <input type="hidden" name="action" value="fzhid_test">
                <?php wp_nonce_field('fzhid_test'); ?>
                <?php submit_button('Kapcsolat tesztelése', 'secondary', 'submit', false); ?>
            </form>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block">
                <input type="hidden" name="action" value="fzhid_flush">
                <?php wp_nonce_field('fzhid_flush'); ?>
                <?php submit_button('Várakozó értesítések elküldése most', 'secondary', 'submit', false); ?>
            </form>
        </div>
        <?php
    }

    public static function handle_test()
    {
        if (! current_user_can('manage_woocommerce') || ! check_admin_referer('fzhid_test')) {
            wp_die('Nincs jogosultság.');
        }

        $result = FZHID_Events::send([['event' => 'ping', 'id' => 0, 'at' => gmdate('c')]]);
        $message = $result === true ? 'A köztes rendszer válaszolt, az összekötés működik.' : 'Sikertelen: ' . $result;

        wp_safe_redirect(add_query_arg('fzhid_notice', rawurlencode($message), admin_url('admin.php?page=fzhid')));
        exit;
    }

    public static function handle_flush()
    {
        if (! current_user_can('manage_woocommerce') || ! check_admin_referer('fzhid_flush')) {
            wp_die('Nincs jogosultság.');
        }

        FZHID_Events::flush();
        $left = count(get_option('fzhid_queue', []));

        wp_safe_redirect(add_query_arg('fzhid_notice', rawurlencode('Elküldve. Várakozik még: ' . $left), admin_url('admin.php?page=fzhid')));
        exit;
    }
}
