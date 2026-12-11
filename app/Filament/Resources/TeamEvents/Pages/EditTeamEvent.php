<?php

namespace App\Filament\Resources\TeamEvents\Pages;

use App\Filament\Resources\TeamEvents\TeamEventResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTeamEvent extends EditRecord
{
    protected static string $resource = TeamEventResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
