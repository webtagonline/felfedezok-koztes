<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Enums\EntitlementStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Bérlet: a megvásárlásakor keletkezett alkalomjogosultságok összessége. */
class Pass extends Model
{
    use LogsActivity;

    protected static string $activityNoun = 'Bérlet';

    protected $fillable = ['person_id', 'woo_order_id', 'name', 'total_sessions', 'purchased_at', 'expires_at'];

    protected function casts(): array
    {
        return [
            'purchased_at' => 'date',
            'expires_at' => 'date',
        ];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function entitlements(): HasMany
    {
        return $this->hasMany(PassEntitlement::class);
    }

    public function remainingSessions(): int
    {
        return $this->entitlements()->where('status', EntitlementStatus::Szabad)->count();
    }
}
