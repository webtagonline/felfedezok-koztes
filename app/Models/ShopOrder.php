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
        'payment_method', 'ordered_at', 'paid_at', 'items', 'coupons', 'invoice_number',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'total_refunded' => 'decimal:2',
            'ordered_at' => 'datetime',
            'paid_at' => 'datetime',
            'items' => 'array',
            'coupons' => 'array',
        ];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
