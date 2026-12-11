<?php

namespace App\Filament\Resources\TeamEvents\Pages;

use App\Filament\Resources\TeamEvents\TeamEventResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTeamEvents extends ListRecords
{
    protected static string $resource = TeamEventResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
