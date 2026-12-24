<?php

namespace App\Filament\Resources\Registrations;

use App\Filament\RelationManagers\ActivitiesRelationManager;
use App\Enums\RegistrationStatus;
use App\Enums\Signal;
use App\Filament\RelationManagers\TasksRelationManager;
use App\Filament\Resources\People\PersonResource;
use App\Filament\Resources\Registrations\Pages\CreateRegistration;
use App\Filament\Resources\Registrations\Pages\EditRegistration;
use App\Filament\Resources\Registrations\Pages\ListRegistrations;
use App\Filament\Resources\Registrations\RelationManagers\ParticipantsRelationManager;
use App\Filament\Resources\Registrations\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\Tours\TourResource;
use App\Models\Registration;
use App\Models\Tour;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;
use App\Support\RowTone;

class RegistrationResource extends Resource
{
    protected static ?string $model = Registration::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|UnitEnum|null $navigationGroup = 'Túrák';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'jelentkezés';

    protected static ?string $pluralModelLabel = 'jelentkezések';

    protected static ?string $navigationLabel = 'Résztvevők listája';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Összesítő')
                ->visibleOn('edit')
                ->columns(4)
                ->schema([
                    TextEntry::make('jelzes')->label('Jelzés')->badge()
                        ->state(fn (?Registration $record) => $record?->signal())
                        ->color(fn (?Registration $record) => $record?->signal()->getColor()),
                    TextEntry::make('fizetendo')->label('Fizetendő')
                        ->state(fn (?Registration $record) => Money::huf($record?->amountDue())),
                    TextEntry::make('befizetett')->label('Befizetett')
                        ->state(fn (?Registration $record) => Money::huf($record?->paidTotal())),
                    TextEntry::make('hatralek')->label('Hátralék')
                        ->state(fn (?Registration $record) => Money::huf($record?->balance())),
                ]),

            Section::make('Jelentkezés')
                ->columns(3)
                ->schema([
                    Select::make('person_id')->label('Vevő')
                        ->relationship('person', 'email')
                        ->getOptionLabelFromRecordUsing(fn ($record) => $record->full_name.' – '.$record->email)
                        ->searchable(['email', 'last_name', 'first_name'])
                        ->required()
                        ->createOptionForm(PersonResource::formComponents()),
                    Select::make('tour_id')->label('Túra')
                        ->relationship('tour', 'name')
                        ->getOptionLabelFromRecordUsing(fn (Tour $record) => $record->displayName())
                        ->searchable()
                        ->preload()
                        ->required()
                        ->default(fn () => request()->integer('tour') ?: null),
                    TextInput::make('headcount')->label('Létszám (fő)')->numeric()->minValue(1)->default(1)->required(),
                    Select::make('status')->label('Állapot')->options(RegistrationStatus::class)->required()->default(RegistrationStatus::Eloleg),
                    TextInput::make('discount_total')->label('Kedvezmény összesen')->numeric()->suffix('Ft')->default(0),
                    DatePicker::make('payment_deadline')->label('Befizetési határidő')
                        ->helperText('Üresen hagyva a túra részletfizetési határideje érvényes.'),
                    TextInput::make('source_channel')->label('Forrás / csatorna'),
                    Toggle::make('is_gift')->label('Ajándék')->inline(false)->live(),
                    TextInput::make('gift_recipient_email')->label('Megajándékozott e-mail-címe')->email()
                        ->visible(fn ($get) => (bool) $get('is_gift')),
                ]),

            Section::make('Megjegyzések és lemondás')
                ->collapsed()
                ->columns(2)
                ->schema([
                    Textarea::make('customer_note')->label('Vevő megjegyzése'),
                    Textarea::make('internal_note')->label('Belső megjegyzés'),
                    DatePicker::make('cancelled_at')->label('Lemondás dátuma'),
                    TextInput::make('cancel_reason')->label('Lemondás oka'),
                ]),
        ]);
    }

    /** A Résztvevők listája és a túra adatlapjának oszlopai. */
    public static function overviewColumns(bool $withTour = true): array
    {
        return array_values(array_filter([
            TextColumn::make('person.last_name')->label('Vevő')
                ->state(fn (Registration $record) => $record->person?->full_name)
                ->description(fn (Registration $record) => $record->person?->email)
                ->icon(fn (Registration $record) => $record->signal()->getIcon())
                ->iconColor(fn (Registration $record) => $record->signal()->getColor())
                ->tooltip(fn (Registration $record) => match ($record->signal()) {
                    Signal::Zold => 'Teljes díj befizetve, minden adatlap kész',
                    Signal::Sarga => 'Hiányzik valami: adatlap vagy befizetés',
                    Signal::Piros => 'Csak előleg, adatlap nincs',
                })
                ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('person', fn (Builder $q) => $q
                    ->where('last_name', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")))
                ->url(fn (Registration $record) => $record->person ? PersonResource::getUrl('edit', ['record' => $record->person]) : null),
            $withTour ? TextColumn::make('tour.start_date')->label('Túra')
                ->state(fn (Registration $record) => $record->tour?->displayName())
                ->wrap()
                ->sortable()
                ->url(fn (Registration $record) => $record->tour ? TourResource::getUrl('edit', ['record' => $record->tour]) : null) : null,
            TextColumn::make('rendelesszam')->label('Rendelés')
                ->state(fn (Registration $record) => $record->payments->pluck('woo_order_id')->filter()->unique()->implode(', '))
                ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('payments', fn (Builder $q) => $q->where('woo_order_id', (int) $search)))
                ->toggleable(),
            TextColumn::make('headcount')->label('Fő')->alignCenter(),
            TextColumn::make('status')->label('Állapot')->badge(),
            TextColumn::make('fizetendo')->label('Fizetendő')->state(fn (Registration $record) => Money::huf($record->amountDue()))->alignEnd(),
            TextColumn::make('paid_total')->label('Befizetett')->state(fn (Registration $record) => Money::huf($record->paidTotal()))->alignEnd(),
            TextColumn::make('hatralek')->label('Hátralék')
                ->state(fn (Registration $record) => Money::huf($record->balance()))
                ->color(fn (Registration $record) => $record->balance() > 0 ? 'danger' : null)
                ->alignEnd(),
            TextColumn::make('adatlap')->label('Adatlap')
                ->state(fn (Registration $record) => $record->completedForms().' / '.$record->headcount)
                ->badge()
                ->color(fn (Registration $record) => $record->formsComplete() ? 'success' : 'warning'),
            TextColumn::make('hatarido')->label('Határidő')
                ->state(fn (Registration $record) => $record->effectiveDeadline()?->format('Y.m.d.'))
                ->placeholder('–'),
            TextColumn::make('open_tasks_count')->label('Teendő')->badge()->color(fn ($state) => $state ? 'warning' : 'gray'),
        ]));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query, $livewire) {
                $query->withOverview()->with('payments');

                if ($livewire instanceof ListRegistrations && $livewire->tour) {
                    $query->where('tour_id', $livewire->tour);
                }

                return $query;
            })
            ->defaultSort('created_at', 'desc')
            ->recordClasses(fn (Registration $record) => RowTone::registration($record))
            ->columns(static::overviewColumns())
            ->filters([
                SelectFilter::make('tour_id')->label('Túra')
                    ->relationship('tour', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Tour $record) => $record->displayName())
                    ->searchable(),
                SelectFilter::make('status')->label('Állapot')->options(RegistrationStatus::class)->multiple(),
                Filter::make('csak_eloleg')->label('Csak előleget fizetett')
                    ->query(fn (Builder $query) => $query->whereIn('status', [RegistrationStatus::Eloleg])),
                // Akinek még nincs minden adatlapja kitöltve (a helyet foglaló jelentkezések közül). A főoldal ide linkel.
                Filter::make('hianyzo_adatlap')->label('Hiányzó adatlap')
                    ->query(fn (Builder $query) => $query
                        ->whereIn('status', Tour::CONFIRMED_STATUSES)
                        ->whereRaw('(select count(*) from participants where participants.registration_id = registrations.id and participants.form_completed = 1) < registrations.headcount')),
                Filter::make('jovobeli')->label('Csak jövőbeli túrák')->default()
                    ->query(fn (Builder $query) => $query->whereHas('tour', fn (Builder $q) => $q->whereDate('start_date', '>=', today()))),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [
            'resztvevok' => ParticipantsRelationManager::class,
            'befizetesek' => PaymentsRelationManager::class,
            'teendok' => TasksRelationManager::class,
            'elozmenyek' => ActivitiesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRegistrations::route('/'),
            'create' => CreateRegistration::route('/create'),
            'edit' => EditRegistration::route('/{record}/edit'),
        ];
    }

    /** Csak a jelzés színét adja vissza, a táblázatok és a widgetek közös használatára. */
    public static function signalColor(Signal $signal): string
    {
        return $signal->getColor();
    }
}
