<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Enums\TeamEventStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class TeamEvent extends Model
{
    use LogsActivity;

    protected static string $activityNoun = 'Csapatépítő';

    protected $fillable = [
        'client_name', 'contact_name', 'email', 'phone', 'event_date', 'headcount', 'location', 'status', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => TeamEventStatus::class,
            'event_date' => 'date',
        ];
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function tasks(): MorphMany
    {
        return $this->morphMany(Task::class, 'taskable');
    }
}
