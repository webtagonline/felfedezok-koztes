<?php

namespace App\Filament\Resources\ShopOrders\Pages;

use App\Filament\Resources\ShopOrders\ShopOrderResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Support\Htmlable;
use App\Support\RowTone;

class ListShopOrders extends ListRecords
{
    protected static string $resource = ShopOrderResource::class;

    public function getTabs(): array
    {
        // A lekérdezést a Filament a paraméter neve szerint adja át: a neve csak „$query” lehet (más néven a fül hibát ad).
        return [
            'mind' => Tab::make('Mind'),
            'tura' => Tab::make('Túrarendelések')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('kind', ['tura', 'vegyes'])),
            'shop' => Tab::make('Termékek (SHOP)')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('kind', ['shop', 'vegyes'])),
        ];
    }

    /** Jelmagyarázat a sorok bal szélén lévő színsávhoz. */
    public function getSubheading(): string|Htmlable|null
    {
        return RowTone::legend(['warn' => 'fizetésre vár', 'muted' => 'törölt, sikertelen vagy visszatérített']);
    }
}
