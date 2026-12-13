<?php

namespace App\Filament\Resources\People\Pages;

use App\Filament\Resources\People\PersonResource;
use App\Models\Person;
use App\Services\PersonMerger;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditPerson extends EditRecord
{
    protected static string $resource = PersonResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('osszevonas')
                ->label('Összevonás másik ügyféllel')
                ->icon('heroicon-o-arrows-pointing-in')
                ->color('gray')
                ->modalHeading('Összevonás másik ügyféllel')
                ->modalDescription('A kiválasztott ügyfél jelentkezései, befizetései, adatlapjai, bérletei és webshop-rendelései ehhez az ügyfélhez kerülnek, az e-mail-címe pedig ennek az ügyfélnek a további címe lesz. A kiválasztott rekord megszűnik. Nem visszavonható.')
                ->modalSubmitActionLabel('Összevonom')
                ->schema([
                    Select::make('other')
                        ->label('Melyik ügyfél olvadjon bele ebbe?')
                        ->searchable()
                        ->required()
                        ->getSearchResultsUsing(fn (string $search) => Person::query()
                            ->whereKeyNot($this->record->getKey())
                            ->where(fn ($q) => $q->where('email', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%")
                                ->orWhere('first_name', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%"))
                            ->limit(30)
                            ->get()
                            ->mapWithKeys(fn (Person $p) => [$p->id => "{$p->full_name} – {$p->email}".($p->phone ? " – {$p->phone}" : '')])
                            ->all())
                        ->getOptionLabelUsing(fn ($value) => ($p = Person::find($value)) ? "{$p->full_name} – {$p->email}" : null),
                ])
                ->action(function (array $data) {
                    $other = Person::find($data['other']);
                    if (! $other) {
                        return;
                    }

                    app(PersonMerger::class)->merge($this->record, $other);
                    $this->record->refresh();
                    $this->fillForm();

                    Notification::make()->title('Összevonva')->body("{$other->email} mostantól ennek az ügyfélnek a további címe.")->success()->send();
                }),
            DeleteAction::make(),
        ];
    }
}
