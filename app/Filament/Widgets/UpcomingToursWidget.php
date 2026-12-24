<?php

namespace App\Filament\Widgets;

use App\Enums\TourStatus;
use App\Filament\Resources\Registrations\RegistrationResource;
use App\Filament\Resources\Tours\TourResource;
use App\Models\Tour;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Irányítópult: a következő öt túra – hány helyből mennyi foglalt, és hány adatlap hiányzik még. */
class UpcomingToursWidget extends TableWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 2];

    public function table(Table $table): Table
    {
        return $table
            ->heading('A következő 5 túra')
            ->description(\App\Support\RowTone::legend(['ok' => 'megvan a minimum', 'alert' => '30 napon belül indul, és nincs meg', 'warn' => 'még nincs meg']))
            ->query(fn () => Tour::query()
                ->withOverview()
                ->withCount(['participants as completed_forms_count' => fn ($query) => $query->where('form_completed', true)])
                ->whereDate('start_date', '>=', today())
                ->where('status', '!=', TourStatus::Elmaradt)
                ->orderBy('start_date')
                ->limit(5))
            ->paginated(false)
            ->recordClasses(fn (Tour $record) => \App\Support\RowTone::tour($record))
            ->columns([
                // A kezdőnap és a túravezetők a név alatt: a keskenyebb (bal oldali) dobozban így fér ki minden.
                TextColumn::make('name')->label('Túra')->wrap()->weight('bold')
                    ->description(fn (Tour $record) => $record->start_date?->format('Y.m.d.').' · '
                        .($record->guides->isNotEmpty() ? $record->guides->pluck('name')->implode(', ') : 'nincs túravezető kijelölve'))
                    ->url(fn (Tour $record) => TourResource::getUrl('edit', ['record' => $record])),
                TextColumn::make('helyek')->label('Foglalt / összes hely')
                    ->state(fn (Tour $record) => $record->capacity_max !== null
                        ? $record->confirmedHeadcount().' / '.(int) $record->capacity_max
                        : $record->confirmedHeadcount().' fő')
                    ->description(fn (Tour $record) => $record->capacity_max !== null
                        ? 'szabad: '.max(0, (int) $record->capacity_max - $record->confirmedHeadcount()).' · minimum: '.$record->minimum()
                        : 'nincs megadva maximum · minimum: '.$record->minimum())
                    ->badge()
                    ->color(fn (Tour $record) => $record->signal()->getColor()),
                // Kattintásra a túra résztvevőlistája nyílik meg, azokra szűrve, akiknek hiányzik az adatlapja.
                TextColumn::make('adatlap')->label('Kitöltetlen adatlap')
                    ->state(function (Tour $record) {
                        $missing = self::missingForms($record);

                        return $missing > 0 ? $missing.' fő' : ($record->confirmedHeadcount() > 0 ? 'mind kész' : '–');
                    })
                    ->badge()
                    ->color(fn (Tour $record) => self::missingForms($record) > 0 ? 'warning' : ($record->confirmedHeadcount() > 0 ? 'success' : 'gray'))
                    ->url(fn (Tour $record) => self::missingForms($record) > 0
                        ? RegistrationResource::getUrl('index', ['tour' => $record->getKey(), 'filters' => ['hianyzo_adatlap' => ['isActive' => 1]]])
                        : TourResource::getUrl('edit', ['record' => $record, 'relation' => 'adatlapok'])),
                TextColumn::make('open_tasks_count')->label('Teendő')->badge()->color(fn ($state) => $state ? 'warning' : 'gray'),
            ])
            ->recordActions([
                Action::make('resztvevok')
                    ->label('Résztvevők')
                    ->icon('heroicon-o-users')
                    ->iconButton()
                    ->url(fn (Tour $record) => RegistrationResource::getUrl('index', ['tour' => $record->getKey()])),
            ])
            ->emptyStateHeading('Nincs közelgő túra');
    }

    /** Ennyi résztvevőnek nincs még kitöltött adatlapja (a helyet foglaló jelentkezések létszámához mérve). */
    public static function missingForms(Tour $tour): int
    {
        return max(0, $tour->confirmedHeadcount() - (int) ($tour->completed_forms_count ?? 0));
    }
}
