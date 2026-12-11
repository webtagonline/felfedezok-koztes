<?php

namespace App\Filament\Widgets;

use App\Enums\LedgerDirection;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Irányítópult: az aktuális hónap pénzügyi egyenlege. */
class MonthOverviewWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    protected function getStats(): array
    {
        $year = now()->year;
        $month = now()->month;

        $payments = (int) Payment::query()->whereYear('paid_at', $year)->whereMonth('paid_at', $month)->sum('amount');
        $income = (int) LedgerEntry::query()->inMonth($year, $month)->where('direction', LedgerDirection::Bevetel)->sum('amount_huf');
        $expenses = (int) LedgerEntry::query()->inMonth($year, $month)->where('direction', LedgerDirection::Kiadas)->sum('amount_huf');
        $balance = $payments + $income - $expenses;

        return [
            Stat::make('Befizetések ebben a hónapban', Money::huf($payments)),
            Stat::make('Kézi bevétel', Money::huf($income)),
            Stat::make('Kiadás', Money::huf($expenses)),
            Stat::make('Egyenleg', Money::huf($balance))->color($balance >= 0 ? 'success' : 'danger'),
        ];
    }
}
