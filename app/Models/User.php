<?php

namespace App\Models;

use App\Support\TwoFactor;
use App\Models\Concerns\LogsActivity;
use App\Support\Activity;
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
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;

/**
 * Felhasználó. A belépéshez kötelező a kétlépcsős azonosítás hitelesítő alkalmazással
 * (a titkos kulcs és a tartalékkódok titkosítva tárolódnak, a naplóba nem kerülnek).
 * A ChatGPT-kapcsolat (MCP) OAuth-tokenjei Passporttal készülnek, a felhasználó nevében.
 */
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, OAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, LogsActivity, Notifiable;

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

    /**
     * Elveszett telefon esetén: a következő belépéskor újra be kell állítania.
     * A ChatGPT-kapcsolata is megszűnik (újra engedélyeznie kell).
     */
    public function resetTwoFactor(): void
    {
        $this->saveAppAuthenticationSecret(null);
        $this->saveAppAuthenticationRecoveryCodes(null);
        $this->revokeChatGptAccess();
    }

    /**
     * ChatGPT-n keresztül csak aktív irodai felhasználó dolgozhat, akinek be van
     * állítva a kétlépcsős azonosítás. A túravezetők nem használják a ChatGPT-t.
     * Amíg a kétlépcsős belépés ki van kapcsolva (FELFEDEZOK_KETLEPCSOS=false), a ChatGPT-kapcsolat
     * mindenkinél szünetel: jelszóval védett belépés mögül nem adunk ki ügyféladatot a ChatGPT-nek.
     */
    public function canUseChatGpt(): bool
    {
        return TwoFactor::enabled() && (bool) $this->active && $this->isOffice() && $this->hasTwoFactor();
    }

    /** Miért nem használhatja a ChatGPT-t (a hibaüzenetekhez); null, ha használhatja. */
    public function chatGptBlockReason(): ?string
    {
        return match (true) {
            $this->canUseChatGpt() => null,
            ! TwoFactor::enabled() => 'A kétlépcsős belépés átmenetileg ki van kapcsolva, ezért a ChatGPT-kapcsolat szünetel.',
            ! $this->isOffice() => 'A ChatGPT-kapcsolatot csak irodai felhasználó használhatja.',
            ! $this->active => 'A felhasználód nem aktív.',
            default => 'Előbb állítsd be a kétlépcsős azonosítást a profilodban, utána próbáld újra.',
        };
    }

    /** Van-e érvényes (vissza nem vont, le nem járt) ChatGPT-tokenje. */
    public function hasChatGptAccess(): bool
    {
        return $this->tokens()->where('revoked', false)->where('expires_at', '>', now())->exists()
            || RefreshToken::query()->where('revoked', false)->where('expires_at', '>', now())
                ->whereIn('access_token_id', $this->tokens()->select('id'))->exists();
    }

    /** A ChatGPT-kapcsolat bontása: minden hozzáférési és frissítő token visszavonása (naplózva). */
    public function revokeChatGptAccess(): int
    {
        $ids = $this->tokens()->where('revoked', false)->pluck('id');

        if ($ids->isEmpty()) {
            return 0;
        }

        RefreshToken::query()->whereIn('access_token_id', $ids)->update(['revoked' => true]);
        $count = Token::query()->whereIn('id', $ids)->update(['revoked' => true]);

        Activity::log('mcp_revoke', 'ChatGPT-kapcsolat bontva', $this, ['visszavont_tokenek' => $count]);

        return $count;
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
