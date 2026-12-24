<?php

namespace App\Services\Hid;

use App\Support\HidSites;
use App\Models\HidEvent;
use App\Models\HidSyncState;
use App\Models\ShopOrder;
use App\Models\Participant;
use App\Support\Activity;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Tour;
use Closure;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Szinkron egy webshoppal. Rendszeresen (negyedóránként) csak a változásokat kéri le;
 * --full módban (első migráció) mindent, az elejétől. Többször futtatva sem duplikál.
 * Sorrend: termékek → rendelések → résztvevői adatlapok → Mailster → (teljes módban) vásárlók.
 */
class SyncService
{
    public const RESOURCES = ['products', 'orders', 'participants', 'mailster', 'customers'];

    private ?Closure $progress = null;

    public function __construct(
        private readonly WpClient $client,
        private readonly ProductImporter $products = new ProductImporter,
        private readonly OrderImporter $orders = new OrderImporter,
        private readonly ParticipantImporter $participants = new ParticipantImporter,
        private readonly MailsterImporter $mailster = new MailsterImporter,
    ) {
        $this->orders->withProductFetcher(fn (int $id) => $this->fetchProduct($id));
        $this->participants->withOrderFetcher(fn (int $id) => $this->fetchOrders([$id]));
    }

    public static function forSite(string $site): self
    {
        return new self(WpClient::forSite($site));
    }

    public function onProgress(?Closure $progress): static
    {
        $this->progress = $progress;

        return $this;
    }

    /** @return array<string, array> */
    public function run(array $resources = self::RESOURCES, bool $full = false): array
    {
        return Activity::asWebshop($this->client->site, fn () => $this->runResources($resources, $full));
    }

    /** @return array<string, array> */
    private function runResources(array $resources, bool $full): array
    {
        $site = $this->client->site;
        $toursSite = (bool) HidSites::value($site, 'tours');
        $results = [];

        foreach (self::RESOURCES as $resource) {
            if (! in_array($resource, $resources, true)) {
                continue;
            }
            if (in_array($resource, ['products', 'participants'], true) && ! $toursSite) {
                continue;
            }
            if ($resource === 'customers' && ! $full) {
                continue;
            }

            $state = HidSyncState::for($site, $resource);
            $started = now();

            try {
                $results[$resource] = match ($resource) {
                    'products' => $this->syncProducts($state, $full),
                    'orders' => $this->syncOrders($state, $full),
                    'participants' => $this->syncParticipants($state, $full),
                    'mailster' => $this->syncMailster($state, $full),
                    'customers' => $this->syncCustomers(),
                };
                $state->fill(['last_synced_at' => now(), 'last_result' => $results[$resource], 'last_error' => null])->save();
                $this->settleEvents($resource, $started);
                if ($resource === 'orders' && ! $full) {
                    // A pótlás hibája nem számít szinkronhibának (a következő körben újra megpróbálja).
                    rescue(fn () => $this->backfillRefunds());
                }
            } catch (Throwable $e) {
                $state->fill(['last_error' => mb_substr($e->getMessage(), 0, 2000)])->save();
                $results[$resource] = ['error' => $e->getMessage()];
                report($e);
                Activity::log('error', "Szinkronhiba ({$resource}): ".$e->getMessage());
            }
        }

        // Összesítő csak akkor, ha történt valami (a negyedórás üres futások nem töltik a naplót).
        $changed = collect($results)->flatten()->filter(fn ($v) => is_int($v) && $v > 0)->isNotEmpty();
        if ($changed && ! Activity::isMuted()) {
            Activity::log($full ? 'migrate' : 'sync', ($full ? 'Teljes adatátvétel' : 'Szinkron').': '.$this->summary($results), null, ['results' => $results]);
        }

        return $results;
    }

    /**
     * A sikeres lekérés minden addigi változást áthozott (a módosítás ideje szerint kérdez), ezért a kezdete előtt
     * beérkezett, még várakozó termék- és rendelésértesítések elintézettek. Így a hosszabb leállás alatt felgyűlt sor
     * egyetlen szinkronnal kiürül, és nem tartja fel a friss értesítéseket.
     */
    private function settleEvents(string $resource, Carbon $started): void
    {
        $event = ['products' => 'product', 'orders' => 'order'][$resource] ?? null;
        if ($event === null) {
            return;
        }

        HidEvent::where('source_site', $this->client->site)
            ->where('event', $event)
            ->whereIn('status', ['pending', 'failed'])
            ->where('created_at', '<', $started)
            ->update(['status' => 'done', 'processed_at' => now(), 'error' => null]);
    }

    /**
     * A visszatérítések napjának pótlása a korábban átvett rendeléseknél (a főoldal bevétele ezzel egyezik a WooCommerce-szel).
     * Körönként legfeljebb 100 rendelés; ami a webshopban már nincs meg, az üres listát kap, és többet nem kérdezünk rá.
     */
    private function backfillRefunds(): void
    {
        $missing = fn () => ShopOrder::where('source_site', $this->client->site)->where('total_refunded', '>', 0)->whereNull('refunds');

        $ids = $missing()->orderByDesc('woo_order_id')->limit(100)->pluck('woo_order_id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return;
        }

        Activity::muted(fn () => $this->fetchOrders($ids));
        $missing()->whereIn('woo_order_id', $ids)->update(['refunds' => '[]']);
    }

    /* ---------- Erőforrások ---------- */

    private function syncProducts(HidSyncState $state, bool $full): array
    {
        $stats = ['seen' => 0, 'tours' => 0];
        $since = $full ? null : $this->since($state->cursor);
        $max = $state->cursor;

        foreach ($this->client->pages('/products', ['modified_after' => $since], 100) as $product) {
            $stats['seen']++;
            $tour = $this->products->import($product, $this->client->site);
            if ($tour) {
                $stats['tours']++;
            }
            Activity::received($this->client->site, 'product', (int) $product['id'], $product, $tour);
            $max = $this->later($max, $product['date_modified'] ?? null);
            $this->tick('products', $stats['seen']);
        }

        $state->cursor = $max;

        return $stats;
    }

    private function syncOrders(HidSyncState $state, bool $full): array
    {
        $stats = ['seen' => 0, 'registrations' => 0, 'payments' => 0, 'shop' => 0, 'passes' => 0, 'vouchers' => 0, 'skipped' => 0];
        $since = $full ? null : $this->since($state->cursor);
        $max = $state->cursor;

        foreach ($this->client->pages('/orders', ['modified_after' => $since], 50) as $order) {
            $stats['seen']++;
            foreach ($this->orders->import($order, $this->client->site) as $key => $value) {
                $stats[$key] += $value;
            }
            Activity::received($this->client->site, 'order', (int) $order['id'], $order);
            $max = $this->later($max, $order['date_modified'] ?? null);
            $this->tick('orders', $stats['seen']);
        }

        $state->cursor = $max;

        return $stats;
    }

    private function syncParticipants(HidSyncState $state, bool $full): array
    {
        $stats = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'orphan' => 0];
        $afterId = $full ? 0 : (int) $state->cursor;
        $lastId = $afterId;

        // 1. Új adatlapsorok (minden fizetett rendelés után új sor keletkezik).
        foreach ($this->client->idPages('/participants', [], $afterId, 200) as $row) {
            $stats[$this->importParticipant($row)]++;
            $lastId = max($lastId, (int) $row['id']);
            $this->tick('participants', $lastId);
        }
        $state->cursor = (string) $lastId;

        // 2. A már meglévő sorok változása (a vásárló később tölti ki az adatlapot): a futó és közelgő túrák rendelései.
        if (! $full) {
            $orderIds = Payment::query()
                ->whereNotNull('woo_order_id')
                ->where('source_site', $this->client->site)
                ->whereHas('registration.tour', fn ($q) => $q->whereDate('end_date', '>=', today()->subDays(7)))
                ->distinct()
                ->pluck('woo_order_id')
                ->all();

            foreach ($this->client->byIds('/participants', $orderIds, 'order_ids') as $row) {
                $stats[$this->importParticipant($row)]++;
            }
        }

        return $stats;
    }

    private function syncMailster(HidSyncState $state, bool $full): array
    {
        $site = $this->client->site;
        $stats = ['lists' => 0, 'subscribers' => 0, 'campaigns' => 0];
        $since = $full ? null : $this->since($state->cursor);
        $startedAt = now()->toIso8601String();

        foreach ($this->client->get('/mailster/lists')['data'] ?? [] as $list) {
            $this->mailster->list($list, $site);
            Activity::received($site, 'list', (int) $list['id'], $list);
            $stats['lists']++;
        }

        $sinceUnix = $since ? (string) $since : '0';
        foreach ($this->client->idPages('/mailster/subscribers', ['modified_after' => $sinceUnix], 0, 500) as $subscriber) {
            $this->mailster->subscriber($subscriber, $site);
            Activity::received($site, 'subscriber', (int) $subscriber['id'], $subscriber);
            $stats['subscribers']++;
            $this->tick('mailster', $stats['subscribers']);
        }

        foreach ($this->client->pages('/mailster/campaigns', ['modified_after' => $since], 50) as $campaign) {
            $this->mailster->campaign($campaign, $site);
            Activity::received($site, 'campaign', (int) $campaign['id'], $campaign);
            $stats['campaigns']++;
        }

        // A kampányok statisztikája a kiküldés után napokig változik: a 30 napon belül kiküldötteket mindig frissítjük.
        $recent = \App\Models\NewsletterCampaign::where('source_site', $site)
            ->where('finished_at', '>=', now()->subDays(30))
            ->pluck('mailster_id')->all();
        foreach ($this->client->byIds('/mailster/campaigns', $recent) as $campaign) {
            $this->mailster->campaign($campaign, $site);
        }

        $state->cursor = $startedAt;

        return $stats;
    }

    /** Csak a már meglévő ügyfeleket egészíti ki (WordPress-azonosító, telefon); új ügyfelet nem vesz fel. */
    private function syncCustomers(): array
    {
        $stats = ['seen' => 0, 'matched' => 0];

        foreach ($this->client->pages('/customers', [], 200) as $customer) {
            $stats['seen']++;
            $person = Person::findByEmail($customer['email']);
            if (! $person) {
                continue;
            }

            $person->wp_user_id = $person->wp_user_id ?: ($this->client->site === 'felfedezok.hu' ? (int) $customer['id'] : null);
            $person->phone = $person->phone ?: PhoneNormalizer::normalize($customer['phone'] ?? null);
            $person->first_name = $person->first_name ?: ($customer['first_name'] ?: null);
            $person->last_name = $person->last_name ?: ($customer['last_name'] ?: null);
            $person->save();
            $stats['matched']++;
        }

        return $stats;
    }

    /* ---------- Egyedi lekérések (értesítés után) ---------- */

    public function fetchProduct(int $productId): ?Tour
    {
        // Csak a túrákat áruló oldal termékeiből lesz túra (a társoldalé a magyar túra megjelenése, a bolté SHOP-termék).
        if (! HidSites::value($this->client->site, 'tours')) {
            return null;
        }

        foreach ($this->client->byIds('/products', [$productId]) as $product) {
            $tour = Activity::asWebshop($this->client->site, fn () => $this->products->import($product, $this->client->site));
            Activity::received($this->client->site, 'product', (int) $product['id'], $product, $tour);

            return $tour;
        }

        return null;
    }

    public function fetchProducts(array $ids): int
    {
        $count = 0;

        if (! HidSites::value($this->client->site, 'tours')) {
            // Társoldal: a termék a magyar túra megjelenése – az állapota (vázlat / közzétéve) és a linkje frissül.
            if (HidSites::value($this->client->site, 'mirror')) {
                $publisher = new TourPublisher;
                foreach ($this->client->byIds('/products', $ids) as $product) {
                    $publisher->noteRemoteProduct($this->client->site, $product);
                    $count++;
                }
            }

            return $count;
        }

        foreach ($this->client->byIds('/products', $ids) as $product) {
            $tour = Activity::asWebshop($this->client->site, fn () => $this->products->import($product, $this->client->site));
            Activity::received($this->client->site, 'product', (int) $product['id'], $product, $tour);
            $count++;
        }

        return $count;
    }

    public function fetchOrders(array $ids): int
    {
        $count = 0;
        foreach ($this->client->byIds('/orders', $ids) as $order) {
            Activity::asWebshop($this->client->site, fn () => $this->orders->import($order, $this->client->site));
            Activity::received($this->client->site, 'order', (int) $order['id'], $order);
            $count++;
        }

        return $count;
    }

    /**
     * A korábbi, kupont generáló rendelések (ajándékutalvány, bérlet) újraolvasása, hogy a régi utalványok is
     * megjelenjenek a vevőknél. A listát a bővítmény 1.2.0-tól adja; régebbi bővítménynél null (nem történt semmi).
     */
    public function fetchCouponOrders(): ?int
    {
        if (version_compare((string) ($this->client->get('/status')['plugin'] ?? '0'), '1.2.0', '<')) {
            return null;
        }

        return $this->fetchOrders(array_map('intval', (array) ($this->client->get('/coupon-orders')['ids'] ?? [])));
    }

    public function fetchParticipants(array $ids, string $param = 'ids'): int
    {
        $count = 0;
        foreach ($this->client->byIds('/participants', $ids, $param) as $row) {
            Activity::asWebshop($this->client->site, fn () => $this->importParticipant($row));
            $count++;
        }

        return $count;
    }

    public function fetchSubscribers(array $ids): int
    {
        $count = 0;
        foreach ($this->client->byIds('/mailster/subscribers', $ids) as $row) {
            Activity::asWebshop($this->client->site, fn () => $this->mailster->subscriber($row, $this->client->site));
            Activity::received($this->client->site, 'subscriber', (int) $row['id'], $row);
            $count++;
        }

        return $count;
    }

    public function fetchCampaigns(array $ids): int
    {
        $count = 0;
        foreach ($this->client->byIds('/mailster/campaigns', $ids) as $row) {
            Activity::asWebshop($this->client->site, fn () => $this->mailster->campaign($row, $this->client->site));
            Activity::received($this->client->site, 'campaign', (int) $row['id'], $row);
            $count++;
        }

        return $count;
    }

    /* ---------- Segédek ---------- */

    /** Adatlap beolvasása; ha új vagy változott, a kapott sor (egészségügyi adat nélkül) a naplóba kerül. */
    private function importParticipant(array $row): string
    {
        $result = $this->participants->import($row);

        if (in_array($result, ['created', 'updated', 'orphan'], true)) {
            Activity::received(
                $this->client->site,
                'participant',
                (int) $row['id'],
                $row,
                Participant::where('legacy_rendeles_id', (int) $row['id'])->first(),
            );
        }

        return $result;
    }

    private function summary(array $results): string
    {
        $names = ['products' => 'termék', 'orders' => 'rendelés', 'participants' => 'adatlap', 'mailster' => 'Mailster', 'customers' => 'vásárló'];

        return collect($results)->map(function ($stats, $resource) use ($names) {
            if (isset($stats['error'])) {
                return ($names[$resource] ?? $resource).': hiba';
            }
            $count = $stats['seen'] ?? (($stats['created'] ?? 0) + ($stats['updated'] ?? 0)) ?: array_sum(array_filter($stats, 'is_int'));

            return ($names[$resource] ?? $resource).' '.$count;
        })->implode(', ');
    }

    private function since(?string $cursor): ?int
    {
        return $cursor ? Carbon::parse($cursor)->getTimestamp() - (int) config('hid.cursor_overlap', 300) : null;
    }

    private function later(?string $current, ?string $candidate): ?string
    {
        if (! $candidate) {
            return $current;
        }

        return ! $current || Carbon::parse($candidate)->gt(Carbon::parse($current)) ? $candidate : $current;
    }

    private function tick(string $resource, int $count): void
    {
        if ($this->progress && $count % 50 === 0) {
            ($this->progress)($resource, $count);
        }
    }
}
