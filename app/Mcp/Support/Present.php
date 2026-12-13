<?php

namespace App\Mcp\Support;

use App\Filament\Resources\People\PersonResource;
use App\Filament\Resources\Registrations\RegistrationResource;
use App\Filament\Resources\Tasks\TaskResource;
use App\Filament\Resources\Tours\TourResource;
use App\Models\Guide;
use App\Models\NewsletterCampaign;
use App\Models\Pass;
use App\Models\Person;
use App\Models\Registration;
use App\Models\Task;
use App\Models\Tour;
use BackedEnum;
use Filament\Support\Contracts\HasLabel;
use Throwable;

/**
 * Minden, ami a ChatGPT-hez kimegy, itt áll össze – kizárólag felsorolt mezőkből.
 *
 * Soha nem kerül ki:
 *  - egészségügyi adat (health_note, health_review, health_review_note), edzésadat (training_data),
 *    az adatlapok személyes részletei (születési adatok, vészhelyzeti kapcsolat, nyilatkozatok);
 *  - szabad szöveges belső vagy ügyfél-megjegyzés (internal_note, customer_note, logistics_note),
 *    mert abba bárki írhatott egészségügyi adatot is;
 *  - jelszó, 2FA-titok, token.
 *
 * A résztvevőkről (adatlapokról) csak darabszám megy ki.
 */
final class Present
{
    public static function tour(Tour $tour): array
    {
        $headcount = $tour->confirmedHeadcount();
        $max = $tour->capacity_max !== null ? (int) $tour->capacity_max : null;
        $minimum = $tour->minimum();

        return [
            'id' => $tour->id,
            'nev' => $tour->name,
            'kod' => $tour->code,
            'kezdes' => $tour->start_date?->toDateString(),
            'vege' => $tour->end_date?->toDateString(),
            'napok' => $tour->days(),
            'tipus' => self::label($tour->type),
            'tengeri' => (bool) $tour->is_sea,
            'szint' => self::levelRange($tour),
            'allapot' => self::label($tour->status),
            'helyszin' => $tour->location?->name,
            'letszam' => $headcount,
            'max_letszam' => $max,
            'szabad_hely' => $max !== null ? max(0, $max - $headcount) : null,
            'minimum_letszam' => $minimum,
            'minimum_alatt' => $headcount < $minimum,
            'teljes_ar_huf' => $tour->price_full !== null ? (int) $tour->price_full : null,
            'eloleg_huf' => $tour->deposit_amount !== null ? (int) $tour->deposit_amount : null,
            'jelentkezesi_hatarido' => $tour->registration_deadline?->toDateString(),
            'reszletfizetesi_hatarido' => $tour->installment_deadline?->toDateString(),
            'turavezetok' => $tour->relationLoaded('guides') ? $tour->guides->map(fn (Guide $g) => $g->name)->values()->all() : null,
            'webshop_link' => $tour->woo_url,
            'webshop_allapot' => $tour->woo_status,
            'kikoto_link' => self::url(TourResource::class, $tour->id),
        ];
    }

    /** A túra részletei: logisztika, a túra saját (nem személyes) megjegyzése. */
    public static function tourDetails(Tour $tour): array
    {
        return self::tour($tour) + [
            'gyulekezo' => $tour->meeting_point,
            'gyulekezo_ido' => $tour->meeting_time,
            'szallas' => $tour->accommodation,
            'etkezes' => $tour->meals,
            'transzfer_ar_huf' => $tour->transfer_price !== null ? (int) $tour->transfer_price : null,
            'szallas_ar_huf' => $tour->accommodation_price !== null ? (int) $tour->accommodation_price : null,
            'nehezseg' => $tour->difficulty,
            'tura_megjegyzes' => $tour->notes,
        ];
    }

    public static function tourRef(?Tour $tour): ?array
    {
        return $tour ? [
            'id' => $tour->id,
            'nev' => $tour->name,
            'kezdes' => $tour->start_date?->toDateString(),
            'vege' => $tour->end_date?->toDateString(),
        ] : null;
    }

    public static function registration(Registration $registration, bool $withTour = true, bool $withPerson = true): array
    {
        $row = [
            'id' => $registration->id,
            'allapot' => self::label($registration->status),
            'jelzes' => self::label($registration->signal()),
            'letszam' => (int) $registration->headcount,
            'fizetendo_huf' => $registration->amountDue(),
            'befizetve_huf' => $registration->paidTotal(),
            'hatralek_huf' => $registration->balance(),
            'fizetesi_hatarido' => $registration->effectiveDeadline()?->toDateString(),
            'adatlapok_kitoltve' => $registration->completedForms(),
            'csatorna' => $registration->source_channel,
            'ajandek' => (bool) $registration->is_gift,
            'jelentkezett' => $registration->created_at?->toDateString(),
            'lemondva' => $registration->cancelled_at?->toDateString(),
            'kikoto_link' => self::url(RegistrationResource::class, $registration->id),
        ];

        if ($withTour) {
            $row = ['tura' => self::tourRef($registration->tour)] + $row;
        }

        if ($withPerson) {
            $row = ['ugyfel' => self::personRef($registration->person)] + $row;
        }

        return $row;
    }

    public static function personRef(?Person $person): ?array
    {
        return $person ? [
            'id' => $person->id,
            'nev' => $person->full_name,
            'email' => $person->email,
            'telefon' => $person->phone,
        ] : null;
    }

    public static function person(Person $person): array
    {
        return self::personRef($person) + [
            'szint' => self::label($person->level),
            'szint_frissitve' => $person->level_updated_at?->toDateString(),
            'hirlevel' => (bool) $person->newsletter,
            'webshop' => $person->source_site,
            'felveve' => $person->created_at?->toDateString(),
            'kikoto_link' => self::url(PersonResource::class, $person->id),
        ];
    }

    public static function pass(Pass $pass): array
    {
        return [
            'id' => $pass->id,
            'ugyfel' => self::personRef($pass->person),
            'nev' => $pass->name,
            'vasarolva' => $pass->purchased_at?->toDateString(),
            'lejar' => $pass->expires_at?->toDateString(),
            'alkalmak' => (int) $pass->total_sessions,
            'hatralevo_alkalmak' => $pass->remainingSessions(),
            'webshop_rendeles' => $pass->woo_order_id,
        ];
    }

    public static function campaign(NewsletterCampaign $campaign): array
    {
        return [
            'id' => $campaign->id,
            'webshop' => $campaign->source_site,
            'cim' => $campaign->title,
            'targy' => $campaign->subject,
            'allapot' => $campaign->status,
            'listak' => $campaign->lists,
            'kuldes' => ($campaign->finished_at ?? $campaign->scheduled_at)?->format('Y-m-d H:i'),
            'kikuldve' => (int) $campaign->sent,
            'megnyitas' => (int) $campaign->opens,
            'kattintas' => (int) $campaign->clicks,
            'leiratkozas' => (int) $campaign->unsubscribes,
            'visszapattant' => (int) $campaign->bounces,
            'megnyitasi_arany_szazalek' => self::percent($campaign->openRate()),
            'kattintasi_arany_szazalek' => self::percent($campaign->clickRate()),
        ];
    }

    public static function task(Task $task): array
    {
        return [
            'id' => $task->id,
            'cim' => $task->title,
            'hatarido' => $task->due_date?->toDateString(),
            'allapot' => self::label($task->status),
            'felelos' => $task->assignee?->name,
            'kikoto_link' => self::url(TaskResource::class, $task->id),
        ];
    }

    /* ---------- Segédek ---------- */

    public static function label(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            $value instanceof HasLabel => (string) $value->getLabel(),
            $value instanceof BackedEnum => (string) $value->value,
            default => (string) $value,
        };
    }

    /** Százalék egy tizedesre (az openRate()/clickRate() már százalékot ad). */
    public static function percent(?float $rate): ?float
    {
        return $rate === null ? null : round($rate, 1);
    }

    private static function levelRange(Tour $tour): ?string
    {
        $min = self::label($tour->level_min);
        $max = self::label($tour->level_max);

        return match (true) {
            $min && $max && $min !== $max => $min.' – '.$max,
            default => $min ?? $max,
        };
    }

    /** @param class-string $resource */
    public static function url(string $resource, int $id): ?string
    {
        try {
            return $resource::getUrl('edit', ['record' => $id], panel: 'iroda');
        } catch (Throwable) {
            return null;
        }
    }
}
