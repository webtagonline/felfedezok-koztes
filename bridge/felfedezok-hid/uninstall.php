<?php
// A bővítmény törlésekor a saját beállításai és az elküldetlen értesítések sora is törlődik.
if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('fzhid_settings');
delete_option('fzhid_queue');
delete_option('fzhid_last_error');
