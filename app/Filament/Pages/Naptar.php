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

/** Naptár: a túrák listája hónapokra bontva, a telítettség színével, nyitott teendőkkel. */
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

    /** Mind, tengeri, hazai vagy kepzes. */
    #[Url]
    public string $kategoria = 'mind';

    public function setKategoria(string $kategoria): void
    {
        $this->kategoria = in_array($kategoria, ['mind', 'tengeri', 'hazai', 'kepzes'], true) ? $kategoria : 'mind';
    }

    /** Hónaponként a túrák listája, a kiválasztott hónaptól négy hónapra. */
    public function months(): array
    {
        $count = (int) config('felfedezok.telitettseg_honapok', 4);
        $from = $this->month()->copy()->startOfMonth();
        $until = $from->copy()->addMonths($count)->subDay();

        $tours = Tour::query()
            ->withOverview()
            ->whereDate('start_date', '>=', $from)
            ->whereDate('start_date', '<=', $until)
            ->when($this->kategoria !== 'mind', fn ($q) => $q->category($this->kategoria))
            ->orderBy('start_date')
            ->get()
            ->groupBy(fn (Tour $t) => $t->start_date->format('Y-m'));

        $months = [];
        for ($i = 0; $i < $count; $i++) {
            $month = $from->copy()->addMonths($i);
            $months[] = [
                'date' => $month,
                'tours' => ($tours->get($month->format('Y-m')) ?? collect())->map(fn (Tour $t) => [
                    'dates' => $t->start_date->format('m.d.').($t->end_date && ! $t->end_date->isSameDay($t->start_date) ? '–'.$t->end_date->format('m.d.') : ''),
                    'name' => $t->name,
                    'type' => $t->type?->getLabel(),
                    'headcount' => $t->confirmedHeadcount(),
                    'minimum' => $t->minimum(),
                    'maximum' => $t->capacity_max,
                    'ok' => $t->confirmedHeadcount() >= $t->minimum(),
                    'tasks' => (int) $t->open_tasks_count,
                    'guides' => $t->guides->pluck('name')->implode(', '),
                    'url' => TourResource::getUrl('edit', ['record' => $t]),
                ])->values()->all(),
            ];
        }

        return $months;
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
