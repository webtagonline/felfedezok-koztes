<?php

namespace App\Support;

use App\Models\Setting;

/** Az irodában szerkeszthető beállítások olvasása és írása. */
class Settings
{
    public static function get(string $key, ?string $default = null): ?string
    {
        $value = Setting::query()->whereKey($key)->value('value');

        return filled($value) ? $value : $default;
    }

    public static function set(string $key, ?string $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
