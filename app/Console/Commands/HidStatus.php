<?php

namespace App\Console\Commands;

use App\Services\Hid\WpClient;
use Illuminate\Console\Command;
use Throwable;

class HidStatus extends Command
{
    protected $signature = 'hid:status {site? : felfedezok.hu vagy explorersshop.hu; üresen mindkettő}';

    protected $description = 'A webshop-összekötés ellenőrzése (elérhetőség, aláírás, bővítmény verziója, adatok száma)';

    public function handle(): int
    {
        $sites = $this->argument('site') ? [$this->argument('site')] : array_keys(config('hid.sites'));
        $ok = true;

        foreach ($sites as $site) {
            try {
                $status = WpClient::forSite($site)->get('/status');
                $this->info("{$site}: rendben");
                $this->table(['Adat', 'Érték'], collect($status)->map(fn ($v, $k) => [$k, is_bool($v) ? ($v ? 'igen' : 'nem') : (string) $v])->values()->all());
            } catch (Throwable $e) {
                $ok = false;
                $this->error("{$site}: ".$e->getMessage());
            }
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
