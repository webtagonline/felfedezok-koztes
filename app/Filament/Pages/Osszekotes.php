<?php

namespace App\Filament\Pages;

use App\Jobs\RunHidSync;
use App\Models\HidEvent;
use App\Models\HidSyncState;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use UnitEnum;

/** A webshop-összekötés állapota: mikor futott a szinkron, mi jött át, elakadt értesítések, és „Szinkron most”. */
class Osszekotes extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static string|UnitEnum|null $navigationGroup = 'Beállítások';

    protected static ?string $navigationLabel = 'Webshop-összekötés';

    protected static ?string $title = 'Webshop-összekötés';

    protected static ?string $slug = 'osszekotes';

    protected string $view = 'filament.pages.osszekotes';

    public function sites(): array
    {
        return collect(config('hid.sites'))->map(fn ($config, $site) => [
            'site' => $site,
            'configured' => filled($config['secret'] ?? null),
            'states' => HidSyncState::where('source_site', $site)->orderBy('resource')->get(),
            'pending' => HidEvent::where('source_site', $site)->where('status', 'pending')->count(),
            'failed' => HidEvent::where('source_site', $site)->where('status', 'failed')->latest('id')->limit(10)->get(),
            'last_event' => HidEvent::where('source_site', $site)->latest('id')->value('created_at'),
        ])->values()->all();
    }

    protected function getHeaderActions(): array
    {
        return collect(config('hid.sites'))
            ->filter(fn ($config) => filled($config['secret'] ?? null))
            ->keys()
            ->map(fn (string $site) => Action::make('sync_'.str_replace('.', '_', $site))
                ->label("Szinkron most: {$site}")
                ->icon('heroicon-o-arrow-path')
                ->action(function () use ($site) {
                    RunHidSync::dispatch($site);
                    Notification::make()->title('A szinkron elindult a háttérben; pár perc múlva frissítsd az oldalt.')->success()->send();
                }))
            ->values()
            ->all();
    }
}
