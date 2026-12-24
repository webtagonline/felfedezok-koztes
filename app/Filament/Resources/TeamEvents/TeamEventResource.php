<?php

namespace App\Filament\Resources\TeamEvents;

use App\Enums\TeamEventStatus;
use App\Filament\RelationManagers\LedgerEntriesRelationManager;
use App\Filament\RelationManagers\TasksRelationManager;
use App\Filament\Resources\TeamEvents\Pages\CreateTeamEvent;
use App\Filament\Resources\TeamEvents\Pages\EditTeamEvent;
use App\Filament\Resources\TeamEvents\Pages\ListTeamEvents;
use App\Models\TeamEvent;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class TeamEventResource extends Resource
{
    protected static ?string $model = TeamEvent::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

    protected static string|UnitEnum|null $navigationGroup = 'Pénzügy';

    protected static ?int $navigationSort = 3;

    /** Egyelőre nem szerepel a menüben; a címén továbbra is elérhető. */
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static ?string $modelLabel = 'csapatépítő';

    protected static ?string $pluralModelLabel = 'csapatépítők';

    protected static ?string $recordTitleAttribute = 'client_name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('client_name')->label('Megrendelő cég')->required(),
            TextInput::make('contact_name')->label('Kapcsolattartó'),
            Select::make('status')->label('Állapot')->options(TeamEventStatus::class)->default(TeamEventStatus::Ajanlatkeres)->required(),
            TextInput::make('email')->label('E-mail')->email(),
            TextInput::make('phone')->label('Telefon'),
            DatePicker::make('event_date')->label('Időpont'),
            TextInput::make('headcount')->label('Létszám')->numeric(),
            TextInput::make('location')->label('Helyszín')->columnSpan(2),
            Textarea::make('notes')->label('Megjegyzés')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('event_date', 'desc')
            ->columns([
                TextColumn::make('event_date')->label('Időpont')->date('Y.m.d.')->sortable()->placeholder('–'),
                TextColumn::make('client_name')->label('Megrendelő')->searchable(),
                TextColumn::make('headcount')->label('Létszám')->alignCenter()->placeholder('–'),
                TextColumn::make('status')->label('Állapot')->badge(),
                TextColumn::make('contact_name')->label('Kapcsolattartó')->placeholder('–'),
            ])
            ->filters([SelectFilter::make('status')->label('Állapot')->options(TeamEventStatus::class)])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [
            'penzugy' => LedgerEntriesRelationManager::class,
            'teendok' => TasksRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTeamEvents::route('/'),
            'create' => CreateTeamEvent::route('/create'),
            'edit' => EditTeamEvent::route('/{record}/edit'),
        ];
    }
}
