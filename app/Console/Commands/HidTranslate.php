<?php

namespace App\Console\Commands;

use App\Models\TourPublication;
use App\Services\Hid\TourPublisher;
use Illuminate\Console\Command;

class HidTranslate extends Command
{
    protected $signature = 'hid:forditas
        {--limit=5 : Egy futásban legfeljebb ennyi túrát fordít le}';

    protected $description = 'A fordításra küldött túrák lefordítása és feltöltése az angol oldalra; a magyar változások (dátum, képek) átvezetése. Percenként fut.';

    public function handle(TourPublisher $publisher): int
    {
        // Sorban álló kérések – és ami fordítás közben szakadt meg (15 perce „dolgozik”).
        $queued = TourPublication::query()
            ->where(fn ($query) => $query
                ->where('status', TourPublication::SORBAN)
                ->orWhere(fn ($stuck) => $stuck->where('status', TourPublication::DOLGOZIK)->where('started_at', '<', now()->subMinutes(15))))
            ->orderBy('requested_at')
            ->limit(max(1, (int) $this->option('limit')))
            ->get();

        foreach ($queued as $publication) {
            $ok = $publisher->process($publication);
            $this->line(($ok ? 'Kész: ' : 'Hiba: ').'#'.$publication->source_product_id.($ok ? ' → '.$publication->edit_url : ' – '.$publication->error));
        }

        // A magyar termék változása: dátum, képek, „megváltozott a magyar szöveg” jelzés. Hibánál legfeljebb 10 próbálkozás.
        $changed = TourPublication::query()
            ->where('needs_sync', true)
            ->where('status', TourPublication::KESZ)
            ->where('attempts', '<', 10)
            ->limit(20)
            ->get();

        foreach ($changed as $publication) {
            $ok = $publisher->sync($publication);
            $this->line(($ok ? 'Frissítve: ' : 'Nem sikerült frissíteni: ').'#'.$publication->source_product_id);
        }

        return self::SUCCESS;
    }
}
