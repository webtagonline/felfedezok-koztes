<?php

namespace App\Filament\Resources\Guides;

use App\Enums\UserRole;
use App\Filament\Resources\Guides\Pages\CreateGuide;
use App\Filament\Resources\Guides\Pages\EditGuide;
use App\Filament\Resources\Guides\Pages\ListGuides;
use App\Models\Guide;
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
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class GuideResource extends Resource
{
    protected static ?string $model = Guide::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|UnitEnum|null $navigationGroup = 'Beállítások';

    protected static ?string $modelLabel = 'túravezető';

    protected static ?string $pluralModelLabel = 'túravezetők';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Név')->required(),
            TextInput::make('email')->label('E-mail')->email(),
            TextInput::make('phone')->label('Telefon'),
            TextInput::make('daily_fee')->label('Napidíj')->numeric()->suffix('Ft')
                ->helperText('A túravezetői díj számításához: napidíj × napok száma.'),
            Select::make('user_id')->label('Belépési fiók (túravezetői panel)')
                ->relationship('user', 'name', fn (Builder $query) => $query->where('role', UserRole::Turavezeto))
                ->searchable()
                ->preload(),
            Toggle::make('active')->label('Aktív')->default(true)->inline(false),
            Textarea::make('notes')->label('Megjegyzés')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount(['tours as upcoming_tours_count' => fn (Builder $q) => $q->whereDate('start_date', '>=', today())]))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Név')->searchable()->sortable(),
                TextColumn::make('phone')->label('Telefon')->placeholder('–'),
                TextColumn::make('daily_fee')->label('Napidíj')->money('HUF', locale: 'hu', decimalPlaces: 0),
                TextColumn::make('upcoming_tours_count')->label('Közelgő túrák')->alignCenter(),
                IconColumn::make('user_id')->label('Van fiókja')->boolean(),
                IconColumn::make('active')->label('Aktív')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGuides::route('/'),
            'create' => CreateGuide::route('/create'),
            'edit' => EditGuide::route('/{record}/edit'),
        ];
    }
}
