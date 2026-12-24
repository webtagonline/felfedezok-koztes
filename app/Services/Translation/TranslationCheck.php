<?php

namespace App\Services\Translation;

/**
 * A fordítás számainak összevetése a forrással: ami a magyar szövegben szerepel (ár, távolság, létszám),
 * annak az angolban is meg kell lennie. Eltérésnél figyelmeztetés készül; a fordítást nem akasztja meg.
 */
class TranslationCheck
{
    /** @return array<int, string> figyelmeztetések, legfeljebb nyolc */
    public static function numbers(string $sourceHtml, string $translatedHtml): array
    {
        $source = self::extract($sourceHtml);
        $translated = self::extract($translatedHtml);

        $missing = [];
        foreach ($source as $number => $count) {
            if (($translated[$number] ?? 0) < $count) {
                $missing[] = (string) $number;
            }
        }

        return array_map(
            fn (string $number) => "A magyar szövegben szereplő szám hiányzik az angolból, vagy más: {$number}",
            array_slice($missing, 0, 8),
        );
    }

    /**
     * A szöveg legalább háromjegyű számai, ezres tagolás és tizedesjel nélkül („289 000” és „289,000” ugyanaz).
     * A dátumokból csak az év marad (az angolban a hónap névvel szerepel); a rövid számok (nap, óra) kimaradnak.
     *
     * @return array<string, int> szám => előfordulás
     */
    public static function extract(string $html): array
    {
        $text = html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/li|\/h\d)[^>]*>/i', ' ', $html) ?? $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\b((?:19|20)\d\d)\.\s?\d{1,2}\.\s?\d{1,2}\.?(?:\s?[-–]\s?(?:\d{1,2}\.)?\s?\d{1,2}\.?)?/u', '$1 ', $text) ?? $text;

        preg_match_all('/\d(?:[\d.,\x{00A0}\x{202F} ]*\d)?/u', $text, $matches);

        $numbers = [];
        foreach ($matches[0] as $raw) {
            // Szóközzel tagolt számok szétesnek, ha a tagok nem háromjegyűek („12 15 km” két szám, „289 000” egy).
            foreach (self::split($raw) as $part) {
                $digits = preg_replace('/\D/u', '', $part) ?? '';
                if (strlen($digits) >= 3) {
                    $numbers[$digits] = ($numbers[$digits] ?? 0) + 1;
                }
            }
        }

        return $numbers;
    }

    /** @return array<int, string> */
    private static function split(string $raw): array
    {
        $groups = preg_split('/[\x{00A0}\x{202F} ]+/u', trim($raw)) ?: [];
        $parts = [];
        $current = '';

        foreach ($groups as $group) {
            $thousands = $current !== '' && preg_match('/^\d{3}(?:[.,]\d+)?$/', $group) && preg_match('/\d$/', $current);
            if ($thousands) {
                $current .= $group;
            } else {
                if ($current !== '') {
                    $parts[] = $current;
                }
                $current = $group;
            }
        }
        if ($current !== '') {
            $parts[] = $current;
        }

        return $parts;
    }
}
