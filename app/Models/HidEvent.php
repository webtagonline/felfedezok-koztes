<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Értesítés a webshopból („order 1234 megváltozott”); a feldolgozó lekéri és beolvassa a tételt. */
class HidEvent extends Model
{
    public const MAX_ATTEMPTS = 5;

    protected $fillable = ['source_site', 'event', 'object_id', 'status', 'attempts', 'error', 'occurred_at', 'processed_at'];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
