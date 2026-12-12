<?php

namespace App\Services\Hid;

use App\Enums\Level;
use App\Enums\TourStatus;
use App\Enums\TourType;
use App\Models\Tour;
use Illuminate\Support\Carbon;

/**
 * WooCommerce-termék → túra. A webshop a forrása a névnek, az időpontnak, az áraknak és a kategóriáknak;
 * amit az iroda állít (minimum, túravezetők, szállás, megjegyzések), azt nem írja felül.
 */
class ProductImporter
{
    public function import(array $product, string $site): ?Tour
    {
        $type = TourMapper::type($product);
        $parsed = TourMapper::parseName($product['name'] ?? '');

        // Nem túra: bérlet, utalvány, felszerelés (nincs dátum a nevében).
        if (in_array($type, config('hid.non_tour_types', []), true) || $parsed === null) {
            return null;
        }

        $tour = Tour::firstOrNew(['woo_product_id' => (int) $product['id']]);
        $isNew = ! $tour->exists;
        $prices = TourMapper::prices($product);
        $level = TourMapper::level($product);

        $tour->fill([
            'source_site' => $site,
            'name' => $parsed['name'],
            'start_date' => $parsed['start'],
            'end_date' => $parsed['end'],
            'is_sea' => TourMapper::isSea($product),
            'woo_status' => $product['status'] ?? null,
            'woo_url' => $product['permalink'] ?? null,
            'woo_modified_at' => isset($product['date_modified']) ? Carbon::parse($product['date_modified']) : null,
            'woo_categories' => array_values(array_map(fn ($c) => $c['name'], $product['categories'] ?? [])),
        ]);

        if ($prices['price_full'] !== null) {
            $tour->price_full = $prices['price_full'];
        }
        if ($prices['deposit_amount'] !== null) {
            $tour->deposit_amount = $prices['deposit_amount'];
        }

        if ($isNew) {
            $tour->type = TourType::tryFrom($type) ?? TourType::Tura;
            $tour->level_min = $level ? Level::tryFrom($level) : null;
            $tour->status = ($product['status'] ?? 'publish') === 'publish' ? TourStatus::Meghirdetett : TourStatus::Tervezett;
        } elseif ($tour->level_min === null && $level) {
            $tour->level_min = Level::tryFrom($level);
        }

        if (TourMapper::isPast($product) || $tour->end_date?->lt(today()->subDays(2))) {
            if (in_array($tour->status, [TourStatus::Tervezett, TourStatus::Meghirdetett, TourStatus::Betelt, null], true)) {
                $tour->status = TourStatus::Lezajlott;
            }
        }

        $tour->save();

        return $tour;
    }
}
