<?php

namespace App\Support;

/**
 * A webshopok beállításai (config/hid.php „sites”).
 *
 * Az oldalak kulcsa pontot tartalmaz („felfedezok.hu”), ezért a config("hid.sites.{$site}")
 * pont-jelöléssel NEM érhető el (felfedezok → hu útnak venné). Mindig ezen keresztül olvass.
 */
final class HidSites
{
    public static function all(): array
    {
        return (array) config('hid.sites', []);
    }

    public static function get(?string $site): ?array
    {
        $sites = self::all();

        return $site !== null && isset($sites[$site]) && is_array($sites[$site]) ? $sites[$site] : null;
    }

    /** A társoldalak (pl. az angol oldal): a termékeik a magyar túrák megjelenései, saját rendelésszámozással. */
    public static function mirrors(): array
    {
        return array_keys(array_filter(self::all(), fn ($site) => is_array($site) && ! empty($site['mirror'])));
    }

    public static function value(?string $site, string $key, mixed $default = null): mixed
    {
        return self::get($site)[$key] ?? $default;
    }
}
