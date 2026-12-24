<?php

namespace App\Services\Hid;

use App\Support\HidSites;
use App\Models\Participant;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Registration;
use App\Models\Tour;
use Closure;
use Illuminate\Support\Str;

/**
 * A felfedezok.hu `rendeles` táblájának egy sora (egy hely egy rendelésben) → résztvevő.
 * A sor azonosítója (Adatlap azonosító) alapján frissít; ha a sor nem változott, nem nyúl hozzá.
 * Az iroda saját mezőit (klubhajó, szoba, transzfer, elbírálás, megjelent) sosem írja felül.
 */
class ParticipantImporter
{
    /** @var Closure(int): void|null Hiányzó rendelés lekérése és beolvasása. */
    private ?Closure $orderFetcher = null;

    public function withOrderFetcher(?Closure $fetcher): static
    {
        $this->orderFetcher = $fetcher;

        return $this;
    }

    /** @return 'created'|'updated'|'unchanged'|'orphan' */
    public function import(array $row): string
    {
        $checksum = sha1(json_encode($row));
        $participant = Participant::where('legacy_rendeles_id', (int) $row['id'])->first();

        if ($participant && $participant->source_checksum === $checksum) {
            return 'unchanged';
        }

        $registration = $participant?->registration ?? $this->registrationFor($row);

        if (! $registration && $this->orderFetcher && (int) ($row['rendelesszam'] ?? 0) > 0) {
            ($this->orderFetcher)((int) $row['rendelesszam']);
            $registration = $this->registrationFor($row);
        }

        if (! $registration) {
            return 'orphan';
        }

        $data = self::map($row) + ['source_checksum' => $checksum];

        if ($participant) {
            $participant->fill($data)->save();
            $result = 'updated';
        } else {
            $participant = $registration->participants()->create($data + ['legacy_rendeles_id' => (int) $row['id']]);
            $result = 'created';
        }

        // A jelentkezés létszáma legalább annyi, ahány különböző nevű adatlap tartozik hozzá
        // (ugyanaz a vendég kétszer kitöltve nem két fő).
        $count = $registration->participants()->pluck('name')
            ->map(fn ($name) => mb_strtolower(trim((string) $name)))->filter()->unique()->count();
        if ($count > $registration->headcount) {
            $registration->update(['headcount' => $count]);
        }

        return $result;
    }

    private function registrationFor(array $row): ?Registration
    {
        $orderId = (int) ($row['rendelesszam'] ?? 0);
        $productId = (int) ($row['termekszam'] ?? 0);

        // Az adatlapok a magyar oldal rendeléseihez tartoznak; a társoldal rendelésszámai ezekkel ütközhetnek, azok kimaradnak.
        $payment = Payment::where('woo_order_id', $orderId)
            ->whereNotIn('source_site', HidSites::mirrors())
            ->whereHas('registration.tour', fn ($q) => $q->where('woo_product_id', $productId))
            ->first();

        if ($payment) {
            return $payment->registration;
        }

        // A termékszám nem egyezik (pl. változat-azonosító áll benne), de a rendelésben csak egy túra van: az az.
        if ($orderId > 0) {
            $registrationIds = Payment::where('woo_order_id', $orderId)->whereNotIn('source_site', HidSites::mirrors())
                ->whereNotNull('registration_id')->distinct()->pluck('registration_id');
            if ($registrationIds->count() === 1) {
                return Registration::find($registrationIds->first());
            }
        }

        // Fizetésre váró rendelésnél még nincs befizetés: ügyfél + túra alapján.
        $tour = Tour::where('woo_product_id', $productId)->first();
        $person = Person::findByEmail($row['email'] ?? null);

        return $tour && $person
            ? Registration::where('tour_id', $tour->id)->where('person_id', $person->id)->first()
            : null;
    }

    /** A `rendeles` tábla oszlopai → résztvevő mezői. */
    public static function map(array $row): array
    {
        $text = fn (?string $value, int $max = 255) => ($value = trim((string) $value)) === '' ? null : mb_substr($value, 0, $max);

        $voltal = $text($row['voltal'] ?? null, 40);
        $kayaked = self::yesNo($voltal);

        $training = array_filter([
            'birth_name' => $text($row['szulnev'] ?? null),
            'birth_place' => $text($row['szulhely'] ?? null),
            'birth_date' => $text($row['szulido'] ?? null),
            'mother_name' => $text($row['anyja'] ?? null),
            'school' => $text($row['iskola'] ?? null),
        ]);

        return [
            'name' => $text($row['nev'] ?? null),
            'can_swim' => self::yesNo($row['uszas'] ?? null),
            'weight_band' => $text($row['suly'] ?? null, 10),
            'height_cm' => preg_match('/\d{2,3}/', (string) ($row['magassag'] ?? ''), $m) ? (int) $m[0] : null,
            'age_group' => $text($row['ev'] ?? null, 10),
            'kayaked_before' => $kayaked,
            // A régi adatlapon a „Voltál-e” kérdés a tapasztalatot kérdezte (Kezdő / Alkalmi …), az újon igen/nem.
            'experience' => self::experience($text($row['gyakorisag'] ?? null, 40) ?? ($kayaked === null ? $voltal : null)),
            'boat' => self::boat($row['egyesparos'] ?? null),
            'referral' => $text($row['ajanlo'] ?? null),
            'emergency_name' => $text($row['veszhelyzeti_nev'] ?? null),
            'emergency_phone' => PhoneNormalizer::normalize($row['veszhelyzeti_telefon'] ?? null),
            'health_note' => $text($row['egeszseg_reszletek'] ?? null, 5000),
            'medical_consent' => (bool) self::yesNo($row['orvosi_segely'] ?? null),
            'form_completed' => (string) ($row['kitoltve'] ?? '0') === '1',
            'training_data' => $training ?: null,
        ];
    }

    public static function yesNo(?string $value): ?bool
    {
        $value = Str::lower(trim((string) $value));

        return match (true) {
            $value === '' => null,
            in_array($value, ['igen', 'yes', '1', 'true', 'on', 'tud', 'elfogadom', 'hozzájárulok', 'igen, hozzájárulok'], true),
            str_starts_with($value, 'igen') => true,
            in_array($value, ['nem', 'no', '0', 'false', 'nem tud'], true), str_starts_with($value, 'nem') => false,
            default => null,
        };
    }

    public static function boat(?string $value): ?string
    {
        $value = Str::lower(trim((string) $value));

        return match (true) {
            $value === '' => null,
            str_contains($value, 'pár') || str_contains($value, 'par') => 'paros',
            str_contains($value, 'egy') => 'egyes',
            default => mb_substr($value, 0, 20),
        };
    }

    public static function experience(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $lower = Str::lower($value);

        return match (true) {
            str_contains($lower, 'kezd') => 'kezdo',
            str_contains($lower, 'alkalm') => 'alkalmi',
            str_contains($lower, 'rendszeres') => 'rendszeres',
            str_contains($lower, 'tenger') => 'tenger',
            default => mb_substr($value, 0, 20),
        };
    }
}
