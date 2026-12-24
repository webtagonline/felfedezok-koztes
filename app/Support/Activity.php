<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Naplózás. Három fajta bejegyzés:
 *  - felhasznalo: a bejelentkezett felhasználó műveletei (létrehozás, módosítás régi → új értékkel, törlés, belépés);
 *  - webshop: amit a webshop küldött (értesítés, lekért tétel), és amit a beolvasás ebből megváltoztatott;
 *  - rendszer: időzített futások (szinkron, adatátvétel, Billingo) összesítője, hibák.
 * Egészségügyi és képzési személyes adat a naplóba nem kerül, csak annyi, hogy változott.
 */
class Activity
{
    /** Ezeknek a mezőknek az értéke sosem kerül a naplóba. */
    public const MASKED = [
        'password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes', 'health_note', 'health_review_note', 'training_data',
        'egeszseg_reszletek', 'szulnev', 'szulhely', 'szulido', 'anyja',
    ];

    public const MASK = '••• (rejtett adat)';

    /** Mezőnevek a napló szövegében (a többi a mező technikai nevén jelenik meg). */
    public const FIELD_LABELS = [
        'password' => 'jelszó',
        'app_authentication_secret' => 'kétlépcsős azonosítás',
        'app_authentication_recovery_codes' => 'tartalékkódok',
    ];

    /** Ezek változása önmagában nem érdemel bejegyzést. */
    public const IGNORED = ['created_at', 'updated_at', 'source_checksum', 'remember_token', 'stock_pushed', 'woo_options'];

    /** @var array{log: string, name: string, site: ?string, causer_id?: ?int}|null */
    private static ?array $actor = null;

    private static bool $muted = false;

    /* ---------- Környezet ---------- */

    /** A $callback alatt történt változások szereplője a webshop (nem a bejelentkezett felhasználó). */
    public static function asWebshop(string $site, Closure $callback): mixed
    {
        return static::withActor(['log' => 'webshop', 'name' => 'Webshop ('.$site.')', 'site' => $site], $callback);
    }

    public static function asSystem(string $name, Closure $callback): mixed
    {
        return static::withActor(['log' => 'rendszer', 'name' => $name, 'site' => null], $callback);
    }

    /**
     * A $callback alatt a ChatGPT dolgozik a felhasználó nevében (MCP-kapcsolat):
     * a naplóban „ChatGPT” fajtával, a felhasználó nevével és azonosítójával jelenik meg.
     */
    public static function asChatGpt(User $user, Closure $callback): mixed
    {
        return static::withActor(['log' => 'chatgpt', 'name' => $user->name.' (ChatGPT)', 'site' => null, 'causer_id' => $user->getKey()], $callback);
    }

    /** A $callback alatt a modellváltozások nem kerülnek naplóba (pl. tömeges első adatátvétel: ott egy összesítő bejegyzés készül). */
    public static function muted(Closure $callback): mixed
    {
        $previous = static::$muted;
        static::$muted = true;

        try {
            return $callback();
        } finally {
            static::$muted = $previous;
        }
    }

    public static function isMuted(): bool
    {
        return static::$muted;
    }

    private static function withActor(array $actor, Closure $callback): mixed
    {
        $previous = static::$actor;
        static::$actor = $actor;

        try {
            return $callback();
        } finally {
            static::$actor = $previous;
        }
    }

    /* ---------- Bejegyzés ---------- */

    public static function log(string $event, string $description, ?Model $subject = null, array $properties = [], array $extra = []): ?ActivityLog
    {
        try {
            $user = Auth::user();
            $actor = static::$actor;

            return ActivityLog::create(array_merge([
                'log' => $actor['log'] ?? ($user ? 'felhasznalo' : 'rendszer'),
                'event' => $event,
                'causer_id' => $actor ? ($actor['causer_id'] ?? null) : $user?->getKey(),
                'causer_name' => $actor['name'] ?? ($user?->name ?? 'Rendszer'),
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'subject_label' => $subject ? mb_substr(static::label($subject), 0, 250) : null,
                'description' => mb_substr($description, 0, 500),
                'properties' => $properties ?: null,
                'source_site' => $actor['site'] ?? null,
                'ip' => app()->runningInConsole() ? null : request()->ip(),
            ], $extra));
        } catch (Throwable $e) {
            // A naplózás hibája sosem akaszthatja meg a munkát.
            report($e);

            return null;
        }
    }

    /** A webshopból kapott tétel rögzítése (maszkolva); változatlan újraküldésnél nem ír újat. */
    public static function received(string $site, string $type, int|string $externalId, array $payload, ?Model $subject = null): ?ActivityLog
    {
        if (static::$muted) {
            return null;
        }

        $payload = static::maskArray($payload);
        $ref = "{$site}:{$type}:{$externalId}";
        $checksum = sha1(json_encode($payload));

        $last = ActivityLog::where('external_ref', $ref)->latest('id')->value('checksum');
        if ($last === $checksum) {
            return null;
        }

        $names = [
            'order' => 'rendelés', 'product' => 'termék', 'participant' => 'résztvevői adatlap',
            'subscriber' => 'hírlevél-feliratkozó', 'campaign' => 'hírlevél-kampány', 'list' => 'hírlevél-lista',
        ];

        return static::withActor(['log' => 'webshop', 'name' => 'Webshop ('.$site.')', 'site' => $site], fn () => static::log(
            'received',
            ucfirst($names[$type] ?? $type)." #{$externalId}".($last === null ? ' – először' : ' – megváltozott'),
            $subject,
            ['payload' => $payload],
            ['external_ref' => $ref, 'checksum' => $checksum],
        ));
    }

    /* ---------- Segédek ---------- */

    public static function label(Model $model): string
    {
        if (method_exists($model, 'activityLabel')) {
            return (string) $model->activityLabel();
        }

        foreach (['name', 'title', 'full_name', 'email', 'number'] as $attribute) {
            if (filled($model->getAttribute($attribute))) {
                return (string) $model->getAttribute($attribute);
            }
        }

        return class_basename($model).' #'.$model->getKey();
    }

    public static function maskArray(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, self::MASKED, true)) {
                $data[$key] = filled($value) ? self::MASK : $value;
            } elseif (is_array($value)) {
                $data[$key] = static::maskArray($value);
            }
        }

        return $data;
    }

    public static function displayValue(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i'),
            is_array($value) => $value,
            is_object($value) && method_exists($value, '__toString') => (string) $value,
            default => $value,
        };
    }
}
