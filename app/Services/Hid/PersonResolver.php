<?php

namespace App\Services\Hid;

use App\Models\Person;
use Illuminate\Support\Str;

/** Ügyfél keresése vagy felvétele e-mail-cím alapján (kisbetűsítve); az üres mezőket a webshop adataival tölti ki. */
class PersonResolver
{
    public static function fromBilling(array $billing, int $wpUserId, string $site): ?Person
    {
        $email = Str::lower(trim((string) ($billing['email'] ?? '')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $person = Person::findByEmail($email) ?? new Person(['email' => $email]);

        if (! $person->exists) {
            $person->source_site = $site;
        }

        $person->last_name = $person->last_name ?: (trim((string) ($billing['last_name'] ?? '')) ?: null);
        $person->first_name = $person->first_name ?: (trim((string) ($billing['first_name'] ?? '')) ?: null);
        $person->phone = $person->phone ?: (PhoneNormalizer::normalize($billing['phone'] ?? null));

        if ($wpUserId > 0 && $site === 'felfedezok.hu' && ! $person->wp_user_id) {
            $person->wp_user_id = $wpUserId;
        }

        $person->save();

        return $person;
    }
}
