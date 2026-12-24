<?php

namespace App\Services\Hid;

use App\Support\HidSites;
use Generator;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Aláírt kliens a webshop felfedezok-hid végpontjaihoz: olvasás (GET) és – ahol a bővítményben be van kapcsolva – írás (POST). */
class WpClient
{
    private const NAMESPACE = '/felfedezok-hid/v1';

    public function __construct(
        public readonly string $site,
        private readonly string $baseUrl,
        private readonly string $secret,
    ) {}

    public static function forSite(string $site): self
    {
        $config = HidSites::get($site);

        if (! $config || empty($config['secret']) || empty($config['url'])) {
            throw new RuntimeException("A(z) {$site} összekötése nincs beállítva (.env: HID_…_URL és HID_…_SECRET).");
        }

        return new self($site, rtrim($config['url'], '/'), $config['secret']);
    }

    public function get(string $route, array $query = []): array
    {
        $query = array_map(fn ($value) => (string) $value, array_filter($query, fn ($value) => $value !== null && $value !== ''));
        $path = self::NAMESPACE.$route;
        $timestamp = time();

        $response = Http::acceptJson()
            ->timeout(90)
            ->retry(3, 2000, throw: false)
            ->withHeaders([
                'X-Hid-Site' => $this->site,
                'X-Hid-Timestamp' => (string) $timestamp,
                'X-Hid-Signature' => Signature::sign('GET', $path, $query, $timestamp, '', $this->secret),
            ])
            ->get($this->baseUrl.'/wp-json'.$path, $query);

        if (! $response->successful()) {
            throw new RuntimeException("{$this->site}{$path}: HTTP {$response->status()} ".mb_substr($response->body(), 0, 300));
        }

        return $response->json() ?? [];
    }

    /**
     * Aláírt írás a webshopba (termék feltöltése, készlet, link). A bővítmény csak akkor fogadja,
     * ha ott az adott funkció be van kapcsolva; egyébként 403-at ad, ami itt kivétel lesz.
     */
    public function post(string $route, array $payload, int $timeout = 60): array
    {
        $path = self::NAMESPACE.$route;
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $timestamp = time();

        $response = Http::acceptJson()
            ->timeout($timeout)
            ->withHeaders([
                'X-Hid-Site' => $this->site,
                'X-Hid-Timestamp' => (string) $timestamp,
                'X-Hid-Signature' => Signature::sign('POST', $path, [], $timestamp, $body, $this->secret),
            ])
            ->withBody($body, 'application/json')
            ->post($this->baseUrl.'/wp-json'.$path);

        if (! $response->successful()) {
            $message = $response->json('message') ?: mb_substr($response->body(), 0, 300);

            throw new RuntimeException("{$this->site}{$path}: HTTP {$response->status()} {$message}");
        }

        return $response->json() ?? [];
    }

    /** Oldalanként lapozott lista (page / total_pages). */
    public function pages(string $route, array $query = [], int $perPage = 100): Generator
    {
        $page = 1;

        do {
            $result = $this->get($route, $query + ['page' => $page, 'per_page' => $perPage]);

            foreach ($result['data'] ?? [] as $item) {
                yield $item;
            }

            $page++;
        } while ($page <= (int) ($result['total_pages'] ?? 0));
    }

    /** Azonosító szerint lapozott lista (after_id / has_more). */
    public function idPages(string $route, array $query = [], int $afterId = 0, int $perPage = 200): Generator
    {
        do {
            $result = $this->get($route, $query + ['after_id' => $afterId, 'per_page' => $perPage]);

            foreach ($result['data'] ?? [] as $item) {
                yield $item;
            }

            $afterId = (int) ($result['last_id'] ?? $afterId);
        } while (! empty($result['has_more']));
    }

    /** Megadott azonosítójú tételek (értesítés után), legfeljebb 100-asával. */
    public function byIds(string $route, array $ids, string $param = 'ids'): Generator
    {
        foreach (array_chunk(array_values(array_unique(array_map('intval', $ids))), 100) as $chunk) {
            $result = $this->get($route, [$param => implode(',', $chunk), 'per_page' => 500]);

            foreach ($result['data'] ?? [] as $item) {
                yield $item;
            }
        }
    }
}
