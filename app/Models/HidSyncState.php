<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Hol tart a szinkron webshoponként és adatfajtánként (utolsó módosítási idő vagy azonosító). */
class HidSyncState extends Model
{
    protected $fillable = ['source_site', 'resource', 'cursor', 'last_synced_at', 'last_result', 'last_error'];

    protected function casts(): array
    {
        return [
            'last_synced_at' => 'datetime',
            'last_result' => 'array',
        ];
    }

    public static function for(string $site, string $resource): self
    {
        return static::firstOrCreate(['source_site' => $site, 'resource' => $resource]);
    }
}
