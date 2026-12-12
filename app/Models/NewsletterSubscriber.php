<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Mailster-feliratkozó (csak olvasható másolat); ha van ilyen e-mail-című ügyfél, hozzá kapcsolódik. */
class NewsletterSubscriber extends Model
{
    public const STATUSES = [
        0 => 'Megerősítésre vár',
        1 => 'Feliratkozott',
        2 => 'Leiratkozott',
        3 => 'Visszapattant',
        4 => 'Hiba',
    ];

    protected $fillable = [
        'source_site', 'mailster_id', 'person_id', 'email', 'first_name', 'last_name', 'status', 'lists',
        'subscribed_at', 'source_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'lists' => 'array',
            'subscribed_at' => 'datetime',
            'source_updated_at' => 'datetime',
        ];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
