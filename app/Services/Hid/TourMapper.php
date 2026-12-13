<?php

namespace App\Services\Hid;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** A WooCommerce-termék adataiból kiolvassa a túra jellemzőit (dátum, típus, tengeri-e, szint, árak). */
class TourMapper
{
    /**
     * „2027.01.25-30: FUERTEVENTURA” → [start, end, név]. Ha a név nem dátummal kezdődik, null.
     *
     * @return array{start: Carbon, end: Carbon, name: string}|null
     */
    public static function parseName(string $name): ?array
    {
        if (! preg_match(config('hid.tour_name_pattern'), $name, $m)) {
            return null;
        }

        try {
            $start = Carbon::create((int) $m[1], (int) $m[2], (int) $m[3])->startOfDay();
        } catch (\Throwable) {
            return null;
        }

        // Csoportok: 1–3 kezdés, 4 záró év (ha meg van adva), 5 záró hónap, 6 záró nap, 7 név.
        $end = $start->copy();
        if (($m[6] ?? '') !== '') {
            $endYear = ($m[4] ?? '') !== '' ? (int) $m[4] : $start->year;
            $endMonth = ($m[5] ?? '') !== '' ? (int) $m[5] : $start->month;
            try {
                $end = Carbon::create($endYear, $endMonth, (int) $m[6])->startOfDay();
            } catch (\Throwable) {
                $end = $start->copy();
            }
            if ($end->lt($start)) {
                $end->addYear(); // pl. 12.30–01.02.
            }
        }

        return ['start' => $start, 'end' => $end, 'name' => trim($m[7])];
    }

    public static function categorySlugs(array $product): array
    {
        return array_values(array_map(fn ($c) => $c['slug'], $product['categories'] ?? []));
    }

    public static function type(array $product): string
    {
        $map = config('hid.type_by_category', []);
        foreach (self::categorySlugs($product) as $slug) {
            if (isset($map[$slug])) {
                return $map[$slug];
            }
        }

        $name = Str::lower($product['name'] ?? '');

        return match (true) {
            str_contains($name, 'bérlet') => 'berlet',
            str_contains($name, 'utalvány') => 'utalvany',
            str_contains($name, 'medencés') => 'medences',
            str_contains($name, 'edzés') => 'edzes',
            str_contains($name, 'képzés'), str_contains($name, 'kajaksuli'), str_contains($name, 'oktatás') => 'kepzes',
            default => 'tura',
        };
    }

    public static function isSea(array $product): bool
    {
        return (bool) array_intersect(self::categorySlugs($product), config('hid.sea_categories', []))
            || str_contains(Str::lower($product['name'] ?? ''), 'tenger');
    }

    public static function level(array $product): ?string
    {
        $map = config('hid.level_by_category', []);
        foreach (self::categorySlugs($product) as $slug) {
            if (isset($map[$slug])) {
                return $map[$slug];
            }
        }

        return null;
    }

    public static function isPast(array $product): bool
    {
        return in_array(config('hid.past_category'), self::categorySlugs($product), true);
    }

    /** Fizetési változat felirata → eloleg / reszlet / teljes. */
    public static function paymentOption(?string $label): ?string
    {
        $label = Str::lower((string) $label);
        foreach (config('hid.payment_options', []) as $needle => $type) {
            if ($label !== '' && str_contains($label, $needle)) {
                return $type;
            }
        }

        return null;
    }

    /** @return array{price_full: ?int, deposit_amount: ?int} */
    public static function prices(array $product): array
    {
        $full = null;
        $deposit = null;

        foreach ($product['variations'] ?? [] as $variation) {
            $label = $variation['label'] ?? implode(' ', (array) ($variation['attributes'] ?? []));
            $price = is_numeric($variation['regular_price'] ?? null) ? (int) round((float) $variation['regular_price'])
                : (is_numeric($variation['price'] ?? null) ? (int) round((float) $variation['price']) : null);

            match (self::paymentOption($label)) {
                'teljes' => $full = $price,
                'eloleg' => $deposit = $price,
                default => null,
            };
        }

        if ($full === null && empty($product['variations']) && is_numeric($product['regular_price'] ?? $product['price'] ?? null)) {
            $full = (int) round((float) ($product['regular_price'] ?: $product['price']));
        }

        // Változatos termék, de a változatok nem fizetési opciók (pl. „Felnőtt” / „Diák”, vagy egyetlen névtelen változat):
        // a legmagasabb változatár a teljes díj.
        if ($full === null && $deposit === null && ! empty($product['variations'])) {
            $prices = array_filter(array_map(fn ($v) => is_numeric($v['regular_price'] ?? null) && (float) $v['regular_price'] > 0
                ? (int) round((float) $v['regular_price'])
                : (is_numeric($v['price'] ?? null) && (float) $v['price'] > 0 ? (int) round((float) $v['price']) : null), $product['variations']));
            $full = $prices ? max($prices) : null;
        }

        return ['price_full' => $full, 'deposit_amount' => $deposit];
    }
}
