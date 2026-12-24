<?php

namespace App\Filament\Resources\Tours\Pages;

use App\Enums\TourStatus;
use App\Filament\Resources\Tours\TourResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Support\Htmlable;
use App\Support\RowTone;

class ListTours extends ListRecords
{
    protected static string $resource = TourResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    public function getTabs(): array
    {
        $months = config('felfedezok.telitettseg_honapok', 4);

        return [
            'kozelgo' => Tab::make("Következő {$months} hónap")
                ->modifyQueryUsing(fn (Builder $query) => $query->upcoming()),
            'jovo' => Tab::make('Minden jövőbeli')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereDate('start_date', '>=', today())),
            'lezajlott' => Tab::make('Lezajlott')
                ->modifyQueryUsing(fn (Builder $query) => $query
                    ->where(fn (Builder $q) => $q->whereDate('start_date', '<', today())->orWhere('status', TourStatus::Lezajlott))
                    ->reorder('start_date', 'desc')),
            'mind' => Tab::make('Mind'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'kozelgo';
    }

    /** Jelmagyarázat a sorok bal szélén lévő színsávhoz. */
    public function getSubheading(): string|Htmlable|null
    {
        return RowTone::legend(['ok' => 'megvan a minimum létszám', 'warn' => 'még nincs meg a minimum', 'alert' => '30 napon belül indul, és nincs meg a minimum', 'muted' => 'elmaradt']);
    }
}
