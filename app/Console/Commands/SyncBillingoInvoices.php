<?php

namespace App\Console\Commands;

use App\Models\BillingoInvoice;
use App\Services\BillingoClient;
use App\Support\Activity;
use Illuminate\Console\Command;

/** A Billingo-számlák beolvasása a havi bevételhez. Naponta fut, kézzel is indítható. */
class SyncBillingoInvoices extends Command
{
    protected $signature = 'billingo:sync
        {--from= : Kezdődátum (ÉÉÉÉ-HH-NN), alapból 45 nappal ezelőtt}
        {--to= : Záródátum (ÉÉÉÉ-HH-NN), alapból ma}';

    protected $description = 'Billingo-számlák beolvasása könyvenként (túrák, SHOP)';

    public function handle(): int
    {
        $from = $this->option('from') ?: now()->subDays(45)->toDateString();
        $to = $this->option('to') ?: now()->toDateString();
        $books = array_keys(array_filter(config('services.billingo.keys', [])));

        if (! $books) {
            $this->warn('Nincs beállítva Billingo API-kulcs (BILLINGO_API_KEY_TURA / BILLINGO_API_KEY_SHOP).');

            return self::SUCCESS;
        }

        foreach ($books as $book) {
            $count = 0;

            foreach (BillingoClient::forBook($book)->documents($from, $to) as $doc) {
                $gross = (float) ($doc['gross_total'] ?? 0);
                $rate = (float) ($doc['conversion_rate'] ?? 1) ?: 1;
                $currency = $doc['currency'] ?? 'HUF';

                BillingoInvoice::updateOrCreate(
                    ['book' => $book, 'billingo_id' => $doc['id']],
                    [
                        'invoice_number' => $doc['invoice_number'] ?? null,
                        'type' => $doc['type'] ?? 'invoice',
                        'invoice_date' => $doc['invoice_date'] ?? null,
                        'fulfillment_date' => $doc['fulfillment_date'] ?? null,
                        'gross_total' => $gross,
                        'currency' => $currency,
                        'conversion_rate' => $rate,
                        'gross_total_huf' => (int) round($currency === 'HUF' ? $gross : $gross * $rate),
                        'partner_name' => $doc['partner']['name'] ?? null,
                        'partner_email' => isset($doc['partner']['emails'][0]) ? mb_strtolower($doc['partner']['emails'][0]) : null,
                        'payment_status' => $doc['payment_status'] ?? null,
                        'cancelled' => (bool) ($doc['cancelled'] ?? false),
                    ],
                );
                $count++;
            }

            $this->info("{$book}: {$count} bizonylat ({$from} – {$to})");
            if ($count > 0) {
                Activity::asSystem('Billingo', fn () => Activity::log('sync', "Billingo-számlák ({$book}): {$count} bizonylat, {$from} – {$to}"));
            }
        }

        return self::SUCCESS;
    }
}
