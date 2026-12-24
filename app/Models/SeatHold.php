<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A pénztárban a fizetés idejére zárolt hely. A lejárt zárolás nem számít; a kifizetett rendelés jelentkezéssé válik. */
class SeatHold extends Model
{
    protected $fillable = ['tour_id', 'site', 'token', 'session', 'seats', 'woo_order_id', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function tour(): BelongsTo
    {
        return $this->belongsTo(Tour::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('expires_at', '>', now());
    }
}
