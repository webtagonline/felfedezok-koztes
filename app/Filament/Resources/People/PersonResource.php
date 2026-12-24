<?php

namespace App\Filament\Resources\People;

use App\Filament\RelationManagers\ActivitiesRelationManager;
use App\Enums\Level;
use App\Filament\Resources\People\Pages\CreatePerson;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\People\RelationManagers\EntitlementsRelationManager;
use App\Filament\Resources\People\RelationManagers\RegistrationsRelationManager;
use App\Filament\Resources\People\RelationManagers\ShopOrdersRelationManager;
use App\Models\Person;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Enums\FiltersLayout;

class PersonResource extends Resource
{
    protected static ?string $model = Person::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static string|UnitEnum|null $navigationGroup = 'Túrák';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'vendég';

    protected static ?string $pluralModelLabel = 'vendégek';

    protected static ?string $navigationLabel = 'Vendégek';

    protected static ?string $recordTitleAttribute = 'email';

    protected static ?bool $shouldSplitGlobalSearchTerms = true;

    protected static int $globalSearchResultsLimit = 20;

    /** A felső kereső névre, e-mail-címre (az összevont további címekre is) és telefonszámra keres. */
    public static function getGloballySearchableAttributes(): array
    {
        return ['last_name', 'first_name', 'email', 'phone', 'aliases.email'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string|Htmlable
    {
        return $record->full_name;
    }

    /** Az adatlap címe a vendég neve (ha nincs neve, az e-mail-címe), nem a puszta e-mail-cím. */
    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return filled(trim((string) $record?->full_name)) ? $record->full_name : $record?->email;
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter(['E-mail' => $record->email, 'Telefon' => $record->phone]);
    }

    public static function formComponents(): array
    {
        return [
            TextInput::make('email')->label('E-mail')->email()->required()->unique(ignoreRecord: true),
            TextInput::make('last_name')->label('Vezetéknév'),
            TextInput::make('first_name')->label('Keresztnév'),
            TextInput::make('phone')->label('Telefon'),
            TextEntry::make('aliases_list')
                ->label('További e-mail-címek (összevont ügyfelekből)')
                ->state(fn (?Person $record) => $record?->aliases()->pluck('email')->implode(', ') ?: null)
                ->visible(fn (?Person $record) => $record?->aliases()->exists() ?? false),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Vendég')->columns(2)->schema(static::formComponents()),
            Section::make('Kajakos szint és hírlevél')->columns(3)->schema([
                Select::make('level')->label('Szint')->options(Level::class),
                DatePicker::make('level_updated_at')->label('Szint frissítve'),
                Toggle::make('newsletter')->label('Feliratkozott a hírlevélre')->inline(false),
                Textarea::make('internal_note')->label('Belső megjegyzés')
                    ->helperText('Egészségügyi adatot ide ne írj.')
                    ->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query, $livewire) {
                // Időszak nélkül minden vendég és a teljes költés; időszakkal csak az akkor fizetők, az időszak számaival.
                [$from, $to] = self::period($livewire);
                $paid = (array) config('hid.paid_statuses');
                $orderDate = 'COALESCE(shop_orders.paid_at, shop_orders.ordered_at)';
                $between = fn ($q, string $column) => $q
                    ->when($from, fn ($q) => $q->whereRaw("{$column} >= ?", [$from->toDateTimeString()]))
                    ->when($to, fn ($q) => $q->whereRaw("{$column} <= ?", [$to->toDateTimeString()]));

                $query
                    ->withCount(['registrations' => fn ($q) => $q->when($from || $to, fn ($q) => $q->whereHas('payments', fn ($p) => $between($p, 'payments.paid_at')))])
                    // Költés: a túrabefizetések (visszatérítéssel csökkentve) és a webshopban vett egyéb termékek (utalvány, bérlet, felszerelés).
                    ->withSum(['payments as tour_spent' => fn ($q) => $between($q, 'payments.paid_at')], 'amount')
                    ->withSum(['shopOrders as shop_spent' => fn ($q) => $between($q->whereIn('status', $paid)->where('currency', 'HUF'), $orderDate)], 'shop_total');

                if ($from || $to) {
                    $query->where(fn ($q) => $q
                        ->whereHas('payments', fn ($p) => $between($p, 'payments.paid_at'))
                        ->orWhereHas('shopOrders', fn ($o) => $between($o->whereIn('status', $paid), $orderDate)));
                }

                return $query;
            })
            ->description(function ($livewire) {
                [$from, $to] = self::period($livewire);

                return $from || $to
                    ? 'Időszak: '.($from?->format('Y.m.d.') ?? 'a kezdetektől').' – '.($to?->format('Y.m.d.') ?? 'ma')
                        .'. A lista azokat mutatja, akik ebben az időszakban fizettek; a Jelentkezések és a költés is erre az időszakra vonatkozik.'
                    : null;
            })
            ->defaultSort('last_name')
            ->columns([
                TextColumn::make('last_name')->label('Név')
                    ->state(fn (Person $record) => $record->full_name)
                    ->searchable(['last_name', 'first_name'])
                    ->sortable(),
                TextColumn::make('email')->label('E-mail')->searchable()->copyable(),
                TextColumn::make('phone')->label('Telefon')->searchable()->placeholder('–'),
                TextColumn::make('level')->label('Szint')->badge()->placeholder('–'),
                TextColumn::make('registrations_count')->label('Jelentkezések')->sortable()->alignCenter(),
                TextColumn::make('osszes_koltes')->alignEnd()
                    ->label(fn ($livewire) => array_filter(self::period($livewire)) ? 'Költés az időszakban' : 'Összes költés')
                    ->state(fn (Person $record) => Money::huf((int) $record->tour_spent + (int) round((float) $record->shop_spent)))
                    ->tooltip('Túrabefizetések (a visszatérítésekkel csökkentve) és a webshopban vett egyéb termékek együtt')
                    ->sortable(query: fn ($query, string $direction) => $query->orderByRaw('(COALESCE(tour_spent, 0) + COALESCE(shop_spent, 0)) '.($direction === 'desc' ? 'desc' : 'asc'))),
                IconColumn::make('newsletter')->label('Hírlevél')->boolean(),
                TextColumn::make('source_site')->label('Forrás')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('level')->label('Szint')->options(Level::class),
                SelectFilter::make('source_site')->label('Forrásoldal')
                    ->options(['felfedezok.hu' => 'felfedezok.hu', 'explorersshop.hu' => 'explorersshop.hu']),
                // A szűkítést a lista lekérdezése végzi (lásd period()), mert a költés oszlopa is ettől függ.
                Filter::make('idoszak')->label('Időszak')
                    ->form([
                        DatePicker::make('tol')->label('Időszak kezdete'),
                        DatePicker::make('ig')->label('Időszak vége'),
                    ])
                    ->columns(2)
                    ->columnSpan(2)
                    ->indicateUsing(fn (array $data) => array_values(array_filter([
                        filled($data['tol'] ?? null) ? 'Ettől: '.Carbon::parse($data['tol'])->format('Y.m.d.') : null,
                        filled($data['ig'] ?? null) ? 'Eddig: '.Carbon::parse($data['ig'])->format('Y.m.d.') : null,
                    ]))),
            ], layout: FiltersLayout::AboveContent)
            ->filtersFormColumns(4)
            ->recordActions([EditAction::make()]);
    }

    /**
     * A lista időszaka: a fül (Idén / Elmúlt 3 év) és a dátumszűrő közös része.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public static function period(mixed $livewire): array
    {
        $from = match ($livewire->activeTab ?? null) {
            'iden' => now()->startOfYear(),
            'harom_ev' => now()->subYears(3)->startOfDay(),
            default => null,
        };
        $to = null;

        $filter = is_object($livewire) && method_exists($livewire, 'getTableFilterState') ? ($livewire->getTableFilterState('idoszak') ?? []) : [];
        if (filled($filter['tol'] ?? null)) {
            $start = Carbon::parse($filter['tol'])->startOfDay();
            $from = $from && $from->gt($start) ? $from : $start;
        }
        if (filled($filter['ig'] ?? null)) {
            $to = Carbon::parse($filter['ig'])->endOfDay();
        }

        return [$from, $to];
    }

    public static function getRelations(): array
    {
        return [
            'jelentkezesek' => RegistrationsRelationManager::class,
            'rendelesek' => ShopOrdersRelationManager::class,
            'berletek' => EntitlementsRelationManager::class,
            'elozmenyek' => ActivitiesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPeople::route('/'),
            'create' => CreatePerson::route('/create'),
            'edit' => EditPerson::route('/{record}/edit'),
        ];
    }
}
