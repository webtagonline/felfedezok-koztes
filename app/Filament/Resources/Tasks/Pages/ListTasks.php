<?php

namespace App\Filament\Resources\Tasks\Pages;

use App\Filament\Resources\Tasks\TaskResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use App\Support\RowTone;

class ListTasks extends ListRecords
{
    protected static string $resource = TaskResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    /** Jelmagyarázat a sorok bal szélén lévő színsávhoz. */
    public function getSubheading(): string|Htmlable|null
    {
        return RowTone::legend(['alert' => 'lejárt', 'warn' => '3 napon belül esedékes', 'muted' => 'kész']);
    }
}
