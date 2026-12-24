<?php

namespace Tests\Feature;

use App\Enums\PaymentType;
use App\Enums\RegistrationStatus;
use App\Enums\Signal;
use App\Enums\TourType;
use App\Enums\UserRole;
use App\Models\Person;
use App\Models\Tour;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    private function tour(array $attributes = []): Tour
    {
        return Tour::create(array_merge([
            'name' => 'Teszttúra', 'type' => TourType::Tura, 'start_date' => today()->addDays(3),
            'price_full' => 100000, 'capacity_min' => 4,
        ], $attributes));
    }

    private function register(Tour $tour, string $email, RegistrationStatus $status = RegistrationStatus::Eloleg, int $headcount = 1)
    {
        $person = Person::create(['email' => $email]);

        return $tour->registrations()->create(['person_id' => $person->id, 'status' => $status, 'headcount' => $headcount]);
    }

    public function test_tour_is_red_until_minimum_then_green(): void
    {
        $tour = $this->tour();
        $this->assertSame(Signal::Piros, $tour->signal());

        $this->register($tour, 'a@example.test', headcount: 2);
        $this->assertSame(Signal::Piros, $tour->fresh()->signal());

        $this->register($tour, 'b@example.test', RegistrationStatus::Kifizetve, 2);
        $this->assertSame(Signal::Zold, $tour->fresh()->signal());

        $this->register($tour, 'c@example.test', RegistrationStatus::Lemondva, 5);
        $this->assertSame(4, $tour->fresh()->confirmedHeadcount());
    }

    public function test_registration_signal(): void
    {
        $tour = $this->tour();
        $registration = $this->register($tour, 'x@example.test');

        $registration->payments()->create(['type' => PaymentType::Eloleg, 'amount' => 30000]);
        $this->assertSame(Signal::Piros, $registration->fresh()->signal());

        $registration->participants()->create(['name' => 'X', 'form_completed' => true]);
        $this->assertSame(Signal::Sarga, $registration->fresh()->signal());

        $registration->payments()->create(['type' => PaymentType::Reszlet, 'amount' => 70000]);
        $this->assertSame(Signal::Zold, $registration->fresh()->signal());
        $this->assertSame(0, $registration->fresh()->balance());
    }

    public function test_person_email_is_lowercased(): void
    {
        $person = Person::create(['email' => '  Teszt@Example.TEST ']);
        $this->assertSame('teszt@example.test', $person->email);
    }

    public function test_guide_cannot_open_office_panel(): void
    {
        $guide = $this->withTwoFactor(User::create(['name' => 'TV', 'email' => 'tv@example.test', 'password' => 'x', 'role' => UserRole::Turavezeto]));
        $office = $this->withTwoFactor(User::create(['name' => 'Iroda', 'email' => 'iroda@example.test', 'password' => 'x', 'role' => UserRole::Iroda]));

        $this->actingAs($guide)->get('/')->assertForbidden();
        $this->actingAs($office)->get('/')->assertOk();
        // A túravezetői felületnek nincs külön kezdőlapja: a „Túráim” listára visz.
        $this->actingAs($guide)->followingRedirects()->get('/tv')->assertOk();
    }

    public function test_office_pages_render(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $office = $this->withTwoFactor(User::where('role', UserRole::Iroda)->first());

        foreach (['/', '/telitettseg', '/tours', '/registrations', '/people', '/tasks', '/naptar', '/payments', '/billingo-invoices', '/boats', '/shop-orders', '/newsletter-campaigns', '/osszekotes', '/naplo', '/ledger-entries', '/team-events', '/guides', '/users',
            // A listák fülei is (a fül lekérdezése külön fut le).
            '/shop-orders?tab=tura', '/shop-orders?tab=shop', '/naplo?tab=webshop', '/naplo?tab=felhasznalo', '/tours?tab=lezajlott', '/tours?tab=mind',
            '/levelsablonok', '/people?tab=iden', '/tortenesek?ful=bolt', '/tortenesek?ful=adatlapok', '/telitettseg?kategoria=tengeri', '/duplikalt-ugyfelek'] as $url) {
            $this->actingAs($office)->get($url)->assertOk();
        }

        $tour = Tour::first();
        $this->actingAs($office)->get("/tours/{$tour->id}/edit")->assertOk();
        $this->actingAs($office)->get('/registrations?tour='.$tour->id)->assertOk();
    }

    public function test_billingo_revenue_sums_the_month_by_book(): void
    {
        \App\Models\BillingoInvoice::create(['book' => 'tura', 'billingo_id' => 1, 'type' => 'invoice', 'invoice_date' => now(), 'gross_total' => 100000, 'gross_total_huf' => 100000]);
        \App\Models\BillingoInvoice::create(['book' => 'tura', 'billingo_id' => 2, 'type' => 'proforma', 'invoice_date' => now(), 'gross_total' => 50000, 'gross_total_huf' => 50000]);
        \App\Models\BillingoInvoice::create(['book' => 'shop', 'billingo_id' => 3, 'type' => 'invoice', 'invoice_date' => now(), 'gross_total' => 20000, 'gross_total_huf' => 20000]);

        $tura = \App\Models\BillingoInvoice::query()->revenue()->inMonth(now()->year, now()->month)->where('book', 'tura')->sum('gross_total_huf');

        $this->assertSame(100000, (int) $tura);
    }

    public function test_booking_goes_to_tour_expenses_once(): void
    {
        $tour = $this->tour();
        $booking = $tour->bookings()->create(['place' => 'Valamar Baska camp', 'price' => 120000, 'currency' => 'HUF', 'status' => 'foglalva']);

        $entry = $booking->recordAsExpense();
        $booking->fresh()->recordAsExpense();

        $this->assertSame(120000, $entry->amount_huf);
        $this->assertSame(1, $tour->ledgerEntries()->count());
    }

    public function test_foreign_currency_payment_is_converted_to_huf(): void
    {
        $registration = $this->register($this->tour(), 'gbp@example.test');

        $payment = $registration->payments()->create([
            'type' => PaymentType::Eloleg, 'gateway' => 'atutalas', 'currency' => 'GBP',
            'original_amount' => 100, 'exchange_rate' => 430, 'paid_at' => now(),
        ]);

        $this->assertSame(43000, $payment->amount);
    }

    /** A kétlépcsős azonosítás kötelező: a tesztfelhasználóknak legyen beállítva. */
    private function withTwoFactor(User $user): User
    {
        $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'])->save();

        // Az adatbázis alapértékei (pl. aktív = igen) a létrehozott példányon is szerepeljenek, mint belépéskor.
        return $user->refresh();
    }

    public function test_user_without_two_factor_is_sent_to_set_it_up(): void
    {
        $office = User::create(['name' => 'Új', 'email' => 'uj@example.test', 'password' => 'x', 'role' => UserRole::Iroda])->refresh();

        $this->actingAs($office)->get('/tours')->assertRedirect();
    }

    public function test_chatgpt_is_paused_while_two_factor_is_switched_off(): void
    {
        $office = $this->withTwoFactor(User::create(['name' => 'Kata', 'email' => 'kata@example.test', 'password' => 'x', 'role' => UserRole::Iroda]));
        $this->assertTrue($office->canUseChatGpt());
        $this->assertNull($office->chatGptBlockReason());

        config(['felfedezok.ketlepcsos' => false]);

        $this->assertFalse($office->canUseChatGpt());
        $this->assertStringContainsString('ki van kapcsolva', $office->chatGptBlockReason());
        $this->assertStringContainsString('ki van kapcsolva', \App\Support\TwoFactor::warning());
    }

    public function test_two_factor_secret_is_encrypted_and_never_logged(): void
    {
        $user = User::create(['name' => 'Orsi', 'email' => 'orsi@example.test', 'password' => 'x', 'role' => UserRole::Iroda]);
        $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');

        $raw = \Illuminate\Support\Facades\DB::table('users')->where('id', $user->id)->value('app_authentication_secret');
        $this->assertNotSame('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', $raw);
        $this->assertStringNotContainsString('JBSWY3DPEHPK3PXP', \App\Models\ActivityLog::pluck('properties')->toJson());

        $user->resetTwoFactor();
        $this->assertFalse($user->fresh()->hasTwoFactor());
    }
}
