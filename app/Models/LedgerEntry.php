<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Enums\Currency;
use App\Enums\LedgerBook;
use App\Enums\LedgerCategory;
use App\Enums\LedgerDirection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * Kézi bevételi vagy kiadási tétel. Az összeg mindig forintban tárolódik;
 * devizás tételnél az eredeti összeg és az MNB-árfolyam is megmarad.
 */
class LedgerEntry extends Model
{
    use LogsActivity;

    protected static string $activityNoun = 'Könyvelési tétel';

    protected $fillable = [
        'book', 'direction', 'category', 'entry_date', 'amount_huf', 'currency', 'original_amount',
        'exchange_rate', 'tour_id', 'team_event_id', 'note', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'book' => LedgerBook::class,
            'direction' => LedgerDirection::class,
            'category' => LedgerCategory::class,
            'currency' => Currency::class,
            'entry_date' => 'date',
            'original_amount' => 'decimal:2',
            'exchange_rate' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (LedgerEntry $entry) {
            $entry->created_by ??= auth()->id();
        });

        static::saving(function (LedgerEntry $entry) {
            $entry->convertCurrency();
        });
    }

    /** Devizás tételnél az aznapi (vagy legutóbbi) MNB-árfolyamon forintosít. */
    public function convertCurrency(): void
    {
        if ($this->original_amount === null) {
            return;
        }

        if ($this->currency === null || $this->currency === Currency::HUF) {
            $this->amount_huf = (int) round((float) $this->original_amount);

            return;
        }

        $rate = $this->exchange_rate ?: ExchangeRate::rateFor($this->currency->value, $this->entry_date);

        if (! $rate) {
            throw ValidationException::withMessages([
                'data.exchange_rate' => 'Erre a napra nincs MNB-árfolyam az adatbázisban; add meg kézzel.',
            ]);
        }

        $this->exchange_rate = $rate;
        $this->amount_huf = (int) round((float) $this->original_amount * (float) $rate);
    }

    /** Előjeles összeg: bevétel pozitív, kiadás negatív. */
    public function signedAmount(): int
    {
        return $this->direction === LedgerDirection::Kiadas ? -$this->amount_huf : $this->amount_huf;
    }

    public function scopeInMonth(Builder $query, int $year, int $month): Builder
    {
        return $query->whereYear('entry_date', $year)->whereMonth('entry_date', $month);
    }

    public function tour(): BelongsTo
    {
        return $this->belongsTo(Tour::class);
    }

    public function teamEvent(): BelongsTo
    {
        return $this->belongsTo(TeamEvent::class);
    }

    public function activityLabel(): string
    {
        return trim(($this->entry_date?->format('Y.m.d.') ?? '').' '.number_format((int) $this->amount_huf, 0, ',', ' ').' Ft '.($this->note ?? ''));
    }
}
