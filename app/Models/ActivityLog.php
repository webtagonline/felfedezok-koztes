<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Egy naplóbejegyzés. Csak hozzáírni lehet; a 180 napnál régebbieket a napi takarítás törli. */
class ActivityLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    public const LOGS = [
        'felhasznalo' => 'Felhasználó',
        'webshop' => 'Webshop',
        'rendszer' => 'Rendszer',
        'chatgpt' => 'ChatGPT',
    ];

    public const EVENTS = [
        'created' => 'Létrehozta',
        'updated' => 'Módosította',
        'deleted' => 'Törölte',
        'login' => 'Belépett',
        'logout' => 'Kilépett',
        'login_failed' => 'Sikertelen belépés',
        'received' => 'Adatot küldött',
        'notified' => 'Értesítést küldött',
        'emlekezteto' => 'E-mailt küldött',
        'sync' => 'Szinkron',
        'migrate' => 'Adatátvétel',
        'mcp_read' => 'ChatGPT lekérdezés',
        'mcp_write' => 'ChatGPT rögzítés',
        'mcp_revoke' => 'ChatGPT-kapcsolat bontása',
        'merged' => 'Összevonás',
        'error' => 'Hiba',
    ];

    protected $fillable = [
        'log', 'event', 'causer_id', 'causer_name', 'subject_type', 'subject_id', 'subject_label',
        'description', 'properties', 'source_site', 'external_ref', 'checksum', 'ip',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'properties' => 'array',
        ];
    }

    public function causer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'causer_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays((int) config('felfedezok.log_retention_days', 180)));
    }

    public function scopeFor(Builder $query, Model $subject): Builder
    {
        return $query->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey());
    }
}
