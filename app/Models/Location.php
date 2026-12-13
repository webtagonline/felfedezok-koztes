<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Enums\WaterType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    use LogsActivity;

    protected static string $activityNoun = 'Helyszín';

    protected $fillable = ['name', 'country', 'water_type'];

    protected function casts(): array
    {
        return ['water_type' => WaterType::class];
    }

    public function tours(): HasMany
    {
        return $this->hasMany(Tour::class);
    }
}
