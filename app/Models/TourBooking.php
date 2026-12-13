<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Enums\BookingStatus;
use App\Enums\Currency;
use App\Enums\LedgerBook;
use App\Enums\LedgerCategory;
use App\Enums\LedgerDirection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Szállásfoglalás egy túrához (a régi „Szállás foglalás” lap egy sora). */
class TourBooking extends Model
{
    use LogsActivity;

    protected static string $activityNoun = 'Szállásfoglalás';

    protected $fillable = [
        'tour_id', 'place', 'check_in', 'check_out', 'booking_ref', 'price', 'currency', 'status',
        'handled_by', 'ledger_entry_id', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'check_in' => 'date',
            'check_out' => 'date',
            'price' => 'decimal:2',
            'currency' => Currency::class,
            'status' => BookingStatus::class,
        ];
    }

    public function tour(): BelongsTo
    {
        return $this->belongsTo(Tour::class);
    }

    public function ledgerEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerEntry::class);
    }

    public function nights(): ?int
    {
        return $this->check_in && $this->check_out ? (int) $this->check_in->diffInDays($this->check_out) : null;
    }

    /** A foglalás árát a túra kiadásai közé teszi (szállásdíj); egyszer, utána a tételt kell javítani. */
    public function recordAsExpense(): LedgerEntry
    {
        if ($this->ledgerEntry) {
            return $this->ledgerEntry;
        }

        $entry = LedgerEntry::create([
            'book' => LedgerBook::Tura,
            'direction' => LedgerDirection::Kiadas,
            'category' => LedgerCategory::Szallasdij,
            'entry_date' => $this->check_in ?? today(),
            'currency' => $this->currency ?? Currency::HUF,
            'original_amount' => $this->price,
            'tour_id' => $this->tour_id,
            'note' => trim('Szállás: '.$this->place.($this->booking_ref ? ' ('.$this->booking_ref.')' : '')),
        ]);

        $this->update(['ledger_entry_id' => $entry->id]);

        return $entry;
    }

    public function activityLabel(): string
    {
        return $this->place.' – '.($this->tour?->name ?? '');
    }
}
