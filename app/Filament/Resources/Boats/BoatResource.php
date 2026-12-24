<?php

namespace App\Filament\Resources\Boats;

use App\Filament\Resources\Boats\Pages\CreateBoat;
use App\Filament\Resources\Boats\Pages\EditBoat;
use App\Filament\Resources\Boats\Pages\ListBoats;
use App\Models\Boat;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/** A klubhajók listája; a túrák Adatlapok fülén ebből osztják a hajókat. */
class BoatResource extends Resource
{
    protected static ?string $model = Boat::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-lifebuoy';

    protected static string|UnitEnum|null $navigationGroup = 'Beállítások';

    protected static ?string $modelLabel = 'hajó';

    protected static ?string $pluralModelLabel = 'hajópark';

    protected static ?string $navigationLabel = 'Hajópark';

    /** Egyelőre nem szerepel a menüben; a címén továbbra is elérhető. */
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('name')->label('Név')->required()->helperText('Ahogy a csapat hívja, pl. „Sárga Sportive”.'),
            TextInput::make('model')->label('Típus')->placeholder('pl. Valley Etain 17.7'),
            Select::make('seats')->label('Ülések')->options(['egyes' => 'Egyes', 'paros' => 'Páros'])->default('egyes')->required(),
            TextInput::make('length_m')->label('Hossz')->numeric()->suffix('m'),
            Toggle::make('active')->label('Használatban')->default(true)->inline(false),
            Textarea::make('notes')->label('Megjegyzés')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Név')->searchable(),
                TextColumn::make('model')->label('Típus')->placeholder('–')->searchable(),
                TextColumn::make('seats')->label('Ülések')->formatStateUsing(fn ($state) => $state === 'paros' ? 'Páros' : 'Egyes'),
                TextColumn::make('length_m')->label('Hossz')->suffix(' m')->placeholder('–'),
                IconColumn::make('active')->label('Használatban')->boolean(),
            ])
            ->filters([TernaryFilter::make('active')->label('Használatban')])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBoats::route('/'),
            'create' => CreateBoat::route('/create'),
            'edit' => EditBoat::route('/{record}/edit'),
        ];
    }
}
