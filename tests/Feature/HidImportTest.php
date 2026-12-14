<?php

namespace Tests\Feature;

use App\Enums\PaymentType;
use App\Enums\RegistrationStatus;
use App\Enums\TourType;
use App\Models\HidEvent;
use App\Models\Participant;
use App\Models\Payment;
use App\Models\Registration;
use App\Models\ShopOrder;
use App\Models\Tour;
use App\Services\Hid\OrderImporter;
use App\Services\Hid\ParticipantImporter;
use App\Services\Hid\ProductImporter;
use App\Services\Hid\Signature;
use App\Services\Hid\TourMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** A webshopból érkező adatok beolvasása, a felfedezok-hid bővítmény válaszainak alakjával. */
class HidImportTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $overrides = []): array
    {
        return array_merge([
            'id' => 501,
            'name' => '2027.04.03-06: Tenger-kóstoló – tengerikajakos kalandok a mesés Krk-szigeten',
            'status' => 'publish',
            'type' => 'variable',
            'permalink' => 'https://felfedezok.hu/krk/',
            'price' => '150000',
            'regular_price' => '',
            'categories' => [['id' => 1, 'name' => 'Tengeri kajak túrák', 'slug' => 'tengeri-kajak-turak', 'parent' => 0], ['id' => 2, 'name' => 'Kezdésnek', 'slug' => 'rovid', 'parent' => 0]],
            'date_modified' => '2026-12-01T10:00:00+00:00',
            'variations' => [
                ['id' => 601, 'label' => 'Ezek a fizetési opciók: Előleg', 'price' => '50000', 'regular_price' => '50000'],
                ['id' => 602, 'label' => 'Ezek a fizetési opciók: 2.részlet', 'price' => '100000', 'regular_price' => '100000'],
                ['id' => 603, 'label' => 'Ezek a fizetési opciók: Teljes túradíj', 'price' => '150000', 'regular_price' => '150000'],
            ],
        ], $overrides);
    }

    private function order(int $id, string $option, int $total, array $overrides = []): array
    {
        return array_merge([
            'id' => $id,
            'number' => (string) $id,
            'status' => 'processing',
            'currency' => 'HUF',
            'total' => $total,
            'total_refunded' => 0,
            'payment_method' => 'barion',
            'payment_method_title' => 'Bankkártyás fizetés',
            'customer_id' => 77,
            'customer_note' => 'saját hajóval jövök',
            'date_created' => '2026-12-05T08:00:00+00:00',
            'date_paid' => '2026-12-05T08:01:00+00:00',
            'billing' => ['first_name' => 'Zoltán', 'last_name' => 'Szűcs', 'email' => 'Szucs.Zoltan@Example.test', 'phone' => '06 30 123 4567'],
            'coupons' => [],
            'items' => [[
                'id' => $id * 10, 'product_id' => 501, 'variation_id' => 601, 'name' => 'Tenger-kóstoló', 'quantity' => 2,
                'subtotal' => $total, 'total' => $total, 'total_tax' => 0,
                'attributes' => ['Ezek a fizetési opciók, amik közül választhatsz' => $option],
            ]],
            'refunds' => [],
            'invoice_meta' => ['_wc_billingo_plus_invoice_name' => 'FEL-2026-123', '_wc_billingo_plus_pdf' => 'https://example.test/szamla.pdf'],
        ], $overrides);
    }

    public function test_tour_name_is_parsed_into_dates(): void
    {
        $parsed = TourMapper::parseName('2026.08.29-09.06: KEFALONIA & ITHAKA');
        $this->assertSame('2026-08-29', $parsed['start']->toDateString());
        $this->assertSame('2026-09-06', $parsed['end']->toDateString());
        $this->assertSame('KEFALONIA & ITHAKA', $parsed['name']);

        $this->assertSame('2027-01-02', TourMapper::parseName('2026.12.30-01.02: Szilveszter')['end']->toDateString());
        $this->assertNull(TourMapper::parseName('Kajakos szárazzsák 20 l'));

        // Régi alak, kettőspont nélkül.
        $old = TourMapper::parseName('2021.05.01. BALATON NYUGAT KAJAKTÚRA');
        $this->assertSame('2021-05-01', $old['start']->toDateString());
        $this->assertSame('BALATON NYUGAT KAJAKTÚRA', $old['name']);

        // Évet átlépő időszak és „-tól” alak.
        $season = TourMapper::parseName('2025.11.16-2026.02.08: Tengerikajakos MEDENCÉS SZABAD GYAKORLÁS');
        $this->assertSame('2026-02-08', $season['end']->toDateString());
        $this->assertSame('Tengerikajakos MEDENCÉS SZABAD GYAKORLÁS', $season['name']);
        $this->assertSame('Tavaszi medencés', TourMapper::parseName('2027.02.14-tól: Tavaszi medencés')['name']);
    }

    public function test_product_becomes_tour_with_prices_and_category(): void
    {
        $tour = (new ProductImporter)->import($this->product(), 'felfedezok.hu');

        $this->assertSame('2027-04-03', $tour->start_date->toDateString());
        $this->assertSame('2027-04-06', $tour->end_date->toDateString());
        $this->assertTrue($tour->is_sea);
        $this->assertSame(150000, $tour->price_full);
        $this->assertSame(50000, $tour->deposit_amount);
        $this->assertSame(TourType::Tura, $tour->type);

        // Újrafuttatás nem duplikál, és nem írja felül az iroda által beállított minimumot.
        $tour->update(['capacity_min' => 7]);
        (new ProductImporter)->import($this->product(['name' => '2027.04.03-06: Tenger-kóstoló (új név)']), 'felfedezok.hu');
        $this->assertSame(1, Tour::count());
        $this->assertSame(7, $tour->fresh()->capacity_min);
        $this->assertSame('Tenger-kóstoló (új név)', $tour->fresh()->name);
    }

    public function test_deposit_then_second_installment_makes_registration_paid(): void
    {
        (new ProductImporter)->import($this->product(), 'felfedezok.hu');
        $importer = new OrderImporter;

        $importer->import($this->order(9001, 'Előleg', 100000), 'felfedezok.hu');
        $registration = Registration::first();
        $this->assertSame(2, $registration->headcount);
        $this->assertSame(RegistrationStatus::Eloleg, $registration->status);
        $this->assertSame('+36301234567', $registration->person->phone);
        $this->assertSame('szucs.zoltan@example.test', $registration->person->email);
        $this->assertSame('FEL-2026-123', Payment::first()->invoice_number);

        $second = $this->order(9002, '2.részlet', 200000);
        $second['items'][0]['quantity'] = 2;
        $importer->import($second, 'felfedezok.hu');

        $registration->refresh();
        $this->assertSame(2, $registration->payments()->count());
        $this->assertSame(300000, (int) $registration->payments()->sum('amount'));
        $this->assertSame(RegistrationStatus::Kifizetve, $registration->status);
        $this->assertSame(PaymentType::Reszlet, Payment::where('woo_order_id', 9002)->first()->type);

        // Ugyanaz a rendelés még egyszer: nem duplikál.
        $importer->import($second, 'felfedezok.hu');
        $this->assertSame(2, Payment::count());
    }

    public function test_free_session_booked_with_pass_or_coupon_is_paid(): void
    {
        (new ProductImporter)->import($this->product(), 'felfedezok.hu');

        // Bérlettel / kuponnal foglalt alkalom: 0 Ft-os, teljesített rendelés.
        $order = $this->order(9101, 'Teljes túradíj', 0, ['status' => 'completed', 'total' => 0, 'coupons' => ['berlet']]);
        $order['items'][0]['quantity'] = 1;
        $order['items'][0]['subtotal'] = 150000;
        $order['items'][0]['total'] = 0;
        (new OrderImporter)->import($order, 'felfedezok.hu');

        $registration = Registration::firstOrFail();
        $this->assertSame(0, $registration->amountDue());
        $this->assertSame(RegistrationStatus::Kifizetve, $registration->status);
    }

    public function test_tour_without_price_is_paid_unless_only_deposit(): void
    {
        // A változatok nem fizetési opciók („Felnőtt”, „Diák”): a legmagasabb ár a teljes díj.
        $tour = (new ProductImporter)->import($this->product(['variations' => [
            ['id' => 601, 'label' => 'Felnőtt', 'price' => '18900', 'regular_price' => '18900'],
            ['id' => 602, 'label' => 'Diák', 'price' => '14900', 'regular_price' => '14900'],
        ]]), 'felfedezok.hu');
        $this->assertSame(18900, (int) $tour->price_full);

        // Ár nélküli túra: a teljesített rendelés kifizetett, az előleg csak előleg.
        $tour->forceFill(['price_full' => null])->save();
        $paid = $this->order(9201, 'Felnőtt', 18900, ['status' => 'completed']);
        $paid['items'][0]['quantity'] = 1;
        (new OrderImporter)->import($paid, 'felfedezok.hu');
        $this->assertSame(RegistrationStatus::Kifizetve, Registration::firstOrFail()->status);

        $deposit = $this->order(9202, 'Előleg', 50000, ['billing' => ['first_name' => 'Anna', 'last_name' => 'Kis', 'email' => 'anna@example.test']]);
        (new OrderImporter)->import($deposit, 'felfedezok.hu');
        $this->assertSame(RegistrationStatus::Eloleg, Registration::where('id', '!=', Registration::min('id'))->firstOrFail()->status);
    }

    public function test_order_of_deleted_product_creates_tour_from_item(): void
    {
        $order = $this->order(9301, 'Felnőtt', 21800, ['status' => 'completed']);
        $order['items'][0]['product_id'] = 777;
        $order['items'][0]['name'] = '2021.07.04: Vadon a vadonban: egynapos kajakos Ipoly kaland - Felnőtt';
        (new OrderImporter)->import($order, 'felfedezok.hu');

        $tour = Tour::where('woo_product_id', 777)->firstOrFail();
        $this->assertSame('Vadon a vadonban: egynapos kajakos Ipoly kaland', $tour->name);
        $this->assertSame('2021-07-04', $tour->start_date->toDateString());
        $this->assertSame(1, $tour->registrations()->count());
        // A túrás rendelés is látszik a Webshop-rendelések között, túrás jelöléssel.
        $this->assertSame('tura', ShopOrder::sole()->kind);
        $this->assertSame($tour->id, ShopOrder::sole()->items[0]['tour_id']);
    }

    public function test_discounted_full_payment_is_paid_and_separate_orders_add_up(): void
    {
        (new ProductImporter)->import($this->product(), 'felfedezok.hu');
        $importer = new OrderImporter;

        // Tagi kedvezménnyel fizetett teljes díj (a tétel ára már a kedvezményes): kifizetett, hátralék nincs.
        $full = $this->order(9401, 'Teljes túradíj', 127500, ['status' => 'completed']);
        $full['items'][0]['quantity'] = 1;
        $importer->import($full, 'felfedezok.hu');
        $registration = Registration::firstOrFail();
        $this->assertSame(RegistrationStatus::Kifizetve, $registration->status);
        $this->assertSame(0, $registration->balance());

        // Ugyanaz a vendég egy második rendelésben még egy főre előleget fizet: 2 fő, és már nem kifizetett.
        $second = $this->order(9402, 'Előleg', 50000);
        $second['items'][0]['quantity'] = 1;
        $importer->import($second, 'felfedezok.hu');
        $registration->refresh();
        $this->assertSame(2, $registration->headcount);
        $this->assertSame(RegistrationStatus::Eloleg, $registration->status);
    }

    public function test_cancelled_order_with_refund_leaves_no_negative_payment(): void
    {
        (new ProductImporter)->import($this->product(), 'felfedezok.hu');
        $importer = new OrderImporter;
        $importer->import($this->order(9501, 'Előleg', 100000), 'felfedezok.hu');

        $importer->import($this->order(9501, 'Előleg', 100000, [
            'status' => 'cancelled',
            'refunds' => [['id' => 95011, 'amount' => 100000, 'date' => '2026-12-06T08:00:00+00:00', 'reason' => '']],
        ]), 'felfedezok.hu');

        $this->assertSame(0, Payment::count());
        $this->assertSame(RegistrationStatus::Lemondva, Registration::firstOrFail()->status);
    }

    public function test_cancelled_order_removes_its_payment(): void
    {
        (new ProductImporter)->import($this->product(), 'felfedezok.hu');
        $importer = new OrderImporter;

        $importer->import($this->order(9001, 'Előleg', 100000), 'felfedezok.hu');
        $importer->import($this->order(9001, 'Előleg', 100000, ['status' => 'cancelled']), 'felfedezok.hu');

        $this->assertSame(0, Payment::count());
        $this->assertSame(RegistrationStatus::Lemondva, Registration::first()->status);
    }

    public function test_non_tour_items_become_shop_orders(): void
    {
        $order = $this->order(9100, '', 12990);
        $order['items'][0]['product_id'] = 999;
        $order['items'][0]['name'] = 'Kajakos szárazzsák 20 l';

        (new OrderImporter)->import($order, 'felfedezok.hu');

        $this->assertSame(0, Registration::count());
        $this->assertSame(1, ShopOrder::count());
        $this->assertEquals(12990, ShopOrder::first()->total);
        $this->assertSame('shop', ShopOrder::first()->kind);
    }

    public function test_participant_row_is_mapped_and_linked(): void
    {
        (new ProductImporter)->import($this->product(), 'felfedezok.hu');
        (new OrderImporter)->import($this->order(9001, 'Előleg', 100000), 'felfedezok.hu');

        $row = [
            'id' => 7136, 'felhasznalo' => 77, 'termekneve' => '2027.04.03-06: Tenger-kóstoló', 'rendelesszam' => 9001,
            'termekszam' => 501, 'email' => 'szucs.zoltan@example.test', 'nev' => 'Szűcs Zoltán', 'uszas' => 'igen',
            'suly' => '77-90', 'magassag' => '182 cm', 'ev' => '19-60', 'voltal' => 'igen', 'gyakorisag' => 'Alkalmi',
            'egyesparos' => 'Páros', 'ajanlo' => 'Barátoktól', 'orvosi_segely' => 'igen', 'veszhelyzeti_nev' => 'Szűcs Zsuzsa',
            'veszhelyzeti_telefon' => '20/2115050', 'egeszseg_reszletek' => 'Béta-blokkolót szed.', 'kitoltve' => '1',
            'szulnev' => '', 'szulhely' => '', 'szulido' => '', 'anyja' => '', 'iskola' => '',
        ];

        $importer = new ParticipantImporter;
        $this->assertSame('created', $importer->import($row));
        $this->assertSame('unchanged', $importer->import($row));

        $participant = Participant::first();
        $this->assertSame('Szűcs Zoltán', $participant->name);
        $this->assertTrue($participant->can_swim);
        $this->assertSame(182, $participant->height_cm);
        $this->assertSame('paros', $participant->boat);
        $this->assertSame('alkalmi', $participant->experience);
        $this->assertSame('+36202115050', $participant->emergency_phone);
        $this->assertTrue($participant->medical_consent);
        $this->assertTrue($participant->form_completed);
        $this->assertSame('Béta-blokkolót szed.', $participant->health_note);
        $this->assertSame(Registration::first()->id, $participant->registration_id);

        // Az iroda mezőjét (szoba) a webshop újabb adata sem írja felül.
        $participant->update(['room' => '2-es szoba']);
        $importer->import(['nev' => 'Szűcs Zoltán Péter'] + $row);
        $this->assertSame('2-es szoba', $participant->fresh()->room);
        $this->assertSame('Szűcs Zoltán Péter', $participant->fresh()->name);
    }

    public function test_signed_webhook_is_accepted_and_bad_signature_rejected(): void
    {
        Queue::fake();
        config(['hid.sites' => array_replace_recursive(config('hid.sites'), ['felfedezok.hu' => ['secret' => 'titok-123']])]);

        $body = json_encode(['site' => 'felfedezok.hu', 'events' => [['event' => 'order', 'id' => 9001, 'at' => now()->toIso8601String()]]]);
        $ts = time();
        $headers = [
            'X-Hid-Site' => 'felfedezok.hu',
            'X-Hid-Timestamp' => (string) $ts,
            'X-Hid-Signature' => Signature::sign('POST', '/api/hid/events', [], $ts, $body, 'titok-123'),
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];

        $this->call('POST', '/api/hid/events', [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertStatus(202);
        $this->assertSame(1, HidEvent::count());

        $headers['X-Hid-Signature'] = str_repeat('0', 64);
        $this->call('POST', '/api/hid/events', [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertStatus(401);
    }
}
