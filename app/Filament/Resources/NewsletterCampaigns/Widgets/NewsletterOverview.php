<?php

namespace App\Filament\Resources\NewsletterCampaigns\Widgets;

use App\Models\NewsletterCampaign;
use App\Models\NewsletterList;
use App\Models\NewsletterSubscriber;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Hírlevél-összesítő: feliratkozók, listák, az utolsó 90 nap átlagos megnyitási aránya. */
class NewsletterOverview extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $recent = NewsletterCampaign::where('finished_at', '>=', now()->subDays(90))->where('sent', '>', 0);
        $sent = (int) $recent->sum('sent');
        $openRate = $sent ? round((int) $recent->sum('opens') / $sent * 100, 1) : null;

        return [
            Stat::make('Feliratkozók', number_format(NewsletterSubscriber::where('status', 1)->count(), 0, ',', ' '))
                ->icon('heroicon-s-users')
                ->description('aktív, minden listán'),
            Stat::make('Listák', NewsletterList::count())->icon('heroicon-s-queue-list'),
            Stat::make('Kampány az elmúlt 90 napban', $recent->count())->icon('heroicon-s-paper-airplane'),
            Stat::make('Átlagos megnyitás', $openRate !== null ? $openRate.'%' : '–')->icon('heroicon-s-envelope-open'),
        ];
    }
}
