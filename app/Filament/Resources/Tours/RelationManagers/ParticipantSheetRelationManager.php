<?php

namespace App\Filament\Resources\Tours\RelationManagers;

use App\Filament\Resources\Registrations\RegistrationResource;
use App\Filament\Resources\Registrations\RelationManagers\ParticipantsRelationManager;
use App\Models\Boat;
use App\Models\Participant;
use App\Support\FormReminder;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Throwable;
use App\Support\RowTone;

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
            ->recordClasses(fn (Participant $record) => RowTone::participant($record))
            ->description(RowTone::legend(['ok' => 'adatlap rendben', 'warn' => 'adatlap hiányzik', 'alert' => 'egészségügyi egyeztetés kell']))
            // Összevont, többsoros oszlopok: így a teljes adatlap vízszintes görgetés nélkül látszik.
            ->columns([
                TextColumn::make('name')->label('Résztvevő')->searchable()->placeholder('nincs kitöltve')->weight('bold')->wrap()
                    ->icon(fn (Participant $record) => $record->form_completed ? 'heroicon-m-check-circle' : 'heroicon-m-exclamation-circle')
                    ->iconColor(fn (Participant $record) => $record->form_completed ? 'success' : 'warning')
                    ->tooltip(fn (Participant $record) => $record->form_completed ? 'Az adatlap ki van töltve' : 'Az adatlap még hiányzik')
                    ->description(fn (Participant $record) => self::lines([
                        self::joined([$record->age_group, $record->weight_band, $record->height_cm ? $record->height_cm.' cm' : null]),
                        $record->form_completed ? null : self::reminded($record),
                    ])),
                TextColumn::make('billing_name')->label('Vevő')->wrap()
                    ->state(fn (Participant $record) => $record->registration?->person?->full_name)
                    ->description(fn (Participant $record) => self::lines([
                        $record->registration?->person?->email,
                        $record->registration?->person?->phone,
                    ])),
                TextColumn::make('experience')->label('Kajaktudás')->placeholder('–')->wrap()
                    ->description(fn (Participant $record) => self::lines([
                        self::joined([
                            $record->can_swim === null ? null : 'úszik: '.($record->can_swim ? 'igen' : 'nem'),
                            $record->kayaked_before === null ? null : 'kajakozott: '.($record->kayaked_before ? 'igen' : 'nem'),
                        ]),
                        $record->boat ? 'hajó: '.$record->boat : null,
                    ])),
                TextColumn::make('emergency_name')->label('Vészhelyzet')->placeholder('–')->wrap()
                    ->description(fn (Participant $record) => $record->emergency_phone),
                TextColumn::make('health_review')->label('Egészség')->badge()->placeholder('nincs elbírálva')
                    ->description(fn (Participant $record) => self::lines([
                        $record->medical_consent === null ? null : 'orvosi hozzájárulás: '.($record->medical_consent ? 'van' : 'nincs'),
                        $record->health_note,
                    ])),
                // Eddig kézzel a Turalistak lapjaira írt oszlopok.
                SelectColumn::make('assigned_boat_id')->label('Klubhajó')
                    ->options(fn () => Boat::active()->orderBy('name')->get()->mapWithKeys(fn (Boat $boat) => [$boat->id => $boat->label()])->all())
                    ->placeholder(fn (Participant $record) => $record->own_boat ? 'saját hajó' : '–')
                    ->disabled(fn (Participant $record) => $record->own_boat),
                TextColumn::make('logisztika')->label('Logisztika')->placeholder('–')->wrap()
                    ->state(fn (Participant $record) => self::joined([
                        $record->days_attending ? $record->days_attending.' nap' : null,
                        $record->transfer_requested ? 'transzfer: '.($record->transfer_from ?: 'igen').' ('.($record->transfer_paid ? 'kifizetve' : 'nincs kifizetve').')' : null,
                        $record->room ? 'szoba: '.$record->room : null,
                        $record->accommodation_paid ? 'szállás fizetve' : null,
                        $record->logistics_note,
                    ])),
                TextColumn::make('registration.customer_note')->label('Rendelés megjegyzése')->wrap()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('referral')->label('Honnan hallott rólunk?')->wrap()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('form_id')->label('Adatlap azonosító')
                    ->state(fn (Participant $record) => $record->legacy_rendeles_id ?? $record->id)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('form_completed')->label('Adatlap kitöltve'),
                TernaryFilter::make('transfer_requested')->label('Transzfert kér'),
                TernaryFilter::make('own_boat')->label('Saját hajó'),
            ])
            ->headerActions([
                // Egy levél vevőnként, akkor is, ha több adatlapja hiányzik.
                Action::make('emlekezteto_mind')
                    ->label('Emlékeztető a hiányzó adatlapokról')
                    ->icon('heroicon-o-envelope')
                    ->visible(fn () => FormReminder::pending($this->getOwnerRecord())->isNotEmpty())
                    ->requiresConfirmation()
                    ->modalHeading('Adatlap-emlékeztető e-mail')
                    ->modalDescription(fn () => self::bulkSummary(FormReminder::pending($this->getOwnerRecord())))
                    ->modalSubmitActionLabel('Küldés')
                    ->action(function () {
                        $sent = 0;
                        $failed = [];
                        foreach (FormReminder::pending($this->getOwnerRecord()) as $registration) {
                            try {
                                FormReminder::send($registration);
                                $sent++;
                            } catch (Throwable $e) {
                                report($e);
                                $failed[] = $registration->person->email;
                            }
                        }

                        $notification = Notification::make()
                            ->title("Emlékeztető elküldve: {$sent} vevőnek")
                            ->body($failed ? 'Nem ment el: '.implode(', ', $failed) : null);
                        ($failed ? $notification->warning()->persistent() : $notification->success())->send();
                    }),
            ])
            ->recordActions([
                Action::make('emlekezteto')
                    ->label('Adatlap-emlékeztető e-mailben')
                    ->icon('heroicon-o-envelope')
                    ->iconButton()
                    ->visible(fn (Participant $record) => ! $record->form_completed && filled($record->registration?->person?->email))
                    ->requiresConfirmation()
                    ->modalHeading('Adatlap-emlékeztető e-mail')
                    ->modalDescription(fn (Participant $record) => 'A levél a vevőnek megy: '.$record->registration->person->full_name.' ('.$record->registration->person->email.').'
                        .($record->registration->form_reminded_at ? ' Utoljára '.$record->registration->form_reminded_at->format('Y.m.d. H:i').'-kor kapott emlékeztetőt.' : '')
                        .(FormReminder::mailerReady() ? '' : ' Figyelem: a levélküldés még nincs beállítva a szerveren, a levél nem megy ki.'))
                    ->modalSubmitActionLabel('Küldés')
                    ->action(function (Participant $record) {
                        try {
                            FormReminder::send($record->registration);
                        } catch (Throwable $e) {
                            report($e);
                            Notification::make()->title('A levél nem ment el')->body($e->getMessage())->danger()->persistent()->send();

                            return;
                        }

                        Notification::make()->title('Emlékeztető elküldve: '.$record->registration->person->email)->success()->send();
                    }),
                EditAction::make()->label('Szerkesztés')->iconButton(),
                Action::make('jelentkezes')
                    ->label('Jelentkezés')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->iconButton()
                    ->url(fn (Participant $record) => RegistrationResource::getUrl('edit', ['record' => $record->registration_id])),
            ]);
    }

    /** A megerősítő ablak szövege: hány vevő kap levelet, és ki kapott már korábban. */
    private static function bulkSummary(Collection $registrations): string
    {
        $already = $registrations->filter(fn ($registration) => $registration->form_reminded_at !== null)->count();

        return $registrations->count().' vevő kap levelet (akinek még hiányzik adatlapja ennél a túránál), vevőnként egyet.'
            .($already ? " Közülük {$already} már kapott korábban emlékeztetőt." : '')
            .(FormReminder::mailerReady() ? '' : ' Figyelem: a levélküldés még nincs beállítva a szerveren, a levelek nem mennek ki.');
    }

    /** Több adat egy sorban, ponttal elválasztva; az üresek kimaradnak. */
    private static function joined(array $parts): ?string
    {
        $parts = array_filter(array_map(fn ($part) => is_string($part) ? trim($part) : $part, $parts), fn ($part) => filled($part));

        return $parts ? implode(' · ', $parts) : null;
    }

    /** Több sor a cella alsó, halványabb részébe; hosszú szó (e-mail-cím) is törhet. */
    private static function lines(array $lines): ?HtmlString
    {
        $lines = array_filter($lines, fn ($line) => filled($line));

        return $lines
            ? new HtmlString('<span style="overflow-wrap:anywhere; white-space:normal;">'.implode('<br>', array_map(fn ($line) => e((string) $line), $lines)).'</span>')
            : null;
    }

    private static function reminded(Participant $record): ?string
    {
        $at = $record->registration?->form_reminded_at;

        return $at ? 'emlékeztető: '.$at->format('Y.m.d.') : null;
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
