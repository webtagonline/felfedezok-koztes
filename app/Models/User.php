<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, LogsActivity, Notifiable;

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

    public function isOffice(): bool
    {
        return $this->role === UserRole::Iroda;
    }

    public function guide(): HasOne
    {
        return $this->hasOne(Guide::class);
    }
}
