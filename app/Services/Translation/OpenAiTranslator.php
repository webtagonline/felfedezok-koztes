<?php

namespace App\Services\Translation;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Túraleírás fordítása angolra az OpenAI Responses API-jával, a saját hangnemben és szószedettel.
 * A válasz szerkezete kötött (JSON-séma), így a mezők nem keveredhetnek össze.
 *
 * A kulcs a .env-ben van (OPENAI_API_KEY). A ChatGPT-előfizetés ezt nem fedezi, az OpenAI fogyasztás szerint számlázza.
 */
class OpenAiTranslator
{
    public function configured(): bool
    {
        return filled(config('hid.translation.api_key'));
    }

    /**
     * @param  array{title: string, short_description: string, description: string, seo_title?: ?string, seo_description?: ?string, labels?: array<int, array{id: string, label: string}>, image_alts?: array<int, array{id: string, alt: string}>}  $source
     * @return array{title: string, slug: string, short_description: string, description: string, seo_title: string, seo_description: string, labels: array<int, array{id: string, label: string}>, image_alts: array<int, array{id: string, alt: string}>}
     */
    public function translate(array $source): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('Nincs megadva az OpenAI-kulcs (a szerver .env fájljában: OPENAI_API_KEY).');
        }

        $payload = [
            'title' => (string) ($source['title'] ?? ''),
            'short_description' => (string) ($source['short_description'] ?? ''),
            'description' => (string) ($source['description'] ?? ''),
            'seo_title' => (string) ($source['seo_title'] ?? ''),
            'seo_description' => (string) ($source['seo_description'] ?? ''),
            'labels' => array_values($source['labels'] ?? []),
            'image_alts' => array_values($source['image_alts'] ?? []),
        ];

        try {
            $response = Http::withToken((string) config('hid.translation.api_key'))
                ->acceptJson()
                ->timeout((int) config('hid.translation.timeout', 240))
                ->retry(2, 3000, fn ($exception) => $exception instanceof ConnectionException, throw: false)
                ->post(config('hid.translation.base_url').'/responses', [
                    'model' => (string) config('hid.translation.model'),
                    'input' => [
                        ['role' => 'system', 'content' => $this->instructions()],
                        ['role' => 'user', 'content' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
                    ],
                    'text' => ['format' => [
                        'type' => 'json_schema',
                        'name' => 'tour_translation',
                        'strict' => true,
                        'schema' => $this->schema(),
                    ]],
                ]);
        } catch (ConnectionException $e) {
            throw new RuntimeException('Az OpenAI nem érhető el: '.$e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            $message = $response->json('error.message') ?: mb_substr($response->body(), 0, 300);

            throw new RuntimeException("OpenAI-hiba (HTTP {$response->status()}): {$message}");
        }

        $result = $this->parse($response->json() ?? []);

        // Ami a forrásban üres volt, az a fordításban is üres marad (a modell ne találjon ki tartalmat).
        foreach (['short_description', 'description'] as $key) {
            if (trim($payload[$key]) === '') {
                $result[$key] = '';
            }
        }

        $result['slug'] = Str::slug($result['slug'] ?: $result['title']);
        $result['seo_title'] = $result['seo_title'] ?: $result['title'];

        return $result;
    }

    /** A Responses API válaszából a szöveges rész; elutasítás vagy félbemaradt válasz hibát ad. */
    public function parse(array $body): array
    {
        if (($body['status'] ?? 'completed') !== 'completed') {
            $reason = $body['incomplete_details']['reason'] ?? ($body['error']['message'] ?? ($body['status'] ?? 'ismeretlen'));

            throw new RuntimeException("A fordítás nem készült el (OpenAI: {$reason}).");
        }

        $text = '';
        foreach ($body['output'] ?? [] as $item) {
            if (($item['type'] ?? '') !== 'message') {
                continue;
            }
            foreach ($item['content'] ?? [] as $part) {
                if (($part['type'] ?? '') === 'refusal') {
                    throw new RuntimeException('A modell elutasította a fordítást: '.mb_substr((string) ($part['refusal'] ?? ''), 0, 300));
                }
                if (($part['type'] ?? '') === 'output_text') {
                    $text .= (string) ($part['text'] ?? '');
                }
            }
        }

        $data = json_decode($text, true);
        if (! is_array($data) || ! isset($data['title'], $data['description'])) {
            throw new RuntimeException('A fordítás válasza nem értelmezhető.');
        }

        return [
            'title' => trim((string) $data['title']),
            'slug' => trim((string) ($data['slug'] ?? '')),
            'short_description' => (string) ($data['short_description'] ?? ''),
            'description' => (string) $data['description'],
            'seo_title' => trim((string) ($data['seo_title'] ?? '')),
            'seo_description' => trim((string) ($data['seo_description'] ?? '')),
            'labels' => array_values(array_filter((array) ($data['labels'] ?? []), fn ($o) => is_array($o) && isset($o['id'], $o['label']))),
            'image_alts' => array_values(array_filter((array) ($data['image_alts'] ?? []), fn ($o) => is_array($o) && isset($o['id'], $o['alt']))),
        ];
    }

    public function instructions(): string
    {
        return implode("\n\n", array_filter([
            <<<'TXT'
            You translate tour and course descriptions for Explorers, a Hungarian sea kayaking company, from Hungarian into English for its international site (explorerskayaking.com). The input is a JSON object; return the same fields in English.

            Rules:
            - Translate faithfully and completely. Do not add, drop, summarise or invent content. If a source field is empty, return an empty string for it.
            - "description" and "short_description" are HTML. Keep every tag, attribute, link, image, shortcode in square brackets and line break exactly as in the source; translate only the visible text (and alt/title attribute text).
            - Keep all numbers, dates, times, distances and prices exactly as in the source, including amounts in Hungarian forints (write them as "HUF 289,000"). Never convert currencies.
            - Keep proper names, place names and brand names; use the established English name of a place where one exists (Horvátország → Croatia, Görögország → Greece, Krk stays Krk).
            - "title": a short, natural English title WITHOUT the leading date range of the Hungarian title (the dates are stored separately).
            - "slug": the title as a lowercase URL slug with hyphens, ASCII only, at most 70 characters.
            - "seo_title": at most 60 characters. "seo_description": one sentence, at most 155 characters. If the source SEO fields are empty, write them from the title and the description.
            - "labels" are short interface labels: the names of the option selectors on the booking form and their choices (for example the payment options). Keep every "id" unchanged and translate the "label" using the glossary; keep them short.
            - "image_alts": keep every "id" unchanged and translate the "alt" text; if it is empty, return an empty string.
            TXT,
            $this->file('hangnem.md', 'Style guide (written in Hungarian, follow it)'),
            $this->file('szoszedet.md', 'Glossary (Hungarian → English, always use these)'),
        ]));
    }

    private function file(string $name, string $heading): ?string
    {
        $path = resource_path('forditas/'.$name);
        $text = is_file($path) ? trim((string) file_get_contents($path)) : '';

        return $text === '' ? null : $heading.":\n".$text;
    }

    private function schema(): array
    {
        $pair = fn (string $value) => [
            'type' => 'array',
            'items' => [
                'type' => 'object',
                'properties' => ['id' => ['type' => 'string'], $value => ['type' => 'string']],
                'required' => ['id', $value],
                'additionalProperties' => false,
            ],
        ];

        $properties = [
            'title' => ['type' => 'string'],
            'slug' => ['type' => 'string'],
            'short_description' => ['type' => 'string'],
            'description' => ['type' => 'string'],
            'seo_title' => ['type' => 'string'],
            'seo_description' => ['type' => 'string'],
            'labels' => $pair('label'),
            'image_alts' => $pair('alt'),
        ];

        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }
}
