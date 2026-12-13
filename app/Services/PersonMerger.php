<?php

namespace App\Services;

use App\Enums\RegistrationStatus;
use App\Models\ActivityLog;
use App\Models\NewsletterSubscriber;
use App\Models\Participant;
use App\Models\Pass;
use App\Models\PassEntitlement;
use App\Models\Payment;
use App\Models\Person;
use App\Models\PersonEmail;
use App\Models\Registration;
use App\Models\ShopOrder;
use App\Models\Task;
use App\Services\Hid\OrderImporter;
use App\Support\Activity;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Két ügyfélrekord összevonása (ugyanaz a személy két e-mail-címmel).
 *
 * A megtartott ügyfélhez kerül minden: jelentkezések (ugyanarra a túrára szólók egybeolvadnak),
 * befizetések, adatlapok, bérletek, webshop-rendelések, hírlevél-feliratkozás, teendők, napló.
 * A megszűnő ügyfél e-mail-címe a megtartott ügyfél további címe lesz, így a webshop
 * későbbi rendelései is hozzá futnak be.
 */
class PersonMerger
{
    private const LEVEL_ORDER = ['kezdo' => 1, 'kozephalado' => 2, 'halado' => 3];

    /** @return array<string, int> mi mennyi került át */
    public function merge(Person $keep, Person $drop): array
    {
        if ($keep->is($drop)) {
            throw new InvalidArgumentException('Egy ügyfelet önmagával nem lehet összevonni.');
        }

        return DB::transaction(function () use ($keep, $drop) {
            $moved = ['jelentkezes' => 0, 'osszeolvadt_jelentkezes' => 0, 'berlet' => 0, 'webshop_rendeles' => 0, 'adatlap' => 0];

            foreach (Registration::where('person_id', $drop->id)->get() as $registration) {
                $target = Registration::where('person_id', $keep->id)->where('tour_id', $registration->tour_id)->first();

                if (! $target) {
                    $registration->update(['person_id' => $keep->id]);
                    $moved['jelentkezes']++;

                    continue;
                }

                $this->mergeRegistrations($target, $registration);
                $moved['osszeolvadt_jelentkezes']++;
            }

            $moved['berlet'] = Pass::where('person_id', $drop->id)->update(['person_id' => $keep->id]);
            PassEntitlement::where('person_id', $drop->id)->update(['person_id' => $keep->id]);
            $moved['adatlap'] = Participant::where('person_id', $drop->id)->update(['person_id' => $keep->id]);
            $moved['webshop_rendeles'] = ShopOrder::where('person_id', $drop->id)->update(['person_id' => $keep->id]);
            NewsletterSubscriber::where('person_id', $drop->id)->update(['person_id' => $keep->id]);
            Task::where('taskable_type', 'person')->where('taskable_id', $drop->id)->update(['taskable_id' => $keep->id]);
            ActivityLog::where('subject_type', 'person')->where('subject_id', $drop->id)->update(['subject_id' => $keep->id]);

            $this->mergeFields($keep, $drop);

            // A megszűnő ügyfél címei a megtartotthoz kerülnek.
            PersonEmail::where('person_id', $drop->id)->update(['person_id' => $keep->id]);
            $dropEmail = $drop->email;
            $dropName = $drop->full_name;
            $drop->deleteQuietly();

            if ($dropEmail && $dropEmail !== $keep->email && ! PersonEmail::where('email', $dropEmail)->exists()) {
                PersonEmail::create(['person_id' => $keep->id, 'email' => $dropEmail]);
            }

            Activity::log('merged', "Összevonva vele: {$dropName} ({$dropEmail})", $keep, $moved);

            return $moved;
        });
    }

    /** Két jelentkezés ugyanarra a túrára: a befizetések, adatlapok, teendők a megtartotthoz kerülnek. */
    private function mergeRegistrations(Registration $target, Registration $source): void
    {
        Payment::where('registration_id', $source->id)->update(['registration_id' => $target->id]);
        Participant::where('registration_id', $source->id)->update(['registration_id' => $target->id]);
        PassEntitlement::where('used_registration_id', $source->id)->update(['used_registration_id' => $target->id]);
        Task::where('taskable_type', 'registration')->where('taskable_id', $source->id)->update(['taskable_id' => $target->id]);
        ActivityLog::where('subject_type', 'registration')->where('subject_id', $source->id)->update(['subject_id' => $target->id]);

        $target->headcount = (int) $target->headcount + (int) $source->headcount;
        $target->discount_total = (int) $target->discount_total + (int) $source->discount_total;
        $target->internal_note = $this->joinNotes($target->internal_note, $source->internal_note);
        $target->customer_note = $this->joinNotes($target->customer_note, $source->customer_note);
        $source->deleteQuietly();

        // Ha a rendelésekből ismert a létszám, az az irányadó.
        $target->save();
        app(OrderImporter::class)->refreshHeadcount($target->fresh());
        $target = $target->fresh();

        // Az automatikus állapot (előleg / kifizetve) a befizetésekből; a kézit (várólista stb.) nem bántjuk.
        if (in_array($target->status, [RegistrationStatus::Eloleg, RegistrationStatus::Kifizetve], true) && $target->paidTotal() > 0) {
            $target->status = $target->balance() <= 0 ? RegistrationStatus::Kifizetve : RegistrationStatus::Eloleg;
            $target->save();
        }
    }

    /** Az üres mezőket a megszűnő ügyfél adataival tölti ki; a szint a magasabb, a hírlevél bármelyikből igaz. */
    private function mergeFields(Person $keep, Person $drop): void
    {
        foreach (['last_name', 'first_name', 'phone', 'wp_user_id'] as $field) {
            if (blank($keep->{$field}) && filled($drop->{$field})) {
                $keep->{$field} = $drop->{$field};
            }
        }

        $keepLevel = self::LEVEL_ORDER[$keep->level?->value] ?? 0;
        $dropLevel = self::LEVEL_ORDER[$drop->level?->value] ?? 0;
        if ($dropLevel > $keepLevel) {
            $keep->level = $drop->level;
            $keep->level_updated_at = $drop->level_updated_at;
        }

        $keep->newsletter = $keep->newsletter || $drop->newsletter;
        $keep->internal_note = $this->joinNotes($keep->internal_note, $drop->internal_note);
        $keep->save();
    }

    private function joinNotes(?string $a, ?string $b): ?string
    {
        $a = trim((string) $a);
        $b = trim((string) $b);

        return match (true) {
            $b === '' || $a === $b => $a !== '' ? $a : null,
            $a === '' => $b,
            default => $a."\n".$b,
        };
    }
}
