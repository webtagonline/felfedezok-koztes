<?php

namespace App\Filament\Tv\Resources\MyTours\RelationManagers;

use App\Models\Participant;
use Filament\Actions\Action;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

/**
 * A túra résztvevői a túravezetőnek: elérhetőség, adatlap, egészségügyi megjegyzés,
 * jelenlét rögzítése. Más módosítást a túravezető nem végezhet.
 */
class ParticipantsRelationManager extends RelationManager
{
    protected static string $relationship = 'participants';

    protected static ?string $title = 'Résztvevők';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->modifyQueryUsing(fn ($query) => $query->with(['registration.person', 'assignedBoat']))
            ->columns([
                TextColumn::make('name')->label('Név')->placeholder('adatlap hiányzik')
                    ->description(fn (Participant $record) => $record->phone ?: $record->registration?->person?->phone),
                IconColumn::make('form_completed')->label('Adatlap')->boolean(),
                IconColumn::make('own_boat')->label('Saját hajó')->boolean(),
                TextColumn::make('boat')->label('Hajó')->placeholder('–'),
                TextColumn::make('assignedBoat.name')->label('Klubhajó')->placeholder('–'),
                TextColumn::make('transfer_from')->label('Transzfer')
                    ->state(fn (Participant $record) => $record->transfer_requested ? ($record->transfer_from ?: 'igen') : null)
                    ->placeholder('–'),
                TextColumn::make('room')->label('Szoba')->placeholder('–'),
                TextColumn::make('days_attending')->label('Napok')->suffix(' nap')->placeholder('teljes'),
                ToggleColumn::make('attended')->label('Megjelent'),
            ])
            ->recordActions([
                Action::make('adatlap')
                    ->label('Adatlap')
                    ->icon('heroicon-o-document-text')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Bezárás')
                    ->schema([
                        TextEntry::make('name')->label('Név'),
                        TextEntry::make('phone')->label('Telefon')->placeholder('–'),
                        TextEntry::make('age_group')->label('Korcsoport')->placeholder('–'),
                        TextEntry::make('weight_band')->label('Súly')->placeholder('–'),
                        TextEntry::make('height_cm')->label('Magasság (cm)')->placeholder('–'),
                        TextEntry::make('experience')->label('Tapasztalat')->placeholder('–'),
                        IconEntry::make('can_swim')->label('Tud úszni')->boolean(),
                        TextEntry::make('emergency_name')->label('Értesítendő')->placeholder('–'),
                        TextEntry::make('emergency_phone')->label('Vészhelyzeti telefon')->placeholder('–'),
                        TextEntry::make('health_note')->label('Egészségügyi megjegyzés')->placeholder('nincs'),
                        TextEntry::make('health_review')->label('Eü. nyilatkozat elbírálása')->badge()->placeholder('még nincs elbírálva'),
                        TextEntry::make('logistics_note')->label('Étkezés, csomagleadás, járat')->placeholder('–'),
                    ]),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
