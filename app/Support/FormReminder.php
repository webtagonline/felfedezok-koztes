<?php

namespace App\Support;

use App\Mail\FormReminderMail;
use App\Models\Registration;
use App\Models\Tour;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Adatlap-emlékeztető: e-mail a vevőnek, hogy töltse ki a résztvevői adatlapot a webshop „Túráim” oldalán.
 * A levél szövege a Beállítások > Levélsablonok oldalon szerkeszthető. Egészségügyi adat nem kerül a levélbe.
 */
class FormReminder
{
    public const SUBJECT = 'Kérjük, töltsd ki a résztvevői adatlapot: {tura}';

    public const BODY = <<<'TXT'
Szia {keresztnev}!

Köszönjük a jelentkezésed a(z) {tura} túránkra ({idopont}).

A túra előkészítéséhez szükségünk van a résztvevői adatlapra, a jelentkezésedhez még {hianyzo} hiányzik. Kérjük, töltsd ki itt:
{link}

A kitöltés csak pár perc. Ha kérdésed van, válaszolj erre a levélre.

Üdv,
A Felfedezők csapata
TXT;

    public const LINK = 'https://felfedezok.hu/fiokom/';

    /** A levélbe írható jelölők és a jelentésük. */
    public const PLACEHOLDERS = [
        '{nev}' => 'a vevő teljes neve',
        '{keresztnev}' => 'a vevő keresztneve',
        '{tura}' => 'a túra neve',
        '{idopont}' => 'a túra időpontja',
        '{hianyzo}' => 'a hiányzó adatlapok száma, pl. „2 adatlap”',
        '{link}' => 'az adatlap kitöltésének oldala',
    ];

    /** @return array{subject: string, body: string, link: string, reply_to: ?string} */
    public static function template(): array
    {
        return [
            'subject' => Settings::get('adatlap_level.targy', self::SUBJECT),
            'body' => Settings::get('adatlap_level.szoveg', self::BODY),
            'link' => Settings::get('adatlap_level.link', self::LINK),
            'reply_to' => Settings::get('adatlap_level.valaszcim'),
        ];
    }

    public static function saveTemplate(array $data): void
    {
        Settings::set('adatlap_level.targy', trim((string) ($data['subject'] ?? '')) ?: null);
        Settings::set('adatlap_level.szoveg', trim((string) ($data['body'] ?? '')) ?: null);
        Settings::set('adatlap_level.link', trim((string) ($data['link'] ?? '')) ?: null);
        Settings::set('adatlap_level.valaszcim', trim((string) ($data['reply_to'] ?? '')) ?: null);
    }

    /** Be van-e állítva valódi levélküldés (a „log” és az „array” csak naplóz, nem küld). */
    public static function mailerReady(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array', null], true);
    }

    /** Ennyi adatlap hiányzik a jelentkezéshez (a létszámhoz mérve). */
    public static function missing(Registration $registration): int
    {
        return max(0, (int) $registration->headcount - $registration->participants()->where('form_completed', true)->count());
    }

    /**
     * A túra helyet foglaló jelentkezései, amelyekhez még hiányzik adatlap, és van hová írni.
     *
     * @return Collection<int, Registration>
     */
    public static function pending(Tour $tour): Collection
    {
        return $tour->registrations()
            ->with('person')
            ->whereIn('status', Tour::CONFIRMED_STATUSES)
            ->whereRaw('(select count(*) from participants where participants.registration_id = registrations.id and participants.form_completed = 1) < registrations.headcount')
            ->get()
            ->filter(fn (Registration $registration) => filled($registration->person?->email))
            ->values();
    }

    /** @return array{subject: string, body: string} A sablon kitöltve a jelentkezés adataival. */
    public static function render(Registration $registration, ?array $template = null): array
    {
        $template ??= self::template();
        $tour = $registration->tour;
        $person = $registration->person;
        $missing = self::missing($registration);

        $dates = $tour?->start_date?->format('Y.m.d.');
        if ($tour?->end_date && ! $tour->end_date->isSameDay($tour->start_date)) {
            $dates .= ' – '.$tour->end_date->format('Y.m.d.');
        }

        $values = [
            '{nev}' => (string) ($person?->full_name ?? ''),
            '{keresztnev}' => (string) ($person?->first_name ?: $person?->full_name ?? ''),
            '{tura}' => (string) ($tour?->name ?? ''),
            '{idopont}' => (string) $dates,
            '{hianyzo}' => max(1, $missing).' adatlap',
            '{link}' => (string) $template['link'],
        ];

        return [
            'subject' => trim(strtr((string) $template['subject'], $values)),
            'body' => trim(strtr((string) $template['body'], $values)),
        ];
    }

    /** Elküldi az emlékeztetőt a jelentkezés vevőjének; a naplóba csak a tény kerül, a levél szövege nem. */
    public static function send(Registration $registration): void
    {
        $registration->loadMissing(['person', 'tour']);
        $template = self::template();
        $mail = self::render($registration, $template);

        Mail::to($registration->person->email)->send(new FormReminderMail($mail['subject'], $mail['body'], $template['reply_to']));

        $registration->forceFill(['form_reminded_at' => now()])->saveQuietly();
        Activity::log('emlekezteto', 'Adatlap-emlékeztető e-mail elküldve a vevőnek', $registration);
    }

    /** Próbalevél a megadott címre, mintaadatokkal. */
    public static function sendTest(string $email, string $name): void
    {
        $template = self::template();
        $values = [
            '{nev}' => $name,
            '{keresztnev}' => $name,
            '{tura}' => 'Minta túra',
            '{idopont}' => now()->addMonth()->format('Y.m.d.'),
            '{hianyzo}' => '1 adatlap',
            '{link}' => (string) $template['link'],
        ];

        Mail::to($email)->send(new FormReminderMail(
            '[Próba] '.trim(strtr((string) $template['subject'], $values)),
            trim(strtr((string) $template['body'], $values)),
            $template['reply_to'],
        ));
    }
}
