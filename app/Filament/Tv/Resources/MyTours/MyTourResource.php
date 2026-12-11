<?php

namespace App\Filament\Tv\Resources\MyTours;

use App\Filament\Tv\Resources\MyTours\Pages\ListMyTours;
use App\Filament\Tv\Resources\MyTours\Pages\ViewMyTour;
use App\Filament\Tv\Resources\MyTours\RelationManagers\ParticipantsRelationManager;
use App\Models\Tour;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** A túravezető saját túrái. Az iroda minden túrát lát, a túravezető csak a hozzá rendelteket. */
class MyTourResource extends Resource
{
    protected static ?string $model = Tour::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map';

    protected static ?string $modelLabel = 'túra';

    protected static ?string $pluralModelLabel = 'saját túráim';

    protected static ?string $slug = 'turaim';

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->withOverview();
        $user = auth()->user();

        if ($user?->isOffice()) {
            return $query;
        }

        return $query->whereHas('guides', fn (Builder $q) => $q->where('user_id', $user?->getKey() ?? 0));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Túra')->columns(2)->schema([
                TextEntry::make('name')->label('Túra'),
                TextEntry::make('start_date')->label('Időpont')
                    ->state(fn (Tour $record) => $record->start_date?->format('Y.m.d.').($record->end_date && ! $record->end_date->isSameDay($record->start_date) ? ' – '.$record->end_date->format('Y.m.d.') : '')),
                TextEntry::make('letszam')->label('Létszám')
                    ->state(fn (Tour $record) => $record->confirmedHeadcount().($record->capacity_max ? ' / '.$record->capacity_max : '').' fő')
                    ->badge()
                    ->color(fn (Tour $record) => $record->signal()->getColor()),
                TextEntry::make('felszereles')->label('Saját hajóval érkezik')
                    ->state(fn (Tour $record) => $record->participants()->where('own_boat', true)->count().' fő'),
                TextEntry::make('meeting_point')->label('Találkozó')->placeholder('–'),
                TextEntry::make('meeting_time')->label('Találkozó ideje')->placeholder('–'),
                TextEntry::make('guides.name')->label('Túravezetők')->listWithLineBreaks(),
                TextEntry::make('group_link_url')->label('Csoportlink')->url(fn (Tour $record) => $record->group_link_url)->placeholder('–'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('start_date')
            ->modifyQueryUsing(fn (Builder $query) => $query->whereDate('start_date', '>=', today()->subDays(7)))
            ->columns([
                TextColumn::make('start_date')->label('Kezdés')->date('Y.m.d.'),
                TextColumn::make('name')->label('Túra')->wrap(),
                TextColumn::make('letszam')->label('Fő')
                    ->state(fn (Tour $record) => $record->confirmedHeadcount())
                    ->badge()
                    ->color(fn (Tour $record) => $record->signal()->getColor()),
            ])
            ->recordActions([ViewAction::make()->label('Résztvevők')]);
    }

    public static function getRelations(): array
    {
        return [ParticipantsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMyTours::route('/'),
            'view' => ViewMyTour::route('/{record}'),
        ];
    }
}
