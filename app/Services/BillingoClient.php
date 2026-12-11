<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Egyszerű kliens a Billingo API v3-hoz (csak olvas).
 * A mezőneveket és a szűrőket az első éles futáskor ellenőrizni kell a fiók adataival.
 */
class BillingoClient
{
    public function __construct(private readonly string $apiKey, private readonly string $baseUrl = 'https://api.billingo.hu/v3') {}

    public static function forBook(string $book): self
    {
        $key = config("services.billingo.keys.{$book}");

        if (! $key) {
            throw new RuntimeException("Nincs Billingo API-kulcs a(z) „{$book}” könyvhöz (.env: BILLINGO_API_KEY_".strtoupper($book).').');
        }

        return new self($key, config('services.billingo.base_url', 'https://api.billingo.hu/v3'));
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withHeaders(['X-API-KEY' => $this->apiKey, 'Accept' => 'application/json'])
            ->timeout(30)
            ->retry(3, 2000, throw: false);
    }

    /**
     * A megadott időszak bizonylatai a kiállítás dátuma szerint, oldalanként lapozva.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function documents(string $startDate, string $endDate): \Generator
    {
        $page = 1;

        do {
            $response = $this->http()->get('/documents', [
                'page' => $page,
                'per_page' => 100,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]);

            if (! $response->successful()) {
                throw new RuntimeException('Billingo-hiba ('.$response->status().'): '.$response->body());
            }

            foreach ($response->json('data', []) as $document) {
                yield $document;
            }

            $lastPage = (int) $response->json('last_page', $page);
            $page++;
        } while ($page <= $lastPage);
    }
}
