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

/**
 * Naptár: alapból havi naptárnézet (a több napos túra sávként húzódik a napjain), a telítettség színével;
 * átváltható a hónapokra bontott listára, ahol a nyitott teendők is látszanak.
 */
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

    /** naptar (alapértelmezett) vagy lista. */
    #[Url]
    public string $nezet = 'naptar';

    public function setNezet(string $nezet): void
    {
        $this->nezet = $nezet === 'lista' ? 'lista' : 'naptar';
    }

    /**
     * A kiválasztott hónap naptárrácsa: hetek hétfőtől vasárnapig, a túrák sávként (a hétvégén túlnyúló túra a
     * következő hét elején folytatódik). Egy héten belül az egymást átfedő túrák külön sorba kerülnek.
     *
     * @return array{count: int, weeks: array<int, array{days: array, segments: array, lanes: int}>}
     */
    public function calendar(): array
    {
        $month = $this->month();
        $monthStart = $month->copy()->startOfMonth();
        $monthEnd = $month->copy()->endOfMonth()->startOfDay();
        $gridStart = $monthStart->copy()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $monthEnd->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay();

        $tours = Tour::query()
            ->withOverview()
            ->whereDate('start_date', '<=', $gridEnd)
            ->where(fn ($query) => $query
                ->whereDate('end_date', '>=', $gridStart)
                ->orWhere(fn ($single) => $single->whereNull('end_date')->whereDate('start_date', '>=', $gridStart)))
            ->when($this->kategoria !== 'mind', fn ($query) => $query->category($this->kategoria))
            ->orderBy('start_date')
            ->orderByDesc('end_date')
            ->get()
            ->map(function (Tour $tour) {
                $start = $tour->start_date->copy()->startOfDay();
                $end = ($tour->end_date ?? $tour->start_date)->copy()->startOfDay();

                return [
                    'start' => $start,
                    'end' => $end->lt($start) ? $start : $end,
                    'name' => $tour->name,
                    'headcount' => $tour->confirmedHeadcount(),
                    'ok' => $tour->confirmedHeadcount() >= $tour->minimum(),
                    'url' => TourResource::getUrl('edit', ['record' => $tour]),
                    'title' => $start->format('Y.m.d.').($end->gt($start) ? '–'.$end->format('m.d.') : '').' · '.$tour->name
                        .' · '.$tour->confirmedHeadcount().' fő (min. '.$tour->minimum().($tour->capacity_max !== null ? ', max. '.$tour->capacity_max : '').')'
                        .($tour->guides->isNotEmpty() ? ' · '.$tour->guides->pluck('name')->implode(', ') : '')
                        .((int) $tour->open_tasks_count > 0 ? ' · '.$tour->open_tasks_count.' teendő' : ''),
                ];
            });

        $weeks = [];
        for ($weekStart = $gridStart->copy(); $weekStart->lte($gridEnd); $weekStart = $weekStart->copy()->addWeek()) {
            $weekEnd = $weekStart->copy()->addDays(6);

            $days = [];
            for ($i = 0; $i < 7; $i++) {
                $date = $weekStart->copy()->addDays($i);
                $days[] = ['date' => $date, 'inMonth' => $date->month === $month->month, 'today' => $date->isToday()];
            }

            $lanes = [];
            $segments = [];
            foreach ($tours as $tour) {
                if ($tour['end']->lt($weekStart) || $tour['start']->gt($weekEnd)) {
                    continue;
                }

                $from = $tour['start']->lt($weekStart) ? 0 : (int) abs($weekStart->diffInDays($tour['start']));
                $to = $tour['end']->gt($weekEnd) ? 6 : (int) abs($weekStart->diffInDays($tour['end']));

                // Az első sor, ahol a túra nem ütközik a már elhelyezettekkel.
                $lane = 0;
                while (isset($lanes[$lane]) && $lanes[$lane] >= $from) {
                    $lane++;
                }
                $lanes[$lane] = $to;

                $segments[] = [
                    'from' => $from,
                    'span' => $to - $from + 1,
                    'lane' => $lane,
                    'continued' => $tour['start']->lt($weekStart),
                    'continues' => $tour['end']->gt($weekEnd),
                ] + $tour;
            }

            $weeks[] = ['days' => $days, 'segments' => $segments, 'lanes' => max(2, count($lanes))];
        }

        return [
            'count' => $tours->filter(fn (array $tour) => $tour['start']->lte($monthEnd) && $tour['end']->gte($monthStart))->count(),
            'weeks' => $weeks,
        ];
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
