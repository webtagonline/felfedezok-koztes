<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * A termék szerkesztőjének doboza és a terméklista kiegészítései.
 *
 *  - „Angol változat” („Túrák továbbküldése fordításra” bekapcsolva): „Küldés fordításra” gomb; ha elkészült,
 *    a társoldali termék szerkesztője és oldala egy kattintással, új ablakban nyílik.
 *  - „Eredeti túra” (a társoldalról fogadott terméken): link vissza a forrástermék szerkesztőjére és oldalára.
 *
 * A gomb a köztes rendszernek szól; a fordítás ott készül, a link onnan érkezik vissza (FZHID_Writer::set_link).
 */
class FZHID_Admin
{
    const PATH = '/api/hid/translate';
    const NONCE = 'fzhid_translate';

    public static function boot()
    {
        if (! is_admin()) {
            return;
        }

        add_action('add_meta_boxes_product', [__CLASS__, 'boxes']);
        add_filter('display_post_states', [__CLASS__, 'states'], 10, 2);

        if (FZHID_Settings::enabled('translate')) {
            add_action('wp_ajax_fzhid_translate', [__CLASS__, 'ajax_translate']);
            add_action('wp_ajax_fzhid_translate_status', [__CLASS__, 'ajax_status']);
            add_filter('bulk_actions-edit-product', [__CLASS__, 'bulk_actions']);
            add_filter('handle_bulk_actions-edit-product', [__CLASS__, 'handle_bulk'], 10, 3);
            add_action('admin_notices', [__CLASS__, 'bulk_notice']);
        }
    }

    /* ---------- Dobozok ---------- */

    public static function boxes($post)
    {
        if (get_post_meta($post->ID, '_fzhid_source_id', true)) {
            add_meta_box('fzhid_source', 'Eredeti túra', [__CLASS__, 'source_box'], 'product', 'side', 'high');

            return; // A fogadott terméket nem küldjük tovább.
        }

        if (FZHID_Settings::enabled('translate') && $post->post_status !== 'auto-draft') {
            add_meta_box('fzhid_target', 'Angol változat', [__CLASS__, 'target_box'], 'product', 'side', 'high');
        }
    }

    /** A társoldalról fogadott terméken: link vissza az eredetire, a túra időpontja és a jelzések. */
    public static function source_box($post)
    {
        $source = get_post_meta($post->ID, '_fzhid_source', true);
        $source = is_array($source) ? $source : [];
        $start = (string) get_post_meta($post->ID, '_fzhid_start_date', true);
        $end = (string) get_post_meta($post->ID, '_fzhid_end_date', true);
        $pending = (int) get_post_meta($post->ID, '_fzhid_images_pending', true);
        $free = get_post_meta($post->ID, '_fzhid_free', true);

        echo '<p>Ez a termék a(z) <strong>' . esc_html(isset($source['site']) ? $source['site'] : 'társoldal') . '</strong> túrájának lefordított változata.</p>';
        if (! empty($source['name'])) {
            echo '<p style="color:#50575e">' . esc_html($source['name']) . '</p>';
        }

        echo '<p>';
        if (! empty($source['edit_url'])) {
            echo '<a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url($source['edit_url']) . '">Eredeti szerkesztése ↗</a> ';
        }
        if (! empty($source['view_url'])) {
            echo '<a class="button" target="_blank" rel="noopener" href="' . esc_url($source['view_url']) . '">Megtekintés ↗</a>';
        }
        echo '</p>';

        if ($start !== '') {
            echo '<p><strong>Időpont:</strong> ' . esc_html(FZHID_Frontend::date_range($start, $end)) . '<br><span style="color:#50575e">Magától követi az eredeti túrát.</span></p>';
        }
        if ($free !== '' && $free !== false) {
            echo '<p><strong>Szabad helyek:</strong> ' . (int) $free . '</p>';
        }
        if (get_post_meta($post->ID, '_fzhid_source_changed', true)) {
            echo '<p style="color:#b32d2e"><strong>Az eredeti leírás megváltozott a fordítás óta.</strong> Nézd át az itteni szöveget, vagy kérj újrafordítást az eredeti termék szerkesztőjében.</p>';
        }
        if ($pending > 0) {
            echo '<p style="color:#996800">A képek letöltése folyamatban: még ' . (int) $pending . ' van hátra.</p>';
        }

        echo '<p style="color:#50575e">A szöveget és az árat itt szerkeszted; a köztes rendszer ezekhez nem nyúl. Ár nélkül a túrára nem lehet jelentkezni.</p>';
    }

    /** A saját terméken: a társoldali változat állapota és a „Küldés fordításra” gomb. */
    public static function target_box($post)
    {
        $state = self::state($post->ID);
        ?>
        <div id="fzhid-target" data-product="<?php echo (int) $post->ID; ?>" data-nonce="<?php echo esc_attr(wp_create_nonce(self::NONCE)); ?>">
            <div class="fzhid-body"><?php echo self::render($state); // phpcs:ignore WordPress.Security.EscapeOutput -- a render() escape-el ?></div>
            <p class="fzhid-error" style="color:#b32d2e;display:none"></p>
            <p style="color:#50575e;margin-bottom:0">A termék <strong>mentett</strong> változata megy fordításra. Az angol szöveget és az EUR-árat az angol oldalon szerkesztitek.</p>
        </div>
        <script>
        (function ($) {
            var box = $('#fzhid-target'), timer = null, tries = 0;
            function show(state) {
                box.find('.fzhid-body').html(state.html);
                box.find('.fzhid-error').hide();
                clearTimeout(timer);
                if (state.waiting && tries < 60) { tries++; timer = setTimeout(poll, 8000); }
            }
            function fail(message) { box.find('.fzhid-error').text(message || 'Nem sikerült elérni a köztes rendszert.').show(); box.find('button').prop('disabled', false); }
            function poll() {
                $.post(ajaxurl, { action: 'fzhid_translate_status', product: box.data('product'), _ajax_nonce: box.data('nonce') })
                    .done(function (r) { if (r && r.success) { show(r.data); } });
            }
            box.on('click', 'button[data-fzhid]', function () {
                var force = $(this).data('fzhid') === 'force';
                if (force && !window.confirm('Az újrafordítás felülírja az angol oldalon szerkesztett címet és leírást (az árak megmaradnak). Biztosan kéred?')) { return; }
                $(this).prop('disabled', true).text('Küldés…');
                tries = 0;
                $.post(ajaxurl, { action: 'fzhid_translate', product: box.data('product'), force: force ? 1 : 0, _ajax_nonce: box.data('nonce') })
                    .done(function (r) { if (r && r.success) { show(r.data); } else { fail(r && r.data ? r.data.message : ''); } })
                    .fail(function () { fail(''); });
            });
            if (<?php echo ! empty($state['waiting']) ? 'true' : 'false'; ?>) { timer = setTimeout(poll, 8000); }
        })(jQuery);
        </script>
        <?php
    }

    /**
     * A társoldali változat állapota a termék metaadatából.
     *
     * @return array{html: string, waiting: bool}
     */
    public static function state($product_id)
    {
        $target = get_post_meta($product_id, '_fzhid_target', true);
        $target = is_array($target) ? $target : [];
        $state = ['target' => $target, 'waiting' => false];

        $status = isset($target['status']) ? $target['status'] : '';
        $requested = isset($target['requested_at']) ? (int) $target['requested_at'] : 0;
        if (in_array($status, ['sorban', 'dolgozik'], true)) {
            // Negyedóra után már nem várunk tovább magától: valami elakadt (pl. nem fut az időzített feladat).
            $state['waiting'] = $requested > 0 && time() - $requested < 15 * MINUTE_IN_SECONDS;
            $state['stuck'] = ! $state['waiting'];
        }

        $state['html'] = self::render($state);

        return ['html' => $state['html'], 'waiting' => $state['waiting']];
    }

    private static function render(array $state)
    {
        if (isset($state['html']) && ! isset($state['target'])) {
            return $state['html'];
        }

        $target = isset($state['target']) ? $state['target'] : [];
        $status = isset($target['status']) ? $target['status'] : '';
        $has_product = ! empty($target['product_id']) && ! empty($target['edit_url']);
        $html = '';

        if (in_array($status, ['sorban', 'dolgozik'], true) && empty($state['stuck'])) {
            $by = ! empty($target['requested_by']) ? ' (' . esc_html($target['requested_by']) . ', ' . esc_html(wp_date('H:i', (int) $target['requested_at'])) . ')' : '';
            $html .= '<p><span class="spinner is-active" style="float:none;margin:0 6px 0 0"></span><strong>Fordítás folyamatban…</strong>' . $by . '</p>';
            $html .= '<p style="color:#50575e">Egy-két perc. Ha elkészült, itt jelenik meg az angol termék linkje; az oldalt nem kell újratölteni.</p>';

            return $html;
        }

        if ($status === 'hiba') {
            $html .= '<p style="color:#b32d2e"><strong>Nem sikerült.</strong> ' . esc_html(! empty($target['error']) ? $target['error'] : 'Ismeretlen hiba.') . '</p>';
        } elseif (! empty($state['stuck'])) {
            $html .= '<p style="color:#b32d2e"><strong>Még nem érkezett válasz a köztes rendszertől.</strong> Lehet, hogy ott nem fut az időzített feladat. Próbáld újra, vagy jelezd a fejlesztőnek.</p>';
        }

        if ($has_product) {
            $published = isset($target['remote_status']) && $target['remote_status'] === 'publish';
            $html .= '<p><strong>' . ($published ? 'Közzétéve az angol oldalon' : 'Vázlat az angol oldalon') . '</strong>'
                . (! empty($target['site']) ? '<br><span style="color:#50575e">' . esc_html($target['site']) . '</span>' : '') . '</p>';
            $html .= '<p><a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url($target['edit_url']) . '">Angol termék szerkesztése ↗</a>';
            if (! empty($target['view_url'])) {
                $html .= ' <a class="button" target="_blank" rel="noopener" href="' . esc_url($target['view_url']) . '">Megtekintés ↗</a>';
            }
            $html .= '</p>';

            if (! empty($target['source_changed'])) {
                $html .= '<p style="color:#996800">Ez a leírás megváltozott a fordítás óta. Az angol szöveget az angol oldalon javíthatod, vagy kérhetsz újrafordítást.</p>';
            }
            if (! empty($target['warnings']) && is_array($target['warnings'])) {
                $html .= '<p style="color:#996800;margin-bottom:2px">Ellenőrizd a fordításban:</p><ul style="margin:0 0 8px 16px;list-style:disc;color:#996800">';
                foreach ($target['warnings'] as $warning) {
                    $html .= '<li>' . esc_html($warning) . '</li>';
                }
                $html .= '</ul>';
            }

            $html .= '<p><button type="button" class="button-link" data-fzhid="force">Újrafordítás (felülírja az angol szöveget)</button></p>';

            return $html;
        }

        if ($status === '' ) {
            $html .= '<p>Ez a túra még nincs fent az angol oldalon.</p>';
        }
        $html .= '<p><button type="button" class="button button-primary" data-fzhid="send">Küldés fordításra</button></p>';

        return $html;
    }

    /* ---------- Küldés ---------- */

    public static function ajax_translate()
    {
        check_ajax_referer(self::NONCE);
        $product_id = isset($_POST['product']) ? absint($_POST['product']) : 0;
        if (! $product_id || get_post_type($product_id) !== 'product' || ! current_user_can('edit_post', $product_id)) {
            wp_send_json_error(['message' => 'Nincs jogosultságod ehhez a termékhez.'], 403);
        }

        $result = self::send([$product_id], ! empty($_POST['force']));
        if (is_string($result)) {
            wp_send_json_error(['message' => $result]);
        }
        if (empty($result[$product_id]['ok'])) {
            wp_send_json_error(['message' => isset($result[$product_id]['error']) ? $result[$product_id]['error'] : 'A köztes rendszer nem fogadta a kérést.']);
        }

        wp_send_json_success(self::state($product_id));
    }

    public static function ajax_status()
    {
        check_ajax_referer(self::NONCE);
        $product_id = isset($_POST['product']) ? absint($_POST['product']) : 0;
        if (! $product_id || ! current_user_can('edit_post', $product_id)) {
            wp_send_json_error([], 403);
        }

        // A köztes rendszer közben írhatta a metaadatot: friss olvasás.
        wp_cache_delete($product_id, 'post_meta');
        wp_send_json_success(self::state($product_id));
    }

    /**
     * Fordítási kérés a köztes rendszernek, és az állapot rögzítése a termékeken.
     *
     * @return array<int, array>|string termékenként az eredmény, vagy a hiba szövege, ha a köztes rendszer nem érhető el
     */
    private static function send(array $product_ids, $force)
    {
        $user = wp_get_current_user();
        $response = FZHID_Client::post(self::PATH, [
            'product_ids' => array_values(array_map('intval', $product_ids)),
            'force'       => (bool) $force,
            'by'          => $user && $user->exists() ? $user->display_name : '',
        ], 15);

        if (! $response['ok']) {
            return 'A köztes rendszer nem érhető el, vagy elutasította a kérést: ' . $response['error'];
        }

        $results = [];
        foreach (isset($response['data']['results']) && is_array($response['data']['results']) ? $response['data']['results'] : [] as $row) {
            $product_id = isset($row['product_id']) ? (int) $row['product_id'] : 0;
            if (! $product_id) {
                continue;
            }
            $results[$product_id] = $row;
            if (empty($row['ok'])) {
                continue;
            }

            $target = get_post_meta($product_id, '_fzhid_target', true);
            $target = is_array($target) ? $target : [];
            // Ha már fent van, és nem kértünk újrafordítást, az állapota marad (csak a dátum és a képek frissülnek).
            if (! empty($row['queued'])) {
                $target['status'] = 'sorban';
                $target['error'] = '';
                $target['requested_at'] = time();
                $target['requested_by'] = $user && $user->exists() ? $user->display_name : '';
            }
            update_post_meta($product_id, '_fzhid_target', $target);
        }

        return $results;
    }

    /* ---------- Terméklista ---------- */

    public static function bulk_actions($actions)
    {
        $actions['fzhid_translate'] = 'Küldés fordításra (angol oldal)';

        return $actions;
    }

    public static function handle_bulk($redirect, $action, $post_ids)
    {
        if ($action !== 'fzhid_translate') {
            return $redirect;
        }

        $ids = [];
        foreach (array_slice(array_map('absint', (array) $post_ids), 0, 50) as $id) {
            // A társoldalról fogadott terméket nem küldjük tovább; csak a szerkeszthető túrák mennek.
            if (current_user_can('edit_post', $id) && ! get_post_meta($id, '_fzhid_source_id', true) && FZHID_Seats::is_tour($id)) {
                $ids[] = $id;
            }
        }

        $result = $ids ? self::send($ids, false) : [];
        $sent = is_array($result) ? count(array_filter($result, static function ($row) { return ! empty($row['ok']); })) : 0;

        return add_query_arg([
            'fzhid_sent'  => $sent,
            'fzhid_asked' => count((array) $post_ids),
            'fzhid_error' => is_string($result) ? rawurlencode($result) : false,
        ], remove_query_arg(['fzhid_sent', 'fzhid_asked', 'fzhid_error'], $redirect));
    }

    public static function bulk_notice()
    {
        if (! isset($_GET['fzhid_sent'])) { // phpcs:ignore WordPress.Security.NonceVerification
            return;
        }

        $sent = absint($_GET['fzhid_sent']); // phpcs:ignore WordPress.Security.NonceVerification
        $asked = isset($_GET['fzhid_asked']) ? absint($_GET['fzhid_asked']) : $sent; // phpcs:ignore WordPress.Security.NonceVerification
        $error = isset($_GET['fzhid_error']) ? sanitize_text_field(wp_unslash($_GET['fzhid_error'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification

        if ($error !== '') {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html($error) . '</p></div>';

            return;
        }

        $skipped = max(0, $asked - $sent);
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($sent . ' túra elküldve fordításra.'
            . ($skipped ? ' ' . $skipped . ' kimaradt (nem túra, vagy a társoldalról érkezett).' : '')
            . ' Az angol termék linkje egy-két perc múlva megjelenik a túra szerkesztőjében.') . '</p></div>';
    }

    /** A terméklistában a név mellett: fent van-e az angol oldalon, illetve fogadott termék-e. */
    public static function states($states, $post)
    {
        if (! $post || $post->post_type !== 'product') {
            return $states;
        }

        if (get_post_meta($post->ID, '_fzhid_source_id', true)) {
            $states['fzhid_source'] = 'Fordítás';

            return $states;
        }

        $target = get_post_meta($post->ID, '_fzhid_target', true);
        if (is_array($target) && ! empty($target['status'])) {
            if (in_array($target['status'], ['sorban', 'dolgozik'], true)) {
                $states['fzhid_target'] = 'EN: fordítás alatt';
            } elseif ($target['status'] === 'hiba') {
                $states['fzhid_target'] = 'EN: hiba';
            } elseif (! empty($target['product_id'])) {
                $states['fzhid_target'] = isset($target['remote_status']) && $target['remote_status'] === 'publish' ? 'EN: közzétéve' : 'EN: vázlat';
            }
        }

        return $states;
    }
}
