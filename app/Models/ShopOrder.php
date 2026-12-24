<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nem túrához tartozó webshop-rendelés (felszerelés, explorersshop.hu), szűrhetően. */
class ShopOrder extends Model
{
    use LogsActivity;

    protected static string $activityNoun = 'Webshop-rendelés';

    protected $fillable = [
        'source_site', 'woo_order_id', 'number', 'person_id', 'status', 'kind', 'currency', 'total', 'shop_total', 'total_refunded',
        'refunds', 'payment_method', 'ordered_at', 'paid_at', 'items', 'coupons', 'invoice_number',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'shop_total' => 'decimal:2',
            'total_refunded' => 'decimal:2',
            'refunds' => 'array',
            'ordered_at' => 'datetime',
            'paid_at' => 'datetime',
            'items' => 'array',
            'coupons' => 'array',
        ];
    }

    /**
     * A megjelenített állapot. A 0 Ft-os rendelést (korábban vett utalvánnyal, kuponnal vagy bérlettel fizették)
     * a WooCommerce „feldolgozás alatt” állapotban hagyja, pedig nincs vele teendő: itt teljesítettként látszik.
     * A webshopban tárolt állapotot ez nem változtatja meg.
     */
    public function displayStatus(): string
    {
        return $this->status === 'processing' && (float) $this->total <= 0 ? 'completed' : (string) $this->status;
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
