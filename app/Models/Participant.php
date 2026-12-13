<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Enums\HealthReview;
use App\Enums\PayMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aki ténylegesen eljön. Az egészségügyi megjegyzés és az elbírálás megjegyzése titkosítva
 * tárolódik, és az MCP-végpont egyiket sem adja ki.
 */
class Participant extends Model
{
    use LogsActivity;

    protected static string $activityNoun = 'Résztvevő';

    protected $fillable = [
        'registration_id', 'person_id', 'legacy_rendeles_id', 'source_checksum', 'training_data', 'name', 'email', 'phone', 'age_group', 'weight_band',
        'height_cm', 'boat', 'can_swim', 'kayaked_before', 'experience', 'emergency_name', 'emergency_phone',
        'health_note', 'medical_consent', 'declarations', 'referral', 'role', 'own_boat', 'form_completed', 'attended',
        'assigned_boat_id', 'days_attending', 'transfer_requested', 'transfer_from', 'transfer_fee', 'transfer_pay_mode',
        'transfer_paid', 'room', 'accommodation_fee', 'accommodation_pay_mode', 'accommodation_paid', 'logistics_note',
        'health_review', 'health_review_note',
    ];

    protected function casts(): array
    {
        return [
            'health_note' => 'encrypted',
            'health_review' => HealthReview::class,
            'health_review_note' => 'encrypted',
            'training_data' => 'encrypted:array',
            'transfer_requested' => 'boolean',
            'transfer_paid' => 'boolean',
            'transfer_pay_mode' => PayMode::class,
            'accommodation_paid' => 'boolean',
            'accommodation_pay_mode' => PayMode::class,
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

    public function assignedBoat(): BelongsTo
    {
        return $this->belongsTo(Boat::class, 'assigned_boat_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function activityLabel(): string
    {
        return ($this->name ?: 'résztvevő #'.$this->id).' – '.($this->registration?->tour?->name ?? '');
    }
}
