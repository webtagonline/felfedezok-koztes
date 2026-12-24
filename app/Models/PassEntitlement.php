<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Enums\EntitlementStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Egy alkalomra szóló jogosultság: bérletalkalom, ajándékutalvány vagy kompenzációs jóváírás (ma egy egyszer
 * használható kupon). A webshopban generált kuponoknál megvan, melyik rendelésből jött és melyikben váltották be.
 */
class PassEntitlement extends Model
{
    use LogsActivity;

    protected static string $activityNoun = 'Bérletalkalom';

    protected $fillable = [
        'pass_id', 'person_id', 'label', 'source_site', 'woo_order_id', 'recipient_email', 'coupon_code', 'value_huf',
        'status', 'used_registration_id', 'used_order_id', 'used_at', 'expires_at', 'is_compensation',
    ];

    protected function casts(): array
    {
        return [
            'status' => EntitlementStatus::class,
            'used_at' => 'datetime',
            'expires_at' => 'date',
            'is_compensation' => 'boolean',
        ];
    }

    public function pass(): BelongsTo
    {
        return $this->belongsTo(Pass::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function usedFor(): BelongsTo
    {
        return $this->belongsTo(Registration::class, 'used_registration_id');
    }

    /** Mi ez: a megadott név, annak híján a bérlet neve. */
    public function title(): string
    {
        return $this->label ?: ($this->pass?->name ?: ($this->is_compensation ? 'Kompenzációs jóváírás' : 'Alkalom'));
    }

    /** A megjelenített állapot: a még be nem váltott, de lejárt sor lejártként látszik. */
    public function displayStatus(): EntitlementStatus
    {
        return $this->status === EntitlementStatus::Szabad && $this->expires_at?->lt(today())
            ? EntitlementStatus::Lejart
            : $this->status;
    }

    /** A webshop-rendelés, amelyből a kupon keletkezett. */
    public function sourceOrder(): ?ShopOrder
    {
        return $this->woo_order_id
            ? ShopOrder::where('source_site', $this->source_site)->where('woo_order_id', $this->woo_order_id)->first()
            : null;
    }

    /** A webshop-rendelés, amelyben beváltották. */
    public function usedOrder(): ?ShopOrder
    {
        return $this->used_order_id
            ? ShopOrder::with('person')->where('source_site', $this->source_site)->where('woo_order_id', $this->used_order_id)->first()
            : null;
    }
}
