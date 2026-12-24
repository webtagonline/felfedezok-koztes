<?php

namespace App\Filament\Widgets;

use App\Enums\PaymentType;
use App\Models\Payment;
use App\Models\ShopOrder;
use App\Support\HidSites;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Irányítópult: bevétel a WooCommerce-rendelésekből (nem a Billingo-számlákból).
 * Eheti, ehavi és idei bevétel a tavalyi ugyanezen időszakhoz mérve; az e havi eladott túrahelyek és a bolt e havi forgalma.
 *
 * A számítás a felfedezok.hu WooCommerce-statisztikáját (Analitika > Bevétel, „Összes eladás”) követi:
 *  - a fizetés dátuma szerint (ahol nincs, ott a rendelés dátuma szerint),
 *  - a „fizetés függőben”, „visszamondva” és „sikertelen” rendelések nélkül (a „várakozik” beleszámít),
 *  - a visszatérítésekkel csökkentve, a visszatérítés napján (nem a rendelés fizetésének napján).
 * Bevétel = a túrákat áruló webshop (felfedezok.hu) rendelései; a bolt (explorersshop.hu) forgalma külön mutató.
 */
class RevenueOverviewWidget extends StatsOverviewWidget
{
    /** A WooCommerce-statisztika „Kizárt állapotok” beállítása (felfedezok.hu), a piszkozatokkal kiegészítve. */
    private const EXCLUDED_STATUSES = ['pending', 'cancelled', 'failed', 'checkout-draft', 'draft', 'trash', 'auto-draft'];

    /** A visszatérített rendelések oldalanként, egy megjelenítésen belül egyszer lekérve. */
    private array $refundedOrders = [];

    protected static ?int $sort = 0;

    protected int|array|null $columns = 3;

    /** Széles képernyőn mind az öt csempe egy sorban, keskenyebben három, illetve kettő oszlopban. */
    protected function getColumns(): int|array|null
    {
        return ['@md' => 2, '@3xl' => 3, '@5xl' => 5, '!@md' => 2, '!@xl' => 5];
    }

    protected function getStats(): array
    {
        $now = now();
        $tourSites = array_keys(array_filter(HidSites::all(), fn ($site) => is_array($site) && ! empty($site['tours'])));
        $shopSites = ['explorersshop.hu'];

        // A tavalyi összehasonlítás a WooCommerce „vs. Előző év” nézetét követi: ugyanazok a naptári napok egy évvel korábban,
        // a mai nap tavalyi párja egész nappal számít (pl. dec. 21–24. ↔ tavaly dec. 21–24.).
        $lastTo = $now->copy()->subYearNoOverflow()->endOfDay();

        // [címke, az időszak kezdete idén, ugyanez tavaly]
        $periods = [
            'Eheti bevétel' => [$now->copy()->startOfWeek(), $now->copy()->startOfWeek()->subYearNoOverflow()],
            'Ehavi bevétel' => [$now->copy()->startOfMonth(), $now->copy()->startOfMonth()->subYearNoOverflow()],
            'Idei bevétel' => [$now->copy()->startOfYear(), $now->copy()->startOfYear()->subYearNoOverflow()],
        ];

        $stats = [];
        foreach ($periods as $label => [$from, $lastFrom]) {
            $stats[] = $this->compared(
                $label,
                $this->revenue($tourSites, $from, $now),
                $this->revenue($tourSites, $lastFrom, $lastTo),
                fn (int $value) => Money::huf($value),
                'heroicon-s-banknotes',
            );
        }

        $monthFrom = $now->copy()->startOfMonth();
        $lastMonthFrom = $now->copy()->startOfMonth()->subYearNoOverflow();
        $lastMonthTo = $lastTo;

        $stats[] = $this->compared(
            'Ehavi eladott túrahelyek',
            $this->seats($monthFrom, $now),
            $this->seats($lastMonthFrom, $lastMonthTo),
            fn (int $value) => $value.' hely',
            'heroicon-s-user-group',
        );

        $stats[] = $this->compared(
            'Ehavi bolti forgalom (explorersshop.hu)',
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
        // Öt csempe fér egy sorba: ikon nélkül, a szám kisebb betűvel és törés nélkül (a stílus itt van, nem a témában).
        $stat = Stat::make($label, new HtmlString('<span style="font-size:19px; white-space:nowrap;">'.e($format($current)).'</span>'));

        if ($previous <= 0) {
            return $stat->description($current > 0 ? 'tavaly ugyanekkor: nem volt' : 'tavaly ugyanekkor: '.$format(0));
        }

        $change = (int) round(($current - $previous) / $previous * 100);

        return $stat
            ->description('tavaly ugyanekkor: '.$format($previous).' ('.($change > 0 ? '+' : '').$change.'%)')
            ->descriptionIcon($change >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
            ->color($change >= 0 ? 'success' : 'danger');
    }

    /**
     * A megadott webshopok forintos rendeléseinek összege a kizárt állapotok nélkül (a fizetés napja szerint),
     * csökkentve az időszakban történt visszatérítésekkel (a visszatérítés napja szerint).
     */
    private function revenue(array $sites, Carbon $from, Carbon $to): int
    {
        if ($sites === []) {
            return 0;
        }

        $gross = (float) $this->orders($sites)
            ->whereRaw('COALESCE(paid_at, ordered_at) >= ? AND COALESCE(paid_at, ordered_at) <= ?', [$from->toDateTimeString(), $to->toDateTimeString()])
            ->sum('total');

        return (int) round($gross - $this->refunded($sites, $from, $to));
    }

    private function orders(array $sites): Builder
    {
        return ShopOrder::query()
            ->whereIn('source_site', $sites)
            ->whereNotIn('status', self::EXCLUDED_STATUSES)
            ->where('currency', 'HUF');
    }

    /**
     * Az időszakban történt visszatérítések. A WooCommerce a visszatérítést azon a napon vonja le, amikor megtörtént,
     * nem a rendelés fizetésének napján (pl. októberi rendelés decemberi visszatérítése a decemberi bevételt csökkenti).
     * Ahol a visszatérítés napja még nem ismert (régebben átvett rendelés), ott a rendelés napjára számít.
     */
    private function refunded(array $sites, Carbon $from, Carbon $to): float
    {
        $key = implode('|', $sites);
        $this->refundedOrders[$key] ??= $this->orders($sites)
            ->where('total_refunded', '>', 0)
            ->get(['id', 'total_refunded', 'refunds', 'paid_at', 'ordered_at']);

        $sum = 0.0;
        foreach ($this->refundedOrders[$key] as $order) {
            $orderDate = $order->paid_at ?? $order->ordered_at;
            $refunds = $order->refunds ?: [['amount' => (float) $order->total_refunded, 'date' => null]];

            foreach ($refunds as $refund) {
                $date = ! empty($refund['date']) ? Carbon::parse($refund['date']) : $orderDate;
                if ($date !== null && $date->betweenIncluded($from, $to)) {
                    $sum += (float) ($refund['amount'] ?? 0);
                }
            }
        }

        return $sum;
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
