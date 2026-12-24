<?php

namespace App\Filament\Widgets;

use App\Enums\PaymentType;
use App\Models\Payment;
use App\Models\ShopOrder;
use App\Support\HidSites;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Irányítópult: bevétel a WooCommerce-rendelésekből (nem a Billingo-számlákból).
 * Eheti, ehavi és idei bevétel a tavalyi ugyanezen időszakhoz mérve; az e havi eladott túrahelyek és a bolt e havi forgalma.
 *
 * Bevétel = a túrákat áruló webshop (felfedezok.hu) fizetett rendeléseinek összege, a visszatérítésekkel csökkentve,
 * a fizetés napja szerint. A bolt (explorersshop.hu) forgalma külön mutató.
 */
class RevenueOverviewWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    protected int|array|null $columns = 3;

    protected function getStats(): array
    {
        $now = now();
        $tourSites = array_keys(array_filter(HidSites::all(), fn ($site) => is_array($site) && ! empty($site['tours'])));
        $shopSites = ['explorersshop.hu'];

        // [címke, az időszak kezdete idén, ugyanez tavaly, „eddig” tavaly]
        $periods = [
            'Eheti bevétel' => [$now->copy()->startOfWeek(), $now->copy()->startOfWeek()->subWeeks(52), $now->copy()->subWeeks(52)],
            'Ehavi bevétel' => [$now->copy()->startOfMonth(), $now->copy()->subYearNoOverflow()->startOfMonth(), $now->copy()->subYearNoOverflow()],
            'Idei bevétel' => [$now->copy()->startOfYear(), $now->copy()->subYearNoOverflow()->startOfYear(), $now->copy()->subYearNoOverflow()],
        ];

        $stats = [];
        foreach ($periods as $label => [$from, $lastFrom, $lastTo]) {
            $stats[] = $this->compared(
                $label,
                $this->revenue($tourSites, $from, $now),
                $this->revenue($tourSites, $lastFrom, $lastTo),
                fn (int $value) => Money::huf($value),
                'heroicon-s-banknotes',
            );
        }

        $monthFrom = $now->copy()->startOfMonth();
        $lastMonthFrom = $now->copy()->subYearNoOverflow()->startOfMonth();
        $lastMonthTo = $now->copy()->subYearNoOverflow();

        $stats[] = $this->compared(
            'Ehavi eladott túrahelyek',
            $this->seats($monthFrom, $now),
            $this->seats($lastMonthFrom, $lastMonthTo),
            fn (int $value) => $value.' hely',
            'heroicon-s-user-group',
        );

        $stats[] = $this->compared(
            'Ehavi értékesítés a boltban (explorersshop.hu)',
            $this->revenue($shopSites, $monthFrom, $now),
            $this->revenue($shopSites, $lastMonthFrom, $lastMonthTo),
            fn (int $value) => Money::huf($value),
            'heroicon-s-shopping-bag',
        );

        return $stats;
    }

    /** Érték a tavalyi ugyanezen időszakhoz mérve: alatta a tavalyi szám és a változás százalékban. */
    private function compared(string $label, int $current, int $previous, callable $format, string $icon): Stat
    {
        $stat = Stat::make($label, $format($current))->icon($icon);

        if ($previous <= 0) {
            return $stat->description($current > 0 ? 'tavaly ugyanekkor: nem volt' : 'tavaly ugyanekkor: '.$format(0));
        }

        $change = (int) round(($current - $previous) / $previous * 100);

        return $stat
            ->description('tavaly ugyanekkor: '.$format($previous).' ('.($change > 0 ? '+' : '').$change.'%)')
            ->descriptionIcon($change >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
            ->color($change >= 0 ? 'success' : 'danger');
    }

    /** A megadott webshopok fizetett (feldolgozás alatt / teljesítve) forintos rendelései, visszatérítés nélkül. */
    private function revenue(array $sites, Carbon $from, Carbon $to): int
    {
        if ($sites === []) {
            return 0;
        }

        return (int) round((float) ShopOrder::query()
            ->whereIn('source_site', $sites)
            ->whereIn('status', (array) config('hid.paid_statuses'))
            ->where('currency', 'HUF')
            ->whereRaw('COALESCE(paid_at, ordered_at) >= ? AND COALESCE(paid_at, ordered_at) <= ?', [$from->toDateTimeString(), $to->toDateTimeString()])
            ->sum(DB::raw('total - total_refunded')));
    }

    /** Eladott túrahelyek: az előleg- és a teljes díjas rendelési tételek mennyisége (a további részlet nem új hely). */
    private function seats(Carbon $from, Carbon $to): int
    {
        return (int) Payment::query()
            ->whereNotNull('woo_item_id')
            ->where('amount', '>', 0)
            ->whereIn('type', [PaymentType::Eloleg, PaymentType::Teljes])
            ->whereBetween('paid_at', [$from, $to])
            ->sum(DB::raw('COALESCE(quantity, 1)'));
    }
}
