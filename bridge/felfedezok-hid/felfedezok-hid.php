<?php
/**
 * Plugin Name:       Felfedezők híd
 * Description:       Összeköti a webshopot a Felfedezők köztes rendszerével: aláírt, csak olvasható adatexport (túrák, rendelések, résztvevői adatlapok, vásárlók, Mailster) és azonnali értesítés minden változásról.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Webtag Online Kft.
 * Author URI:        https://webtag.hu
 * Text Domain:       felfedezok-hid
 * License:           Proprietary
 */

if (! defined('ABSPATH')) {
    exit;
}

define('FZHID_VERSION', '1.0.0');
define('FZHID_FILE', __FILE__);
define('FZHID_DIR', plugin_dir_path(__FILE__));

require_once FZHID_DIR . 'includes/class-fzhid-settings.php';
require_once FZHID_DIR . 'includes/class-fzhid-signature.php';
require_once FZHID_DIR . 'includes/class-fzhid-exporter.php';
require_once FZHID_DIR . 'includes/class-fzhid-rest.php';
require_once FZHID_DIR . 'includes/class-fzhid-events.php';

add_action('plugins_loaded', static function () {
    FZHID_Settings::boot();
    FZHID_Rest::boot();
    FZHID_Events::boot();
});

register_activation_hook(__FILE__, static function () {
    FZHID_Settings::ensure_secret();
    if (! wp_next_scheduled(FZHID_Events::CRON_HOOK)) {
        wp_schedule_event(time() + 60, 'fzhid_five_minutes', FZHID_Events::CRON_HOOK);
    }
});

register_deactivation_hook(__FILE__, static function () {
    wp_clear_scheduled_hook(FZHID_Events::CRON_HOOK);
});

add_filter('cron_schedules', static function ($schedules) {
    $schedules['fzhid_five_minutes'] = [
        'interval' => 5 * MINUTE_IN_SECONDS,
        'display'  => 'Ötpercenként (Felfedezők híd)',
    ];

    return $schedules;
});
