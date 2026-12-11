<?php

namespace App\Models;

use App\Enums\PaymentGateway;
use App\Enums\PaymentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'registration_id', 'woo_order_id', 'woo_item_id', 'source_site', 'type', 'gateway',
        'amount', 'paid_at', 'invoice_number', 'invoice_url',
    ];

    protected function casts(): array
    {
        return [
            'type' => PaymentType::class,
            'gateway' => PaymentGateway::class,
            'paid_at' => 'datetime',
        ];
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }
}
