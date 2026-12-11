<?php

namespace App\Models;

use App\Enums\LedgerBook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BillingoInvoice extends Model
{
    /** Ezek a bizonylattípusok számítanak bevételnek; a sztornó negatív összeggel érkezik. */
    public const REVENUE_TYPES = ['invoice', 'advance', 'cancellation', 'receipt'];

    protected $fillable = [
        'book', 'billingo_id', 'invoice_number', 'type', 'invoice_date', 'fulfillment_date', 'gross_total',
        'currency', 'conversion_rate', 'gross_total_huf', 'partner_name', 'partner_email', 'payment_status', 'cancelled',
    ];

    protected function casts(): array
    {
        return [
            'book' => LedgerBook::class,
            'invoice_date' => 'date',
            'fulfillment_date' => 'date',
            'gross_total' => 'decimal:2',
            'conversion_rate' => 'decimal:4',
            'cancelled' => 'boolean',
        ];
    }

    public function scopeRevenue(Builder $query): Builder
    {
        return $query->whereIn('type', self::REVENUE_TYPES);
    }

    public function scopeInMonth(Builder $query, int $year, int $month): Builder
    {
        return $query->whereYear('invoice_date', $year)->whereMonth('invoice_date', $month);
    }
}
