<?php

namespace App\Console\Commands;

use App\Services\Hid\EventProcessor;
use App\Services\Hid\SyncService;
use App\Support\Activity;
use App\Support\HidSites;
use App\Support\Settings;
use Illuminate\Console\Command;
use Throwable;

class HidSync extends Command
{
    protected $signature = 'hid:sync
        {site? : felfedezok.hu vagy explorersshop.hu; üresen minden beállított oldal}
        {--resource=* : products, orders, participants, mailster, customers (üresen mind)}
        {--full : Minden adat újra, az elejétől (nem csak a változások)}
        {--utalvanyok : A korábbi, kupont generáló rendelések (ajándékutalvány, bérlet) újraolvasása}';

    protected $description = 'Változások áthozása a webshopokból (negyedóránként fut, kézzel is indítható)';

    public function handle(EventProcessor $events): int
    {
        $sites = $this->argument('site')
            ? [$this->argument('site')]
            : array_keys(array_filter(config('hid.sites'), fn ($s) => ! empty($s['secret'])));

        if (! $sites) {
            $this->warn('Nincs beállított webshop-összekötés (.env: HID_FELFEDEZOK_SECRET / HID_EXPLORERSSHOP_SECRET).');

            return self::SUCCESS;
        }

        $resources = $this->option('resource') ?: SyncService::RESOURCES;
        $failed = false;

        foreach ($sites as $site) {
            try {
                $results = SyncService::forSite($site)
                    ->onProgress(fn ($resource, $count) => $this->output->isVerbose() ? $this->line("  {$resource}: {$count}…") : null)
                    ->run($resources, (bool) $this->option('full'));

                // A szinkron után megmaradt (elakadt) értesítések újrapróbálása.
                $events->process($site);

                $this->vouchers($site);

                foreach ($results as $resource => $stats) {
                    $failed = $failed || isset($stats['error']);
                    $this->line(sprintf('%s / %s: %s', $site, $resource, json_encode($stats, JSON_UNESCAPED_UNICODE)));
                }
            } catch (Throwable $e) {
                $failed = true;
                $this->error("{$site}: ".$e->getMessage());
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * A korábbi utalványok és bérletkuponok átvétele: oldalanként egyszer magától lefut, amint az ottani bővítmény
     * már tudja (1.2.0), utána csak kérésre (--utalvanyok). Ha nem sikerül, a következő futás újrapróbálja.
     */
    private function vouchers(string $site): void
    {
        $key = 'utalvany_atvetel.'.$site;
        // Magától csak a túrás oldalon (ott kelnek el az utalványok és a bérletek), és csak egyszer.
        if (! $this->option('utalvanyok') && (Settings::get($key) !== null || ! HidSites::value($site, 'tours'))) {
            return;
        }

        try {
            $count = SyncService::forSite($site)->fetchCouponOrders();
        } catch (Throwable $e) {
            $this->option('utalvanyok') && $this->error("{$site} / utalványok: ".$e->getMessage());

            return;
        }

        if ($count === null) {
            $this->option('utalvanyok') && $this->warn("{$site} / utalványok: az oldalon a bővítmény 1.2.0-nál régebbi, frissíteni kell.");

            return;
        }

        Settings::set($key, now()->toDateTimeString());
        Activity::log('sync', "Korábbi utalványok és bérletkuponok átvétele ({$site}): {$count} rendelés újraolvasva");
        $this->line("{$site} / utalványok: {$count} rendelés újraolvasva");
    }
}
