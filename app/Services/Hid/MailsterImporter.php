<?php

namespace App\Services\Hid;

use App\Models\NewsletterCampaign;
use App\Models\NewsletterList;
use App\Models\NewsletterSubscriber;
use App\Models\Person;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Mailster-listák, -feliratkozók és -kampányok csak olvasható másolata; az ügyfelek hírlevél-jelzője ebből frissül. */
class MailsterImporter
{
    public function list(array $row, string $site): void
    {
        NewsletterList::updateOrCreate(
            ['source_site' => $site, 'mailster_id' => (int) $row['id']],
            [
                'name' => (string) $row['name'],
                'slug' => $row['slug'] ?? null,
                'description' => $row['description'] ?? null,
                'subscribers' => (int) ($row['subscribers'] ?? 0),
            ],
        );
    }

    public function subscriber(array $row, string $site): void
    {
        $email = Str::lower(trim((string) $row['email']));
        $person = Person::where('email', $email)->first();
        $status = (int) ($row['status'] ?? 0);

        NewsletterSubscriber::updateOrCreate(
            ['source_site' => $site, 'mailster_id' => (int) $row['id']],
            [
                'person_id' => $person?->id,
                'email' => $email,
                'first_name' => $row['fields']['firstname'] ?? null,
                'last_name' => $row['fields']['lastname'] ?? null,
                'status' => $status,
                'lists' => $row['lists'] ?? [],
                'subscribed_at' => $this->date($row['confirm'] ?? null) ?? $this->date($row['signup'] ?? null) ?? $this->date($row['added'] ?? null),
                'source_updated_at' => $this->date($row['updated'] ?? null),
            ],
        );

        if ($person && $site === 'felfedezok.hu' && $person->newsletter !== ($status === 1)) {
            $person->update(['newsletter' => $status === 1]);
        }
    }

    public function campaign(array $row, string $site): void
    {
        NewsletterCampaign::updateOrCreate(
            ['source_site' => $site, 'mailster_id' => (int) $row['id']],
            [
                'title' => (string) ($row['title'] ?: '(cím nélkül)'),
                'subject' => $row['subject'] ?: null,
                'status' => (string) $row['status'],
                'lists' => $row['lists'] ?? [],
                'scheduled_at' => $this->date($row['timestamp'] ?? null),
                'finished_at' => $this->date($row['finished'] ?? null),
                'sent' => $row['stats']['sent'] ?? null,
                'opens' => $row['stats']['opens'] ?? null,
                'clicks' => $row['stats']['clicks'] ?? null,
                'unsubscribes' => $row['stats']['unsubscribes'] ?? null,
                'bounces' => $row['stats']['bounces'] ?? null,
                'url' => $row['url'] ?? null,
            ],
        );
    }

    private function date(?string $value): ?Carbon
    {
        return $value ? Carbon::parse($value)->setTimezone(config('app.timezone')) : null;
    }
}
