<?php

namespace App\Filament\Resources\People\RelationManagers;

use App\Enums\EntitlementStatus;
use App\Models\PassEntitlement;
use App\Support\RowTone;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Bérletalkalmak, utalványok és kompenzációs jóváírások a személyen. A webshopban vett utalvány és bérlet kuponjai
 * maguktól kerülnek ide (a rendelésből), és az is látszik, beváltották-e: mikor, melyik rendelésben, mire.
 */
class EntitlementsRelationManager extends RelationManager
{
    protected static string $relationship = 'entitlements';

    protected static ?string $title = 'Bérletek és utalványok';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('pass_id')->label('Bérlet')
                ->relationship('pass', 'name', fn ($query) => $query->where('person_id', $this->getOwnerRecord()->getKey())),
            TextInput::make('label')->label('Megnevezés')->placeholder('pl. Ajándékutalvány')->maxLength(250),
            TextInput::make('coupon_code')->label('Kuponkód'),
            TextInput::make('value_huf')->label('Érték')->numeric()->suffix('Ft'),
            Select::make('status')->label('Állapot')->options(EntitlementStatus::class)->default(EntitlementStatus::Szabad)->required(),
            DatePicker::make('expires_at')->label('Lejárat'),
            Toggle::make('is_compensation')->label('Kompenzációs jóváírás')->inline(false),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordClasses(fn (PassEntitlement $record) => RowTone::entitlement($record))
            ->description(RowTone::legend(['ok' => 'beváltható', 'muted' => 'beváltva', 'alert' => 'lejárt']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('megnevezes')->label('Megnevezés')->wrap()
                    ->state(fn (PassEntitlement $record) => $record->title())
                    ->description(fn (PassEntitlement $record) => self::source($record)),
                TextColumn::make('coupon_code')->label('Kupon')->copyable()->placeholder('–'),
                TextColumn::make('value_huf')->label('Érték')->money('HUF', locale: 'hu', decimalPlaces: 0),
                TextColumn::make('allapot')->label('Állapot')->badge()
                    ->state(fn (PassEntitlement $record) => $record->displayStatus()->getLabel())
                    ->color(fn (PassEntitlement $record) => $record->displayStatus()->getColor()),
                TextColumn::make('bevaltva')->label('Beváltva')->wrap()->placeholder('még nem')
                    ->state(fn (PassEntitlement $record) => $record->status === EntitlementStatus::Felhasznalt
                        ? ($record->used_at?->format('Y.m.d.') ?? 'igen')
                        : null)
                    ->description(fn (PassEntitlement $record) => self::usedWhere($record)),
                TextColumn::make('expires_at')->label('Lejárat')->date('Y.m.d.')->placeholder('–'),
                IconColumn::make('is_compensation')->label('Kompenzáció')->boolean(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Állapot')->options(EntitlementStatus::class),
            ])
            ->headerActions([CreateAction::make()->label('Új alkalom')])
            ->recordActions([EditAction::make()]);
    }

    /** Honnan van: a vásárlás napja és a rendelés száma, és ha másnak küldték, a címzett. */
    private static function source(PassEntitlement $record): ?string
    {
        if (! $record->woo_order_id) {
            return null;
        }

        $order = $record->sourceOrder();
        $parts = array_filter([
            $order?->ordered_at ? 'vásárolva: '.$order->ordered_at->format('Y.m.d.') : null,
            '#'.($order?->number ?: $record->woo_order_id),
            $record->recipient_email ? 'címzett: '.$record->recipient_email : null,
        ]);

        return implode(' · ', $parts);
    }

    /** Hol váltották be: a rendelés száma, a túra, és ha nem a tulajdonosa váltotta be, a beváltó neve. */
    private static function usedWhere(PassEntitlement $record): ?string
    {
        if ($record->status !== EntitlementStatus::Felhasznalt) {
            return null;
        }

        $order = $record->usedOrder();
        $registration = $record->usedFor;
        $by = $order?->person ?? $registration?->person;
        $parts = array_filter([
            $record->used_order_id ? '#'.($order?->number ?: $record->used_order_id) : null,
            $registration?->tour?->name,
            $by && $by->id !== $record->person_id ? 'beváltotta: '.($by->full_name ?: $by->email) : null,
        ]);

        return $parts ? implode(' · ', $parts) : null;
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
