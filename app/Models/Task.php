<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Enums\TaskStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Teendő; túrához, jelentkezéshez vagy csapatépítőhöz köthető. */
class Task extends Model
{
    use LogsActivity;

    protected static string $activityNoun = 'Teendő';

    protected $fillable = [
        'title', 'notes', 'due_date', 'assigned_user_id', 'status', 'taskable_type', 'taskable_id',
        'completed_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'due_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Task $task) {
            $task->created_by ??= auth()->id();
        });

        static::saving(function (Task $task) {
            if ($task->isDirty('status')) {
                $task->completed_at = $task->status === TaskStatus::Kesz ? now() : null;
            }
        });
    }

    public function taskable(): MorphTo
    {
        return $this->morphTo();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', TaskStatus::Nyitott);
    }

    /** Mihez tartozik, olvasható formában. */
    public function subjectLabel(): ?string
    {
        return match (true) {
            $this->taskable instanceof Tour => $this->taskable->displayName(),
            $this->taskable instanceof Registration => $this->taskable->person?->full_name.' – '.$this->taskable->tour?->name,
            $this->taskable instanceof TeamEvent => 'Csapatépítő: '.$this->taskable->client_name,
            default => null,
        };
    }
}
