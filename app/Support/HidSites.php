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

    /**
     * Mely értesítéseket kérjük az oldaltól. A túrás oldal és a társoldala mindenről szól. A bolt (explorersshop.hu)
     * termékei és adatlapjai itt nem szerepelnek, ezért a termékmentéseiről (pl. a készletimport több ezer mentése)
     * nem kell szólnia: csak a rendelésekről és a hírlevélről. A választ a bővítmény megjegyzi (1.2.1-től).
     *
     * @return list<string>
     */
    public static function accepts(?string $site): array
    {
        return self::value($site, 'tours') || self::value($site, 'mirror')
            ? ['product', 'order', 'participants_of_order', 'participant', 'subscriber', 'campaign']
            : ['order', 'subscriber', 'campaign'];
    }

    public static function value(?string $site, string $key, mixed $default = null): mixed
    {
        return self::get($site)[$key] ?? $default;
    }
}
