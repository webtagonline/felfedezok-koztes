<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Ugyanaz a túra évről évre (például „Vis – elveszünk a végtelenben”). */
class TourFamily extends Model
{
    use LogsActivity;

    protected static string $activityNoun = 'Túracsalád';

    protected $fillable = ['name', 'location_id', 'woo_group_product_id', 'description'];

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function tours(): HasMany
    {
        return $this->hasMany(Tour::class);
    }
}
