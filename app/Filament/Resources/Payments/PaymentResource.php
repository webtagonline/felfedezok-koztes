<?php

namespace App\Filament\Resources\Payments;

use App\Enums\PaymentGateway;
use App\Enums\PaymentType;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Registrations\RegistrationResource;
use App\Models\Payment;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;
use App\Support\RowTone;

/** A webshopból (Barion, Stripe) és kézzel rögzített befizetések, számlával. */
class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static string|UnitEnum|null $navigationGroup = 'Pénzügy';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'befizetés';

    protected static ?string $pluralModelLabel = 'befizetések';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['registration.person', 'registration.tour']))
            ->recordClasses(fn (Payment $record) => RowTone::payment($record))
            ->defaultSort('paid_at', 'desc')
            ->columns([
                TextColumn::make('paid_at')->label('Dátum')->dateTime('Y.m.d. H:i')->sortable(),
                TextColumn::make('registration.person.email')->label('Vevő')
                    ->state(fn (Payment $record) => $record->registration?->person?->full_name)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('registration.person', fn (Builder $q) => $q
                        ->where('last_name', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"))),
                TextColumn::make('registration.tour.name')->label('Túra')
                    ->state(fn (Payment $record) => $record->registration?->tour?->displayName())
                    ->wrap()
                    ->url(fn (Payment $record) => RegistrationResource::getUrl('edit', ['record' => $record->registration_id])),
                TextColumn::make('type')->label('Típus')->badge(),
                TextColumn::make('gateway')->label('Mód'),
                TextColumn::make('amount')->label('Összeg')
                    ->money('HUF', locale: 'hu', decimalPlaces: 0)
                    ->alignEnd()
                    ->summarize(Sum::make()->label('Összesen')->money('HUF', locale: 'hu', decimalPlaces: 0)),
                TextColumn::make('woo_order_id')->label('Rendelés')->searchable()->placeholder('–'),
                TextColumn::make('invoice_number')->label('Számla')->placeholder('nincs')
                    ->url(fn (Payment $record) => $record->invoice_url, shouldOpenInNewTab: true),
                TextColumn::make('source_site')->label('Oldal')->toggleable(isToggledHiddenByDefault: true),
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
                        ->when($data['ev'] ?? null, fn (Builder $q, $y) => $q->whereYear('paid_at', $y))
                        ->when($data['honap'] ?? null, fn (Builder $q, $m) => $q->whereMonth('paid_at', $m))),
                SelectFilter::make('gateway')->label('Fizetési mód')->options(PaymentGateway::class)->multiple(),
                SelectFilter::make('type')->label('Típus')->options(PaymentType::class),
                SelectFilter::make('source_site')->label('Oldal')
                    ->options(['felfedezok.hu' => 'felfedezok.hu (túrák)', 'explorersshop.hu' => 'explorersshop.hu (SHOP)']),
                Filter::make('szamlas')->label('Csak számlával')
                    ->query(fn (Builder $query) => $query->whereNotNull('invoice_number')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayments::route('/'),
        ];
    }
}
