<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Tortenesek;
use App\Filament\Resources\People\PersonResource;
use App\Filament\Resources\ShopOrders\ShopOrderResource;
use App\Models\ShopOrder;
use Filament\Actions\Action;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Irányítópult: történések – a tíz legfrissebb webshop-rendelés a jobb oldali sávban, a többi a Történések oldalon. */
class RecentOrdersWidget extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 1];

    /** Saját sablon: széles képernyőn a doboz két sor magas (mellette a következő túrák és az előlegek). */
    protected string $view = 'filament.widgets.recent-orders';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Történések')
            ->description(\App\Support\RowTone::legend(['info' => 'túra', 'violet' => 'termék']))
            ->query(fn () => ShopOrder::query()->with('person')->orderByDesc('ordered_at')->limit(10))
            ->paginated(false)
            // Bal oldali sáv: kék = túra, lila = termék; a fizetésre váró sárga, a törölt halvány.
            ->recordClasses(fn (ShopOrder $record) => \App\Support\RowTone::orderKind($record))
            ->headerActions([
                Action::make('tovabbiak')
                    ->label('Továbbiak')
                    ->icon('heroicon-m-arrow-right')
                    ->link()
                    ->url(Tortenesek::getUrl()),
            ])
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('rendeles')
                            ->state(fn (ShopOrder $record) => '#'.($record->number ?? $record->woo_order_id).' · '.($record->person?->full_name ?? '–'))
                            ->weight('bold')
                            ->url(fn (ShopOrder $record) => $record->person_id ? PersonResource::getUrl('edit', ['record' => $record->person_id]) : null),
                        TextColumn::make('total')->alignEnd()->grow(false)
                            ->state(fn (ShopOrder $record) => number_format((float) $record->total, 0, ',', ' ').' '.($record->currency === 'HUF' ? 'Ft' : $record->currency)),
                    ]),
                    TextColumn::make('tetelek')->color('gray')->wrap()
                        ->state(fn (ShopOrder $record) => collect($record->items)->map(fn ($item) => $item['quantity'].' × '.$item['name'])->implode(', ')),
                    Split::make([
                        TextColumn::make('ordered_at')->color('gray')
                            ->state(fn (ShopOrder $record) => $record->ordered_at?->format('m.d. H:i').' · '.Tortenesek::ago($record->ordered_at)),
                        TextColumn::make('kind')->badge()->color('gray')->grow(false)
                            ->formatStateUsing(fn (?string $state) => ['tura' => 'Túra', 'shop' => 'Termék', 'vegyes' => 'Túra + termék'][$state] ?? $state),
                        TextColumn::make('status')->badge()->grow(false)
                            ->state(fn (ShopOrder $record) => $record->displayStatus())
                            ->formatStateUsing(fn (?string $state) => ShopOrderResource::STATUSES[$state] ?? $state)
                            ->color(fn (?string $state) => match ($state) {
                                'processing', 'completed' => 'success',
                                'on-hold', 'pending' => 'warning',
                                'cancelled', 'failed', 'refunded' => 'danger',
                                default => 'gray',
                            }),
                    ]),
                ])->space(1),
            ])
            ->emptyStateHeading('Még nincs rendelés');
    }
}
