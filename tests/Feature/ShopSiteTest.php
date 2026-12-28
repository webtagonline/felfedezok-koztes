<?php

namespace Tests\Feature;

use App\Models\HidEvent;
use App\Models\Pass;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Registration;
use App\Models\ShopOrder;
use App\Models\Tour;
use App\Services\Hid\OrderImporter;
use App\Services\Hid\Signature;
use App\Support\HidSites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * A bolt (explorersshop.hu) bekötése: a rendelései bolti vásárlásként kerülnek a vendéghez (e-mail-cím szerint),
 * túra, jelentkezés és befizetés nem lesz belőlük; a termékmentéseiről (készletimport) nem kérünk értesítést.
 */
class ShopSiteTest extends TestCase
{
    use RefreshDatabase;

    private const SHOP = 'explorersshop.hu';

    private function order(int $id, array $items, array $overrides = []): array
    {
        return array_merge([
            'id' => $id,
            'number' => (string) $id,
            'status' => 'completed',
            'currency' => 'HUF',
            'total' => array_sum(array_column($items, 'total')),
            'total_refunded' => 0,
            'payment_method' => 'barion',
            'payment_method_title' => 'Bankkártyás fizetés',
            'customer_id' => 0,
            'customer_note' => '',
            'date_created' => '2026-12-10T11:00:00+00:00',
            'date_paid' => '2026-12-10T11:02:00+00:00',
            'billing' => ['first_name' => 'Vera', 'last_name' => 'Vevő', 'email' => 'Vevo@Example.test', 'phone' => '06 30 111 2233'],
            'coupons' => [],
            'items' => $items,
            'refunds' => [],
            'invoice_meta' => [],
        ], $overrides);
    }

    private function item(int $id, string $name, int $total): array
    {
        return ['id' => $id, 'product_id' => 800 + $id, 'variation_id' => 0, 'name' => $name, 'quantity' => 1,
            'subtotal' => $total, 'total' => $total, 'total_tax' => 0, 'attributes' => []];
    }

    private function notify(string $site, string $secret, array $events): TestResponse
    {
        $body = json_encode(['site' => $site, 'events' => array_map(fn ($e) => $e + ['at' => now()->toIso8601String()], $events)]);
        $ts = time();

        return $this->call('POST', '/api/hid/events', [], [], [], $this->transformHeadersToServerVars([
            'X-Hid-Site' => $site,
            'X-Hid-Timestamp' => (string) $ts,
            'X-Hid-Signature' => Signature::sign('POST', '/api/hid/events', [], $ts, $body, $secret),
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ]), $body);
    }

    public function test_shop_order_is_a_shop_purchase_of_the_guest_known_by_email(): void
    {
        // A vendég a túrás oldalról már ismert: ugyanazzal az e-mail-címmel a bolti vásárlása is hozzá kerül.
        $guest = Person::create(['email' => 'vevo@example.test', 'last_name' => 'Vevő', 'first_name' => 'Vera']);
        $order = $this->order(501, [
            $this->item(1, 'Hiko evezőskabát – M', 29990),
            // A boltban a dátummal kezdődő név vagy a „bérlet” szó is csak termék: nem lesz belőle túra, jelentkezés vagy bérlet.
            $this->item(2, '2027.03.01: 5 alkalmas medencés bérlet', 15990),
        ]);

        $stats = (new OrderImporter)->import($order, self::SHOP);

        $this->assertSame(1, $stats['shop']);
        $this->assertSame(0, $stats['registrations'] + $stats['payments'] + $stats['passes']);
        $this->assertSame(1, Person::count());
        $this->assertSame(0, Tour::count() + Registration::count() + Payment::count() + Pass::count());

        $shopOrder = ShopOrder::firstOrFail();
        $this->assertSame(self::SHOP, $shopOrder->source_site);
        $this->assertSame('shop', $shopOrder->kind);
        $this->assertSame($guest->id, $shopOrder->person_id);
        $this->assertEquals(45980, (float) $shopOrder->total);
        $this->assertEquals(45980, (float) $shopOrder->shop_total);
        $this->assertCount(2, $shopOrder->items);

        // Újraolvasva nem duplikál; a túrás oldal azonos számú rendelése külön rendelés marad.
        (new OrderImporter)->import($order, self::SHOP);
        (new OrderImporter)->import($this->order(501, [$this->item(3, 'Vízálló zsák', 7900)]), 'felfedezok.hu');
        $this->assertSame(2, ShopOrder::count());
        $this->assertSame(1, ShopOrder::where('source_site', self::SHOP)->count());
        $this->assertSame(1, Person::count());
    }

    public function test_shop_is_asked_only_about_orders_and_newsletter(): void
    {
        Queue::fake();
        config(['hid.sites' => array_replace_recursive(config('hid.sites'), [
            self::SHOP => ['secret' => 'bolt-titok'],
            'felfedezok.hu' => ['secret' => 'tura-titok'],
        ])]);

        $this->assertSame(['order', 'subscriber', 'campaign'], HidSites::accepts(self::SHOP));
        $this->assertContains('product', HidSites::accepts('felfedezok.hu'));
        $this->assertContains('product', HidSites::accepts('explorerskayaking.com'));

        // A bolt készletimportja termékek ezreit menti: ezeket el sem tesszük, a rendelést igen.
        $this->notify(self::SHOP, 'bolt-titok', [
            ['event' => 'product', 'id' => 5], ['event' => 'participants_of_order', 'id' => 7], ['event' => 'order', 'id' => 7],
        ])->assertStatus(202)->assertJson(['received' => 1, 'accepts' => ['order', 'subscriber', 'campaign']]);
        $this->assertSame(['order'], HidEvent::where('source_site', self::SHOP)->pluck('event')->all());

        // Csak termékmentés: semmi nem kerül sorba. A kapcsolatteszt (ping) válasza is megmondja, mit kérünk.
        $this->notify(self::SHOP, 'bolt-titok', [['event' => 'product', 'id' => 6]])->assertStatus(202)->assertJson(['received' => 0]);
        $this->notify(self::SHOP, 'bolt-titok', [['event' => 'ping', 'id' => 0]])->assertStatus(202)
            ->assertJson(['received' => 0, 'accepts' => ['order', 'subscriber', 'campaign']]);
        $this->assertSame(1, HidEvent::count());

        // A túrás oldaltól minden kell, a termékmentés is.
        $this->notify('felfedezok.hu', 'tura-titok', [['event' => 'product', 'id' => 5]])->assertStatus(202)->assertJsonPath('accepts.0', 'product');
        $this->assertSame(2, HidEvent::count());
    }
}
