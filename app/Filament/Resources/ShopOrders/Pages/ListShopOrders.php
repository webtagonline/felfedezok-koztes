<?php

namespace App\Filament\Resources\ShopOrders\Pages;

use App\Filament\Resources\ShopOrders\ShopOrderResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListShopOrders extends ListRecords
{
    protected static string $resource = ShopOrderResource::class;

    public function getTabs(): array
    {
        return [
            'mind' => Tab::make('Mind'),
            'tura' => Tab::make('Túrarendelések')->modifyQueryUsing(fn (Builder $q) => $q->whereIn('kind', ['tura', 'vegyes'])),
            'shop' => Tab::make('Termékek (SHOP)')->modifyQueryUsing(fn (Builder $q) => $q->whereIn('kind', ['shop', 'vegyes'])),
        ];
    }
}
