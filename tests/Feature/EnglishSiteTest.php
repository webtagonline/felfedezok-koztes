<?php

namespace Tests\Feature;

use App\Enums\PaymentType;
use App\Enums\TaskStatus;
use App\Models\Payment;
use App\Models\Registration;
use App\Models\SeatHold;
use App\Models\ShopOrder;
use App\Models\Task;
use App\Models\Tour;
use App\Models\TourPublication;
use App\Services\Hid\OrderImporter;
use App\Services\Hid\ProductImporter;
use App\Services\Hid\SeatService;
use App\Services\Hid\Signature;
use App\Services\Hid\StockPusher;
use App\Services\Hid\SyncService;
use App\Services\Hid\TourPublisher;
use App\Services\Translation\OpenAiTranslator;
use App\Services\Translation\TranslationCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/**
 * Angol oldal (explorerskayaking.com) és közös helykezelés: a felfedezok-hid bővítmény 1.1 kéréseinek és válaszainak alakjával.
 * A webshopok és az OpenAI válaszai hamisítottak; valódi kérés nem megy ki (preventStrayRequests).
 */
class EnglishSiteTest extends TestCase
{
    use RefreshDatabase;

    private const HU = 'felfedezok.hu';

    private const EN = 'explorerskayaking.com';

    private const EN_EDIT = 'https://en.test/wp-admin/post.php?post=9001&action=edit';

    /** A magyar webshop terméke, ahogy a /products/{id}/full visszaadja (a tesztek közben változtatható). */
    private array $source = [];

    /** A társoldal termékei a GET /products válaszában. */
    private array $remote = [];

    /** Az OpenAI válasza: [HTTP-kód, törzs]. */
    private array $openAi = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['hid.sites' => array_replace_recursive(config('hid.sites'), [
            self::HU => ['url' => 'https://hu.test', 'secret' => 'titok-hu', 'translate_to' => self::EN, 'push_stock' => false],
            self::EN => ['url' => 'https://en.test', 'secret' => 'titok-en', 'push_stock' => false],
        ])]);
        config([
            'hid.translation.api_key' => 'sk-teszt',
            'hid.translation.base_url' => 'https://api.openai.test/v1',
            'hid.translation.model' => 'teszt-modell',
            'felfedezok.tartalek_arfolyam' => ['EUR' => 400, 'GBP' => 470],
        ]);

        $this->source = $this->product();
        $this->openAi = [200, $this->translation()];

        Http::preventStrayRequests();
        Http::fake([
            'hu.test/wp-json/felfedezok-hid/v1/products/501/full*' => fn () => Http::response($this->source),
            'hu.test/*' => fn () => Http::response(['ok' => true, 'items' => []]),
            'en.test/wp-json/felfedezok-hid/v1/products*' => fn (Request $request) => $request->method() === 'GET'
                ? Http::response(['data' => $this->remote, 'page' => 1, 'total_pages' => 1])
                : Http::response(['id' => 9001, 'status' => 'draft', 'edit_url' => self::EN_EDIT, 'view_url' => 'https://en.test/?p=9001']),
            'en.test/*' => fn () => Http::response(['ok' => true, 'items' => []]),
            'api.openai.test/*' => fn () => Http::response($this->openAi[1], $this->openAi[0]),
        ]);
    }

    /* ---------- Segédek ---------- */

    private function product(array $overrides = []): array
    {
        return array_merge([
            'id' => 501,
            'name' => '2027.04.03-06: Tenger-kóstoló a Krk-szigeten',
            'status' => 'publish',
            'type' => 'variable',
            'permalink' => 'https://hu.test/krk/',
            'edit_url' => 'https://hu.test/wp-admin/post.php?post=501&action=edit',
            'price' => '150000',
            'regular_price' => '',
            'categories' => [['id' => 1, 'name' => 'Tengeri kajak túrák', 'slug' => 'tengeri-kajak-turak', 'parent' => 0]],
            'date_modified' => '2026-12-01T10:00:00+00:00',
            'short_description' => '<p>Négy nap a tengeren.</p>',
            'description' => '<p>A túra díja 150000 Ft, az előleg 50000 Ft.</p>',
            'seo' => ['title' => '', 'description' => ''],
            'text_hash' => 'szoveg-1',
            'content_hash' => 'tartalom-1',
            'attributes' => [[
                'key' => 'fizetesi-opciok',
                'name' => 'Fizetési opciók',
                'options' => [
                    ['key' => 'eloleg', 'label' => 'Előleg'],
                    ['key' => '2-reszlet', 'label' => '2. részlet'],
                    ['key' => 'teljes-turadij', 'label' => 'Teljes túradíj'],
                ],
            ]],
            'variations' => [
                ['id' => 601, 'status' => 'publish', 'label' => 'Fizetési opciók: Előleg', 'price' => '50000', 'regular_price' => '50000', 'attributes' => ['fizetesi-opciok' => 'eloleg']],
                ['id' => 602, 'status' => 'publish', 'label' => 'Fizetési opciók: 2. részlet', 'price' => '100000', 'regular_price' => '100000', 'attributes' => ['fizetesi-opciok' => '2-reszlet']],
                ['id' => 603, 'status' => 'publish', 'label' => 'Fizetési opciók: Teljes túradíj', 'price' => '150000', 'regular_price' => '150000', 'attributes' => ['fizetesi-opciok' => 'teljes-turadij']],
            ],
            'images' => [
                ['id' => 71, 'url' => 'https://hu.test/kep1.jpg', 'alt' => 'Kajakok a parton', 'featured' => true],
                ['id' => 72, 'url' => 'https://hu.test/kep2.jpg', 'alt' => '', 'featured' => false],
            ],
        ], $overrides);
    }

    /** Az OpenAI Responses API válasza a lefordított mezőkkel. Az előleg összege szándékosan más (50000 → 55000). */
    private function translation(array $overrides = []): array
    {
        $data = array_merge([
            'title' => 'Sea kayaking taster on Krk island',
            'slug' => 'Sea Kayaking Taster on Krk Island',
            'short_description' => '<p>Four days at sea.</p>',
            'description' => '<p>The tour costs HUF 150,000, the deposit is HUF 55,000.</p>',
            'seo_title' => '',
            'seo_description' => 'Four days of sea kayaking around Krk.',
            'labels' => [
                ['id' => 'a0', 'label' => 'Payment options'],
                ['id' => 'a0o0', 'label' => 'Deposit'],
                ['id' => 'a0o1', 'label' => '2nd instalment'],
                ['id' => 'a0o2', 'label' => 'Full tour fee'],
            ],
            'image_alts' => [['id' => '71', 'alt' => 'Kayaks on the beach']],
        ], $overrides);

        return ['status' => 'completed', 'output' => [
            ['type' => 'reasoning', 'summary' => []],
            ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($data)]]],
        ]];
    }

    private function order(int $id, string $option, float $total, array $overrides = [], array $item = []): array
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
            'customer_id' => 0,
            'customer_note' => '',
            'date_created' => '2026-12-05T08:00:00+00:00',
            'date_paid' => '2026-12-05T08:01:00+00:00',
            'billing' => ['first_name' => 'Zoltán', 'last_name' => 'Szűcs', 'email' => 'zoltan@example.test', 'phone' => '06 30 123 4567'],
            'coupons' => [],
            'items' => [array_merge([
                'id' => $id * 10, 'product_id' => 501, 'variation_id' => 601, 'name' => 'Tenger-kóstoló a Krk-szigeten', 'quantity' => 1,
                'subtotal' => $total, 'total' => $total, 'total_tax' => 0,
                'attributes' => ['Fizetési opciók' => $option],
            ], $item)],
            'refunds' => [],
            'invoice_meta' => [],
        ], $overrides);
    }

    private function billing(string $name): array
    {
        return ['first_name' => $name, 'last_name' => 'Teszt', 'email' => strtolower($name).'@example.test', 'phone' => ''];
    }

    /** A magyar termékből készült túra a megadott maximális létszámmal. */
    private function tour(?int $capacity = 3): Tour
    {
        $tour = (new ProductImporter)->import($this->product(), self::HU);
        $tour->forceFill(['capacity_max' => $capacity])->save();

        return $tour->fresh();
    }

    /** A túra már fent van az angol oldalon (9001-es termék). */
    private function publication(Tour $tour, array $attributes = []): TourPublication
    {
        return TourPublication::create(array_merge([
            'tour_id' => $tour->id, 'source_site' => self::HU, 'source_product_id' => 501, 'target_site' => self::EN,
            'remote_product_id' => 9001, 'status' => TourPublication::KESZ, 'remote_status' => 'draft', 'edit_url' => self::EN_EDIT,
        ], $attributes));
    }

    /** Aláírt kérés, ahogy a bővítmény küldi. */
    private function signed(string $site, string $path, array $payload, ?string $signedPath = null): TestResponse
    {
        $body = json_encode($payload);
        $timestamp = time();
        $headers = [
            'X-Hid-Site' => $site,
            'X-Hid-Timestamp' => (string) $timestamp,
            'X-Hid-Signature' => Signature::sign('POST', $signedPath ?? $path, [], $timestamp, $body, config('hid.sites')[$site]['secret'] ?? 'ismeretlen'),
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];

        return $this->call('POST', $path, [], [], [], $this->transformHeadersToServerVars($headers), $body);
    }

    /** A kiment kérések törzse (JSON), amelyeknek az URL-je tartalmazza a megadott részt. */
    private function sent(string $needle, string $method = 'POST'): Collection
    {
        return Http::recorded(fn (Request $request) => $request->method() === $method && str_contains($request->url(), $needle))
            ->map(fn (array $pair) => json_decode($pair[0]->body(), true))
            ->values();
    }

    /* ---------- Közös helykezelés ---------- */

    public function test_checkout_takes_seats_from_the_shared_pool(): void
    {
        $tour = $this->tour(3);
        $seats = new SeatService;
        (new OrderImporter)->import($this->order(100, 'Előleg', 50000), self::HU);
        $this->assertSame(2, $seats->free($tour));

        // 3 főt kér, 2 hely van: nem engedi, és nem zárol semmit.
        $this->signed(self::HU, '/api/hid/seats/hold', ['session' => 's1', 'items' => [['product_id' => 501, 'quantity' => 3, 'label' => 'Előleg']]])
            ->assertOk()->assertJsonPath('ok', false)->assertJsonPath('items.0.free', 2)->assertJsonPath('items.0.requested', 3);
        $this->assertSame(0, SeatHold::count());

        // 2 főt kér: megkapja, a helyek a fizetés idejére zárolva.
        $hold = $this->signed(self::HU, '/api/hid/seats/hold', ['session' => 's1', 'items' => [['product_id' => 501, 'quantity' => 2, 'label' => 'Előleg']]])
            ->assertOk()->assertJsonPath('ok', true)->json();
        $this->assertSame(40, strlen($hold['token']));
        $this->assertNotNull($hold['expires_at']);
        $this->assertSame(0, $seats->free($tour));

        // Az angol oldal ugyanabból a keretből kér: ott sincs már hely.
        $this->publication($tour);
        $this->signed(self::EN, '/api/hid/seats/hold', ['session' => 'e1', 'items' => [['product_id' => 9001, 'quantity' => 1, 'payment_type' => 'eloleg']]])
            ->assertOk()->assertJsonPath('ok', false)->assertJsonPath('items.0.free', 0);

        // A 2. részlet nem foglal új helyet: betelt túrán is fizethető.
        $this->signed(self::HU, '/api/hid/seats/hold', ['session' => 's9', 'items' => [['product_id' => 501, 'quantity' => 1, 'label' => '2. részlet']]])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('token', null);

        // Nem túra (felszerelés): a köztes rendszer nem szól bele.
        $this->signed(self::HU, '/api/hid/seats/hold', ['session' => 's9', 'items' => [['product_id' => 777, 'quantity' => 5, 'name' => 'Szárazzsák']]])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('token', null);

        // A meghiúsult rendelés zárolása feloldható.
        $this->signed(self::HU, '/api/hid/seats/release', ['token' => $hold['token']])->assertOk()->assertJsonPath('released', 1);
        $this->assertSame(2, $seats->free($tour));

        // Ugyanaz a kosár újra próbálkozik: a korábbi zárolása nem halmozódik.
        $this->signed(self::EN, '/api/hid/seats/hold', ['session' => 'e2', 'items' => [['product_id' => 9001, 'quantity' => 1, 'payment_type' => 'teljes']]])->assertJsonPath('ok', true);
        $this->signed(self::EN, '/api/hid/seats/hold', ['session' => 'e2', 'items' => [['product_id' => 9001, 'quantity' => 2, 'payment_type' => 'teljes']]])->assertJsonPath('ok', true);
        $this->assertSame(1, SeatHold::where('session', 'e2')->count());
        $this->assertSame(0, $seats->free($tour));

        // A lejárt zárolás nem számít.
        SeatHold::query()->update(['expires_at' => now()->subMinute()]);
        $this->assertSame(2, $seats->free($tour));

        // Maximális létszám nélkül a köztes rendszer nem korlátoz (a webshop saját készlete dönt).
        $tour->forceFill(['capacity_max' => null])->save();
        $this->signed(self::HU, '/api/hid/seats/hold', ['session' => 's3', 'items' => [['product_id' => 501, 'quantity' => 50, 'label' => 'Előleg']]])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('token', null)->assertJsonPath('items.0.managed', false);
    }

    public function test_signature_is_bound_to_the_endpoint(): void
    {
        $this->tour();

        // Az értesítés végpontjára aláírt kérés nem játszható át a helyfoglalásra.
        $this->signed(self::HU, '/api/hid/seats/hold', ['items' => [['product_id' => 501, 'quantity' => 1]]], '/api/hid/events')->assertStatus(401);
        $this->signed('ismeretlen.hu', '/api/hid/seats/hold', [], '/api/hid/seats/hold')->assertStatus(403);
        $this->assertSame(0, SeatHold::count());
    }

    public function test_paid_order_settles_the_hold_and_overbooking_creates_a_task(): void
    {
        $tour = $this->tour(1);
        $seats = new SeatService;
        $importer = new OrderImporter;

        $hold = $seats->hold(self::HU, 'kosar', [['product_id' => 501, 'quantity' => 1, 'label' => 'Előleg']]);
        $this->assertTrue($hold['ok']);

        // Fizetésre váró (még nem fizetett) rendelés: a zárolás megmarad, a rendelés számával.
        $importer->import($this->order(400, 'Előleg', 50000, ['status' => 'pending', 'date_paid' => null, 'hid_hold' => $hold['token']]), self::HU);
        $this->assertSame(400, (int) SeatHold::sole()->woo_order_id);
        $this->assertSame(0, Registration::count());
        $this->assertSame(0, $seats->free($tour));

        // Kifizették: a zárolásból jelentkezés lett, a készlet újra kimegy a webshopoknak.
        $tour->forceFill(['stock_pushed' => 0])->save();
        $importer->import($this->order(400, 'Előleg', 50000, ['hid_hold' => $hold['token']]), self::HU);
        $this->assertSame(0, SeatHold::count());
        $this->assertSame(1, Registration::count());
        $this->assertSame(0, $seats->free($tour));
        $this->assertNull($tour->fresh()->stock_pushed);
        $this->assertSame(0, Task::count());

        // Ellenőrzés nélkül átengedett rendelés (kapcsolati hiba) a betelt túrára: teendő az irodának, de csak egy.
        $extra = $this->order(401, 'Előleg', 50000, ['billing' => $this->billing('Anna'), 'hid_unchecked' => true]);
        $importer->import($extra, self::HU);
        $importer->import($extra, self::HU);
        $task = Task::sole();
        $this->assertStringStartsWith('Túlfoglalás: 2 fő', $task->title);
        $this->assertSame(TaskStatus::Nyitott, $task->status);
        $this->assertSame($tour->id, (int) $task->taskable_id);
    }

    public function test_free_seats_are_pushed_to_the_webshops_only_when_enabled_and_changed(): void
    {
        $tour = $this->tour(3);
        $this->publication($tour);
        (new OrderImporter)->import($this->order(100, 'Előleg', 50000), self::HU);

        // Kikapcsolva (alapállapot) semmi nem megy ki.
        $this->assertSame([], (new StockPusher)->run());
        $this->assertCount(0, $this->sent('/stock'));

        config(['hid.sites' => array_replace_recursive(config('hid.sites'), [self::HU => ['push_stock' => true], self::EN => ['push_stock' => true]])]);

        $result = (new StockPusher)->run();
        $this->assertSame(['sent' => 1, 'failed' => 0], $result[self::HU]);
        $this->assertSame(['sent' => 1, 'failed' => 0], $result[self::EN]);

        // A magyar oldalon a 2. részlet változata kimarad (betelt túrán is fizethető marad); az angol oldal maga tudja.
        $this->assertSame([['product_id' => 501, 'stock' => 2, 'skip_variations' => [602]]], $this->sent('hu.test/wp-json/felfedezok-hid/v1/stock')[0]['items']);
        $this->assertSame([['product_id' => 9001, 'stock' => 2, 'skip_variations' => []]], $this->sent('en.test/wp-json/felfedezok-hid/v1/stock')[0]['items']);
        $this->assertSame(2, (int) $tour->fresh()->stock_pushed);

        // Változatlan szám nem megy ki újra.
        (new StockPusher)->run();
        $this->assertCount(2, $this->sent('/stock'));

        // Új jelentkezés után a csökkent szám megy ki mindkét oldalra.
        (new OrderImporter)->import($this->order(101, 'Teljes túradíj', 150000, ['billing' => $this->billing('Anna')], ['variation_id' => 603]), self::HU);
        (new StockPusher)->run();
        $this->assertCount(4, $this->sent('/stock'));
        $this->assertSame(1, $this->sent('en.test/wp-json/felfedezok-hid/v1/stock')[1]['items'][0]['stock']);

        // Maximális létszám nélküli túra készletéhez a köztes rendszer nem nyúl.
        $tour->forceFill(['capacity_max' => null, 'stock_pushed' => null])->save();
        TourPublication::query()->update(['stock_pushed' => null]);
        (new StockPusher)->run(true);
        $this->assertCount(4, $this->sent('/stock'));
    }

    /* ---------- Fordítás és feltöltés az angol oldalra ---------- */

    public function test_translate_request_needs_the_english_site_and_an_openai_key(): void
    {
        config(['hid.translation.api_key' => null]);
        $this->signed(self::HU, '/api/hid/translate', ['product_id' => 501])->assertStatus(422)->assertJsonPath('ok', false);

        config(['hid.translation.api_key' => 'sk-teszt']);
        $this->signed(self::HU, '/api/hid/translate', [])->assertStatus(422);

        // Az angol oldal felől nem lehet fordítást kérni (annak nincs társoldala).
        $this->signed(self::EN, '/api/hid/translate', ['product_id' => 9001])->assertStatus(422);
        $this->assertSame(0, TourPublication::count());
    }

    public function test_tour_is_translated_uploaded_as_draft_and_linked_back(): void
    {
        $this->signed(self::HU, '/api/hid/translate', ['product_id' => 501, 'by' => 'Marianna'])
            ->assertStatus(202)->assertJsonPath('results.0.queued', true)->assertJsonPath('results.0.status', 'sorban');

        $publication = TourPublication::sole();
        $this->assertSame('Marianna', $publication->requested_by);
        $this->assertTrue((new TourPublisher)->process($publication));

        // A fordító a saját kulccsal, kötött válaszszerkezettel kapja a magyar szöveget.
        $ai = Http::recorded(fn (Request $request) => str_contains($request->url(), 'api.openai.test'))->sole()[0];
        $this->assertSame('https://api.openai.test/v1/responses', $ai->url());
        $this->assertTrue($ai->hasHeader('Authorization', 'Bearer sk-teszt'));
        $this->assertSame('teszt-modell', $ai['model']);
        $this->assertSame('json_schema', $ai['text']['format']['type']);
        $this->assertStringContainsString('Tenger-kóstoló', $ai['input'][1]['content']);

        // Az angol oldal: új termék, szöveggel, de ár nélkül; a változatok típusa a magyarból.
        $upload = $this->sent('en.test/wp-json/felfedezok-hid/v1/products')->sole();
        $this->assertSame('create', $upload['mode']);
        $this->assertSame('Sea kayaking taster on Krk island', $upload['content']['title']);
        $this->assertSame('sea-kayaking-taster-on-krk-island', $upload['content']['slug']);
        $this->assertSame('Sea kayaking taster on Krk island', $upload['content']['seo_title']);
        $this->assertSame([['name' => 'Payment options', 'options' => ['Deposit', '2nd instalment', 'Full tour fee']]], $upload['attributes']);
        $this->assertSame([
            ['source_id' => 601, 'options' => ['Deposit'], 'payment_type' => 'eloleg'],
            ['source_id' => 602, 'options' => ['2nd instalment'], 'payment_type' => 'reszlet'],
            ['source_id' => 603, 'options' => ['Full tour fee'], 'payment_type' => 'teljes'],
        ], $upload['variations']);
        $this->assertSame(['start_date' => '2027-04-03', 'end_date' => '2027-04-06'], array_intersect_key($upload['tour'], ['start_date' => 1, 'end_date' => 1]));
        $this->assertSame(['source_id' => 71, 'url' => 'https://hu.test/kep1.jpg', 'alt' => 'Kayaks on the beach', 'featured' => true], $upload['images'][0]);
        $this->assertSame('', $upload['images'][1]['alt']);
        $this->assertSame(['site' => self::HU, 'product_id' => 501], array_intersect_key($upload['source'], ['site' => 1, 'product_id' => 1]));
        $this->assertSame('https://hu.test/wp-admin/post.php?post=501&action=edit', $upload['source']['edit_url']);
        $this->assertNull($upload['stock']);
        $this->assertStringNotContainsString('price', json_encode($upload));

        // A megjelenés: kész, a társoldali termék linkjével; az eltérő szám figyelmeztetés.
        $publication->refresh();
        $this->assertSame(TourPublication::KESZ, $publication->status);
        $this->assertSame(9001, (int) $publication->remote_product_id);
        $this->assertSame(self::EN_EDIT, $publication->edit_url);
        $this->assertSame('szoveg-1', $publication->source_hash);
        $this->assertSame(Tour::sole()->id, (int) $publication->tour_id);
        $this->assertNotNull($publication->translated_at);
        $this->assertCount(1, $publication->warnings);
        $this->assertStringContainsString('50000', $publication->warnings[0]);

        // A magyar termék szerkesztője megkapja a linket (egy kattintás az angol termékre).
        $link = $this->sent('hu.test/wp-json/felfedezok-hid/v1/links')->sole();
        $this->assertSame(501, $link['product_id']);
        $this->assertSame(self::EN_EDIT, $link['target']['edit_url']);
        $this->assertSame('kesz', $link['target']['status']);
        $this->assertSame('Vázlat az angol oldalon', $link['target']['label']);
        $this->assertCount(1, $link['target']['warnings']);
    }

    public function test_later_changes_follow_without_touching_the_english_text(): void
    {
        $publisher = new TourPublisher;
        $publication = $publisher->request(self::HU, 501);
        $publisher->process($publication);

        // A magyar terméken új dátum, új kép és átírt szöveg: a beolvasás észreveszi, hogy frissíteni kell.
        $this->source = $this->product([
            'name' => '2027.04.10-13: Tenger-kóstoló a Krk-szigeten',
            'text_hash' => 'szoveg-2',
            'content_hash' => 'tartalom-2',
            'images' => array_merge($this->product()['images'], [['id' => 73, 'url' => 'https://hu.test/kep3.jpg', 'alt' => 'Naplemente', 'featured' => false]]),
        ]);
        (new ProductImporter)->import($this->source, self::HU);
        $this->assertTrue($publication->fresh()->needs_sync);

        $this->assertTrue($publisher->sync($publication->fresh()));

        $uploads = $this->sent('en.test/wp-json/felfedezok-hid/v1/products');
        $this->assertCount(2, $uploads);
        $this->assertSame('sync', $uploads[1]['mode']);
        $this->assertArrayNotHasKey('content', $uploads[1]);
        $this->assertArrayNotHasKey('variations', $uploads[1]);
        $this->assertTrue($uploads[1]['source_changed']);
        $this->assertSame('2027-04-10', $uploads[1]['tour']['start_date']);
        $this->assertCount(3, $uploads[1]['images']);
        $this->assertCount(1, Http::recorded(fn (Request $request) => str_contains($request->url(), 'api.openai.test')));

        $publication->refresh();
        $this->assertFalse($publication->needs_sync);
        $this->assertTrue($publication->source_changed);
        $this->assertSame('szoveg-1', $publication->source_hash);
        $this->assertTrue($this->sent('hu.test/wp-json/felfedezok-hid/v1/links')->last()['target']['source_changed']);

        // Ha nincs mit átvezetni, nem megy kérés az angol oldalra.
        $publisher->sync($publication);
        $this->assertCount(2, $this->sent('en.test/wp-json/felfedezok-hid/v1/products'));

        // „Küldés fordításra” megerősítés nélkül egy már fent lévő túrára: csak frissítés, a szöveg marad.
        $again = $publisher->request(self::HU, 501);
        $this->assertSame(TourPublication::KESZ, $again->status);
        $this->assertTrue($again->needs_sync);

        // Megerősített újrafordítás: új fordítás, a társoldal a szöveget felülírja (az árat, az állapotot nem).
        $this->signed(self::HU, '/api/hid/translate', ['product_id' => 501, 'force' => true])->assertStatus(202)->assertJsonPath('results.0.queued', true);
        $forced = TourPublication::sole();
        $this->assertTrue($forced->force);
        $this->assertTrue($publisher->process($forced));
        $last = $this->sent('en.test/wp-json/felfedezok-hid/v1/products')->last();
        $this->assertSame('retranslate', $last['mode']);
        $this->assertSame('Sea kayaking taster on Krk island', $last['content']['title']);
        $this->assertFalse($forced->fresh()->force);
        $this->assertFalse($forced->fresh()->source_changed);
        $this->assertSame('szoveg-2', $forced->fresh()->source_hash);
    }

    public function test_failed_translation_is_reported_to_the_hungarian_editor(): void
    {
        $this->openAi = [401, ['error' => ['message' => 'Incorrect API key provided']]];

        $publisher = new TourPublisher;
        $publication = $publisher->request(self::HU, 501, false, 'Orsi');
        $this->assertFalse($publisher->process($publication));

        $publication->refresh();
        $this->assertSame(TourPublication::HIBA, $publication->status);
        $this->assertStringContainsString('Incorrect API key', $publication->error);
        $this->assertSame(1, (int) $publication->attempts);
        $this->assertNull($publication->remote_product_id);
        $this->assertCount(0, $this->sent('en.test/wp-json/felfedezok-hid/v1/products'));

        $link = $this->sent('hu.test/wp-json/felfedezok-hid/v1/links')->sole();
        $this->assertSame('hiba', $link['target']['status']);
        $this->assertStringContainsString('Incorrect API key', $link['target']['error']);

        // Újraküldés után (javított kulccsal) elkészül.
        $this->openAi = [200, $this->translation()];
        $publication = $publisher->request(self::HU, 501);
        $this->assertSame(TourPublication::SORBAN, $publication->status);
        $this->assertTrue($publisher->process($publication));
        $this->assertSame(9001, (int) $publication->fresh()->remote_product_id);
    }

    public function test_product_that_is_not_a_tour_is_refused(): void
    {
        $this->source = $this->product(['name' => 'Kajakos szárazzsák 20 l', 'variations' => [], 'attributes' => []]);

        $publisher = new TourPublisher;
        $this->assertFalse($publisher->process($publisher->request(self::HU, 501)));
        $this->assertStringContainsString('nem túra', TourPublication::sole()->error);
        $this->assertCount(0, Http::recorded(fn (Request $request) => str_contains($request->url(), 'api.openai.test')));
        $this->assertCount(0, $this->sent('en.test/wp-json/felfedezok-hid/v1/products'));
    }

    public function test_publishing_on_the_english_site_is_noted_and_never_creates_a_tour(): void
    {
        $tour = $this->tour();
        $publication = $this->publication($tour);

        // Az angol oldalon közzétették a terméket: az állapot és a link frissül, a magyar szerkesztő is megtudja.
        $this->remote = [['id' => 9001, 'name' => 'Sea kayaking taster on Krk island', 'status' => 'publish', 'permalink' => 'https://en.test/trips/sea-kayaking-taster/']];
        $this->assertSame(1, SyncService::forSite(self::EN)->fetchProducts([9001]));

        $publication->refresh();
        $this->assertSame('publish', $publication->remote_status);
        $this->assertSame('https://en.test/trips/sea-kayaking-taster/', $publication->view_url);
        $this->assertSame('Közzétéve az angol oldalon', $publication->label());
        $this->assertSame('publish', $this->sent('hu.test/wp-json/felfedezok-hid/v1/links')->sole()['target']['remote_status']);

        // Az angol oldal termékéből nem lesz külön túra.
        $this->assertSame(1, Tour::count());
        $this->assertNull(SyncService::forSite(self::EN)->fetchProduct(9001));
    }

    public function test_scheduled_commands_translate_the_queue_and_push_stock(): void
    {
        // Üresen is hiba nélkül futnak (percenként indulnak).
        $this->artisan('hid:forditas')->assertSuccessful();
        $this->artisan('hid:keszlet')->assertSuccessful();
        $this->assertCount(0, Http::recorded());

        // A sorban álló kérést a percenkénti futás fordítja le és tölti fel.
        (new TourPublisher)->request(self::HU, 501, false, 'Marianna');
        $this->artisan('hid:forditas')->expectsOutputToContain('Kész: #501')->assertSuccessful();
        $publication = TourPublication::sole();
        $this->assertSame(TourPublication::KESZ, $publication->status);

        // Fordítás közben megszakadt futás (15 perce „dolgozik”) újra sorra kerül.
        $publication->forceFill(['status' => TourPublication::DOLGOZIK, 'started_at' => now()->subMinutes(20), 'remote_product_id' => null])->save();
        $this->artisan('hid:forditas')->assertSuccessful();
        $this->assertSame(TourPublication::KESZ, $publication->fresh()->status);
        $this->assertSame(9001, (int) $publication->fresh()->remote_product_id);

        // A készletküldés a bekapcsolt oldalakra megy; a régen lejárt zárolások törlődnek.
        Tour::sole()->forceFill(['capacity_max' => 6])->save();
        SeatHold::create(['tour_id' => Tour::sole()->id, 'site' => self::HU, 'token' => 'regi', 'seats' => 1, 'expires_at' => now()->subDays(2)]);
        config(['hid.sites' => array_replace_recursive(config('hid.sites'), [self::HU => ['push_stock' => true], self::EN => ['push_stock' => true]])]);
        $this->artisan('hid:keszlet')->expectsOutputToContain('felfedezok.hu: 1 elküldve')->assertSuccessful();
        $this->assertSame(0, SeatHold::count());
        $this->assertSame(6, $this->sent('en.test/wp-json/felfedezok-hid/v1/stock')->sole()['items'][0]['stock']);
        $this->artisan('hid:keszlet --mind')->assertSuccessful();
        $this->assertCount(4, $this->sent('/stock'));
    }

    /* ---------- Az angol oldal rendelései ---------- */

    public function test_english_order_books_the_same_tour_in_euro(): void
    {
        $tour = $this->tour(3);
        $this->publication($tour, ['remote_status' => 'publish']);
        $importer = new OrderImporter;

        // A két webshop rendelés- és tételszámai egybeeshetnek: nem írhatják felül egymást.
        $importer->import($this->order(300, 'Előleg', 50000), self::HU);
        $importer->import($this->order(300, 'Deposit', 130, ['currency' => 'EUR', 'billing' => $this->billing('John')], [
            'product_id' => 9001, 'variation_id' => 9101, 'name' => 'Sea kayaking taster on Krk island - Deposit',
            'payment_type' => 'eloleg', 'attributes' => ['Payment options' => 'Deposit'],
        ]), self::EN);

        $this->assertSame(2, Payment::count());
        $this->assertSame(2, $tour->registrations()->count());
        $this->assertSame(1, (new SeatService)->free($tour));

        // Az euró-befizetés forintra váltva számít, az eredeti összeg és az árfolyam megmarad.
        $payment = Payment::where('source_site', self::EN)->sole();
        $this->assertSame(52000, (int) $payment->amount);
        $this->assertSame('EUR', $payment->getRawOriginal('currency'));
        $this->assertSame(130.0, (float) $payment->original_amount);
        $this->assertSame(400.0, (float) $payment->exchange_rate);
        $this->assertSame(PaymentType::Eloleg, $payment->type);
        $this->assertStringContainsString('Becsült árfolyam', (string) $payment->note);
        $this->assertSame($tour->id, (int) $payment->registration->tour_id);
        $this->assertContains($payment->registration->status, Tour::CONFIRMED_STATUSES);

        $shopOrder = ShopOrder::where('source_site', self::EN)->sole();
        $this->assertSame('tura', $shopOrder->kind);
        $this->assertSame('EUR', $shopOrder->currency);
        $this->assertSame($tour->id, (int) $shopOrder->items[0]['tour_id']);

        // Újraolvasás nem duplikál, és a magyar befizetés érintetlen.
        $importer->import($this->order(300, 'Deposit', 130, ['currency' => 'EUR', 'billing' => $this->billing('John')], [
            'product_id' => 9001, 'variation_id' => 9101, 'name' => 'Sea kayaking taster on Krk island - Deposit', 'payment_type' => 'eloleg',
        ]), self::EN);
        $this->assertSame(2, Payment::count());
        $this->assertSame(50000, (int) Payment::where('source_site', self::HU)->sole()->amount);

        // Olyan angol termék rendelése, amelyet nem a köztes rendszer töltött fel: nem lesz belőle jelentkezés.
        $importer->import($this->order(301, 'Deposit', 90, ['currency' => 'EUR', 'billing' => $this->billing('Jane')], ['product_id' => 9555, 'name' => 'Dry bag']), self::EN);
        $this->assertSame(2, Registration::count());
        $this->assertSame('shop', ShopOrder::where('woo_order_id', 301)->sole()->kind);
    }

    /* ---------- Fordító és számellenőrzés ---------- */

    public function test_translation_check_compares_numbers(): void
    {
        $this->assertSame([], TranslationCheck::numbers(
            '<p>A túra díja 289 000 Ft, a napi táv 12-15 km. Indulás: 2027.04.03-06.</p>',
            '<p>The tour costs HUF 289,000, with 12-15 km a day. Departure: 3–6 April 2027.</p>',
        ));

        $warnings = TranslationCheck::numbers('<p>A túra díja 289 000 Ft.</p>', '<p>The tour costs HUF 298,000.</p>');
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('289000', $warnings[0]);
    }

    public function test_translator_rejects_incomplete_and_refused_answers(): void
    {
        $translator = new OpenAiTranslator;

        $parsed = $translator->parse($this->translation());
        $this->assertSame('Sea kayaking taster on Krk island', $parsed['title']);
        $this->assertCount(4, $parsed['labels']);

        foreach ([
            'max_output_tokens' => ['status' => 'incomplete', 'incomplete_details' => ['reason' => 'max_output_tokens']],
            'elutasította' => ['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'refusal', 'refusal' => 'I cannot help with that.']]]]],
            'nem értelmezhető' => ['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'nem JSON']]]]],
        ] as $expected => $body) {
            try {
                $translator->parse($body);
                $this->fail('Kivételt vártunk: '.$expected);
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($expected, $e->getMessage());
            }
        }
    }
}
