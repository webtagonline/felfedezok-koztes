<?php

namespace App\Filament\Resources\Registrations\Pages;

use App\Filament\Resources\Registrations\RegistrationResource;
use App\Filament\Resources\Tours\TourResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRegistration extends EditRecord
{
    protected static string $resource = RegistrationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('tura')
                ->label('Túra megnyitása')
                ->color('gray')
                ->icon('heroicon-o-map')
                ->url(fn () => TourResource::getUrl('edit', ['record' => $this->getRecord()->tour_id])),
            DeleteAction::make(),
        ];
    }
}
