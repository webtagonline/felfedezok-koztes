<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Registrations\RegistrationResource;
use App\Filament\Resources\Tours\TourResource;
use App\Models\Tour;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Irányítópult: a következő napok túrái telítettséggel. */
class UpcomingToursWidget extends TableWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $days = config('felfedezok.telitettseg_napok', 14);

        return $table
            ->heading("Túrák a következő {$days} napban")
            ->query(fn () => Tour::query()->withOverview()->upcoming($days))
            ->paginated(false)
            ->columns([
                TextColumn::make('start_date')->label('Kezdés')->date('Y.m.d.'),
                TextColumn::make('name')->label('Túra')->wrap()
                    ->url(fn (Tour $record) => TourResource::getUrl('edit', ['record' => $record])),
                TextColumn::make('letszam')->label('Létszám')
                    ->state(fn (Tour $record) => $record->confirmedHeadcount().($record->capacity_max ? ' / '.$record->capacity_max : ''))
                    ->badge()
                    ->color(fn (Tour $record) => $record->signal()->getColor()),
                TextColumn::make('guides.name')->label('Túravezetők')->listWithLineBreaks()->placeholder('nincs kijelölve'),
                TextColumn::make('open_tasks_count')->label('Teendő')->badge()->color(fn ($state) => $state ? 'warning' : 'gray'),
            ])
            ->recordActions([
                Action::make('resztvevok')
                    ->label('Résztvevők')
                    ->icon('heroicon-o-users')
                    ->url(fn (Tour $record) => RegistrationResource::getUrl('index', ['tour' => $record->getKey()])),
            ])
            ->emptyStateHeading('Nincs túra a következő napokban');
    }
}
