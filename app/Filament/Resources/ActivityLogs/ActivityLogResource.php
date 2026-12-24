<?php

namespace App\Filament\Resources\ActivityLogs;

use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\People\PersonResource;
use App\Filament\Resources\Registrations\RegistrationResource;
use App\Filament\Resources\Tours\TourResource;
use App\Models\ActivityLog;
use App\Models\Participant;
use App\Models\Payment;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Napló: ki mit csinált, mit küldött a webshop, mit futtatott a rendszer – 180 napra visszamenőleg, kereshetően. */
class ActivityLogResource extends Resource
{
    protected static ?string $model = ActivityLog::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|UnitEnum|null $navigationGroup = 'Beállítások';

    protected static ?string $modelLabel = 'naplóbejegyzés';

    protected static ?string $pluralModelLabel = 'napló';

    protected static ?string $navigationLabel = 'Napló';

    protected static ?string $slug = 'naplo';

    protected static ?int $navigationSort = 90;

    /** A naplóban használt típusnevek magyarul. */
    public const SUBJECTS = [
        'tour' => 'Túra', 'registration' => 'Jelentkezés', 'payment' => 'Befizetés', 'participant' => 'Résztvevő',
        'person' => 'Ügyfél', 'guide' => 'Túravezető', 'task' => 'Teendő', 'ledger_entry' => 'Könyvelési tétel',
        'team_event' => 'Csapatépítő', 'user' => 'Felhasználó', 'boat' => 'Hajó', 'tour_booking' => 'Szállásfoglalás',
        'pass' => 'Bérlet', 'pass_entitlement' => 'Bérletalkalom', 'location' => 'Helyszín', 'tour_family' => 'Túracsalád',
        'shop_order' => 'Webshop-rendelés',
    ];

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return static::logTable($table)
            ->filters([
                SelectFilter::make('log')->label('Fajta')->options(ActivityLog::LOGS),
                SelectFilter::make('event')->label('Esemény')->options(ActivityLog::EVENTS)->multiple(),
                SelectFilter::make('causer_name')->label('Ki')
                    ->options(fn () => ActivityLog::query()->whereNotNull('causer_name')->distinct()->orderBy('causer_name')->pluck('causer_name', 'causer_name')->all())
                    ->searchable(),
                SelectFilter::make('subject_type')->label('Mivel')->options(self::SUBJECTS),
                SelectFilter::make('source_site')->label('Webshop')
                    ->options(fn () => array_combine(array_keys(config('hid.sites')), array_keys(config('hid.sites')))),
                Filter::make('idoszak')->label('Időszak')
                    ->form([
                        DatePicker::make('from')->label('Ettől'),
                        DatePicker::make('until')->label('Eddig'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '<=', $d)))
                    ->indicateUsing(fn (array $data) => array_filter([
                        ($data['from'] ?? null) ? 'Ettől: '.$data['from'] : null,
                        ($data['until'] ?? null) ? 'Eddig: '.$data['until'] : null,
                    ])),
            ])
            ->filtersFormColumns(3);
    }

    /** Közös táblázat a Napló oldalnak és az Előzmények fülnek. */
    public static function logTable(Table $table, bool $withSubject = true): Table
    {
        return $table
            ->recordClasses(fn (ActivityLog $record) => $record->event === 'login_failed' ? \App\Support\RowTone::ALERT : null)
            ->defaultSort('id', 'desc')
            ->searchPlaceholder('Keresés: név, túra, e-mail, rendelésszám…')
            ->columns(array_values(array_filter([
                TextColumn::make('created_at')->label('Időpont')->dateTime('Y.m.d. H:i:s')->sortable(),
                TextColumn::make('log')->label('Fajta')->badge()
                    ->formatStateUsing(fn (string $state) => ActivityLog::LOGS[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'felhasznalo' => 'primary',
                        'webshop' => 'info',
                        'chatgpt' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('causer_name')->label('Ki')->searchable()->placeholder('–'),
                TextColumn::make('event')->label('Esemény')
                    ->formatStateUsing(fn (string $state) => ActivityLog::EVENTS[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'deleted', 'login_failed', 'error' => 'danger',
                        'created' => 'success',
                        default => null,
                    }),
                $withSubject
                    ? TextColumn::make('subject_label')->label('Mivel')->searchable()->wrap()
                        ->description(fn (ActivityLog $record) => self::SUBJECTS[$record->subject_type] ?? null)
                        ->url(fn (ActivityLog $record) => self::subjectUrl($record))
                        ->placeholder('–')
                    : null,
                TextColumn::make('description')->label('Mi történt')->searchable()->wrap(),
                TextColumn::make('external_ref')->label('Webshop-azonosító')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('ip')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])))
            ->recordActions([
                Action::make('reszletek')
                    ->label('Részletek')
                    ->icon('heroicon-o-magnifying-glass')
                    ->modalHeading(fn (ActivityLog $record) => (ActivityLog::EVENTS[$record->event] ?? $record->event).' – '.$record->created_at->format('Y.m.d. H:i:s'))
                    ->modalContent(fn (ActivityLog $record) => view('filament.activity.details', ['log' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Bezárás')
                    ->modalWidth('4xl'),
            ])
            ->recordAction('reszletek')
            ->paginated([25, 50, 100]);
    }

    public static function subjectUrl(ActivityLog $record): ?string
    {
        if (! $record->subject_id) {
            return null;
        }

        return match ($record->subject_type) {
            'tour' => TourResource::getUrl('edit', ['record' => $record->subject_id]),
            'registration' => RegistrationResource::getUrl('edit', ['record' => $record->subject_id]),
            'person' => PersonResource::getUrl('edit', ['record' => $record->subject_id]),
            'payment' => ($id = Payment::whereKey($record->subject_id)->value('registration_id')) ? RegistrationResource::getUrl('edit', ['record' => $id]) : null,
            'participant' => ($id = Participant::whereKey($record->subject_id)->value('registration_id')) ? RegistrationResource::getUrl('edit', ['record' => $id]) : null,
            default => null,
        };
    }

    public static function getPages(): array
    {
        return ['index' => ListActivityLogs::route('/')];
    }
}
