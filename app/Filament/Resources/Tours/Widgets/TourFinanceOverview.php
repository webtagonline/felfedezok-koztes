<?php

namespace App\Filament\Resources\Tours\Widgets;

use App\Enums\LedgerDirection;
use App\Models\Tour;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Model;

/** A túra pénzügyi összesítője az adatlap tetején. */
class TourFinanceOverview extends StatsOverviewWidget
{
    public ?Model $record = null;

    protected function getStats(): array
    {
        if (! $this->record instanceof Tour) {
            return [];
        }

        $tour = Tour::query()->with('guides')->find($this->record->getKey());

        $paid = (int) $tour->payments()->sum('amount');
        $manualIncome = (int) $tour->ledgerEntries()->where('direction', LedgerDirection::Bevetel)->sum('amount_huf');
        $expenses = (int) $tour->ledgerEntries()->where('direction', LedgerDirection::Kiadas)->sum('amount_huf');
        $guideFee = $tour->guideFee();
        $result = $paid + $manualIncome - $expenses;

        return [
            Stat::make('Létszám', $tour->confirmedHeadcount().($tour->capacity_max ? ' / '.$tour->capacity_max : ''))
                ->icon('heroicon-s-user-group')
                ->description($tour->signal() === \App\Enums\Signal::Zold ? 'megvan a minimum létszám' : 'még nincs meg a minimum létszám')
                ->color($tour->signal()->getColor()),
            Stat::make('Befolyt befizetés', Money::huf($paid))->icon('heroicon-s-credit-card'),
            Stat::make('Kézi bevétel', Money::huf($manualIncome))->icon('heroicon-s-arrow-trending-up')->description('szállás, transzport, egyéb'),
            Stat::make('Kiadás', Money::huf($expenses))
                ->icon('heroicon-s-arrow-trending-down')
                ->description('Számított túravezetői díj: '.Money::huf($guideFee)),
            Stat::make('Eredmény', Money::huf($result))->icon('heroicon-s-banknotes')->color($result >= 0 ? 'success' : 'danger'),
        ];
    }
}
