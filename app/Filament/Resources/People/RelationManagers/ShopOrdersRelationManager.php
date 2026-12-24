<?php

namespace App\Filament\Resources\People\RelationManagers;

use App\Filament\Resources\ShopOrders\ShopOrderResource;
use App\Models\ShopOrder;
use App\Support\RowTone;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

/**
 * A vendég összes webshop-rendelése, a legújabb elöl: túrák és termékek (utalvány, bérlet, felszerelés) is.
 * Ami nem túra, az a Jelentkezések fülön nem látszik, ezért itt lehet megnézni.
 */
class ShopOrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'shopOrders';

    protected static ?string $title = 'Webshop-rendelések';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('number')
            ->recordClasses(fn (ShopOrder $record) => RowTone::order($record))
            ->description(RowTone::legend(['warn' => 'fizetésre vár', 'muted' => 'törölt, sikertelen vagy visszatérített']))
            ->defaultSort('ordered_at', 'desc')
            ->columns(ShopOrderResource::tableColumns(withBuyer: false));
    }
}
