<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Enums\Level;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/** A vevő: egy személy egy rekord, kulcsa a kisbetűs e-mail-cím (összevonás után további címek: aliases). */
class Person extends Model
{
    use LogsActivity;

    protected static string $activityNoun = 'Ügyfél';

    protected $table = 'people';

    protected $fillable = [
        'email', 'last_name', 'first_name', 'phone', 'wp_user_id', 'source_site',
        'level', 'level_updated_at', 'newsletter', 'internal_note',
    ];

    protected function casts(): array
    {
        return [
            'level' => Level::class,
            'level_updated_at' => 'date',
            'newsletter' => 'boolean',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null ? null : mb_strtolower(trim($value)));
    }

    protected function fullName(): Attribute
    {
        return Attribute::make(get: fn () => trim(($this->last_name ?? '').' '.($this->first_name ?? '')) ?: $this->email);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function passes(): HasMany
    {
        return $this->hasMany(Pass::class);
    }

    /** A vendég túrabefizetései (a jelentkezésein keresztül); a visszatérítés negatív tétel. */
    public function payments(): HasManyThrough
    {
        return $this->hasManyThrough(Payment::class, Registration::class);
    }

    public function shopOrders(): HasMany
    {
        return $this->hasMany(ShopOrder::class);
    }

    public function entitlements(): HasMany
    {
        return $this->hasMany(PassEntitlement::class);
    }

    /** További e-mail-címek (összevont ügyfelek címei). */
    public function aliases(): HasMany
    {
        return $this->hasMany(PersonEmail::class);
    }

    /** Ügyfél keresése e-mail-cím alapján: a saját címe vagy egy összevont ügyfél címe. */
    public static function findByEmail(?string $email): ?self
    {
        $email = mb_strtolower(trim((string) $email));

        if ($email === '') {
            return null;
        }

        return static::query()->where('email', $email)->first()
            ?? PersonEmail::query()->where('email', $email)->first()?->person;
    }
}
