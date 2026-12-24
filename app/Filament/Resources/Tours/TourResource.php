<?php

namespace App\Filament\Resources\Tours;

use App\Filament\RelationManagers\ActivitiesRelationManager;
use App\Enums\PayMode;
use App\Enums\Level;
use App\Enums\TourStatus;
use App\Enums\TourType;
use App\Filament\Resources\Registrations\RegistrationResource;
use App\Filament\Resources\Tours\Pages\CreateTour;
use App\Filament\Resources\Tours\Pages\EditTour;
use App\Filament\Resources\Tours\Pages\ListTours;
use App\Filament\RelationManagers\LedgerEntriesRelationManager;
use App\Filament\Resources\Tours\RelationManagers\BookingsRelationManager;
use App\Filament\Resources\Tours\RelationManagers\ParticipantSheetRelationManager;
use App\Filament\Resources\Tours\RelationManagers\RegistrationsRelationManager;
use App\Filament\RelationManagers\TasksRelationManager;
use App\Models\Guide;
use App\Models\Tour;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use App\Support\RowTone;

class TourResource extends Resource
{
    protected static ?string $model = Tour::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map';

    protected static string|UnitEnum|null $navigationGroup = 'Túrák';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'túra';

    protected static ?string $pluralModelLabel = 'túrák';

    protected static ?string $navigationLabel = 'Túrák';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?bool $shouldSplitGlobalSearchTerms = true;

    protected static int $globalSearchResultsLimit = 20;

    /** A felső kereső a túra nevére és kódjára keres, a lezajlott túrák között is; a legfrissebb elöl. */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'code'];
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->orderByDesc('start_date');
    }

    public static function getGlobalSearchResultTitle(Model $record): string|Htmlable
    {
        return $record->displayName();
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter(['Állapot' => $record->status?->getLabel(), 'Típus' => $record->type?->getLabel()]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Alapadatok')
                ->columns(3)
                ->schema([
                    TextInput::make('name')->label('Név (dátum nélkül)')->required()->columnSpan(2),
                    TextInput::make('code')->label('Kód'),
                    Select::make('type')->label('Típus')->options(TourType::class)->required()->default(TourType::Tura),
                    Select::make('status')->label('Állapot')->options(TourStatus::class)->required()->default(TourStatus::Meghirdetett),
                    Toggle::make('is_sea')->label('Tengeri túra')->inline(false),
                    Select::make('location_id')->label('Helyszín')->relationship('location', 'name')->searchable()->preload()
                        ->createOptionForm([
                            TextInput::make('name')->label('Név')->required(),
                            TextInput::make('country')->label('Ország')->default('Magyarország'),
                        ]),
                    Select::make('tour_family_id')->label('Túracsalád')->relationship('family', 'name')->searchable()->preload(),
                    TextInput::make('woo_product_id')->label('WooCommerce termék-azonosító')->numeric(),
                ]),

            Section::make('Időpont és jelentkezés')
                ->columns(4)
                ->schema([
                    DatePicker::make('start_date')->label('Kezdődátum')->required(),
                    DatePicker::make('end_date')->label('Záródátum')->afterOrEqual('start_date'),
                    DatePicker::make('registration_deadline')->label('Jelentkezés lezárása'),
                    DatePicker::make('installment_deadline')->label('Részletfizetési határidő'),
                    TextInput::make('meeting_point')->label('Találkozó helye')->columnSpan(3),
                    TimePicker::make('meeting_time')->label('Találkozó ideje')->seconds(false),
                ]),

            Section::make('Létszám')
                ->description('A túra pirosan látszik, amíg el nem éri a minimumot, onnan zöld. Üresen hagyva a túratípus alapértéke érvényes.')
                ->columns(2)
                ->schema([
                    TextInput::make('capacity_min')->label('Minimum létszám (ettől zöld)')->numeric()->minValue(0),
                    TextInput::make('capacity_max')->label('Maximum létszám')->numeric()->minValue(0),
                ]),

            Section::make('Szint és ár')
                ->columns(4)
                ->schema([
                    Select::make('level_min')->label('Legalacsonyabb szint')->options(Level::class),
                    Select::make('level_max')->label('Legmagasabb szint')->options(Level::class),
                    TextInput::make('difficulty')->label('Nehézség (1–5)')->numeric()->minValue(1)->maxValue(5),
                    TextInput::make('price_full')->label('Teljes díj / fő')->numeric()->suffix('Ft'),
                    TextInput::make('deposit_amount')->label('Előleg / fő')->numeric()->suffix('Ft'),
                ]),

            Section::make('Túravezetők')
                ->description('Legfeljebb '.config('felfedezok.max_turavezeto', 4).' túravezető rendelhető a túrához.')
                ->schema([
                    Select::make('guides')
                        ->label('Túravezetők')
                        ->relationship('guides', 'name', fn (Builder $query) => $query->where('active', true))
                        ->multiple()
                        ->preload()
                        ->maxItems(config('felfedezok.max_turavezeto', 4)),
                ]),

            Section::make('Transzfer és szállás')
                ->description('Az alapárak; résztvevőnként az Adatlapok fülön állítható, ki kér transzfert, melyik szobában alszik, kifizette-e.')
                ->collapsed()
                ->columns(4)
                ->schema([
                    TextInput::make('transfer_price')->label('Transzfer ára / fő')->numeric()->suffix('Ft'),
                    TextInput::make('transfer_drivers')->label('Sofőrök')->placeholder('pl. Zoli, Orsi'),
                    TextInput::make('accommodation_price')->label('Szállás ára / fő')->numeric()->suffix('Ft'),
                    Select::make('accommodation_pay_mode')->label('Szállás fizetése')->options(PayMode::class),
                ]),

            // Az angol oldalra (explorerskayaking.com) feltöltött változat: a szöveget és az EUR-árat ott szerkesztik.
            Section::make('Angol oldal')
                ->visible(fn (?Tour $record) => (bool) $record?->publications()->exists())
                ->columns(3)
                ->schema([
                    TextEntry::make('angol_allapot')->label('Állapot')
                        ->state(fn (?Tour $record) => $record?->publications->first()?->label()),
                    TextEntry::make('angol_szerkesztes')->label('Angol termék')
                        ->state(fn (?Tour $record) => $record?->publications->first()?->edit_url ? 'Megnyitás szerkesztésre' : null)
                        ->url(fn (?Tour $record) => $record?->publications->first()?->edit_url, shouldOpenInNewTab: true)
                        ->placeholder('Még nincs fent'),
                    TextEntry::make('angol_forditva')->label('Lefordítva')
                        ->state(fn (?Tour $record) => $record?->publications->first()?->translated_at?->format('Y. m. d. H:i'))
                        ->placeholder('–'),
                    TextEntry::make('angol_megjegyzes')->label('Megjegyzés')
                        ->state(function (?Tour $record) {
                            $publication = $record?->publications->first();

                            return collect([
                                $publication?->status === \App\Models\TourPublication::HIBA ? 'Hiba: '.$publication->error : null,
                                $publication?->source_changed ? 'A magyar leírás megváltozott a fordítás óta.' : null,
                                ...($publication?->warnings ?? []),
                            ])->filter()->implode(' · ') ?: null;
                        })
                        ->placeholder('–')
                        ->columnSpanFull(),
                ]),

            Section::make('Egyéb')
                ->collapsed()
                ->columns(2)
                ->schema([
                    Textarea::make('accommodation')->label('Szállás'),
                    Textarea::make('meals')->label('Étkezés'),
                    TextInput::make('photo_folder_url')->label('Fotómappa linkje')->url(),
                    TextInput::make('group_link_url')->label('Csoportlink')->url(),
                    Textarea::make('notes')->label('Belső megjegyzés')->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withOverview())
            ->recordClasses(fn (Tour $record) => RowTone::tour($record))
            ->defaultSort('start_date')
            ->columns([
                TextColumn::make('start_date')->label('Kezdés')->date('Y.m.d.')->sortable(),
                TextColumn::make('name')->label('Túra')->searchable()->wrap()
                    ->description(fn (Tour $record) => $record->location?->name),
                TextColumn::make('confirmed_headcount')->label('Létszám')
                    ->state(fn (Tour $record) => $record->confirmedHeadcount().' fő (min. '.$record->minimum().')')
                    ->badge()
                    ->color(fn (Tour $record) => $record->signal()->getColor()),
                TextColumn::make('guides.name')->label('Túravezetők')->listWithLineBreaks()->placeholder('nincs kijelölve'),
                TextColumn::make('open_tasks_count')->label('Teendő')->badge()->color(fn ($state) => $state ? 'warning' : 'gray'),
                TextColumn::make('type')->label('Típus')->badge()->toggleable(),
                TextColumn::make('status')->label('Állapot')->badge()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('kategoria')
                    ->label('Kategória')
                    ->options(['tengeri' => 'Tengeri túrák', 'hazai' => 'Hazai (nem tengeri) túrák', 'kepzes' => 'Képzések'])
                    ->query(fn (Builder $query, array $data) => $query->category($data['value'] ?? null)),
                SelectFilter::make('guides')->label('Túravezető')->relationship('guides', 'name'),
                SelectFilter::make('status')->label('Állapot')->options(TourStatus::class),
            ])
            ->recordActions([
                Action::make('resztvevok')
                    ->label('Résztvevők')
                    ->icon('heroicon-o-users')
                    ->url(fn (Tour $record) => RegistrationResource::getUrl('index', ['tour' => $record->getKey()])),
                Action::make('turavezetok')
                    ->label('Túravezetők')
                    ->icon('heroicon-o-user-plus')
                    ->fillForm(fn (Tour $record) => ['guides' => $record->guides->pluck('id')->all()])
                    ->schema([
                        Select::make('guides')
                            ->label('Túravezetők')
                            ->options(fn () => Guide::query()->where('active', true)->orderBy('name')->pluck('name', 'id'))
                            ->multiple()
                            ->maxItems(config('felfedezok.max_turavezeto', 4)),
                    ])
                    ->action(function (Tour $record, array $data) {
                        $sync = [];
                        foreach (array_values($data['guides'] ?? []) as $i => $guideId) {
                            $sync[$guideId] = ['position' => $i + 1, 'role' => $i === 0 ? 'vezeto' : 'segito'];
                        }
                        $record->guides()->sync($sync);
                    }),
                EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            'resztvevok' => RegistrationsRelationManager::class,
            'adatlapok' => ParticipantSheetRelationManager::class,
            'szallasok' => BookingsRelationManager::class,
            'teendok' => TasksRelationManager::class,
            'penzugy' => LedgerEntriesRelationManager::class,
            'elozmenyek' => ActivitiesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTours::route('/'),
            'create' => CreateTour::route('/create'),
            'edit' => EditTour::route('/{record}/edit'),
        ];
    }
}
