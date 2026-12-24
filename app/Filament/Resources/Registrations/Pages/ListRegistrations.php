<?php

namespace App\Filament\Resources\Registrations\Pages;

use App\Filament\Resources\Registrations\RegistrationResource;
use App\Models\Tour;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;
use App\Support\RowTone;

class ListRegistrations extends ListRecords
{
    protected static string $resource = RegistrationResource::class;

    /** A Túrák telítettsége nézetből érkezve erre a túrára szűr. */
    #[Url]
    public ?int $tour = null;

    public function getTitle(): string|Htmlable
    {
        if ($this->tour && ($tour = Tour::find($this->tour))) {
            return 'Résztvevők: '.$tour->displayName();
        }

        return 'Résztvevők listája';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('osszes')
                ->label('Összes túra')
                ->color('gray')
                ->visible(fn () => (bool) $this->tour)
                ->action(fn () => $this->tour = null),
            CreateAction::make()
                ->url(fn () => RegistrationResource::getUrl('create', array_filter(['tour' => $this->tour]))),
        ];
    }

    /** Jelmagyarázat a sorok bal szélén lévő színsávhoz. */
    public function getSubheading(): string|Htmlable|null
    {
        return RowTone::legend(['ok' => 'kifizetve', 'warn' => 'van hátraléka', 'alert' => 'a hátralék határideje lejárt', 'info' => 'várólistás', 'muted' => 'lemondta vagy átjelentkezett']);
    }
}
