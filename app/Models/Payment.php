<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Enums\Currency;
use App\Enums\PaymentGateway;
use App\Enums\PaymentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class Payment extends Model
{
    use LogsActivity;

    protected static string $activityNoun = 'Befizetés';

    protected $fillable = [
        'registration_id', 'woo_order_id', 'woo_item_id', 'woo_refund_id', 'woo_status', 'source_site', 'type', 'quantity', 'gateway',
        'amount', 'currency', 'original_amount', 'exchange_rate', 'paid_at', 'invoice_number', 'invoice_url', 'note',
    ];

    protected function casts(): array
    {
        return [
            'type' => PaymentType::class,
            'gateway' => PaymentGateway::class,
            'paid_at' => 'datetime',
            'currency' => Currency::class,
            'original_amount' => 'decimal:2',
            'exchange_rate' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Payment $payment) {
            $payment->convertCurrency();
        });
    }

    /**
     * Devizás befizetésnél (EUR, GBP) a forintösszeg az MNB-árfolyamon számolódik.
     * Az egyenleg mindig a forintösszegből készül.
     */
    public function convertCurrency(): void
    {
        if ($this->currency === null || $this->currency === Currency::HUF || $this->original_amount === null) {
            return;
        }

        $rate = $this->exchange_rate ?: ExchangeRate::rateFor($this->currency->value, $this->paid_at);

        if (! $rate) {
            throw ValidationException::withMessages([
                'data.exchange_rate' => 'Erre a napra nincs MNB-árfolyam az adatbázisban; add meg kézzel.',
            ]);
        }

        $this->exchange_rate = $rate;
        $this->amount = (int) round((float) $this->original_amount * (float) $rate);
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    public function activityLabel(): string
    {
        return number_format((int) $this->amount, 0, ',', ' ').' Ft – '.($this->registration?->activityLabel() ?? 'jelentkezés #'.$this->registration_id);
    }
}
