<?php

namespace App\Filament\Resources\BillingoInvoices;

use App\Enums\LedgerBook;
use App\Filament\Resources\BillingoInvoices\Pages\ListBillingoInvoices;
use App\Models\BillingoInvoice;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** A Billingóból beolvasott számlák; a havi bevétel ezek összege. Csak olvasható. */
class BillingoInvoiceResource extends Resource
{
    protected static ?string $model = BillingoInvoice::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|UnitEnum|null $navigationGroup = 'Pénzügy';

    protected static ?int $navigationSort = 0;

    protected static ?string $modelLabel = 'számla';

    protected static ?string $pluralModelLabel = 'havi bevétel (Billingo-számlák)';

    protected static ?string $navigationLabel = 'Havi bevétel';

    /** A menüben nem szerepel (a bevételt a vezérlőpult mutatja a webshop-rendelésekből); a címén továbbra is elérhető. */
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->revenue())
            ->defaultSort('invoice_date', 'desc')
            ->columns([
                TextColumn::make('invoice_date')->label('Kelte')->date('Y.m.d.')->sortable(),
                TextColumn::make('invoice_number')->label('Számlaszám')->searchable(),
                TextColumn::make('partner_name')->label('Vevő')->searchable()->wrap(),
                TextColumn::make('book')->label('Könyv')->badge(),
                TextColumn::make('type')->label('Típus')
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'invoice' => 'Számla',
                        'advance' => 'Előlegszámla',
                        'cancellation' => 'Sztornó',
                        'receipt' => 'Nyugta',
                        default => $state,
                    }),
                TextColumn::make('gross_total_huf')->label('Bruttó (Ft)')
                    ->money('HUF', locale: 'hu', decimalPlaces: 0)
                    ->alignEnd()
                    ->summarize(Sum::make()->label('Összesen')->money('HUF', locale: 'hu', decimalPlaces: 0)),
                TextColumn::make('currency')->label('Pénznem')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('payment_status')->label('Fizetés')->toggleable(isToggledHiddenByDefault: true),
            ])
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
                        ->when($data['ev'] ?? null, fn (Builder $q, $y) => $q->whereYear('invoice_date', $y))
                        ->when($data['honap'] ?? null, fn (Builder $q, $m) => $q->whereMonth('invoice_date', $m))),
                SelectFilter::make('book')->label('Könyv')->options([
                    LedgerBook::Tura->value => 'Túrák',
                    LedgerBook::Shop->value => 'SHOP',
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBillingoInvoices::route('/'),
        ];
    }
}
