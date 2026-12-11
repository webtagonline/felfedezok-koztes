<?php

namespace App\Filament\Resources\People\RelationManagers;

use App\Enums\EntitlementStatus;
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

/** Bérletalkalmak, utalványok és kompenzációs jóváírások a személyen. */
class EntitlementsRelationManager extends RelationManager
{
    protected static string $relationship = 'entitlements';

    protected static ?string $title = 'Bérletek és utalványok';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('pass_id')->label('Bérlet')
                ->relationship('pass', 'name', fn ($query) => $query->where('person_id', $this->getOwnerRecord()->getKey())),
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
            ->defaultSort('expires_at')
            ->columns([
                TextColumn::make('pass.name')->label('Bérlet')->placeholder('–'),
                TextColumn::make('coupon_code')->label('Kupon')->copyable()->placeholder('–'),
                TextColumn::make('value_huf')->label('Érték')->money('HUF', locale: 'hu', decimalPlaces: 0),
                TextColumn::make('status')->label('Állapot')->badge(),
                TextColumn::make('expires_at')->label('Lejárat')->date('Y.m.d.'),
                IconColumn::make('is_compensation')->label('Kompenzáció')->boolean(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Állapot')->options(EntitlementStatus::class),
            ])
            ->headerActions([CreateAction::make()->label('Új alkalom')])
            ->recordActions([EditAction::make()]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
