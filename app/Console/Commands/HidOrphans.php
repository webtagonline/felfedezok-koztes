<?php

namespace App\Console\Commands;

use App\Models\Participant;
use App\Models\Tour;
use App\Services\Hid\WpClient;
use Illuminate\Console\Command;

/**
 * Melyik adatlap (rendeles sor) nem került be, és miért. Csak olvas; személyes adatot nem ír ki,
 * csak rendelés- és termékazonosítót, állapotot és terméknevet.
 */
class HidOrphans extends Command
{
    protected $signature = 'hid:arva {site=felfedezok.hu} {--minta=8 : ennyi példát mutat okonként}';

    protected $description = 'A be nem került (gazdátlan) résztvevői adatlapok okai';

    public function handle(): int
    {
        $site = (string) $this->argument('site');
        $client = WpClient::forSite($site);
        $known = Participant::query()->whereNotNull('legacy_rendeles_id')->pluck('legacy_rendeles_id')->flip();

        $this->info('Adatlapok olvasása…');
        $orphans = [];
        foreach ($client->idPages('/participants', [], 0, 500) as $row) {
            if (! isset($known[(int) $row['id']])) {
                $orphans[] = ['sor' => (int) $row['id'], 'rendeles' => (int) ($row['rendelesszam'] ?? 0), 'termek' => (int) ($row['termekszam'] ?? 0)];
            }
        }

        $this->info(count($orphans).' gazdátlan adatlap. Rendelések lekérése…');

        $orders = [];
        $orderIds = array_values(array_unique(array_filter(array_column($orphans, 'rendeles'))));
        foreach ($client->byIds('/orders', $orderIds) as $order) {
            $orders[(int) $order['id']] = $order;
        }

        $tourProducts = Tour::query()->whereNotNull('woo_product_id')->pluck('woo_product_id')->flip();
        $groups = [];

        foreach ($orphans as $row) {
            $order = $orders[$row['rendeles']] ?? null;
            $items = collect($order['items'] ?? []);
            $item = $items->first(fn ($i) => (int) $i['product_id'] === $row['termek'] || (int) ($i['variation_id'] ?? 0) === $row['termek']);
            $status = (string) ($order['status'] ?? '');

            $reason = match (true) {
                $row['rendeles'] === 0 => 'nincs rendelésszám az adatlapon',
                $order === null => 'a rendelés már nincs meg (törölt)',
                in_array($status, ['cancelled', 'failed', 'refunded', 'pending', 'checkout-draft'], true) => 'rendelés állapota: '.$status,
                $item === null => 'a termékszám nincs a rendelés tételei közt',
                (int) ($item['variation_id'] ?? 0) === $row['termek'] => 'változat-azonosító van termékszámként',
                ! isset($tourProducts[$row['termek']]) => 'a termék nem túra a kikötőben',
                default => 'egyéb (fizetett rendelés, túra is van)',
            };

            $groups[$reason][] = $row + ['allapot' => $status ?: '–', 'tetel' => mb_substr((string) ($item['name'] ?? $items->pluck('name')->implode(' + ')), 0, 70)];
        }

        uasort($groups, fn ($a, $b) => count($b) <=> count($a));

        $this->table(['Ok', 'Adatlap'], collect($groups)->map(fn ($rows, $reason) => [$reason, count($rows)])->values()->all());

        $sample = max(0, (int) $this->option('minta'));
        foreach ($groups as $reason => $rows) {
            $this->line('');
            $this->comment($reason);
            $this->table(['Sor', 'Rendelés', 'Termék', 'Állapot', 'Tétel'], array_map(
                fn ($r) => [$r['sor'], $r['rendeles'], $r['termek'], $r['allapot'], $r['tetel']],
                array_slice($rows, 0, $sample),
            ));
        }

        return self::SUCCESS;
    }
}
