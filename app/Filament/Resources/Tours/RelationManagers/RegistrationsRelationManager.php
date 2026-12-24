<?php

namespace App\Filament\Resources\Tours\RelationManagers;

use App\Filament\Resources\Registrations\RegistrationResource;
use App\Models\Registration;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** A túra résztvevői a túra adatlapján; a részletek a jelentkezés adatlapján szerkeszthetők. */
class RegistrationsRelationManager extends RelationManager
{
    protected static string $relationship = 'registrations';

    protected static ?string $title = 'Résztvevők';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withOverview()->with('payments'))
            ->recordClasses(fn (\App\Models\Registration $record) => \App\Support\RowTone::registration($record))
            ->columns(RegistrationResource::overviewColumns(withTour: false))
            ->headerActions([
                Action::make('uj')
                    ->label('Új jelentkezés')
                    ->icon('heroicon-o-plus')
                    ->url(fn () => RegistrationResource::getUrl('create', ['tour' => $this->getOwnerRecord()->getKey()])),
            ])
            ->recordActions([
                Action::make('megnyit')
                    ->label('Megnyitás')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Registration $record) => RegistrationResource::getUrl('edit', ['record' => $record])),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
