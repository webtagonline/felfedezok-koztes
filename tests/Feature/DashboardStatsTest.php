<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Widgets\RevenueOverviewWidget;
use App\Models\HidEvent;
use App\Models\ShopOrder;
use App\Models\Tour;
use App\Models\User;
use App\Services\Hid\EventProcessor;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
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

        return collect((new ReflectionMethod($widget, 'getStats'))->invoke($widget))
            ->mapWithKeys(fn (Stat $stat) => [(string) $stat->getLabel() => [(string) $stat->getValue(), (string) $stat->getDescription()]])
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
        $this->assertSame([Money::huf(15000), 'tavaly ugyanekkor: nem volt'], $stats['Ehavi értékesítés a boltban (explorersshop.hu)']);
        $this->assertSame('0 hely', $stats['Ehavi eladott túrahelyek'][0]);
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
