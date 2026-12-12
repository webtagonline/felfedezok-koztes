<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Beállítások: a köztes rendszer címe, a közös titkos kulcs és az oldal azonosítója.
 * WooCommerce > Felfedezők híd.
 */
class FZHID_Settings
{
    const OPTION = 'fzhid_settings';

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

        return [
            'endpoint' => esc_url_raw(rtrim(isset($input['endpoint']) ? trim($input['endpoint']) : '', '/')),
            'site'     => sanitize_text_field(isset($input['site']) ? $input['site'] : ''),
            'secret'   => ! empty($input['secret']) ? sanitize_text_field($input['secret']) : (isset($old['secret']) ? $old['secret'] : ''),
            'push'     => ! empty($input['push']) ? 1 : 0,
        ];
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
                Az oldalon semmit nem módosít.</p>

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
                            <p class="description">felfedezok.hu vagy explorersshop.hu – ugyanaz, mint a köztes rendszer .env fájljában.</p></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="fzhid_secret">Közös titkos kulcs</label></th>
                        <td>
                            <?php if (defined('FZHID_SECRET')) : ?>
                                <p>A kulcs a wp-config.php-ban van megadva (FZHID_SECRET).</p>
                            <?php else : ?>
                                <input type="password" class="regular-text" id="fzhid_secret" name="<?php echo esc_attr(self::OPTION); ?>[secret]" value="" autocomplete="new-password"
                                       placeholder="<?php echo empty($settings['secret']) ? 'nincs megadva' : 'meg van adva – üresen hagyva marad'; ?>">
                                <p class="description">Ugyanaz a kulcs kell a köztes rendszer .env fájljába (HID_FELFEDEZOK_SECRET / HID_EXPLORERSSHOP_SECRET).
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
                <?php submit_button('Mentés'); ?>
            </form>

            <h2>Állapot</h2>
            <p>Elküldésre váró értesítések: <strong><?php echo (int) count($queue); ?></strong>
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
