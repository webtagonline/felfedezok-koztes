<?php

namespace App\Filament\Pages;

use App\Enums\TaskStatus;
use App\Filament\Resources\Tours\TourResource;
use App\Models\Task;
use App\Models\Tour;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use UnitEnum;

/** Havi naptár: túrák a telítettség színével, nyitott teendőkkel. */
class Naptar extends Page
{
    protected string $view = 'filament.pages.naptar';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static string|UnitEnum|null $navigationGroup = 'Túrák';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Naptár';

    #[Url]
    public ?string $honap = null;

    public function mount(): void
    {
        $this->honap ??= now()->format('Y-m');
    }

    public function month(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', ($this->honap ?: now()->format('Y-m')).'-01')->startOfDay();
    }

    public function elozo(): void
    {
        $this->honap = $this->month()->subMonth()->format('Y-m');
    }

    public function kovetkezo(): void
    {
        $this->honap = $this->month()->addMonth()->format('Y-m');
    }

    public function maiHonap(): void
    {
        $this->honap = now()->format('Y-m');
    }

    /** Hetek listája, naponként a túrákkal (egy túra minden napján megjelenik). */
    public function weeks(): array
    {
        $start = $this->month()->startOfWeek(Carbon::MONDAY);
        $end = $this->month()->endOfMonth()->endOfWeek(Carbon::SUNDAY);

        $tours = Tour::query()
            ->withOverview()
            ->whereDate('start_date', '<=', $end)
            ->where(fn ($q) => $q->whereDate('end_date', '>=', $start)->orWhere(fn ($q) => $q->whereNull('end_date')->whereDate('start_date', '>=', $start)))
            ->orderBy('start_date')
            ->get();

        $weeks = [];
        for ($day = $start->copy(); $day <= $end; $day->addDay()) {
            $dayTours = $tours->filter(fn (Tour $t) => $t->start_date
                && $day->betweenIncluded($t->start_date, $t->end_date ?? $t->start_date));

            $weeks[$day->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d')][] = [
                'date' => $day->copy(),
                'inMonth' => $day->month === $this->month()->month,
                'isToday' => $day->isToday(),
                'tours' => $dayTours->map(fn (Tour $t) => [
                    'name' => $t->name,
                    'url' => TourResource::getUrl('edit', ['record' => $t]),
                    'signal' => $t->signal(),
                    'headcount' => $t->confirmedHeadcount(),
                    'capacity' => $t->capacity_max,
                    'tasks' => (int) $t->open_tasks_count,
                    'isStart' => $t->start_date->isSameDay($day),
                ])->values()->all(),
            ];
        }

        return array_values($weeks);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('ujTeendo')
                ->label('Teendő túrához')
                ->icon('heroicon-o-plus')
                ->schema([
                    Select::make('tour_id')->label('Túra')
                        ->options(fn () => Tour::query()
                            ->whereDate('start_date', '>=', $this->month()->copy()->subMonth())
                            ->orderBy('start_date')
                            ->get()
                            ->mapWithKeys(fn (Tour $t) => [$t->id => $t->displayName()]))
                        ->searchable()
                        ->required(),
                    TextInput::make('title')->label('Teendő')->required(),
                    DatePicker::make('due_date')->label('Határidő'),
                ])
                ->action(function (array $data) {
                    Task::create([
                        'title' => $data['title'],
                        'due_date' => $data['due_date'] ?? null,
                        'status' => TaskStatus::Nyitott,
                        'taskable_type' => 'tour',
                        'taskable_id' => $data['tour_id'],
                    ]);

                    Notification::make()->title('Teendő rögzítve')->success()->send();
                }),
        ];
    }
}
