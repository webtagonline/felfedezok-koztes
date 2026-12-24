<?php

namespace App\Console\Commands;

use App\Models\SeatHold;
use App\Services\Hid\StockPusher;
use Illuminate\Console\Command;

class HidStock extends Command
{
    protected $signature = 'hid:keszlet
        {--mind : Minden közelgő túra készletét újraküldi, nem csak a megváltozottakat}';

    protected $description = 'A szabad helyek visszaírása a webshopok készletébe (ahol be van kapcsolva), és a lejárt helyzárolások törlése. Percenként fut.';

    public function handle(StockPusher $pusher): int
    {
        // A lejárt zárolás már nem számít a szabad helyekbe; egy nap után a sora is törlődik.
        SeatHold::where('expires_at', '<', now()->subDay())->delete();

        foreach ($pusher->run((bool) $this->option('mind')) as $site => $result) {
            if ($result['sent'] || $result['failed']) {
                $this->line("{$site}: {$result['sent']} elküldve".($result['failed'] ? ", {$result['failed']} sikertelen" : ''));
            }
        }

        return self::SUCCESS;
    }
}
