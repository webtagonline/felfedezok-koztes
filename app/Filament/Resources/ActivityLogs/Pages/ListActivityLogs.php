<?php

namespace App\Filament\Resources\ActivityLogs\Pages;

use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListActivityLogs extends ListRecords
{
    protected static string $resource = ActivityLogResource::class;

    public function getSubheading(): ?string
    {
        return 'A bejegyzések '.config('felfedezok.log_retention_days', 180).' napig maradnak meg. Egészségügyi adat a naplóba nem kerül.';
    }

    public function getTabs(): array
    {
        // A lekérdezést a Filament a paraméter neve szerint adja át: a neve csak „$query” lehet (más néven a fül hibát ad).
        return [
            'mind' => Tab::make('Mind'),
            'felhasznalo' => Tab::make('Felhasználók')->modifyQueryUsing(fn (Builder $query) => $query->where('log', 'felhasznalo')),
            'webshop' => Tab::make('Webshop')->modifyQueryUsing(fn (Builder $query) => $query->where('log', 'webshop')),
            'chatgpt' => Tab::make('ChatGPT')->modifyQueryUsing(fn (Builder $query) => $query->where('log', 'chatgpt')),
            'rendszer' => Tab::make('Rendszer')->modifyQueryUsing(fn (Builder $query) => $query->where('log', 'rendszer')),
        ];
    }
}
