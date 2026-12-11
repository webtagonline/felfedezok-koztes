<?php

namespace App\Models;

use App\Enums\WaterType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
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
