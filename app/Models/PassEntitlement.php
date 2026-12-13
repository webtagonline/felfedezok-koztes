<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Enums\EntitlementStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Egy alkalomra szóló jogosultság (ma egy egyszer használható kupon). */
class PassEntitlement extends Model
{
    use LogsActivity;

    protected static string $activityNoun = 'Bérletalkalom';

    protected $fillable = [
        'pass_id', 'person_id', 'coupon_code', 'value_huf', 'status', 'used_registration_id', 'used_at',
        'expires_at', 'is_compensation',
    ];

    protected function casts(): array
    {
        return [
            'status' => EntitlementStatus::class,
            'used_at' => 'datetime',
            'expires_at' => 'date',
            'is_compensation' => 'boolean',
        ];
    }

    public function pass(): BelongsTo
    {
        return $this->belongsTo(Pass::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function usedFor(): BelongsTo
    {
        return $this->belongsTo(Registration::class, 'used_registration_id');
    }
}
