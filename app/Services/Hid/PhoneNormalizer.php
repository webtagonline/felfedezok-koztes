<?php

namespace App\Services\Hid;

/** Magyar telefonszámok egységes +36-os alakra: „06 30 123 4567”, „20/2115050”, „=+36302769872”, „6304153437.0”, „0036301234567”. */
class PhoneNormalizer
{
    public static function normalize(?string $phone): ?string
    {
        $raw = trim((string) $phone);
        if ($raw === '') {
            return null;
        }

        $raw = preg_replace('/\.0$/', '', ltrim($raw, '='));
        $digits = preg_replace('/\D+/', '', $raw);
        $plus = str_starts_with(ltrim($raw), '+');

        if ($digits === '') {
            return null;
        }

        // Nemzetközi előhívó „00”-val („0036…”), vagy elírva „036…”.
        if (str_starts_with($digits, '00')) {
            return '+'.substr($digits, 2);
        }
        if (str_starts_with($digits, '036') && strlen($digits) >= 11) {
            return '+'.substr($digits, 1);
        }
        if (str_starts_with($digits, '36') && strlen($digits) >= 10) {
            return '+'.$digits;
        }
        if (str_starts_with($digits, '06') && strlen($digits) >= 10) {
            return '+36'.substr($digits, 2);
        }
        // „6304153437”: táblázatban elveszett a „06” nullája.
        if (! $plus && strlen($digits) === 10 && $digits[0] === '6' && in_array(substr($digits, 1, 2), ['20', '30', '31', '50', '70'], true)) {
            return '+36'.substr($digits, 1);
        }
        if (! $plus && strlen($digits) === 9 && in_array(substr($digits, 0, 2), ['20', '30', '31', '50', '70'], true)) {
            return '+36'.$digits;
        }

        return ($plus ? '+' : '').$digits;
    }
}
