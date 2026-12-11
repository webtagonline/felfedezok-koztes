<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Registrations\RegistrationResource;
use App\Filament\Resources\Tours\TourResource;
use App\Models\Registration;
use App\Models\Tour;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Túrák telítettsége: a közelgő túrák egymás mellett, oszloponként, alattuk a jelentkezők.
 * Az oszlop feje piros, amíg a túra nem érte el a minimumot, onnan zöld.
 */
class Telitettseg extends Page
{
    protected string $view = 'filament.pages.telitettseg';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-view-columns';

    protected static string|UnitEnum|null $navigationGroup = 'Túrák';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Túrák telítettsége';

    protected static ?string $slug = 'telitettseg';

    /** Mind, tengeri, hazai vagy kepzes. */
    #[Url]
    public string $kategoria = 'mind';

    public function setKategoria(string $kategoria): void
    {
        $this->kategoria = in_array($kategoria, ['mind', 'tengeri', 'hazai', 'kepzes'], true) ? $kategoria : 'mind';
    }

    /** @return array<int, array<string, mixed>> */
    public function columns(): array
    {
        $tours = Tour::query()
            ->withOverview()
            ->upcoming()
            ->when($this->kategoria !== 'mind', fn (Builder $q) => $q->category($this->kategoria))
            ->with(['registrations' => fn ($q) => $q
                ->whereIn('status', Tour::CONFIRMED_STATUSES)
                ->withSum('payments as paid_total', 'amount')
                ->with(['person', 'participants', 'tour'])
                ->orderBy('created_at')])
            ->get();

        return $tours->map(fn (Tour $tour) => [
            'id' => $tour->id,
            'month' => $tour->start_date->format('Y.m.'),
            'dates' => $tour->start_date->format('m.d.').($tour->end_date && ! $tour->end_date->isSameDay($tour->start_date) ? '–'.$tour->end_date->format('m.d.') : ''),
            'name' => $tour->name,
            'level' => collect([$tour->level_min?->getLabel(), $tour->level_max?->getLabel()])->filter()->unique()->implode('–'),
            'headcount' => $tour->confirmedHeadcount(),
            'minimum' => $tour->minimum(),
            'maximum' => $tour->capacity_max,
            'ok' => $tour->confirmedHeadcount() >= $tour->minimum(),
            'tasks' => (int) $tour->open_tasks_count,
            'participantsUrl' => RegistrationResource::getUrl('index', ['tour' => $tour->id]),
            'tourUrl' => TourResource::getUrl('edit', ['record' => $tour]),
            'rows' => $this->rows($tour),
        ])->all();
    }

    /** Helyenként egy sor: név és rövid megjegyzések. */
    private function rows(Tour $tour): array
    {
        $rows = [];

        foreach ($tour->registrations as $registration) {
            /** @var Registration $registration */
            $notes = [];
            if (! $registration->isPaidInFull()) {
                $notes[] = 'előleg';
            }

            $participants = $registration->participants->values();
            for ($i = 0; $i < max(1, $registration->headcount); $i++) {
                $participant = $participants->get($i);
                $rowNotes = $notes;
                if ($participant?->own_boat) {
                    $rowNotes[] = 'saját hajó';
                }
                if (! $participant?->form_completed) {
                    $rowNotes[] = 'adatlap hiányzik';
                }

                $rows[] = [
                    'name' => $participant?->name ?: ($i === 0 ? $registration->person?->full_name : $registration->person?->full_name.' +'.$i),
                    'notes' => implode(', ', $rowNotes),
                    'url' => RegistrationResource::getUrl('edit', ['record' => $registration]),
                ];
            }
        }

        return $rows;
    }
}
