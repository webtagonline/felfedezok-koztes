<?php

namespace App\Jobs;

use App\Services\Hid\EventProcessor;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** A beérkezett webshop-értesítések feldolgozása a háttérben (a cron percenként futtatja a sort). */
class ProcessHidEvents implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public string $site) {}

    public function uniqueId(): string
    {
        return $this->site;
    }

    public function handle(EventProcessor $processor): void
    {
        $processor->process($this->site);
    }
}
