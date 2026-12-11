<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

class ExchangeRate extends Model
{
    protected $fillable = ['rate_date', 'currency', 'rate'];

    protected function casts(): array
    {
        return [
            'rate_date' => 'date',
            'rate' => 'decimal:4',
        ];
    }

    /** Az adott napi vagy az azt megelőző legutóbbi árfolyam (hétvégén és ünnepnapon nincs jegyzés). */
    public static function rateFor(string $currency, ?DateTimeInterface $date = null): ?string
    {
        $date ??= now();

        return static::query()
            ->where('currency', $currency)
            ->whereDate('rate_date', '<=', $date)
            ->orderByDesc('rate_date')
            ->value('rate');
    }
}
