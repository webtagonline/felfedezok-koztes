<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Enums\Level;
use App\Enums\PayMode;
use App\Enums\RegistrationStatus;
use App\Enums\Signal;
use App\Enums\TaskStatus;
use App\Enums\TourStatus;
use App\Enums\TourType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Egy konkrét indulás, dátummal. */
class Tour extends Model
{
    use LogsActivity;

    protected static string $activityNoun = 'Túra';

    /** Ezek a jelentkezések foglalnak helyet. */
    public const CONFIRMED_STATUSES = [
        RegistrationStatus::Eloleg,
        RegistrationStatus::Kifizetve,
    ];

    protected $fillable = [
        'tour_family_id', 'location_id', 'woo_product_id', 'woo_status', 'woo_url', 'woo_modified_at', 'woo_categories', 'woo_options', 'stock_pushed', 'source_site', 'code', 'name', 'type', 'is_sea',
        'level_min', 'level_max', 'difficulty', 'start_date', 'end_date', 'registration_deadline',
        'capacity_min', 'capacity_max', 'price_full', 'deposit_amount',
        'installment_deadline', 'status', 'meeting_point', 'meeting_time', 'accommodation', 'meals',
        'transfer_price', 'transfer_drivers', 'accommodation_price', 'accommodation_pay_mode',
        'photo_folder_url', 'group_link_url', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => TourType::class,
            'status' => TourStatus::class,
            'level_min' => Level::class,
            'level_max' => Level::class,
            'is_sea' => 'boolean',
            'start_date' => 'date',
            'end_date' => 'date',
            'registration_deadline' => 'date',
            'installment_deadline' => 'date',
            'accommodation_pay_mode' => PayMode::class,
            'woo_modified_at' => 'datetime',
            'woo_categories' => 'array',
            'woo_options' => 'array',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(TourFamily::class, 'tour_family_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function guides(): BelongsToMany
    {
        return $this->belongsToMany(Guide::class)
            ->withPivot(['role', 'position'])
            ->withTimestamps()
            ->orderByPivot('position');
    }

    /** A túra megjelenései a társoldalakon (angol oldal). */
    public function publications(): HasMany
    {
        return $this->hasMany(TourPublication::class);
    }

    public function seatHolds(): HasMany
    {
        return $this->hasMany(SeatHold::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function participants(): HasManyThrough
    {
        return $this->hasManyThrough(Participant::class, Registration::class);
    }

    public function payments(): HasManyThrough
    {
        return $this->hasManyThrough(Payment::class, Registration::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(TourBooking::class)->orderBy('check_in');
    }

    public function tasks(): MorphMany
    {
        return $this->morphMany(Task::class, 'taskable');
    }

    /** A visszaigazolt létszámot és a nyitott teendőket egy lekérdezésben tölti be. */
    public function scopeWithOverview(Builder $query): Builder
    {
        return $query
            ->withSum(['registrations as confirmed_headcount' => fn (Builder $q) => $q->whereIn('status', self::CONFIRMED_STATUSES)], 'headcount')
            ->withCount(['tasks as open_tasks_count' => fn (Builder $q) => $q->where('status', TaskStatus::Nyitott)])
            ->with(['guides', 'location']);
    }

    public function scopeUpcoming(Builder $query, ?int $days = null): Builder
    {
        $until = $days === null
            ? today()->addMonths((int) config('felfedezok.telitettseg_honapok', 4))
            : today()->addDays($days);

        return $query
            ->whereDate('start_date', '>=', today())
            ->whereDate('start_date', '<=', $until)
            ->orderBy('start_date');
    }

    /** Tengeri, hazai (nem tengeri) vagy képzés. */
    public function scopeCategory(Builder $query, ?string $category): Builder
    {
        return match ($category) {
            'tengeri' => $query->where('is_sea', true),
            'hazai' => $query->where('is_sea', false)->whereNotIn('type', [TourType::Kepzes, TourType::Medences]),
            'kepzes' => $query->whereIn('type', [TourType::Kepzes, TourType::Medences]),
            default => $query,
        };
    }

    public function scopeForLevel(Builder $query, ?string $level): Builder
    {
        if (! $level) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->where('level_min', $level)->orWhere('level_max', $level));
    }

    public function confirmedHeadcount(): int
    {
        if (array_key_exists('confirmed_headcount', $this->attributes)) {
            return (int) $this->attributes['confirmed_headcount'];
        }

        return (int) $this->registrations()->whereIn('status', self::CONFIRMED_STATUSES)->sum('headcount');
    }

    /** A kézzel beállított minimumlétszám; ha nincs megadva, a túratípus alapértéke. */
    public function minimum(): int
    {
        return (int) ($this->capacity_min
            ?? config('felfedezok.minimumok.'.($this->type?->value ?? 'egyeb'))
            ?? config('felfedezok.minimumok.egyeb', 4));
    }

    /** Piros, amíg a túra nem érte el a minimumot, onnan zöld. */
    public function signal(): Signal
    {
        return $this->confirmedHeadcount() < $this->minimum() ? Signal::Piros : Signal::Zold;
    }

    public function days(): int
    {
        if (! $this->start_date) {
            return 0;
        }

        return (int) $this->start_date->diffInDays($this->end_date ?? $this->start_date) + 1;
    }

    /** Számított túravezetői díj: túravezetők napidíja × napok száma. */
    public function guideFee(): int
    {
        return (int) $this->guides->sum(fn (Guide $g) => (int) $g->daily_fee) * $this->days();
    }

    public function displayName(): string
    {
        return trim(($this->start_date?->format('Y.m.d.') ?? '').' '.$this->name);
    }
}
