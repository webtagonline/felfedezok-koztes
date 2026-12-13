<?php

namespace Tests\Feature;

use App\Enums\PaymentType;
use App\Enums\RegistrationStatus;
use App\Enums\TourStatus;
use App\Enums\TourType;
use App\Enums\UserRole;
use App\Filament\Pages\DuplikaltUgyfelek;
use App\Models\ActivityLog;
use App\Models\Person;
use App\Models\Registration;
use App\Models\Tour;
use App\Models\User;
use App\Services\Hid\PersonResolver;
use App\Services\PersonMerger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PersonMergeTest extends TestCase
{
    use RefreshDatabase;

    private function tour(string $name): Tour
    {
        return Tour::create([
            'name' => $name, 'type' => TourType::Tura, 'status' => TourStatus::Meghirdetett,
            'start_date' => today()->addMonth(), 'end_date' => today()->addMonth()->addDay(), 'price_full' => 50000,
        ]);
    }

    public function test_merge_moves_everything_and_keeps_the_old_email_as_alias(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Iroda, 'active' => true]));

        $keep = Person::create(['email' => 'boros.miklos@example.test', 'last_name' => 'Boros', 'first_name' => 'Miklós', 'level' => 'kezdo']);
        $drop = Person::create(['email' => 'mi.boros68@example.test', 'last_name' => 'Boros', 'phone' => '+36301112233', 'level' => 'halado', 'newsletter' => true]);

        $shared = $this->tour('Közös túra');
        $only = $this->tour('Csak a másiké');

        $a = $keep->registrations()->create(['tour_id' => $shared->id, 'headcount' => 1, 'status' => RegistrationStatus::Eloleg]);
        $a->payments()->create(['type' => PaymentType::Eloleg, 'quantity' => 1, 'amount' => 20000, 'paid_at' => now()]);
        $b = $drop->registrations()->create(['tour_id' => $shared->id, 'headcount' => 1, 'status' => RegistrationStatus::Kifizetve]);
        $b->payments()->create(['type' => PaymentType::Teljes, 'quantity' => 1, 'amount' => 50000, 'paid_at' => now()]);
        $drop->registrations()->create(['tour_id' => $only->id, 'headcount' => 1, 'status' => RegistrationStatus::Kifizetve]);
        $drop->passes()->create(['name' => 'Medence bérlet', 'total_sessions' => 6]);

        $moved = app(PersonMerger::class)->merge($keep, $drop);

        $this->assertSame(1, $moved['jelentkezes']);
        $this->assertSame(1, $moved['osszeolvadt_jelentkezes']);
        $this->assertNull(Person::find($drop->id));

        $merged = Registration::where('person_id', $keep->id)->where('tour_id', $shared->id)->sole();
        $this->assertSame(2, $merged->headcount);
        $this->assertSame(70000, $merged->paidTotal());
        $this->assertSame(2, Registration::where('person_id', $keep->id)->count());
        $this->assertSame(1, $keep->passes()->count());

        $keep->refresh();
        $this->assertSame('+36301112233', $keep->phone);
        $this->assertSame('halado', $keep->level->value);
        $this->assertTrue($keep->newsletter);

        // A régi cím további cím lett: a webshop új rendelése is ide fut.
        $this->assertTrue(Person::findByEmail('MI.Boros68@example.test')->is($keep));
        $this->assertTrue(PersonResolver::fromBilling(['email' => 'mi.boros68@example.test'], 0, 'felfedezok.hu')->is($keep));
        $this->assertSame(1, Person::count());

        $this->assertSame(1, ActivityLog::where('event', 'merged')->where('subject_id', $keep->id)->count());
    }

    public function test_duplicate_page_groups_by_phone_and_can_mark_distinct(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Iroda, 'active' => true]));

        $a = Person::create(['email' => 'bognar1@example.test', 'last_name' => 'Bognár', 'first_name' => 'Zoltán', 'phone' => '+36301234567']);
        $b = Person::create(['email' => 'bognar3@example.test', 'last_name' => 'Bognar', 'first_name' => 'Zoltan', 'phone' => '+36301234567']);
        Person::create(['email' => 'mas@example.test', 'last_name' => 'Kiss', 'first_name' => 'Anna', 'phone' => '+36209998877']);

        $page = new DuplikaltUgyfelek;
        $groups = $page->groups();

        $this->assertCount(1, $groups);
        $this->assertSame('azonos telefonszám és név', $groups[0]['reason']);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], array_column($groups[0]['people'], 'id'));

        $page->distinct([$a->id, $b->id]);
        $this->assertSame([], $page->groups());
    }
}
