<?php

namespace App\Filament\Resources\Tours\RelationManagers;

use App\Filament\Resources\Registrations\RegistrationResource;
use App\Filament\Resources\Registrations\RelationManagers\ParticipantsRelationManager;
use App\Models\Boat;
use App\Models\Participant;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * A túra résztvevői egy táblázatban, a „Felfedezok 2026 Turalistak” oszloprendjében,
 * kiegészítve azzal, amit eddig kézzel írtak a lapokra: klubhajó, transzfer, szoba, elbírálás.
 */
class ParticipantSheetRelationManager extends RelationManager
{
    protected static string $relationship = 'participants';

    protected static ?string $title = 'Adatlapok';

    public function form(Schema $schema): Schema
    {
        return $schema->components(ParticipantsRelationManager::formComponents());
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['registration.person', 'assignedBoat']))
            ->columns([
                TextColumn::make('billing_name')->label('Számlázási név')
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
                TextColumn::make('form_id')->label('Adatlap azonosító')
                    ->state(fn (Participant $record) => $record->legacy_rendeles_id ?? $record->id)
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('medical_consent')->label('Orvosi hozzájárulás')->boolean()->toggleable(),
                TextColumn::make('emergency_name')->label('Vészhelyzeti név')->toggleable(),
                TextColumn::make('emergency_phone')->label('Vészhelyzeti telefon')->toggleable(),
                TextColumn::make('health_note')->label('Egészségügyi megjegyzés')->limit(40)->placeholder('–')->toggleable(),
                TextColumn::make('health_review')->label('Eü. elbírálás')->badge()->placeholder('nincs elbírálva'),

                // Eddig kézzel a Turalistak lapjaira írt oszlopok.
                IconColumn::make('own_boat')->label('Saját hajó')->boolean(),
                SelectColumn::make('assigned_boat_id')->label('Klubhajó')
                    ->options(fn () => Boat::active()->orderBy('name')->get()->mapWithKeys(fn (Boat $boat) => [$boat->id => $boat->label()])->all())
                    ->placeholder('–')
                    ->disabled(fn (Participant $record) => $record->own_boat),
                TextColumn::make('days_attending')->label('Napok')->suffix(' nap')->placeholder('teljes')->toggleable(),
                TextColumn::make('transfer_from')->label('Transzfer')
                    ->state(fn (Participant $record) => $record->transfer_requested ? ($record->transfer_from ?: 'igen') : null)
                    ->description(fn (Participant $record) => $record->transfer_requested ? ($record->transfer_paid ? 'kifizetve' : 'nincs kifizetve') : null)
                    ->placeholder('–')
                    ->toggleable(),
                TextColumn::make('room')->label('Szoba')->placeholder('–')->toggleable(),
                IconColumn::make('accommodation_paid')->label('Szállás fizetve')->boolean()->toggleable(),
                TextColumn::make('logistics_note')->label('Étkezés, csomag, járat')->limit(30)->placeholder('–')->toggleable(),
                IconColumn::make('form_completed')->label('Kitöltve')->boolean(),
            ])
            ->filters([
                TernaryFilter::make('form_completed')->label('Adatlap kitöltve'),
                TernaryFilter::make('transfer_requested')->label('Transzfert kér'),
                TernaryFilter::make('own_boat')->label('Saját hajó'),
            ])
            ->recordActions([
                EditAction::make()->label('Szerkesztés'),
                Action::make('jelentkezes')
                    ->label('Jelentkezés')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Participant $record) => RegistrationResource::getUrl('edit', ['record' => $record->registration_id])),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
