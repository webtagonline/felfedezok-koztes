<?php

namespace App\Filament\Widgets;

use App\Enums\LedgerBook;
use App\Enums\LedgerDirection;
use App\Models\BillingoInvoice;
use App\Models\LedgerEntry;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Irányítópult: az aktuális hónap bevétele a Billingo-számlákból, a kézi tételekkel. */
class MonthOverviewWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    protected function getStats(): array
    {
        $year = now()->year;
        $month = now()->month;

        $invoices = fn (LedgerBook $book) => (int) BillingoInvoice::query()
            ->revenue()->inMonth($year, $month)->where('book', $book)->sum('gross_total_huf');

        $tura = $invoices(LedgerBook::Tura);
        $shop = $invoices(LedgerBook::Shop);
        $income = (int) LedgerEntry::query()->inMonth($year, $month)->where('direction', LedgerDirection::Bevetel)->sum('amount_huf');
        $expenses = (int) LedgerEntry::query()->inMonth($year, $month)->where('direction', LedgerDirection::Kiadas)->sum('amount_huf');
        $balance = $tura + $shop + $income - $expenses;

        return [
            Stat::make('Túrák számlái (Billingo)', Money::huf($tura))
                ->icon('heroicon-s-map')
                ->description('ebben a hónapban, bruttó'),
            Stat::make('SHOP számlái (Billingo)', Money::huf($shop))
                ->icon('heroicon-s-shopping-bag'),
            Stat::make('Kiadások', Money::huf($expenses))
                ->icon('heroicon-s-arrow-trending-down')
                ->description('kézi bevétel: '.Money::huf($income)),
            Stat::make('Egyenleg', Money::huf($balance))
                ->icon('heroicon-s-banknotes')
                ->color($balance >= 0 ? 'success' : 'danger'),
        ];
    }
}
