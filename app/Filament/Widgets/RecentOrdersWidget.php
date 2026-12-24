<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Tortenesek;
use App\Filament\Resources\People\PersonResource;
use App\Filament\Resources\ShopOrders\ShopOrderResource;
use App\Models\ShopOrder;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Irányítópult: történések – a tíz legfrissebb webshop-rendelés, a többi a Történések oldalon. */
class RecentOrdersWidget extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Történések: a legfrissebb rendelések')
            ->query(fn () => ShopOrder::query()->with('person')->orderByDesc('ordered_at')->limit(10))
            ->paginated(false)
            ->headerActions([
                Action::make('tovabbiak')
                    ->label('Továbbiak')
                    ->icon('heroicon-m-arrow-right')
                    ->link()
                    ->url(Tortenesek::getUrl()),
            ])
            ->columns([
                TextColumn::make('ordered_at')->label('Mikor')->dateTime('Y.m.d. H:i')
                    ->description(fn (ShopOrder $record) => Tortenesek::ago($record->ordered_at)),
                TextColumn::make('rendeles')->label('Rendelés')
                    ->state(fn (ShopOrder $record) => '#'.($record->number ?? $record->woo_order_id).' · '.($record->person?->full_name ?? '–'))
                    ->weight('bold')
                    ->url(fn (ShopOrder $record) => $record->person_id ? PersonResource::getUrl('edit', ['record' => $record->person_id]) : null),
                TextColumn::make('tetelek')->label('Tételek')->wrap()
                    ->state(fn (ShopOrder $record) => collect($record->items)->map(fn ($item) => $item['quantity'].' × '.$item['name'])->implode(', ')),
                TextColumn::make('kind')->label('Típus')->badge()->color('gray')
                    ->formatStateUsing(fn (?string $state) => ['tura' => 'Túra', 'shop' => 'Termék', 'vegyes' => 'Túra + termék'][$state] ?? $state),
                TextColumn::make('status')->label('Állapot')->badge()
                    ->state(fn (ShopOrder $record) => $record->displayStatus())
                    ->formatStateUsing(fn (?string $state) => ShopOrderResource::STATUSES[$state] ?? $state)
                    ->color(fn (?string $state) => match ($state) {
                        'processing', 'completed' => 'success',
                        'on-hold', 'pending' => 'warning',
                        'cancelled', 'failed', 'refunded' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('total')->label('Összeg')->alignEnd()
                    ->state(fn (ShopOrder $record) => number_format((float) $record->total, 0, ',', ' ').' '.($record->currency === 'HUF' ? 'Ft' : $record->currency)),
            ])
            ->emptyStateHeading('Még nincs rendelés');
    }
}
