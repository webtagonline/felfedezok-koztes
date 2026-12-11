<?php

namespace App\Filament\Resources\Tours\RelationManagers;

use App\Filament\Resources\Registrations\RegistrationResource;
use App\Models\Participant;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * A túra résztvevői adatlapjai egy táblázatban, a „Felfedezok 2026 Turalistak”
 * oszloprendjében.
 */
class ParticipantSheetRelationManager extends RelationManager
{
    protected static string $relationship = 'participants';

    protected static ?string $title = 'Adatlapok';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('registration.person'))
            ->columns([
                TextColumn::make('registration.person.last_name')->label('Számlázási név')
                    ->state(fn (Participant $record) => $record->registration?->person?->full_name),
                TextColumn::make('registration.person.email')->label('E-mail')->copyable()->toggleable(),
                TextColumn::make('registration.person.phone')->label('Telefon')->toggleable(),
                TextColumn::make('registration.customer_note')->label('Rendelés megjegyzése')->limit(30)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('name')->label('Név')->searchable()->placeholder('nincs kitöltve'),
                IconColumn::make('can_swim')->label('Úszni tud?')->boolean(),
                TextColumn::make('weight_band')->label('Súly')->placeholder('–'),
                TextColumn::make('height_cm')->label('Magasság')->placeholder('–'),
                TextColumn::make('age_group')->label('Kor')->placeholder('–'),
                IconColumn::make('kayaked_before')->label('Kajakozott korábban?')->boolean(),
                TextColumn::make('experience')->label('Kajaktudás')->placeholder('–'),
                TextColumn::make('boat')->label('Egyes vagy páros')->placeholder('–'),
                TextColumn::make('referral')->label('Honnan hallott rólunk?')->limit(25)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('id')->label('Adatlap azonosító')
                    ->state(fn (Participant $record) => $record->legacy_rendeles_id ?? $record->id)
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('medical_consent')->label('Orvosi hozzájárulás')->boolean()->toggleable(),
                TextColumn::make('emergency_name')->label('Vészhelyzeti név')->toggleable(),
                TextColumn::make('emergency_phone')->label('Vészhelyzeti telefon')->toggleable(),
                TextColumn::make('health_note')->label('Egészségügyi megjegyzés')->limit(40)->placeholder('–')->toggleable(),
                IconColumn::make('own_boat')->label('Saját hajó')->boolean(),
                IconColumn::make('form_completed')->label('Kitöltve')->boolean(),
            ])
            ->filters([
                TernaryFilter::make('form_completed')->label('Adatlap kitöltve'),
            ])
            ->recordActions([
                Action::make('jelentkezes')
                    ->label('Jelentkezés')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Participant $record) => RegistrationResource::getUrl('edit', ['record' => $record->registration_id])),
            ]);
    }
}
