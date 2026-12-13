<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Felhasználó. A belépéshez kötelező a kétlépcsős azonosítás hitelesítő alkalmazással
 * (a titkos kulcs és a tartalékkódok titkosítva tárolódnak, a naplóba nem kerülnek).
 */
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, LogsActivity, Notifiable;

    protected static string $activityNoun = 'Felhasználó';

    protected $fillable = ['name', 'email', 'password', 'role', 'phone', 'active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'active' => 'boolean',
        ];
    }

    /**
     * Az irodai panelt csak az iroda, a túravezetői panelt a túravezetők
     * (és ellenőrzéshez az iroda) érik el.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->active) {
            return false;
        }

        return match ($panel->getId()) {
            'iroda' => $this->isOffice(),
            'tv' => $this->isOffice() || $this->role === UserRole::Turavezeto,
            default => false,
        };
    }

    public function hasTwoFactor(): bool
    {
        return filled($this->app_authentication_secret);
    }

    /** Elveszett telefon esetén: a következő belépéskor újra be kell állítania. */
    public function resetTwoFactor(): void
    {
        $this->saveAppAuthenticationSecret(null);
        $this->saveAppAuthenticationRecoveryCodes(null);
    }

    public function isOffice(): bool
    {
        return $this->role === UserRole::Iroda;
    }

    public function guide(): HasOne
    {
        return $this->hasOne(Guide::class);
    }
}
