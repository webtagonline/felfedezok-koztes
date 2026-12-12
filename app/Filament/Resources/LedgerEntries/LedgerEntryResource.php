<?php

namespace App\Filament\Resources\LedgerEntries;

use App\Enums\Currency;
use App\Enums\LedgerBook;
use App\Enums\LedgerCategory;
use App\Enums\LedgerDirection;
use App\Filament\Resources\LedgerEntries\Pages\CreateLedgerEntry;
use App\Filament\Resources\LedgerEntries\Pages\EditLedgerEntry;
use App\Filament\Resources\LedgerEntries\Pages\ListLedgerEntries;
use App\Models\LedgerEntry;
use App\Models\Tour;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class LedgerEntryResource extends Resource
{
    protected static ?string $model = LedgerEntry::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|UnitEnum|null $navigationGroup = 'Pénzügy';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'pénzügyi tétel';

    protected static ?string $pluralModelLabel = 'bevételek és kiadások';

    protected static ?string $navigationLabel = 'Kézi bevételek, kiadások';

    public static function formComponents(bool $withOwner = true): array
    {
        return array_values(array_filter([
            $withOwner ? Select::make('book')->label('Könyv')->options(LedgerBook::class)->default(LedgerBook::Tura)->required()->live() : null,
            Select::make('direction')->label('Irány')->options(LedgerDirection::class)->default(LedgerDirection::Kiadas)->required(),
            Select::make('category')->label('Kategória')->options(LedgerCategory::class)->required()->searchable(),
            DatePicker::make('entry_date')->label('Dátum')->default(today())->required(),
            Select::make('currency')->label('Pénznem')->options(Currency::class)->default(Currency::HUF)->required()->live(),
            TextInput::make('original_amount')->label('Összeg')->numeric()->required(),
            TextInput::make('exchange_rate')->label('Árfolyam (Ft)')->numeric()
                ->helperText('Üresen hagyva az MNB aznapi árfolyama.')
                ->visible(fn ($get) => ! in_array($get('currency') instanceof Currency ? $get('currency')->value : $get('currency'), ['HUF', null], true)),
            $withOwner ? Select::make('tour_id')->label('Túra')
                ->relationship('tour', 'name')
                ->getOptionLabelFromRecordUsing(fn (Tour $record) => $record->displayName())
                ->searchable()
                ->visible(fn ($get) => in_array($get('book') instanceof LedgerBook ? $get('book')->value : $get('book'), ['tura', null], true)) : null,
            $withOwner ? Select::make('team_event_id')->label('Csapatépítő')
                ->relationship('teamEvent', 'client_name')
                ->searchable()
                ->visible(fn ($get) => ($get('book') instanceof LedgerBook ? $get('book')->value : $get('book')) === 'csapatepito') : null,
            Textarea::make('note')->label('Megjegyzés')->columnSpanFull(),
        ]));
    }

    public static function tableColumns(bool $withOwner = true): array
    {
        return array_values(array_filter([
            TextColumn::make('entry_date')->label('Dátum')->date('Y.m.d.')->sortable(),
            $withOwner ? TextColumn::make('book')->label('Könyv')->badge() : null,
            TextColumn::make('direction')->label('Irány')->badge(),
            TextColumn::make('category')->label('Kategória')->wrap(),
            TextColumn::make('amount_huf')->label('Összeg (Ft)')
                ->money('HUF', locale: 'hu', decimalPlaces: 0)
                ->alignEnd()
                ->summarize([
                    Sum::make()->label('Bevétel')->money('HUF', locale: 'hu', decimalPlaces: 0)
                        ->query(fn ($query) => $query->where('direction', LedgerDirection::Bevetel->value)),
                    Sum::make()->label('Kiadás')->money('HUF', locale: 'hu', decimalPlaces: 0)
                        ->query(fn ($query) => $query->where('direction', LedgerDirection::Kiadas->value)),
                ]),
            TextColumn::make('original_amount')->label('Eredeti')
                ->state(fn (LedgerEntry $record) => $record->currency && $record->currency !== Currency::HUF ? number_format((float) $record->original_amount, 2, ',', ' ').' '.$record->currency->symbol() : null)
                ->placeholder('–')
                ->toggleable(),
            $withOwner ? TextColumn::make('tour.name')->label('Túra / esemény')
                ->state(fn (LedgerEntry $record) => $record->tour?->displayName() ?? $record->teamEvent?->client_name)
                ->placeholder('–')
                ->wrap() : null,
            TextColumn::make('note')->label('Megjegyzés')->limit(40)->placeholder('–'),
        ]));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components(static::formComponents());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['tour', 'teamEvent']))
            ->defaultSort('entry_date', 'desc')
            ->columns(static::tableColumns())
            ->filters([
                Filter::make('honap')
                    ->label('Hónap')
                    ->form([
                        Select::make('ev')->label('Év')
                            ->options(fn () => collect(range((int) now()->year + 1, 2021))->mapWithKeys(fn ($y) => [$y => $y])->all())
                            ->default(now()->year),
                        Select::make('honap')->label('Hónap')
                            ->options(array_combine(range(1, 12), ['január', 'február', 'március', 'április', 'május', 'június', 'július', 'augusztus', 'szeptember', 'október', 'november', 'december']))
                            ->default(now()->month),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['ev'] ?? null, fn (Builder $q, $y) => $q->whereYear('entry_date', $y))
                        ->when($data['honap'] ?? null, fn (Builder $q, $m) => $q->whereMonth('entry_date', $m))),
                SelectFilter::make('book')->label('Könyv')->options(LedgerBook::class),
                SelectFilter::make('direction')->label('Irány')->options(LedgerDirection::class),
                SelectFilter::make('category')->label('Kategória')->options(LedgerCategory::class)->multiple(),
                SelectFilter::make('tour_id')->label('Túra')->relationship('tour', 'name')->searchable(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLedgerEntries::route('/'),
            'create' => CreateLedgerEntry::route('/create'),
            'edit' => EditLedgerEntry::route('/{record}/edit'),
        ];
    }
}
