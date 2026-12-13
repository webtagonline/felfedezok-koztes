<?php

namespace App\Models\Concerns;

use App\Models\ActivityLog;
use App\Support\Activity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A modell létrehozása, módosítása (régi → új érték mezőnként) és törlése naplóba kerül.
 * A szereplő a bejelentkezett felhasználó, a webshop vagy a rendszer (lásd App\Support\Activity).
 */
trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        static::created(function (Model $model) {
            if (Activity::isMuted()) {
                return;
            }
            $attributes = collect($model->getAttributes())->except(Activity::IGNORED)->filter(fn ($v) => $v !== null)->all();
            Activity::log('created', static::activityNoun().' létrehozva', $model, [
                'attributes' => static::activityValues($model, array_keys($attributes)),
            ]);
        });

        static::updated(function (Model $model) {
            if (Activity::isMuted()) {
                return;
            }
            $changed = array_values(array_diff(array_keys($model->getChanges()), Activity::IGNORED));
            if (! $changed) {
                return;
            }

            $old = [];
            foreach ($changed as $key) {
                $old[$key] = in_array($key, Activity::MASKED, true) ? Activity::MASK : Activity::displayValue($model->getOriginal($key));
            }

            $names = array_map(fn ($key) => Activity::FIELD_LABELS[$key] ?? $key, $changed);
            Activity::log('updated', static::activityNoun().' módosítva: '.implode(', ', $names), $model, [
                'old' => $old,
                'new' => static::activityValues($model, $changed),
            ]);
        });

        static::deleted(function (Model $model) {
            if (Activity::isMuted()) {
                return;
            }
            Activity::log('deleted', static::activityNoun().' törölve', $model, [
                'attributes' => static::activityValues($model, array_keys(collect($model->getAttributes())->except(Activity::IGNORED)->all())),
            ]);
        });
    }

    public function activities(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject')->latest('id');
    }

    /** A napló szövegében használt főnév, pl. „Túra”. */
    public static function activityNoun(): string
    {
        return property_exists(static::class, 'activityNoun') ? static::$activityNoun : class_basename(static::class);
    }

    private static function activityValues(Model $model, array $keys): array
    {
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = in_array($key, Activity::MASKED, true)
                ? (filled($model->getAttributes()[$key] ?? null) ? Activity::MASK : null)
                : Activity::displayValue($model->getAttribute($key));
        }

        return $values;
    }
}
