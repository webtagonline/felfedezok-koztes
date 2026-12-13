<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Egy ügyfél további e-mail-címe (összevonás után a megszűnt rekord címe). */
class PersonEmail extends Model
{
    protected $fillable = ['person_id', 'email'];

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null ? null : mb_strtolower(trim($value)));
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
