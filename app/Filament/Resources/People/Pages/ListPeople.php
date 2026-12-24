<?php

namespace App\Filament\Resources\People\Pages;

use App\Filament\Resources\People\PersonResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListPeople extends ListRecords
{
    protected static string $resource = PersonResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    /** Gyors időszak-gombok; a szűkítést és az időszak számait a lista lekérdezése adja (PersonResource::period()). */
    public function getTabs(): array
    {
        return [
            'mind' => Tab::make('Mind'),
            'iden' => Tab::make('Idén'),
            'harom_ev' => Tab::make('Elmúlt 3 év'),
        ];
    }
}
