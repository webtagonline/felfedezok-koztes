<?php

namespace App\Services\Hid;

use App\Models\HidSyncState;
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
        $site = $this->client->site;
        $toursSite = (bool) config("hid.sites.{$site}.tours");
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

            try {
                $results[$resource] = match ($resource) {
                    'products' => $this->syncProducts($state, $full),
                    'orders' => $this->syncOrders($state, $full),
                    'participants' => $this->syncParticipants($state, $full),
                    'mailster' => $this->syncMailster($state, $full),
                    'customers' => $this->syncCustomers(),
                };
                $state->fill(['last_synced_at' => now(), 'last_result' => $results[$resource], 'last_error' => null])->save();
            } catch (Throwable $e) {
                $state->fill(['last_error' => mb_substr($e->getMessage(), 0, 2000)])->save();
                $results[$resource] = ['error' => $e->getMessage()];
                report($e);
            }
        }

        return $results;
    }

    /* ---------- Erőforrások ---------- */

    private function syncProducts(HidSyncState $state, bool $full): array
    {
        $stats = ['seen' => 0, 'tours' => 0];
        $since = $full ? null : $this->since($state->cursor);
        $max = $state->cursor;

        foreach ($this->client->pages('/products', ['modified_after' => $since], 100) as $product) {
            $stats['seen']++;
            if ($this->products->import($product, $this->client->site)) {
                $stats['tours']++;
            }
            $max = $this->later($max, $product['date_modified'] ?? null);
            $this->tick('products', $stats['seen']);
        }

        $state->cursor = $max;

        return $stats;
    }

    private function syncOrders(HidSyncState $state, bool $full): array
    {
        $stats = ['seen' => 0, 'registrations' => 0, 'payments' => 0, 'shop' => 0, 'passes' => 0, 'skipped' => 0];
        $since = $full ? null : $this->since($state->cursor);
        $max = $state->cursor;

        foreach ($this->client->pages('/orders', ['modified_after' => $since], 50) as $order) {
            $stats['seen']++;
            foreach ($this->orders->import($order, $this->client->site) as $key => $value) {
                $stats[$key] += $value;
            }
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
            $stats[$this->participants->import($row)]++;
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
                $stats[$this->participants->import($row)]++;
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
            $stats['lists']++;
        }

        $sinceUnix = $since ? (string) $since : '0';
        foreach ($this->client->idPages('/mailster/subscribers', ['modified_after' => $sinceUnix], 0, 500) as $subscriber) {
            $this->mailster->subscriber($subscriber, $site);
            $stats['subscribers']++;
            $this->tick('mailster', $stats['subscribers']);
        }

        foreach ($this->client->pages('/mailster/campaigns', ['modified_after' => $since], 50) as $campaign) {
            $this->mailster->campaign($campaign, $site);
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
            $person = Person::where('email', mb_strtolower(trim((string) $customer['email'])))->first();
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
        foreach ($this->client->byIds('/products', [$productId]) as $product) {
            return $this->products->import($product, $this->client->site);
        }

        return null;
    }

    public function fetchProducts(array $ids): int
    {
        $count = 0;
        foreach ($this->client->byIds('/products', $ids) as $product) {
            $this->products->import($product, $this->client->site);
            $count++;
        }

        return $count;
    }

    public function fetchOrders(array $ids): int
    {
        $count = 0;
        foreach ($this->client->byIds('/orders', $ids) as $order) {
            $this->orders->import($order, $this->client->site);
            $count++;
        }

        return $count;
    }

    public function fetchParticipants(array $ids, string $param = 'ids'): int
    {
        $count = 0;
        foreach ($this->client->byIds('/participants', $ids, $param) as $row) {
            $this->participants->import($row);
            $count++;
        }

        return $count;
    }

    public function fetchSubscribers(array $ids): int
    {
        $count = 0;
        foreach ($this->client->byIds('/mailster/subscribers', $ids) as $row) {
            $this->mailster->subscriber($row, $this->client->site);
            $count++;
        }

        return $count;
    }

    public function fetchCampaigns(array $ids): int
    {
        $count = 0;
        foreach ($this->client->byIds('/mailster/campaigns', $ids) as $row) {
            $this->mailster->campaign($row, $this->client->site);
            $count++;
        }

        return $count;
    }

    /* ---------- Segédek ---------- */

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
