<?php

namespace Tests\Feature;

use App\Enums\HealthReview;
use App\Enums\PaymentGateway;
use App\Enums\PaymentType;
use App\Enums\RegistrationStatus;
use App\Enums\TaskStatus;
use App\Enums\TourStatus;
use App\Enums\TourType;
use App\Enums\UserRole;
use App\Filament\Pages\DuplikaltUgyfelek;
use App\Filament\Pages\Tortenesek;
use App\Filament\Resources\Registrations\Pages\ListRegistrations;
use App\Filament\Resources\Tours\Pages\EditTour;
use App\Filament\Resources\Tours\Pages\ListTours;
use App\Filament\Resources\Tours\RelationManagers\ParticipantSheetRelationManager;
use App\Filament\Widgets\RecentOrdersWidget;
use App\Models\Person;
use App\Models\ShopOrder;
use App\Models\Task;
use App\Models\Tour;
use App\Models\User;
use App\Support\RowTone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A sorok állapot szerinti kiemelése: mindenhol ugyanazt jelenti a zöld, a sárga, a piros és a halvány. */
class RowToneTest extends TestCase
{
    use RefreshDatabase;

    private function office(): User
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $office = User::where('role', UserRole::Iroda)->firstOrFail();
        $office->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($office->refresh());

        return $office;
    }

    private function tour(array $attributes = []): Tour
    {
        return Tour::create($attributes + ['name' => 'Krk', 'type' => TourType::Tura, 'status' => TourStatus::Meghirdetett,
            'start_date' => today()->addDays(60), 'capacity_min' => 2, 'price_full' => 100000]);
    }

    public function test_tour_tone_follows_the_minimum_and_how_soon_it_starts(): void
    {
        $far = $this->tour();
        $soon = $this->tour(['start_date' => today()->addDays(10)]);
        $past = $this->tour(['start_date' => today()->subDays(10)]);
        $cancelled = $this->tour(['status' => TourStatus::Elmaradt]);
        $full = $this->tour();
        Person::create(['email' => 'a@example.test', 'last_name' => 'A', 'first_name' => 'A'])
            ->registrations()->create(['tour_id' => $full->id, 'status' => RegistrationStatus::Kifizetve, 'headcount' => 2]);

        $this->assertSame(RowTone::WARN, RowTone::tour($far->refresh()));
        $this->assertSame(RowTone::ALERT, RowTone::tour($soon->refresh()));
        $this->assertNull(RowTone::tour($past->refresh()));
        $this->assertSame(RowTone::MUTED, RowTone::tour($cancelled->refresh()));
        $this->assertSame(RowTone::OK, RowTone::tour($full->refresh()));
    }

    public function test_registration_task_order_payment_and_participant_tones(): void
    {
        $tour = $this->tour();
        // Egy vendégnek egy túrára egy jelentkezése lehet, ezért mindegyik más vendégé.
        $registration = fn (RegistrationStatus $status, array $extra = []) => Person::create(['email' => uniqid('t').'@example.test', 'last_name' => 'B', 'first_name' => 'B'])
            ->registrations()->create(['tour_id' => $tour->id, 'status' => $status] + $extra);

        // Jelentkezés: hátralék → sárga; lejárt határidő → piros; kifizetve → zöld; lemondva → halvány.
        $owing = $registration(RegistrationStatus::Eloleg);
        $overdue = $registration(RegistrationStatus::Eloleg, ['payment_deadline' => today()->subDay()]);
        $dueToday = $registration(RegistrationStatus::Eloleg, ['payment_deadline' => today()]);
        $paid = $registration(RegistrationStatus::Kifizetve);
        $payment = $paid->payments()->create(['type' => PaymentType::Teljes, 'gateway' => PaymentGateway::Barion, 'amount' => 100000, 'paid_at' => now()]);
        $refund = $paid->payments()->make(['type' => PaymentType::Teljes, 'gateway' => PaymentGateway::Barion, 'amount' => -5000, 'paid_at' => now()]);
        $this->assertSame(RowTone::WARN, RowTone::registration($owing->refresh()));
        $this->assertSame(RowTone::ALERT, RowTone::registration($overdue->refresh()));
        $this->assertSame(RowTone::WARN, RowTone::registration($dueToday->refresh()));
        $this->assertSame(RowTone::OK, RowTone::registration($paid->refresh()));
        $this->assertSame(RowTone::MUTED, RowTone::registration($registration(RegistrationStatus::Lemondva)));
        $this->assertSame(RowTone::INFO, RowTone::registration($registration(RegistrationStatus::Varolistas)));

        // Befizetés: a visszatérítés piros.
        $this->assertNull(RowTone::payment($payment));
        $this->assertSame(RowTone::ALERT, RowTone::payment($refund));

        // Teendő.
        $task = fn (array $attributes) => new Task($attributes + ['title' => 'x', 'status' => TaskStatus::Nyitott]);
        $this->assertSame(RowTone::ALERT, RowTone::task($task(['due_date' => today()->subDay()])));
        $this->assertSame(RowTone::WARN, RowTone::task($task(['due_date' => today()->addDays(2)])));
        $this->assertNull(RowTone::task($task(['due_date' => today()->addDays(20)])));
        $this->assertSame(RowTone::MUTED, RowTone::task($task(['due_date' => today()->subDay(), 'status' => TaskStatus::Kesz])));

        // Rendelés: az állapot kiemelése, különben a fajta színe.
        $order = fn (string $status, string $kind, float $total = 1000) => new ShopOrder(['status' => $status, 'kind' => $kind, 'total' => $total]);
        $this->assertSame(RowTone::WARN, RowTone::order($order('pending', 'tura')));
        $this->assertSame(RowTone::MUTED, RowTone::order($order('refunded', 'tura')));
        $this->assertNull(RowTone::order($order('completed', 'tura')));
        $this->assertSame(RowTone::INFO, RowTone::orderKind($order('completed', 'tura')));
        $this->assertSame(RowTone::VIOLET, RowTone::orderKind($order('completed', 'shop')));
        $this->assertSame(RowTone::MUTED, RowTone::orderKind($order('cancelled', 'shop')));

        // Adatlap.
        $this->assertSame(RowTone::WARN, RowTone::participant($paid->participants()->create(['name' => 'Hiányzó', 'form_completed' => false])));
        $this->assertSame(RowTone::OK, RowTone::participant($paid->participants()->create(['name' => 'Kész', 'form_completed' => true])));
        $this->assertSame(RowTone::ALERT, RowTone::participant($paid->participants()->create(['name' => 'Egyeztetni', 'form_completed' => true, 'health_review' => HealthReview::Egyeztetni])));
    }

    public function test_lists_carry_the_tones_and_a_legend(): void
    {
        $this->office();
        $tour = $this->tour(['name' => 'Kiemelt túra']);
        $anna = Person::create(['email' => 'tone.anna@example.test', 'last_name' => 'Tónus', 'first_name' => 'Anna']);
        $owing = $anna->registrations()->create(['tour_id' => $tour->id, 'status' => RegistrationStatus::Eloleg]);
        $owing->participants()->create(['name' => 'Tónus Anna', 'form_completed' => false]);
        ShopOrder::create(['source_site' => 'felfedezok.hu', 'woo_order_id' => 9001, 'number' => '9001', 'person_id' => $anna->id,
            'status' => 'completed', 'kind' => 'shop', 'total' => 5000, 'ordered_at' => now(), 'items' => [['name' => 'Utalvány', 'quantity' => 1, 'total' => 5000]]]);

        Livewire::test(ListRegistrations::class)
            ->searchTable('tone.anna')
            ->assertCanSeeTableRecords([$owing])
            ->assertSeeHtml(RowTone::WARN)
            ->assertSeeHtml('fz-legend')
            ->assertSee('van hátraléka');

        Livewire::test(ListTours::class)
            ->searchTable('Kiemelt túra')
            ->assertCanSeeTableRecords([$tour])
            ->assertSeeHtml(RowTone::WARN)
            ->assertSee('még nincs meg a minimum');

        Livewire::test(ParticipantSheetRelationManager::class, ['ownerRecord' => $tour, 'pageClass' => EditTour::class])
            ->assertSuccessful()
            ->assertSeeHtml(RowTone::WARN)
            ->assertSee('adatlap hiányzik');

        Livewire::test(RecentOrdersWidget::class)->assertSuccessful()->assertSeeHtml(RowTone::VIOLET);

        // Történések: a sor színsávja és az állapotcímke színe a nézet adataiban van.
        $page = new Tortenesek;
        $row = collect($page->rows())->firstWhere('cim', '#9001 · Tónus Anna');
        $this->assertSame(RowTone::VIOLET, $row['tone']);
        $this->assertSame('success', $row['szin']);
        $this->get('/tortenesek')->assertOk()->assertSee('fz-ev', false)->assertSee('fz-legend', false);
        $this->get('/telitettseg')->assertOk()->assertSee('fz-tel', false);
        $this->get('/osszekotes')->assertOk()->assertSee('fz-chip', false);
    }

    public function test_theme_stylesheet_address_changes_with_its_content(): void
    {
        $this->office();
        $hash = substr(md5_file(resource_path('css/felfedezok-theme.css')), 0, 12);

        // A böngészők a címe alapján gyorsítótárazzák: ha a stíluslap változik, a címe is változzon.
        $this->get('/')->assertOk()->assertSee('felfedezok-theme.css?v='.$hash, false);
    }

    public function test_guest_page_lists_every_webshop_order_including_vouchers(): void
    {
        $this->office();
        $anna = Person::create(['email' => 'utalvany.anna@example.test', 'last_name' => 'Utalvány', 'first_name' => 'Anna']);
        $other = Person::create(['email' => 'masik@example.test', 'last_name' => 'Másik', 'first_name' => 'Vendég']);
        $order = fn (Person $person, int $id, string $item, array $extra = []) => ShopOrder::create($extra + ['source_site' => 'felfedezok.hu', 'woo_order_id' => $id, 'number' => (string) $id,
            'person_id' => $person->id, 'status' => 'completed', 'kind' => 'shop', 'total' => 15000, 'ordered_at' => now(), 'items' => [['name' => $item, 'quantity' => 1, 'total' => 15000]]]);
        // Az utalvány nem túra, ezért jelentkezés nem lesz belőle: a vendég adatlapján a Webshop-rendelések fülön látszik.
        $voucher = $order($anna, 9101, 'Ajándékutalvány – 15000 Ft');
        $paidWithVoucher = $order($anna, 9102, 'Evezős kesztyű', ['total' => 0, 'status' => 'processing', 'coupons' => ['AJANDEK-15']]);
        $notHers = $order($other, 9103, 'Szárazzsák');

        Livewire::test(\App\Filament\Resources\People\RelationManagers\ShopOrdersRelationManager::class, ['ownerRecord' => $anna, 'pageClass' => \App\Filament\Resources\People\Pages\EditPerson::class])
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$voucher, $paidWithVoucher])
            ->assertCanNotSeeTableRecords([$notHers])
            ->assertSee('Ajándékutalvány – 15000 Ft')
            ->assertSee('AJANDEK-15');
        // Az adatlap címe a vendég neve, nem az e-mail-címe.
        $this->get(\App\Filament\Resources\People\PersonResource::getUrl('edit', ['record' => $anna]))->assertOk()
            ->assertSee('Webshop-rendelések')
            ->assertSee('Utalvány Anna szerkesztése');
    }

    public function test_duplicates_page_marks_the_record_with_the_most_registrations(): void
    {
        $this->office();
        $tour = $this->tour();
        $a = Person::create(['email' => 'dup.anna@example.test', 'last_name' => 'Dupla', 'first_name' => 'Anna', 'phone' => '+36 30 555 1234']);
        $b = Person::create(['email' => 'anna.dup@example.test', 'last_name' => 'Dupla', 'first_name' => 'Anna', 'phone' => '06 30 555 1234']);

        // Holtversenynél (itt 0–0) senki nem kap kiemelést.
        Livewire::test(DuplikaltUgyfelek::class)->assertSee('dup.anna@example.test')->assertDontSee('legtöbb jelentkezés');

        $b->registrations()->create(['tour_id' => $tour->id, 'status' => RegistrationStatus::Kifizetve]);
        Livewire::test(DuplikaltUgyfelek::class)->assertSee('legtöbb jelentkezés')->assertSeeHtml('fz-row-ok');
    }
}
