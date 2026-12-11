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
            Stat::make('Túrák számlái (Billingo)', Money::huf($tura))->description('ebben a hónapban, bruttó'),
            Stat::make('SHOP számlái (Billingo)', Money::huf($shop)),
            Stat::make('Kézi bevétel / kiadás', Money::huf($income).' / '.Money::huf($expenses)),
            Stat::make('Egyenleg', Money::huf($balance))->color($balance >= 0 ? 'success' : 'danger'),
        ];
    }
}
