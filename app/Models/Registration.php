<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Enums\RegistrationStatus;
use App\Enums\Signal;
use App\Enums\TaskStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/** Egy személy jelentkezése egy túrára; alatta a befizetések és a résztvevők. */
class Registration extends Model
{
    use LogsActivity;

    protected static string $activityNoun = 'Jelentkezés';

    protected $fillable = [
        'person_id', 'tour_id', 'headcount', 'status', 'discount_total', 'payment_deadline', 'is_gift',
        'gift_recipient_email', 'source_channel', 'customer_note', 'internal_note', 'cancelled_at', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => RegistrationStatus::class,
            'payment_deadline' => 'date',
            'cancelled_at' => 'date',
            'form_reminded_at' => 'datetime',
            'is_gift' => 'boolean',
        ];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function tour(): BelongsTo
    {
        return $this->belongsTo(Tour::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    public function tasks(): MorphMany
    {
        return $this->morphMany(Task::class, 'taskable');
    }

    public function scopeWithOverview(Builder $query): Builder
    {
        return $query
            ->with(['person', 'tour'])
            ->withSum('payments as paid_total', 'amount')
            ->withCount(['participants as completed_forms_count' => fn (Builder $q) => $q->where('form_completed', true)])
            ->withCount(['tasks as open_tasks_count' => fn (Builder $q) => $q->where('status', TaskStatus::Nyitott)]);
    }

    public function amountDue(): int
    {
        return max(0, (int) ($this->tour?->price_full ?? 0) * (int) $this->headcount - (int) $this->discount_total);
    }

    public function paidTotal(): int
    {
        if (array_key_exists('paid_total', $this->attributes)) {
            return (int) $this->attributes['paid_total'];
        }

        return (int) $this->payments()->sum('amount');
    }

    public function balance(): int
    {
        return max(0, $this->amountDue() - $this->paidTotal());
    }

    public function completedForms(): int
    {
        if (array_key_exists('completed_forms_count', $this->attributes)) {
            return (int) $this->attributes['completed_forms_count'];
        }

        return $this->participants()->where('form_completed', true)->count();
    }

    public function isPaidInFull(): bool
    {
        if ($this->status === RegistrationStatus::Kifizetve) {
            return true;
        }

        return $this->amountDue() > 0 && $this->paidTotal() >= $this->amountDue();
    }

    public function formsComplete(): bool
    {
        return $this->completedForms() >= max(1, (int) $this->headcount);
    }

    /**
     * Zöld: teljes díj és minden adatlap kész.
     * Piros: csak előleg (nincs teljes díj), és egyik adatlap sincs kitöltve.
     * Sárga: minden más eset.
     */
    public function signal(): Signal
    {
        $paid = $this->isPaidInFull();

        return match (true) {
            $paid && $this->formsComplete() => Signal::Zold,
            ! $paid && $this->completedForms() === 0 => Signal::Piros,
            default => Signal::Sarga,
        };
    }

    /** A jelentkezésen megadott határidő, ha nincs, a túráé. */
    public function effectiveDeadline(): ?Carbon
    {
        return $this->payment_deadline ?? $this->tour?->installment_deadline;
    }

    public function activityLabel(): string
    {
        return trim(($this->person?->full_name ?? 'ismeretlen').' – '.($this->tour?->name ?? 'túra'));
    }
}
