<?php

namespace Tests\Feature;

use App\Enums\EntitlementStatus;
use App\Enums\UserRole;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\RelationManagers\EntitlementsRelationManager;
use App\Models\Pass;
use App\Models\PassEntitlement;
use App\Models\Person;
use App\Models\Registration;
use App\Models\ShopOrder;
use App\Models\User;
use App\Services\Hid\OrderImporter;
use App\Services\Hid\ProductImporter;
use App\Support\RowTone;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A webshopban vett ajándékutalvány és bérlet kuponjai (a Smart Coupons generálja őket) a vevő „Bérletek és
 * utalványok” fülére kerülnek, és látszik, beváltották-e. Az adatok alakja a felfedezok-hid bővítmény 1.2.0-s válasza.
 */
class VoucherTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'felfedezok.hu';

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
            'date_created' => '2026-12-23T09:55:00+00:00',
            'date_paid' => '2026-12-23T09:57:00+00:00',
            'billing' => ['first_name' => 'Anna', 'last_name' => 'Utalvány', 'email' => 'utalvany.anna@example.test', 'phone' => '06 30 111 2233'],
            'coupons' => [],
            'used_coupons' => [],
            'generated_coupons' => [],
            'items' => $items,
            'refunds' => [],
            'invoice_meta' => [],
        ], $overrides);
    }

    private function item(int $id, string $name, int $quantity, int $total, array $extra = []): array
    {
        return $extra + ['id' => $id, 'product_id' => 700 + $id, 'variation_id' => 0, 'name' => $name, 'quantity' => $quantity,
            'subtotal' => $total, 'total' => $total, 'total_tax' => 0, 'attributes' => []];
    }

    /** A kupon állapota, ahogy a bővítmény küldi. */
    private function coupon(string $code, array $overrides = []): array
    {
        return $overrides + ['code' => $code, 'exists' => true, 'discount_type' => 'fixed_cart', 'balance' => 10000.0,
            'usage_limit' => 1, 'usage_count' => 0, 'date_expires' => '2027-12-23T11:57:33+00:00', 'amount' => 10000.0,
            'email' => 'utalvany.anna@example.test'];
    }

    private function voucherOrder(int $id, array $coupons, array $overrides = []): array
    {
        return $this->order($id, [$this->item($id * 10, '2027. Ajándékutalvány tetszőleges értékben – 10000 Ft', count($coupons), 10000 * count($coupons))],
            ['generated_coupons' => $coupons] + $overrides);
    }

    private function tourOrder(int $id, array $overrides = []): array
    {
        return $this->order($id, [$this->item($id * 10, 'Tenger-kóstoló', 1, 37000, ['product_id' => 501, 'variation_id' => 603,
            'subtotal' => 47000, 'attributes' => ['Ezek a fizetési opciók, amik közül választhatsz' => 'Teljes túradíj']])],
            ['status' => 'processing', 'date_created' => '2027-01-05T10:00:00+00:00', 'date_paid' => '2027-01-05T10:01:00+00:00',
                'billing' => ['first_name' => 'Béla', 'last_name' => 'Megajándékozott', 'email' => 'bela@example.test', 'phone' => '']] + $overrides);
    }

    private function tourProduct(): void
    {
        (new ProductImporter)->import([
            'id' => 501, 'name' => '2027.04.03-06: Tenger-kóstoló', 'status' => 'publish', 'type' => 'variable',
            'permalink' => 'https://felfedezok.hu/krk/', 'price' => '47000', 'regular_price' => '',
            'categories' => [['id' => 1, 'name' => 'Tengeri kajak túrák', 'slug' => 'tengeri-kajak-turak', 'parent' => 0]],
            'date_modified' => '2026-12-01T10:00:00+00:00',
            'variations' => [['id' => 603, 'label' => 'Ezek a fizetési opciók: Teljes túradíj', 'price' => '47000', 'regular_price' => '47000']],
        ], self::SITE);
    }

    public function test_bought_voucher_appears_on_the_buyer_and_is_marked_when_redeemed(): void
    {
        $this->tourProduct();
        $importer = new OrderImporter;
        $voucherOrder = $this->voucherOrder(9300, [
            $this->coupon('AJANDEK-AAA111'),
            $this->coupon('ajandek-bbb222', ['email' => 'Kedves.Barat@Example.test']),
        ]);

        $stats = $importer->import($voucherOrder, self::SITE);

        $this->assertSame(2, $stats['vouchers']);
        $this->assertSame(0, Registration::count());
        $anna = Person::where('email', 'utalvany.anna@example.test')->firstOrFail();
        $first = PassEntitlement::where('coupon_code', 'ajandek-aaa111')->firstOrFail();
        $second = PassEntitlement::where('coupon_code', 'ajandek-bbb222')->firstOrFail();
        $this->assertSame($anna->id, $first->person_id);
        $this->assertSame('2027. Ajándékutalvány tetszőleges értékben – 10000 Ft', $first->title());
        $this->assertSame(10000, $first->value_huf);
        $this->assertSame(EntitlementStatus::Szabad, $first->status);
        $this->assertSame('2027-12-23', $first->expires_at->toDateString());
        $this->assertSame(9300, $first->woo_order_id);
        $this->assertNull($first->pass_id);
        // A címzett csak akkor kerül rá, ha nem maga a vevő.
        $this->assertNull($first->recipient_email);
        $this->assertSame('kedves.barat@example.test', $second->recipient_email);

        // Újraolvasva nem duplikál, és amit az iroda közben átírt (név, kihez tartozik), megmarad.
        $friend = Person::create(['email' => 'kedves.barat@example.test', 'last_name' => 'Kedves', 'first_name' => 'Barát']);
        $second->update(['person_id' => $friend->id, 'label' => 'Karácsonyi ajándék']);
        $importer->import($voucherOrder, self::SITE);
        $this->assertSame(2, PassEntitlement::count());
        $this->assertSame($friend->id, $second->fresh()->person_id);
        $this->assertSame('Karácsonyi ajándék', $second->fresh()->title());

        // Valaki más beváltja egy túrára: az utalvány beváltott lesz, a rendeléssel és a jelentkezéssel együtt.
        $redeeming = $this->tourOrder(9301, ['coupons' => ['ajandek-aaa111'],
            'used_coupons' => [$this->coupon('ajandek-aaa111', ['usage_count' => 1])]]);
        $importer->import($redeeming, self::SITE);

        $first->refresh();
        $registration = Registration::firstOrFail();
        $this->assertSame(EntitlementStatus::Felhasznalt, $first->status);
        $this->assertSame(9301, $first->used_order_id);
        $this->assertSame($registration->id, $first->used_registration_id);
        $this->assertSame('2027-01-05', $first->used_at->toDateString());
        $this->assertSame(EntitlementStatus::Szabad, $second->fresh()->status);
        $this->assertSame(RowTone::MUTED, RowTone::entitlement($first));
        $this->assertSame(RowTone::OK, RowTone::entitlement($second->fresh()));

        // A beváltó rendelést lemondják: az utalvány újra beváltható.
        $importer->import(['status' => 'cancelled'] + $redeeming, self::SITE);
        $first->refresh();
        $this->assertSame(EntitlementStatus::Szabad, $first->status);
        $this->assertNull($first->used_order_id);
        $this->assertNull($first->used_at);
        $this->assertNull($first->used_registration_id);
    }

    public function test_earlier_redemption_is_found_when_an_old_voucher_order_is_read_again(): void
    {
        $this->tourProduct();
        $importer = new OrderImporter;

        // A beváltó rendelés már korábban átjött (a régi bővítménnyel, a kupon állapota nélkül).
        $redeeming = $this->tourOrder(9311, ['coupons' => ['REGI-KOD-1']]);
        unset($redeeming['used_coupons'], $redeeming['generated_coupons']);
        $importer->import($redeeming, self::SITE);

        $importer->import($this->voucherOrder(9310, [
            $this->coupon('regi-kod-1', ['usage_count' => 1]),
            // Elérte a korlátját, de beváltó rendelés nem ismert: beváltott, részletek nélkül.
            $this->coupon('regi-kod-2', ['usage_count' => 1]),
            // A webshopban már nincs meg: nem váltható be.
            ['code' => 'regi-kod-3', 'exists' => false, 'amount' => 10000.0, 'email' => ''],
            // Egyenleg, amelyen még van pénz, többször használható: beváltható marad.
            $this->coupon('regi-kod-4', ['discount_type' => 'smart_coupon', 'balance' => 2500.0, 'usage_limit' => 0, 'usage_count' => 3]),
        ], ['date_created' => '2026-01-10T09:00:00+00:00', 'date_paid' => '2026-01-10T09:01:00+00:00']), self::SITE);

        $used = PassEntitlement::where('coupon_code', 'regi-kod-1')->firstOrFail();
        $this->assertSame(EntitlementStatus::Felhasznalt, $used->status);
        $this->assertSame(9311, $used->used_order_id);
        $this->assertSame(Registration::firstOrFail()->id, $used->used_registration_id);
        $this->assertSame('Megajándékozott', $used->usedOrder()->person->last_name);

        $unknown = PassEntitlement::where('coupon_code', 'regi-kod-2')->firstOrFail();
        $this->assertSame(EntitlementStatus::Felhasznalt, $unknown->status);
        $this->assertNull($unknown->used_order_id);
        $this->assertSame(EntitlementStatus::Lejart, PassEntitlement::where('coupon_code', 'regi-kod-3')->firstOrFail()->status);
        $this->assertSame(EntitlementStatus::Szabad, PassEntitlement::where('coupon_code', 'regi-kod-4')->firstOrFail()->status);
    }

    public function test_unused_voucher_past_its_expiry_shows_as_expired(): void
    {
        $person = Person::create(['email' => 'lejart@example.test', 'last_name' => 'Lejárt', 'first_name' => 'Lili']);
        $expired = $person->entitlements()->create(['coupon_code' => 'lejart-1', 'status' => EntitlementStatus::Szabad, 'expires_at' => today()->subDay()]);
        $valid = $person->entitlements()->create(['coupon_code' => 'ervenyes-1', 'status' => EntitlementStatus::Szabad, 'expires_at' => today()]);

        $this->assertSame(EntitlementStatus::Lejart, $expired->displayStatus());
        $this->assertSame(RowTone::ALERT, RowTone::entitlement($expired));
        $this->assertSame(EntitlementStatus::Szabad, $valid->displayStatus());
    }

    public function test_pass_order_links_its_generated_coupons_to_the_pass(): void
    {
        $order = $this->order(9320, [$this->item(93200, '5 alkalmas medencés bérlet', 1, 40000)], ['generated_coupons' => [
            $this->coupon('berlet-1', ['amount' => 8000.0, 'balance' => 8000.0]),
            $this->coupon('berlet-2', ['amount' => 8000.0, 'balance' => 8000.0]),
        ]]);

        $stats = (new OrderImporter)->import($order, self::SITE);

        $pass = Pass::firstOrFail();
        $this->assertSame(1, $stats['passes']);
        $this->assertSame(2, $stats['vouchers']);
        $this->assertSame(2, $pass->entitlements()->count());
        $this->assertSame(2, $pass->remainingSessions());
        $this->assertSame('5 alkalmas medencés bérlet', PassEntitlement::firstOrFail()->title());
        $this->assertNull(PassEntitlement::firstOrFail()->label);
    }

    public function test_guest_page_tab_shows_where_the_voucher_came_from_and_whether_it_was_redeemed(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $office = User::where('role', UserRole::Iroda)->firstOrFail();
        $office->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($office->refresh());

        $this->tourProduct();
        $importer = new OrderImporter;
        $importer->import($this->voucherOrder(9300, [$this->coupon('ajandek-aaa111'), $this->coupon('ajandek-bbb222', ['email' => 'kedves.barat@example.test'])]), self::SITE);
        $importer->import($this->tourOrder(9301, ['coupons' => ['ajandek-aaa111']]), self::SITE);
        $anna = Person::where('email', 'utalvany.anna@example.test')->firstOrFail();

        Livewire::test(EntitlementsRelationManager::class, ['ownerRecord' => $anna, 'pageClass' => EditPerson::class])
            ->assertSuccessful()
            ->assertCanSeeTableRecords(PassEntitlement::where('person_id', $anna->id)->get())
            ->assertSee('2027. Ajándékutalvány tetszőleges értékben – 10000 Ft')
            ->assertSee('vásárolva: 2026.12.23. · #9300')
            ->assertSee('címzett: kedves.barat@example.test')
            ->assertSee('Beváltva')
            ->assertSee('2027.01.05.')
            ->assertSee('#9301 · Tenger-kóstoló · beváltotta: Megajándékozott Béla')
            ->assertSee('Beváltható')
            ->assertSee('még nem')
            ->assertSee('fz-row-ok')
            ->assertSee('fz-row-muted');
    }

    public function test_old_vouchers_are_taken_over_once_the_site_plugin_supports_it(): void
    {
        config(['hid.sites' => array_replace_recursive(config('hid.sites'), [self::SITE => ['url' => 'https://hu.test', 'secret' => 'titok-hu']])]);
        $plugin = '1.1.0';
        $asked = 0;
        Http::preventStrayRequests();
        Http::fake(['hu.test/*' => function (Request $request) use (&$plugin, &$asked) {
            $url = $request->url();

            return Http::response(match (true) {
                str_contains($url, '/status') => ['site' => self::SITE, 'plugin' => $plugin],
                str_contains($url, '/coupon-orders') => ['ids' => [9300], 'total' => 1] + ['n' => ++$asked],
                str_contains($url, '/orders') && str_contains($url, 'ids=9300') => ['data' => [$this->voucherOrder(9300, [$this->coupon('ajandek-aaa111')])], 'page' => 1, 'total_pages' => 1],
                default => ['data' => [], 'page' => 1, 'total_pages' => 1],
            });
        }]);

        // Régi bővítménnyel nem történik semmi, és később újrapróbálja.
        $this->artisan('hid:sync', ['site' => self::SITE])->assertSuccessful();
        $this->assertSame(0, PassEntitlement::count());
        $this->assertNull(Settings::get('utalvany_atvetel.'.self::SITE));

        $plugin = '1.2.0';
        $this->artisan('hid:sync', ['site' => self::SITE])->assertSuccessful();
        $this->assertSame(1, PassEntitlement::count());
        $this->assertSame(1, ShopOrder::where('woo_order_id', 9300)->count());
        $this->assertNotNull(Settings::get('utalvany_atvetel.'.self::SITE));

        // Csak egyszer fut le magától; kérésre újra.
        $this->artisan('hid:sync', ['site' => self::SITE])->assertSuccessful();
        $this->assertSame(1, $asked);
        $this->artisan('hid:sync', ['site' => self::SITE, '--utalvanyok' => true])->assertSuccessful();
        $this->assertSame(2, $asked);
    }
}
