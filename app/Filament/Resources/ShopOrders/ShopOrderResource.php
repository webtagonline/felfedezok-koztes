<?php

namespace App\Filament\Resources\ShopOrders;

use App\Filament\Resources\ShopOrders\Pages\ListShopOrders;
use App\Models\ShopOrder;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use App\Support\RowTone;

/** Webshop-rendelések, amelyek nem túrák (felszerelés, explorersshop.hu): csak megtekintésre, oldalanként szűrhetően. */
class ShopOrderResource extends Resource
{
    protected static ?string $model = ShopOrder::class;

    public const STATUSES = [
        'processing' => 'Feldolgozás alatt', 'completed' => 'Teljesítve', 'on-hold' => 'Várakozik',
        'pending' => 'Fizetésre vár', 'cancelled' => 'Törölve', 'refunded' => 'Visszatérítve', 'failed' => 'Sikertelen',
    ];

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    protected static string|UnitEnum|null $navigationGroup = 'Pénzügy';

    protected static ?string $modelLabel = 'webshop-rendelés';

    protected static ?string $pluralModelLabel = 'webshop-rendelések';

    protected static ?string $navigationLabel = 'Webshop-rendelések';

    protected static ?string $recordTitleAttribute = 'number';

    protected static int $globalSearchResultsLimit = 10;

    /** A felső kereső rendelésszámra is keres; a találat a rendelések listáját nyitja meg arra a számra szűrve. */
    public static function getGloballySearchableAttributes(): array
    {
        return ['number'];
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with('person')->orderByDesc('ordered_at');
    }

    public static function getGlobalSearchResultTitle(Model $record): string|Htmlable
    {
        return 'Rendelés #'.$record->number;
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter([
            'Vevő' => $record->person?->full_name,
            'Dátum' => $record->ordered_at?->format('Y.m.d.'),
            'Összeg' => \App\Support\Money::huf($record->total),
        ]);
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return static::getUrl('index', ['search' => $record->number]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * A rendelések oszlopai; a vendég adatlapján a „Vevő” oszlop nélkül (ott mind az övé).
     *
     * @return array<int, TextColumn>
     */
    public static function tableColumns(bool $withBuyer = true): array
    {
        return array_values(array_filter([
                TextColumn::make('ordered_at')->label('Dátum')->dateTime('Y.m.d. H:i')->sortable(),
                TextColumn::make('number')->label('Rendelés')->searchable()
                    ->description(fn (ShopOrder $record) => $record->source_site),
                $withBuyer ? TextColumn::make('person.email')->label('Vevő')->searchable()
                    ->description(fn (ShopOrder $record) => $record->person?->full_name) : null,
                // Egyetlen szövegként adjuk át: tömb-állapotnál a tábla tételenként újra kiírná az egész felsorolást.
                TextColumn::make('tetelek')->label('Tételek')->wrap()
                    ->state(fn (ShopOrder $record) => collect($record->items)->map(fn ($i) => $i['quantity'].' × '.$i['name'])->implode(', '))
                    ->url(fn (ShopOrder $record) => ($tourId = collect($record->items)->pluck('tour_id')->filter()->first())
                        ? \App\Filament\Resources\Tours\TourResource::getUrl('edit', ['record' => $tourId]) : null),
                TextColumn::make('kind')->label('Fajta')->badge()
                    ->formatStateUsing(fn (?string $state) => ['tura' => 'Túra', 'shop' => 'Termék', 'vegyes' => 'Túra + termék'][$state] ?? $state)
                    // Kék = túra (a történések színsávjával egyezően); a piros a figyelmeztetéseké.
                    ->color(fn (?string $state) => ['tura' => 'info', 'shop' => 'gray', 'vegyes' => 'info'][$state] ?? 'gray'),
                // A 0 Ft-os (utalvánnyal fizetett) rendelés teljesítettként látszik, lásd ShopOrder::displayStatus().
                TextColumn::make('status')->label('Állapot')->badge()
                    ->state(fn (ShopOrder $record) => $record->displayStatus())
                    ->formatStateUsing(fn (?string $state) => self::STATUSES[$state] ?? $state)
                    ->color(fn (?string $state) => match ($state) {
                        'processing', 'completed' => 'success',
                        'on-hold', 'pending' => 'warning',
                        'cancelled', 'failed', 'refunded' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('total')->label('Összeg')->money('HUF', locale: 'hu', decimalPlaces: 0)->alignEnd()
                    // Csak a fizetett (feldolgozás alatt / teljesített) rendelések számítanak bevételnek.
                    ->summarize(Sum::make()->label('Fizetett összesen')->money('HUF', locale: 'hu', decimalPlaces: 0)
                        ->query(fn ($query) => $query->whereIn('status', config('hid.paid_statuses')))),
                // Melyik kuponnal vagy utalvánnyal fizettek (a webshop kuponkódjai).
                TextColumn::make('kuponok')->label('Kupon')
                    ->state(fn (ShopOrder $record) => implode(', ', (array) $record->coupons) ?: null)
                    ->placeholder('–')->toggleable(isToggledHiddenByDefault: $withBuyer),
                TextColumn::make('invoice_number')->label('Számla')->placeholder('–')->toggleable(),
        ]));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordClasses(fn (ShopOrder $record) => RowTone::order($record))
            ->defaultSort('ordered_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('person'))
            ->columns(static::tableColumns())
            ->filters([
                SelectFilter::make('source_site')->label('Oldal')
                    ->options(fn () => array_combine(array_keys(config('hid.sites')), array_keys(config('hid.sites')))),
                SelectFilter::make('status')->label('Állapot')->options(self::STATUSES),
                Filter::make('idoszak')->label('Időszak')
                    ->form([
                        DatePicker::make('from')->label('Ettől'),
                        DatePicker::make('until')->label('Eddig'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('ordered_at', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('ordered_at', '<=', $d))),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListShopOrders::route('/')];
    }
}
