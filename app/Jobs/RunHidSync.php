<?php

namespace App\Jobs;

use App\Services\Hid\SyncService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Szinkron indítása a felületről („Szinkron most”). */
class RunHidSync implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public string $site) {}

    public function uniqueId(): string
    {
        return 'sync-'.$this->site;
    }

    public function handle(): void
    {
        SyncService::forSite($this->site)->run();
    }
}
