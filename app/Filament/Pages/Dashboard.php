<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

/** Vezérlőpult: széles képernyőn három oszlop – balra a következő túrák (két oszlop), jobbra a történések sávja. */
class Dashboard extends BaseDashboard
{
    public function getColumns(): int|array
    {
        return ['default' => 1, 'xl' => 3];
    }
}
