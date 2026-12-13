<?php

namespace App\Filament\RelationManagers;

use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

/** Előzmények: ki mikor mit módosított ezen a tételen (túra, jelentkezés, ügyfél). */
class ActivitiesRelationManager extends RelationManager
{
    protected static string $relationship = 'activities';

    protected static ?string $title = 'Előzmények';

    public function table(Table $table): Table
    {
        return ActivityLogResource::configureTable($table, withSubject: false);
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}
