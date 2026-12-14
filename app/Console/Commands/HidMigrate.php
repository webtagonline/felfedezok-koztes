<?php

namespace App\Console\Commands;

use App\Models\Participant;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Registration;
use App\Models\ShopOrder;
use App\Models\Tour;
use App\Services\Hid\SyncService;
use App\Support\Activity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Az eddigi adatok egyszeri átvétele: minden túratermék, rendelés, résztvevői adatlap, Mailster-adat és vásárló.
 * Bármikor megismételhető (nem duplikál). --dry-run: végigfut, kiírja, mi kerülne be, de semmit nem ment.
 */
class HidMigrate extends Command
{
    protected $signature = 'hid:migrate
        {site? : felfedezok.hu vagy explorersshop.hu; üresen mindkettő, a felfedezok.hu-val kezdve}
        {--dry-run : Próbafuttatás, a végén minden változás visszavonódik}';

    protected $description = 'A korábbi adatok egyszeri átvétele a webshopokból';

    public function handle(): int
    {
        $sites = $this->argument('site')
            ? [$this->argument('site')]
            : array_keys(array_filter(config('hid.sites'), fn ($s) => ! empty($s['secret'])));
        $dry = (bool) $this->option('dry-run');

        if (! $sites) {
            $this->error('Nincs beállított webshop-összekötés (.env: HID_FELFEDEZOK_SECRET / HID_EXPLORERSSHOP_SECRET).');

            return self::FAILURE;
        }

        $before = $this->counts();
        $dry && DB::beginTransaction();

        try {
            foreach ($sites as $site) {
                $this->info(($dry ? '[próba] ' : '')."{$site}: átvétel…");

                // A több ezer régi tétel egyenként nem kerül naplóba, csak egy összesítő a végén.
                $results = Activity::muted(fn () => SyncService::forSite($site)
                    ->onProgress(fn ($resource, $count) => $this->line("  {$resource}: {$count}…"))
                    ->run(SyncService::RESOURCES, full: true));

                $dry || Activity::asSystem('Adatátvétel', fn () => Activity::log(
                    'migrate',
                    "Korábbi adatok átvétele: {$site}",
                    null,
                    ['results' => $results],
                    ['source_site' => $site],
                ));

                foreach ($results as $resource => $stats) {
                    $this->line(sprintf('  %s: %s', $resource, json_encode($stats, JSON_UNESCAPED_UNICODE)));
                }
            }

            $after = $this->counts();
            $this->table(['Tábla', 'Előtte', 'Utána', 'Új'], collect($after)->map(fn ($n, $k) => [$k, $before[$k], $n, $n - $before[$k]])->values()->all());

            $this->line('Az „orphan” szám a résztvevőknél azokat az adatlapokat jelzi, amelyekhez nem található fizetett vagy fizetésre váró túrarendelés (pl. törölt rendelés).');
        } catch (Throwable $e) {
            $dry && DB::rollBack();
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($dry) {
            DB::rollBack();
            $this->warn('Próbafuttatás volt: semmi nem lett elmentve.');
        }

        return self::SUCCESS;
    }

    private function counts(): array
    {
        return [
            'túrák' => Tour::count(),
            'ügyfelek' => Person::count(),
            'jelentkezések' => Registration::count(),
            'befizetések' => Payment::count(),
            'résztvevők' => Participant::count(),
            'webshop-rendelések' => ShopOrder::count(),
            'hírlevél-feliratkozók' => DB::table('newsletter_subscribers')->count(),
        ];
    }
}
