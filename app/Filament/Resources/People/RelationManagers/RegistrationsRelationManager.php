<?php

namespace App\Filament\Resources\People\RelationManagers;

use App\Filament\Resources\Registrations\RegistrationResource;
use App\Models\Registration;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** A személy összes jelentkezése, a legújabb elöl. */
class RegistrationsRelationManager extends RelationManager
{
    protected static string $relationship = 'registrations';

    protected static ?string $title = 'Jelentkezések';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withOverview()->with('payments'))
            ->recordClasses(fn (\App\Models\Registration $record) => \App\Support\RowTone::registration($record))
            ->defaultSort('created_at', 'desc')
            ->columns(array_values(array_filter(
                RegistrationResource::overviewColumns(),
                fn ($column) => $column->getName() !== 'person.last_name',
            )))
            ->recordActions([
                Action::make('megnyit')
                    ->label('Megnyitás')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Registration $record) => RegistrationResource::getUrl('edit', ['record' => $record])),
            ]);
    }
}
