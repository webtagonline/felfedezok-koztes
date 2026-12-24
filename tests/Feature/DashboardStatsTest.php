<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\DuplikaltUgyfelek;
use App\Filament\Resources\People\PersonResource;
use App\Filament\Resources\ShopOrders\ShopOrderResource;
use App\Filament\Resources\Tours\TourResource;
use App\Filament\Widgets\RecentOrdersWidget;
use App\Filament\Widgets\RevenueOverviewWidget;
use App\Filament\Widgets\UpcomingToursWidget;
use App\Models\Person;
use App\Models\ActivityLog;
use App\Models\HidEvent;
use App\Models\ShopOrder;
use App\Models\Tour;
use App\Models\User;
use App\Services\Hid\EventProcessor;
use App\Services\Hid\OrderImporter;
use App\Services\Hid\SyncService;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\TestCase;

/** A főoldal bevételi számai a WooCommerce-statisztika (Analitika > Bevétel) szabályai szerint. */
class DashboardStatsTest extends TestCase
{
    use RefreshDatabase;

    private int $nextOrder = 1000;

    private function order(string $status, int $total, ?string $paidAt, ?string $orderedAt = null, array $attributes = []): ShopOrder
    {
        return ShopOrder::create(array_merge([
            'source_site' => 'felfedezok.hu', 'woo_order_id' => $this->nextOrder, 'number' => (string) $this->nextOrder++,
            'status' => $status, 'kind' => 'tura', 'total' => $total, 'total_refunded' => 0,
            'ordered_at' => $orderedAt ?? $paidAt, 'paid_at' => $paidAt, 'items' => [],
        ], $attributes));
    }

    /** @return array<string, array{0: string, 1: string}> címke => [érték, alatta a tavalyi összevetés] */
    private function stats(): array
    {
        $widget = new RevenueOverviewWidget;

        // A csempe értéke formázott (kisebb betű, törés nélkül): a tesztben csak a szöveg számít.
        return collect((new ReflectionMethod($widget, 'getStats'))->invoke($widget))
            ->mapWithKeys(fn (Stat $stat) => [(string) $stat->getLabel() => [strip_tags((string) $stat->getValue()), (string) $stat->getDescription()]])
            ->all();
    }

    public function test_revenue_follows_the_woocommerce_report(): void
    {
        // 2026. december 24., csütörtök: a hét december 21-én (hétfőn) kezdődött.
        $this->travelTo(Carbon::parse('2026-12-24 11:00:00'));

        // Idén.
        $this->order('completed', 100000, '2026-12-23 10:00:00');                                   // a héten fizetve
        $this->order('on-hold', 50000, null, '2026-12-22 09:00:00');                                // várakozik (átutalás): beleszámít
        $this->order('pending', 30000, null, '2026-12-22 09:30:00');                                // fizetés függőben: nem
        $this->order('cancelled', 40000, null, '2026-12-22 10:00:00');                              // visszamondva: nem
        $this->order('failed', 45000, null, '2026-12-23 10:00:00');                                 // sikertelen: nem
        $this->order('completed', 80000, '2026-12-02 12:00:00', null, ['total_refunded' => 20000]); // a hónapban, részben visszatérítve
        $this->order('completed', 70000, '2026-03-10 12:00:00');                                    // az évben
        $this->order('completed', 60000, '2026-12-23 12:00:00', '2026-11-28 12:00:00');             // novemberben rendelt, a héten fizetett: a fizetés napja számít
        // Tavaly: ugyanazok a naptári napok, a mai nap párja egész nappal.
        $this->order('completed', 90000, '2025-12-24 18:00:00');
        $this->order('completed', 10000, '2025-12-25 09:00:00');                                    // már a mai nap párja után: nem
        $this->order('completed', 20000, '2025-12-03 12:00:00');
        // Más oldal, más pénznem: a túrabevételbe nem számít.
        $this->order('completed', 15000, '2026-12-10 12:00:00', null, ['source_site' => 'explorersshop.hu', 'kind' => 'shop']);
        $this->order('completed', 130, '2026-12-23 12:00:00', null, ['source_site' => 'explorerskayaking.com', 'currency' => 'EUR']);

        $stats = $this->stats();

        $this->assertSame([Money::huf(210000), 'tavaly ugyanekkor: '.Money::huf(90000).' (+133%)'], $stats['Eheti bevétel']);
        $this->assertSame([Money::huf(270000), 'tavaly ugyanekkor: '.Money::huf(110000).' (+145%)'], $stats['Ehavi bevétel']);
        $this->assertSame([Money::huf(340000), 'tavaly ugyanekkor: '.Money::huf(110000).' (+209%)'], $stats['Idei bevétel']);
        $this->assertSame([Money::huf(15000), 'tavaly ugyanekkor: nem volt'], $stats['Ehavi bolti forgalom (explorersshop.hu)']);
        $this->assertSame('0 hely', $stats['Ehavi eladott túrahelyek'][0]);
    }

    /** Egy webshop-rendelés, ahogy a bővítmény adja (nem túratermék). */
    private function payload(int $id, float $total, array $overrides = []): array
    {
        return array_merge([
            'id' => $id, 'number' => (string) $id, 'status' => 'completed', 'currency' => 'HUF',
            'total' => $total, 'total_refunded' => 0,
            'payment_method' => 'barion', 'payment_method_title' => 'Bankkártyás fizetés',
            'customer_id' => 0, 'customer_note' => '',
            'date_created' => '2026-12-05T08:00:00+00:00', 'date_paid' => '2026-12-05T08:01:00+00:00',
            'billing' => ['first_name' => 'Anna', 'last_name' => 'Kis', 'email' => 'anna@example.test', 'phone' => ''],
            'coupons' => [],
            'items' => [['id' => $id * 10, 'product_id' => 777, 'variation_id' => 0, 'name' => 'Szárazzsák', 'quantity' => 2,
                'subtotal' => $total, 'total' => $total, 'total_tax' => 0, 'attributes' => []]],
            'refunds' => [],
            'invoice_meta' => [],
        ], $overrides);
    }

    public function test_refund_lowers_revenue_on_the_day_of_the_refund(): void
    {
        $this->travelTo(Carbon::parse('2026-12-24 11:00:00'));

        // Októberben fizetett rendelés, decemberben visszatérítve: a WooCommerce a decemberi bevételből vonja le.
        $this->order('refunded', 47000, '2026-10-10 10:00:00', null, ['total_refunded' => 47000,
            'refunds' => [['id' => 23187, 'amount' => 47000, 'date' => '2026-12-14 15:28:23']]]);
        $this->order('completed', 100000, '2026-12-10 10:00:00');
        // Tavaly fizetett rendelés idei visszatérítése az idei bevételt csökkenti.
        $this->order('refunded', 29500, '2025-12-25 10:00:00', null, ['total_refunded' => 29500,
            'refunds' => [['id' => 20656, 'amount' => 29500, 'date' => '2026-02-13 09:00:00']]]);
        // Régebben átvett rendelés, a visszatérítés napja még nem ismert: a rendelés napjára számít.
        $this->order('completed', 20000, '2026-12-05 10:00:00', null, ['total_refunded' => 5000]);
        $this->order('completed', 8000, '2026-11-05 10:00:00', null, ['total_refunded' => 3000, 'refunds' => []]);

        $stats = $this->stats();

        $this->assertSame(Money::huf(0), $stats['Eheti bevétel'][0]);
        $this->assertSame(Money::huf(100000 - 47000 + 15000), $stats['Ehavi bevétel'][0]);
        $this->assertSame(Money::huf(47000 + 100000 - 47000 - 29500 + 15000 + 5000), $stats['Idei bevétel'][0]);
    }

    public function test_reimporting_an_unchanged_order_changes_nothing(): void
    {
        $importer = new OrderImporter;
        $order = $this->payload(23210, 94000, ['refunds' => [['id' => 23300, 'amount' => 4000, 'reason' => 'kedvezmény', 'date' => '2026-12-20T09:00:00+00:00']], 'total_refunded' => 4000]);

        $importer->import($order, 'felfedezok.hu');
        $first = ShopOrder::sole();
        $this->assertEquals([['id' => 23300, 'amount' => 4000, 'date' => '2026-12-20 10:00:00']], $first->refunds);
        $logged = ActivityLog::count();

        // A negyedórás szinkron az utolsó rendelést újra megkapja: ettől nem lehet „módosítva” a naplóban.
        $this->travel(15)->minutes();
        $importer->import($order, 'felfedezok.hu');
        $this->assertSame($logged, ActivityLog::count());
        $this->assertEquals($first->updated_at, ShopOrder::sole()->updated_at);

        // Valódi változás (új visszatérítés) viszont bekerül.
        $order['refunds'][] = ['id' => 23301, 'amount' => 1000, 'reason' => '', 'date' => '2026-12-21T09:00:00+00:00'];
        $order['total_refunded'] = 5000;
        $importer->import($order, 'felfedezok.hu');
        $this->assertCount(2, ShopOrder::sole()->refunds);
    }

    public function test_sync_settles_old_notifications_and_fills_in_refund_dates(): void
    {
        config(['hid.sites' => array_replace_recursive(config('hid.sites'), ['felfedezok.hu' => ['url' => 'https://hu.test', 'secret' => 'titok-hu']])]);
        $refunded = $this->payload(22653, 47000, ['status' => 'refunded', 'total_refunded' => 47000,
            'date_created' => '2026-10-10T07:50:00+00:00', 'date_paid' => '2026-10-10T08:00:00+00:00',
            'refunds' => [['id' => 23187, 'amount' => 47000, 'reason' => '', 'date' => '2026-12-14T14:28:23+00:00']]]);
        Http::preventStrayRequests();
        Http::fake(['hu.test/*' => fn (Request $request) => Http::response([
            'data' => str_contains($request->url(), '/orders') && str_contains($request->url(), 'ids=') ? [$refunded] : [],
            'page' => 1, 'total_pages' => 1,
        ])]);

        // Leállás alatt felgyűlt értesítések, és egy, amelyik a szinkron indulása után érkezik.
        foreach ([['product', 501, -60], ['product', 502, -50], ['order', 9001, -40], ['subscriber', 77, -30], ['order', 9002, 5]] as [$event, $id, $minutes]) {
            HidEvent::create(['source_site' => 'felfedezok.hu', 'event' => $event, 'object_id' => $id, 'status' => 'pending', 'occurred_at' => now()])
                ->forceFill(['created_at' => now()->addMinutes($minutes)])->save();
        }
        // Korábban átvett, visszatérített rendelések: a visszatérítés napja még hiányzik.
        $old = $this->order('refunded', 47000, '2026-10-10 09:00:00', null, ['woo_order_id' => 22653, 'number' => '22653', 'kind' => 'shop', 'total_refunded' => 47000]);
        $gone = $this->order('completed', 9000, '2026-09-01 10:00:00', null, ['woo_order_id' => 21000, 'number' => '21000', 'total_refunded' => 3000]);

        foreach (SyncService::forSite('felfedezok.hu')->run() as $resource => $result) {
            $this->assertArrayNotHasKey('error', $result, $resource);
        }

        // A sikeres szinkron előtti termék- és rendelésértesítések elintézettek; a többi és a később érkezett marad.
        $this->assertEquals(
            [['order', 9002], ['subscriber', 77]],
            HidEvent::where('status', 'pending')->orderBy('event')->get()->map(fn (HidEvent $e) => [$e->event, (int) $e->object_id])->all(),
        );

        // A visszatérítés napja megjött; ami a webshopban már nincs meg, arra többet nem kérdez rá.
        $this->assertEquals([['id' => 23187, 'amount' => 47000, 'date' => '2026-12-14 15:28:23']], $old->fresh()->refunds);
        $this->assertSame([], $gone->fresh()->refunds);
        SyncService::forSite('felfedezok.hu')->run();
        $byIds = Http::recorded(fn (Request $request) => str_contains($request->url(), '/orders?') && preg_match('/[?&]ids=/', $request->url()) === 1);
        $this->assertCount(1, $byIds, $byIds->map(fn (array $pair) => $pair[0]->url())->implode(' | '));
    }

    public function test_dashboard_shows_five_tiles_in_a_row_and_recent_orders_as_cards(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $office = User::where('role', UserRole::Iroda)->firstOrFail();
        $office->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($office->refresh());

        $person = Person::create(['email' => 'anna@example.test', 'last_name' => 'Kis', 'first_name' => 'Anna']);
        $this->order('processing', 94000, now()->toDateTimeString(), null, ['woo_order_id' => 23210, 'number' => '23210', 'person_id' => $person->id,
            'items' => [['product_id' => 1, 'name' => 'Tavaszi alapozó', 'quantity' => 1, 'total' => 94000, 'tour_id' => null]]]);

        $widget = new RevenueOverviewWidget;
        $this->assertSame(5, (new ReflectionMethod($widget, 'getColumns'))->invoke($widget)['@5xl']);
        $this->assertCount(5, $this->stats());

        Livewire::test(RecentOrdersWidget::class)
            ->assertSee('#23210 · Kis Anna')
            ->assertSee('1 × Tavaszi alapozó')
            ->assertSee('94 000 Ft')
            ->assertSee('Feldolgozás alatt');
        Livewire::test(UpcomingToursWidget::class)->assertOk();
        $this->get('/')->assertOk();
    }

    public function test_top_search_finds_guests_by_name_past_tours_and_order_numbers(): void
    {
        $person = Person::create(['email' => 'anna@example.test', 'last_name' => 'Kis', 'first_name' => 'Anna', 'phone' => '+36 30 123 4567']);
        Person::create(['email' => 'bela@example.test', 'last_name' => 'Nagy', 'first_name' => 'Béla']);
        $past = Tour::create(['name' => 'Krk tengeri túra', 'type' => \App\Enums\TourType::Tura, 'status' => \App\Enums\TourStatus::Lezajlott, 'start_date' => '2024-06-01']);
        $future = Tour::create(['name' => 'Krk tavaszi túra', 'type' => \App\Enums\TourType::Tura, 'status' => \App\Enums\TourStatus::Meghirdetett, 'start_date' => now()->addMonth()]);
        $this->order('completed', 5000, '2026-12-01 10:00:00', null, ['woo_order_id' => 23210, 'number' => '23210', 'person_id' => $person->id]);

        // Vendég: névre (két szóval is), telefonszámra és e-mail-címre.
        $titles = fn (string $resource, string $search) => $resource::getGlobalSearchResults($search)->map(fn ($result) => (string) $result->title)->all();
        $this->assertSame(['Kis Anna'], $titles(PersonResource::class, 'kis anna'));
        $this->assertSame(['Kis Anna'], $titles(PersonResource::class, '123 4567'));
        $this->assertSame(['Nagy Béla'], $titles(PersonResource::class, 'bela@example'));

        // Túra: a lezajlott is megvan, a legfrissebb elöl, dátummal a címben.
        $this->assertSame([$future->displayName(), $past->displayName()], $titles(TourResource::class, 'krk'));

        // Rendelésszám: a rendelések listájára visz, a számra szűrve.
        $order = ShopOrderResource::getGlobalSearchResults('23210')->sole();
        $this->assertSame('Rendelés #23210', (string) $order->title);
        $this->assertStringContainsString('search=23210', $order->url);
    }

    public function test_guest_list_shows_lifetime_spending_and_sorts_by_it(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $office = User::where('role', UserRole::Iroda)->firstOrFail();
        $this->actingAs($office->refresh());

        $tour = Tour::create(['name' => 'Krk', 'type' => \App\Enums\TourType::Tura, 'status' => \App\Enums\TourStatus::Meghirdetett, 'start_date' => now()->addMonth()]);
        $anna = Person::create(['email' => 'ltv.anna@example.test', 'last_name' => 'Költő', 'first_name' => 'Anna']);
        $registration = $anna->registrations()->create(['tour_id' => $tour->id, 'status' => \App\Enums\RegistrationStatus::Eloleg]);
        $registration->payments()->create(['type' => \App\Enums\PaymentType::Eloleg, 'gateway' => \App\Enums\PaymentGateway::Barion, 'amount' => 50000, 'paid_at' => now()]);
        $registration->payments()->create(['type' => \App\Enums\PaymentType::Reszlet, 'gateway' => \App\Enums\PaymentGateway::Barion, 'amount' => 100000, 'paid_at' => now()]);
        $registration->payments()->create(['type' => \App\Enums\PaymentType::Reszlet, 'gateway' => \App\Enums\PaymentGateway::Barion, 'amount' => -20000, 'paid_at' => now()]);
        // Utalvány a webshopból (a vegyes rendelés túrán kívüli része), és egy törölt rendelés, ami nem számít.
        $this->order('completed', 165000, now()->toDateTimeString(), null, ['person_id' => $anna->id, 'kind' => 'vegyes', 'shop_total' => 15000]);
        $this->order('cancelled', 9000, null, now()->toDateTimeString(), ['person_id' => $anna->id, 'kind' => 'shop', 'shop_total' => 9000]);

        Livewire::test(\App\Filament\Resources\People\Pages\ListPeople::class)
            ->searchTable('ltv.anna')
            ->assertCanSeeTableRecords([$anna])
            ->assertSee(Money::huf(145000))
            ->sortTable('osszes_koltes', 'desc')
            ->assertSuccessful();
    }

    public function test_installments_box_counts_first_and_second_instalment_payers(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $office = User::where('role', UserRole::Iroda)->firstOrFail();
        // Az oldalak megnyitásához a tesztben is kell a kétlépcsős azonosítás beállítása.
        $office->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($office->refresh());
        // A mintaadatok előlegei ne szóljanak bele: csak az itt felvett túra legyen részletre fizethető.
        Tour::query()->update(['deposit_amount' => null]);
        \App\Models\Payment::query()->delete();

        $tour = Tour::create(['name' => 'Elba részletre', 'type' => \App\Enums\TourType::Tura, 'status' => \App\Enums\TourStatus::Meghirdetett,
            'start_date' => now()->addMonths(2), 'deposit_amount' => 50000, 'installment_deadline' => now()->addMonth()]);
        $noDeposit = Tour::create(['name' => 'Egyösszegű túra', 'type' => \App\Enums\TourType::Tura, 'status' => \App\Enums\TourStatus::Meghirdetett, 'start_date' => now()->addMonth()]);

        $pay = function (string $email, \App\Enums\RegistrationStatus $status, array $payments) use ($tour) {
            $registration = Person::create(['email' => $email, 'last_name' => 'Teszt', 'first_name' => $email])->registrations()->create(['tour_id' => $tour->id, 'status' => $status]);
            foreach ($payments as [$type, $amount, $quantity]) {
                $registration->payments()->create(['type' => $type, 'gateway' => \App\Enums\PaymentGateway::Barion, 'amount' => $amount, 'quantity' => $quantity, 'paid_at' => now()]);
            }
        };
        // 2 fő előleg + 2. részlet; 3 fő csak előleg; 1 fő egyben; lemondott előleg nem számít.
        $pay('a@example.test', \App\Enums\RegistrationStatus::Kifizetve, [[\App\Enums\PaymentType::Eloleg, 100000, 2], [\App\Enums\PaymentType::Reszlet, 200000, 2]]);
        $pay('b@example.test', \App\Enums\RegistrationStatus::Eloleg, [[\App\Enums\PaymentType::Eloleg, 150000, 3]]);
        $pay('c@example.test', \App\Enums\RegistrationStatus::Kifizetve, [[\App\Enums\PaymentType::Teljes, 150000, null]]);
        $pay('d@example.test', \App\Enums\RegistrationStatus::Lemondva, [[\App\Enums\PaymentType::Eloleg, 50000, 1]]);

        $this->assertSame(['eloleg' => 5, 'reszlet' => 2, 'teljes' => 1], \App\Filament\Widgets\InstallmentsWidget::seatsFor($tour));

        Livewire::test(\App\Filament\Widgets\InstallmentsWidget::class)
            ->assertCanSeeTableRecords([$tour])
            ->assertCanNotSeeTableRecords([$noDeposit])
            ->assertSee('5 fő')
            ->assertSee('hátravan: 3 fő');
        $this->get('/')->assertOk();
    }

    public function test_hidden_menu_items_stay_reachable_by_address(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $office = User::where('role', UserRole::Iroda)->firstOrFail();
        // Az oldalak megnyitásához a tesztben is kell a kétlépcsős azonosítás beállítása.
        $office->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($office->refresh());

        foreach ([\App\Filament\Resources\Boats\BoatResource::class, \App\Filament\Resources\TeamEvents\TeamEventResource::class, \App\Filament\Resources\BillingoInvoices\BillingoInvoiceResource::class] as $resource) {
            $this->assertFalse($resource::shouldRegisterNavigation(), $resource);
            $this->get($resource::getUrl('index'))->assertOk();
        }
        $this->assertTrue(PersonResource::shouldRegisterNavigation());
    }

    public function test_order_list_shows_each_item_once(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $office = User::where('role', UserRole::Iroda)->firstOrFail();
        $this->actingAs($office->refresh());

        $order = $this->order('completed', 370000, now()->toDateTimeString(), null, ['woo_order_id' => 23212, 'number' => '23212', 'items' => [
            ['product_id' => 1, 'name' => 'Donegal – Előleg', 'quantity' => 1, 'total' => 50000, 'tour_id' => null],
            ['product_id' => 1, 'name' => 'Donegal – Túradíj 1.részlet', 'quantity' => 1, 'total' => 320000, 'tour_id' => null],
        ]]);

        $html = Livewire::test(\App\Filament\Resources\ShopOrders\Pages\ListShopOrders::class)
            ->searchTable('23212')
            ->assertCanSeeTableRecords([$order])
            ->html();
        $this->assertSame(1, substr_count($html, '1 × Donegal – Előleg, 1 × Donegal – Túradíj 1.részlet'));
    }

    public function test_guest_list_can_be_narrowed_to_a_period_and_shows_that_periods_spending(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $office = User::where('role', UserRole::Iroda)->firstOrFail();
        $this->actingAs($office->refresh());
        \App\Models\Payment::query()->delete();
        ShopOrder::query()->delete();

        $tour = Tour::create(['name' => 'Krk', 'type' => \App\Enums\TourType::Tura, 'status' => \App\Enums\TourStatus::Lezajlott, 'start_date' => now()->subMonth()]);
        $guest = function (string $name, array $payments) use ($tour) {
            $person = Person::create(['email' => strtolower($name).'@example.test', 'last_name' => 'Időszak', 'first_name' => $name]);
            $registration = $person->registrations()->create(['tour_id' => $tour->id, 'status' => \App\Enums\RegistrationStatus::Kifizetve]);
            foreach ($payments as [$amount, $paidAt]) {
                $registration->payments()->create(['type' => \App\Enums\PaymentType::Teljes, 'gateway' => \App\Enums\PaymentGateway::Barion, 'amount' => $amount, 'paid_at' => $paidAt]);
            }

            return $person;
        };
        // Idei: idén és két éve is fizetett; Tavalyelotti: csak két éve; Regi: öt éve; Bolti: idén csak utalványt vett.
        $idei = $guest('Idei', [[100000, now()->startOfYear()->addDays(10)], [40000, now()->subYears(2)]]);
        $tavalyelotti = $guest('Tavalyelotti', [[70000, now()->subYears(2)]]);
        $regi = $guest('Regi', [[90000, now()->subYears(5)]]);
        $bolti = Person::create(['email' => 'bolti@example.test', 'last_name' => 'Időszak', 'first_name' => 'Bolti']);
        $this->order('completed', 15000, now()->startOfYear()->addDays(5)->toDateTimeString(), null, ['person_id' => $bolti->id, 'kind' => 'shop', 'shop_total' => 15000]);

        $list = fn () => Livewire::test(\App\Filament\Resources\People\Pages\ListPeople::class)->searchTable('Időszak');

        // Mind: mindenki, a teljes költéssel.
        $list()->assertCanSeeTableRecords([$idei, $tavalyelotti, $regi, $bolti])->assertSee(Money::huf(140000))->assertSee('Összes költés');
        // Idén: csak aki idén fizetett, az idei összeggel.
        $list()->set('activeTab', 'iden')
            ->assertCanSeeTableRecords([$idei, $bolti])->assertCanNotSeeTableRecords([$tavalyelotti, $regi])
            ->assertSee(Money::huf(100000))->assertDontSee(Money::huf(140000))->assertSee(Money::huf(15000))
            ->assertSee('Költés az időszakban');
        // Elmúlt 3 év.
        $list()->set('activeTab', 'harom_ev')
            ->assertCanSeeTableRecords([$idei, $tavalyelotti, $bolti])->assertCanNotSeeTableRecords([$regi])
            ->assertSee(Money::huf(140000))->assertSee(Money::huf(70000));
        // Szabad dátumtartomány: a hat évvel ezelőtti naptól a négy évvel ezelőttiig.
        $list()->set('tableFilters', ['idoszak' => ['tol' => now()->subYears(6)->toDateString(), 'ig' => now()->subYears(4)->toDateString()]])
            ->assertCanSeeTableRecords([$regi])->assertCanNotSeeTableRecords([$idei, $tavalyelotti, $bolti])
            ->assertSee(Money::huf(90000))
            ->sortTable('osszes_koltes', 'desc')->assertSuccessful();
    }

    public function test_duplicate_page_buttons_carry_the_ids_and_mark_distinct(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $office = User::where('role', UserRole::Iroda)->firstOrFail();
        $this->actingAs($office->refresh());
        $a = Person::create(['email' => 'kis.anna@example.test', 'last_name' => 'Kis', 'first_name' => 'Anna', 'phone' => '+36 30 123 4567']);
        $b = Person::create(['email' => 'anna.kis@example.test', 'last_name' => 'Kis', 'first_name' => 'Anna', 'phone' => '06 30 123 4567']);

        // A gombokban a tényleges azonosítók állnak (korábban a le nem fordított „@js(...)” szöveg került ki, ezért nem működtek).
        Livewire::test(DuplikaltUgyfelek::class)
            ->assertSeeHtml('distinct(['.$a->id.','.$b->id.'])')
            ->assertSeeHtml('keep('.$a->id.', ['.$a->id.','.$b->id.'])')
            ->assertDontSeeHtml('@js(')
            ->call('distinct', [$a->id, $b->id])
            ->assertDontSeeHtml('distinct(['.$a->id.','.$b->id.'])');
    }

    public function test_zero_total_order_is_shown_as_completed(): void
    {
        // Utalvánnyal fizetett rendelés: a WooCommerce „feldolgozás alatt” hagyja, de nincs vele teendő.
        $this->assertSame('completed', $this->order('processing', 0, '2026-12-01 10:00:00')->displayStatus());
        $this->assertSame('processing', $this->order('processing', 5000, '2026-12-01 10:00:00')->displayStatus());
        $this->assertSame('cancelled', $this->order('cancelled', 0, null, '2026-12-01 10:00:00')->displayStatus());
    }

    public function test_dashboard_links_to_registrations_with_missing_forms(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $office = User::where('role', UserRole::Iroda)->firstOrFail();
        $office->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'])->save();
        $tour = Tour::firstOrFail();

        // A főoldal „kitöltetlen adatlap” száma erre a szűrt listára visz.
        $this->actingAs($office->refresh())
            ->get('/registrations?tour='.$tour->id.'&filters[hianyzo_adatlap][isActive]=1')
            ->assertOk();
    }

    public function test_queued_notifications_for_the_same_item_are_settled_together(): void
    {
        config(['hid.sites' => array_replace_recursive(config('hid.sites'), ['felfedezok.hu' => ['url' => 'https://hu.test', 'secret' => 'titok-hu']])]);
        Http::preventStrayRequests();
        Http::fake(['hu.test/*' => Http::response(['data' => [], 'page' => 1, 'total_pages' => 1])]);

        // Felgyűlt sor: ugyanaz a termék sokszor jelzett, mögötte egy friss rendelés.
        foreach ([501, 501, 501, 502, 501] as $productId) {
            HidEvent::create(['source_site' => 'felfedezok.hu', 'event' => 'product', 'object_id' => $productId, 'status' => 'pending', 'occurred_at' => now()]);
        }
        HidEvent::create(['source_site' => 'felfedezok.hu', 'event' => 'order', 'object_id' => 9001, 'status' => 'pending', 'occurred_at' => now()]);

        // Egy körben két értesítés kerül sorra (501, 501): a többi 501-es is lezárul, egyetlen lekéréssel.
        (new EventProcessor)->process('felfedezok.hu', 2);
        $this->assertSame(0, HidEvent::where('object_id', 501)->where('status', 'pending')->count());
        $this->assertSame(2, HidEvent::where('status', 'pending')->count());
        $this->assertCount(1, Http::recorded(fn (Request $request) => str_contains($request->url(), '/products')));

        // A következő körben a maradék (502-es termék és a rendelés) is sorra kerül.
        (new EventProcessor)->process('felfedezok.hu', 2);
        $this->assertSame(0, HidEvent::where('status', 'pending')->count());
        $this->assertCount(1, Http::recorded(fn (Request $request) => str_contains($request->url(), '/orders')));
    }
}
