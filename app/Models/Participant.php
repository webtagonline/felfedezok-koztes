<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aki ténylegesen eljön. Az egészségügyi megjegyzés titkosítva tárolódik,
 * és az MCP-végpont nem adja ki.
 */
class Participant extends Model
{
    protected $fillable = [
        'registration_id', 'person_id', 'legacy_rendeles_id', 'name', 'email', 'phone', 'age_group', 'weight_band',
        'height_cm', 'boat', 'can_swim', 'kayaked_before', 'experience', 'emergency_name', 'emergency_phone',
        'health_note', 'medical_consent', 'declarations', 'referral', 'role', 'own_boat', 'form_completed', 'attended',
    ];

    protected function casts(): array
    {
        return [
            'health_note' => 'encrypted',
            'declarations' => 'array',
            'can_swim' => 'boolean',
            'kayaked_before' => 'boolean',
            'medical_consent' => 'boolean',
            'own_boat' => 'boolean',
            'form_completed' => 'boolean',
            'attended' => 'boolean',
        ];
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
