<?php

namespace App\Filament\Widgets;

use App\Enums\PaymentType;
use App\Enums\TourStatus;
use App\Filament\Resources\Registrations\RegistrationResource;
use App\Filament\Resources\Tours\TourResource;
use App\Models\Payment;
use App\Models\Tour;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Irányítópult: előlegek – a következő öt, részletekben fizethető túra,
 * és hogy hány fő fizette be az 1. részletet (előleget), illetve a 2. részletet.
 */
class InstallmentsWidget extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 2];

    /** @var array<int, array{eloleg: int, reszlet: int, teljes: int}> */
    protected array $seats = [];

    public function table(Table $table): Table
    {
        return $table
            ->heading('Előlegek')
            ->description('A következő 5 túra, amelyet részletekben lehet fizetni: hány fő fizette be az 1. és a 2. részletet')
            ->query(fn () => Tour::query()
                ->whereDate('start_date', '>=', today())
                ->where('status', '!=', TourStatus::Elmaradt)
                // Részletekben fizethető: a webshopban van előleg-ára, vagy már érkezett rá előleg.
                ->where(fn (Builder $query) => $query
                    ->where('deposit_amount', '>', 0)
                    ->orWhereHas('payments', fn (Builder $payments) => $payments
                        ->where('payments.type', PaymentType::Eloleg)
                        ->where('payments.amount', '>', 0)))
                ->orderBy('start_date')
                ->limit(5))
            ->paginated(false)
            ->recordClasses(fn (Tour $record) => \App\Support\RowTone::installments($this->seats($record)['eloleg'], $this->missing($record), $record->installment_deadline))
            ->columns([
                TextColumn::make('name')->label('Túra')->wrap()->weight('bold')
                    ->description(fn (Tour $record) => $record->start_date?->format('Y.m.d.'))
                    ->url(fn (Tour $record) => TourResource::getUrl('edit', ['record' => $record])),
                TextColumn::make('elso_reszlet')->label('1. részlet (előleg)')
                    ->state(fn (Tour $record) => $this->seats($record)['eloleg'].' fő')
                    ->badge()
                    ->color(fn (Tour $record) => $this->seats($record)['eloleg'] > 0 ? 'info' : 'gray'),
                TextColumn::make('masodik_reszlet')->label('2. részlet')
                    ->state(fn (Tour $record) => $this->seats($record)['reszlet'].' fő')
                    ->description(function (Tour $record) {
                        $missing = $this->missing($record);

                        return match (true) {
                            $this->seats($record)['eloleg'] === 0 => 'még nincs előleg',
                            $missing > 0 => 'hátravan: '.$missing.' fő',
                            default => 'mindenki befizette',
                        };
                    })
                    ->badge()
                    ->color(fn (Tour $record) => match (true) {
                        $this->seats($record)['eloleg'] === 0 => 'gray',
                        $this->missing($record) === 0 => 'success',
                        $record->installment_deadline !== null && $record->installment_deadline->isPast() => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('installment_deadline')->label('Határidő')->date('Y.m.d.')->placeholder('nincs megadva')
                    ->color(fn (Tour $record) => $record->installment_deadline?->isPast() && $this->missing($record) > 0 ? 'danger' : null),
                TextColumn::make('egyben')->label('Egyben fizette')
                    ->state(fn (Tour $record) => $this->seats($record)['teljes'].' fő')
                    ->color('gray'),
            ])
            ->recordActions([
                Action::make('csak_eloleg')
                    ->label('Akik csak előleget fizettek')
                    ->icon('heroicon-o-users')
                    ->iconButton()
                    ->url(fn (Tour $record) => RegistrationResource::getUrl('index', ['tour' => $record->getKey(), 'filters' => ['csak_eloleg' => ['isActive' => 1]]])),
            ])
            ->emptyStateHeading('Nincs közelgő, részletekben fizethető túra');
    }

    /**
     * Hány főnyi helyre érkezett előleg, 2. részlet, illetve egyben fizetett teljes díj.
     * Csak a helyet foglaló (előleges vagy kifizetett) jelentkezések befizetései számítanak; a visszatérítés nem.
     *
     * @return array{eloleg: int, reszlet: int, teljes: int}
     */
    public function seats(Tour $tour): array
    {
        return $this->seats[$tour->getKey()] ??= self::seatsFor($tour);
    }

    /** @return array{eloleg: int, reszlet: int, teljes: int} */
    public static function seatsFor(Tour $tour): array
    {
        $rows = Payment::query()
            ->join('registrations', 'registrations.id', '=', 'payments.registration_id')
            ->where('registrations.tour_id', $tour->getKey())
            ->whereIn('registrations.status', Tour::CONFIRMED_STATUSES)
            ->where('payments.amount', '>', 0)
            ->groupBy('payments.type')
            ->selectRaw('payments.type as tipus, SUM(COALESCE(payments.quantity, 1)) as fo')
            ->toBase()
            ->pluck('fo', 'tipus');

        return [
            'eloleg' => (int) ($rows[PaymentType::Eloleg->value] ?? 0),
            'reszlet' => (int) ($rows[PaymentType::Reszlet->value] ?? 0),
            'teljes' => (int) ($rows[PaymentType::Teljes->value] ?? 0),
        ];
    }

    /** Ennyi előleget fizetett főnek hiányzik még a 2. részlete. */
    public function missing(Tour $tour): int
    {
        return max(0, $this->seats($tour)['eloleg'] - $this->seats($tour)['reszlet']);
    }
}
