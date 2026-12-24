<?php

namespace App\Services\Hid;

use App\Models\Tour;
use App\Models\TourPublication;
use App\Support\HidSites;
use Throwable;

/**
 * A szabad helyek visszaírása a webshopok készletébe („Készlet módosítása”).
 * Csak annak az oldalnak megy, ahol a köztes rendszerben (.env: HID_…_PUSH_STOCK=true) ÉS a bővítményben is be van
 * kapcsolva; és csak azoknak a túráknak, amelyeknek van megadott maximális létszáma. Csak a megváltozott szám megy ki.
 */
class StockPusher
{
    public function __construct(private readonly SeatService $seats = new SeatService) {}

    /** @return array<string, array{sent: int, failed: int}> oldalanként */
    public function run(bool $all = false): array
    {
        $results = [];

        foreach (HidSites::all() as $site => $config) {
            if (empty($config['push_stock']) || empty($config['secret'])) {
                continue;
            }

            $items = ! empty($config['mirror']) ? $this->mirrorItems($site, $all) : (! empty($config['tours']) ? $this->tourItems($site, $all) : []);
            $results[$site] = ['sent' => 0, 'failed' => 0];

            foreach (array_chunk($items, 50) as $chunk) {
                try {
                    WpClient::forSite($site)->post('/stock', [
                        'items' => array_map(fn (array $item) => array_diff_key($item, ['model' => true]), $chunk),
                    ], 30);

                    foreach ($chunk as $item) {
                        // Lekérdezéssel frissít, hogy a naplóba ne kerüljön bejegyzés minden készletküldésről.
                        $item['model']->newQuery()->whereKey($item['model']->getKey())->update(['stock_pushed' => $item['stock']]);
                    }
                    $results[$site]['sent'] += count($chunk);
                } catch (Throwable $e) {
                    report($e);
                    $results[$site]['failed'] += count($chunk);
                }
            }
        }

        return $results;
    }

    /** A magyar oldal közelgő túrái, amelyeknek van maximális létszáma, és változott a szabad helyek száma. */
    private function tourItems(string $site, bool $all): array
    {
        $items = [];

        $tours = Tour::query()
            ->where('source_site', $site)
            ->whereNotNull('woo_product_id')
            ->whereNotNull('capacity_max')
            ->whereDate('start_date', '>=', today()->subDay())
            ->get();

        foreach ($tours as $tour) {
            $stock = $this->seats->sellable($tour);
            if ($stock === null || (! $all && $tour->stock_pushed !== null && (int) $tour->stock_pushed === $stock)) {
                continue;
            }

            $items[] = [
                'product_id' => (int) $tour->woo_product_id,
                'stock' => $stock,
                // A további részletek változatai nem foglalnak helyet: a betelt túrán is megvehetők maradnak.
                'skip_variations' => collect($tour->woo_options ?? [])->where('type', 'reszlet')->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                'model' => $tour,
            ];
        }

        return $items;
    }

    /** A társoldalra feltöltött túrák. */
    private function mirrorItems(string $site, bool $all): array
    {
        $items = [];

        $publications = TourPublication::query()
            ->where('target_site', $site)
            ->whereNotNull('remote_product_id')
            ->whereHas('tour', fn ($query) => $query->whereDate('start_date', '>=', today()->subDay()))
            ->with('tour')
            ->get();

        foreach ($publications as $publication) {
            $stock = $this->seats->sellable($publication->tour);
            if ($stock === null || (! $all && $publication->stock_pushed !== null && (int) $publication->stock_pushed === $stock)) {
                continue;
            }

            $items[] = [
                'product_id' => (int) $publication->remote_product_id,
                'stock' => $stock,
                'skip_variations' => [],
                'model' => $publication,
            ];
        }

        return $items;
    }
}
