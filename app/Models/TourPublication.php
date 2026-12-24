<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Egy túra megjelenése a társoldalon (explorerskayaking.com): a forrás a felfedezok.hu terméke,
 * a köztes rendszer lefordítja és vázlatként feltölti; a szöveget és az EUR-árat a társoldalon szerkesztik.
 */
class TourPublication extends Model
{
    public const SORBAN = 'sorban';

    public const DOLGOZIK = 'dolgozik';

    public const KESZ = 'kesz';

    public const HIBA = 'hiba';

    protected $fillable = [
        'tour_id', 'source_site', 'source_product_id', 'target_site', 'remote_product_id', 'status', 'force',
        'remote_status', 'edit_url', 'view_url', 'source_hash', 'sync_hash', 'seen_hash', 'source_changed', 'needs_sync',
        'warnings', 'error', 'attempts', 'stock_pushed', 'requested_by', 'requested_at', 'started_at', 'translated_at',
    ];

    protected function casts(): array
    {
        return [
            'force' => 'boolean',
            'source_changed' => 'boolean',
            'needs_sync' => 'boolean',
            'warnings' => 'array',
            'requested_at' => 'datetime',
            'started_at' => 'datetime',
            'translated_at' => 'datetime',
        ];
    }

    public function tour(): BelongsTo
    {
        return $this->belongsTo(Tour::class);
    }

    public function isPublished(): bool
    {
        return $this->remote_status === 'publish';
    }

    /** Az állapot, ahogy a felületeken és a webshop szerkesztőjében megjelenik. */
    public function label(): string
    {
        return match (true) {
            $this->status === self::HIBA => 'Hiba',
            $this->status === self::SORBAN => 'Fordításra vár',
            $this->status === self::DOLGOZIK => 'Fordítás alatt',
            $this->isPublished() => 'Közzétéve az angol oldalon',
            $this->remote_product_id !== null => 'Vázlat az angol oldalon',
            default => 'Nincs elküldve',
        };
    }

    /** A webshopnak küldött állapot (a termék szerkesztőjében látszik). */
    public function toLink(): array
    {
        return [
            'site' => $this->target_site,
            'product_id' => $this->remote_product_id,
            'status' => $this->status,
            'remote_status' => $this->remote_status,
            'label' => $this->label(),
            'edit_url' => $this->edit_url,
            'view_url' => $this->view_url,
            'error' => $this->status === self::HIBA ? $this->error : null,
            'warnings' => array_values($this->warnings ?? []),
            'source_changed' => (bool) $this->source_changed,
            'translated_at' => $this->translated_at?->toIso8601String(),
        ];
    }
}
