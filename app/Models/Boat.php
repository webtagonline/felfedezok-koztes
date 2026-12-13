<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Klubhajó a hajóparkban; a résztvevőknek túránként ebből osztanak. */
class Boat extends Model
{
    use LogsActivity;

    protected static string $activityNoun = 'Hajó';

    protected $fillable = ['name', 'model', 'seats', 'length_m', 'active', 'notes'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'length_m' => 'decimal:2',
        ];
    }

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class, 'assigned_boat_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function label(): string
    {
        return trim($this->name.($this->model ? ' – '.$this->model : '').($this->seats === 'paros' ? ' (páros)' : ''));
    }
}
