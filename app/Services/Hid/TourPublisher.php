<?php

namespace App\Services\Hid;

use App\Models\Tour;
use App\Models\TourPublication;
use App\Services\Translation\OpenAiTranslator;
use App\Services\Translation\TranslationCheck;
use App\Support\Activity;
use App\Support\HidSites;
use RuntimeException;
use Throwable;

/**
 * Túra átvitele a társoldalra (explorerskayaking.com).
 *
 *  1. A magyar webshop bővítménye kéri („Küldés fordításra”): a kérés sorba kerül.
 *  2. A köztes rendszer lekéri a teljes terméket, lefordítja, és VÁZLATKÉNT, ár nélkül feltölti a társoldalra.
 *  3. A társoldal visszaadja a termék szerkesztőlinkjét; ezt a köztes rendszer visszaküldi a magyar oldalnak,
 *     így a két termék szerkesztője egy kattintással elérhető egymásból.
 *
 * A szöveget és az EUR-árat ezután a társoldalon szerkesztik: a köztes rendszer a címhez, a leíráshoz és az árhoz
 * többé nem nyúl (csak külön megerősített újrafordításnál). A dátum, a képek és a szabad helyek maguktól követik a magyart.
 */
class TourPublisher
{
    public function __construct(
        private readonly OpenAiTranslator $translator = new OpenAiTranslator,
        private readonly SeatService $seats = new SeatService,
    ) {}

    /** A társoldal, ahová az adott webshop túrái kerülnek; null, ha nincs beállítva. */
    public static function targetFor(string $sourceSite): ?string
    {
        $target = HidSites::value($sourceSite, 'translate_to');

        return $target && filled(HidSites::value($target, 'secret')) ? (string) $target : null;
    }

    /**
     * Fordítási kérés rögzítése. Ha a túra már fent van a társoldalon, csak megerősítéssel ($force) fordít újra
     * (az felülírja az ott szerkesztett szöveget); megerősítés nélkül csak a dátum és a képek frissülnek.
     */
    public function request(string $sourceSite, int $productId, bool $force = false, ?string $by = null): TourPublication
    {
        $target = self::targetFor($sourceSite);
        if (! $target) {
            throw new RuntimeException('Az angol oldal összekötése nincs beállítva a köztes rendszerben (.env: HID_EXPLORERSKAYAKING_SECRET).');
        }

        $publication = TourPublication::firstOrNew([
            'source_site' => $sourceSite, 'source_product_id' => $productId, 'target_site' => $target,
        ]);

        if ($publication->remote_product_id !== null && ! $force) {
            $publication->needs_sync = true;
            $publication->sync_hash = null;
        } else {
            $publication->fill([
                'status' => TourPublication::SORBAN,
                'force' => $force && $publication->remote_product_id !== null,
                'error' => null,
                'attempts' => 0,
            ]);
        }

        $publication->fill(['requested_by' => $by ? mb_substr($by, 0, 190) : null, 'requested_at' => now()])->save();

        return $publication;
    }

    /** A sorban álló kérés feldolgozása: fordítás és feltöltés. A hibát a megjelenésre írja, nem dobja tovább. */
    public function process(TourPublication $publication): bool
    {
        $publication->forceFill(['status' => TourPublication::DOLGOZIK, 'started_at' => now()])->save();

        try {
            $translate = $publication->remote_product_id === null || $publication->force;
            $this->push($publication, $translate);

            $publication->forceFill(['status' => TourPublication::KESZ, 'force' => false, 'error' => null])->save();
            Activity::asSystem('Fordítás', fn () => Activity::log(
                'translated',
                ($translate ? 'Lefordítva és feltöltve' : 'Frissítve').' a(z) '.$publication->target_site.' oldalra',
                $publication->tour,
                ['source_product_id' => $publication->source_product_id, 'remote_product_id' => $publication->remote_product_id, 'warnings' => $publication->warnings],
            ));
            $ok = true;
        } catch (Throwable $e) {
            report($e);
            $publication->forceFill([
                'status' => TourPublication::HIBA,
                'error' => mb_substr($e->getMessage(), 0, 1000),
                'attempts' => (int) $publication->attempts + 1,
            ])->save();
            Activity::asSystem('Fordítás', fn () => Activity::log('error', 'Fordítási hiba: '.mb_substr($e->getMessage(), 0, 300), $publication->tour));
            $ok = false;
        }

        $this->pushLink($publication);

        return $ok;
    }

    /** A magyar termék változása után: dátum, képek, készlet és a „megváltozott a magyar szöveg” jelzés átvezetése (szöveg nélkül). */
    public function sync(TourPublication $publication): bool
    {
        if ($publication->remote_product_id === null) {
            return false;
        }

        try {
            $changedBefore = (bool) $publication->source_changed;
            $pushed = $this->push($publication, false);
            $publication->forceFill(['needs_sync' => false])->save();

            if ($pushed || $changedBefore !== (bool) $publication->source_changed) {
                $this->pushLink($publication);
            }

            return true;
        } catch (Throwable $e) {
            report($e);
            // A következő körben újrapróbálja; a korábbi állapot (és a feltöltött termék) érintetlen.
            $publication->forceFill(['attempts' => (int) $publication->attempts + 1])->save();

            return false;
        }
    }

    /** A magyar webshop termékszerkesztőjének értesítése: hol tart, és mi az angol termék linkje. */
    public function pushLink(TourPublication $publication): bool
    {
        try {
            WpClient::forSite($publication->source_site)->post('/links', [
                'product_id' => (int) $publication->source_product_id,
                'target' => $publication->toLink(),
            ], 15);

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** A társoldal jelzi a terméke változását (pl. közzétették): az állapot és a link frissül, a magyar oldal is megtudja. */
    public function noteRemoteProduct(string $targetSite, array $product): void
    {
        $publication = TourPublication::where('target_site', $targetSite)->where('remote_product_id', (int) ($product['id'] ?? 0))->first();
        if (! $publication) {
            return;
        }

        $publication->fill([
            'remote_status' => $product['status'] ?? $publication->remote_status,
            'view_url' => $product['permalink'] ?? $publication->view_url,
        ]);

        if ($publication->isDirty()) {
            $publication->save();
            $this->pushLink($publication);
        }
    }

    /**
     * Feltöltés a társoldalra. $translate = true: új termék vagy megerősített újrafordítás (szöveggel);
     * false: csak a dátum, a képek és a készlet. Visszaadja, hogy ment-e kérés a társoldalra.
     */
    private function push(TourPublication $publication, bool $translate): bool
    {
        $source = WpClient::forSite($publication->source_site)->get('/products/'.(int) $publication->source_product_id.'/full');

        $tour = Activity::asWebshop($publication->source_site, fn () => (new ProductImporter)->import($source, $publication->source_site));
        if (! $tour instanceof Tour) {
            throw new RuntimeException('Ez a termék nem túra: a neve nem dátummal kezdődik, vagy bérlet / utalvány.');
        }
        // A beolvasás közben a megjelenés jelzői változhattak (frissítendő): a friss sorral dolgozunk tovább.
        $publication->refresh();
        $publication->tour_id = $tour->id;

        $textHash = (string) ($source['text_hash'] ?? sha1(($source['name'] ?? '').($source['description'] ?? '').($source['short_description'] ?? '')));
        $payload = [
            'source' => [
                'site' => $publication->source_site,
                'product_id' => (int) $source['id'],
                'name' => (string) ($source['name'] ?? ''),
                'edit_url' => $source['edit_url'] ?? null,
                'view_url' => $source['permalink'] ?? null,
            ],
            'tour' => [
                'start_date' => $tour->start_date?->toDateString(),
                'end_date' => $tour->end_date?->toDateString(),
                'level' => $tour->level_min?->value,
                'type' => $tour->type?->value,
            ],
            'images' => array_values(array_map(fn (array $image) => [
                'source_id' => (int) ($image['id'] ?? 0),
                'url' => (string) ($image['url'] ?? ''),
                'alt' => '',
                'featured' => ! empty($image['featured']),
            ], array_filter((array) ($source['images'] ?? []), 'is_array'))),
            'stock' => HidSites::value($publication->target_site, 'push_stock') ? $this->seats->sellable($tour) : null,
        ];

        if ($translate) {
            $payload = array_merge($payload, $this->translated($source, $payload['images']));
            $payload['mode'] = $publication->remote_product_id === null ? 'create' : 'retranslate';
            $payload['source_changed'] = false;
            $warnings = $payload['warnings'];
            unset($payload['warnings']);
        } else {
            $payload['mode'] = 'sync';
            $payload['source_changed'] = $publication->source_hash !== null && $publication->source_hash !== $textHash;
            $warnings = $publication->warnings;
        }

        $syncHash = sha1(json_encode([$payload['tour'], array_column($payload['images'], 'source_id'), $payload['source_changed']]));
        $publication->fill(['seen_hash' => $source['content_hash'] ?? null, 'source_changed' => $payload['source_changed']]);

        if (! $translate && $publication->sync_hash === $syncHash) {
            $publication->save();

            return false;
        }

        $result = WpClient::forSite($publication->target_site)->post('/products', $payload, 120);
        if (empty($result['id'])) {
            throw new RuntimeException('A társoldal nem adta vissza a létrehozott termék azonosítóját.');
        }

        $publication->fill([
            'remote_product_id' => (int) $result['id'],
            'remote_status' => $result['status'] ?? $publication->remote_status,
            'edit_url' => $result['edit_url'] ?? $publication->edit_url,
            'view_url' => $result['view_url'] ?? $publication->view_url,
            'sync_hash' => $syncHash,
            'stock_pushed' => $payload['stock'],
            'warnings' => $warnings ?: null,
        ]);
        if ($translate) {
            $publication->fill(['source_hash' => $textHash, 'translated_at' => now()]);
        }
        $publication->save();

        return true;
    }

    /**
     * A termék szövegeinek fordítása és a társoldalnak szánt alakja.
     *
     * @return array{content: array, attributes: array, variations: array, images: array, warnings: array}
     */
    private function translated(array $source, array $images): array
    {
        // A választók (pl. „Fizetési opciók”) és a lehetőségeik feliratai egy listában mennek a fordítónak.
        $labels = [];
        $attributes = array_values(array_filter((array) ($source['attributes'] ?? []), 'is_array'));
        foreach ($attributes as $a => $attribute) {
            $labels[] = ['id' => "a{$a}", 'label' => (string) ($attribute['name'] ?? '')];
            foreach (array_values((array) ($attribute['options'] ?? [])) as $o => $option) {
                $labels[] = ['id' => "a{$a}o{$o}", 'label' => (string) ($option['label'] ?? '')];
            }
        }

        $alts = [];
        foreach ((array) ($source['images'] ?? []) as $image) {
            if (is_array($image) && trim((string) ($image['alt'] ?? '')) !== '') {
                $alts[] = ['id' => (string) (int) ($image['id'] ?? 0), 'alt' => (string) $image['alt']];
            }
        }

        $result = $this->translator->translate([
            'title' => (string) ($source['name'] ?? ''),
            'short_description' => (string) ($source['short_description'] ?? ''),
            'description' => (string) ($source['description'] ?? ''),
            'seo_title' => (string) ($source['seo']['title'] ?? ''),
            'seo_description' => (string) ($source['seo']['description'] ?? ''),
            'labels' => $labels,
            'image_alts' => $alts,
        ]);

        $label = collect($result['labels'])->pluck('label', 'id');
        $alt = collect($result['image_alts'])->pluck('alt', 'id');

        // A változatok: a magyar lehetőségek kulcsai helyett a lefordított feliratok; a típus (előleg / részlet / teljes) a magyarból.
        $outAttributes = [];
        $optionLabel = [];
        foreach ($attributes as $a => $attribute) {
            $options = [];
            foreach (array_values((array) ($attribute['options'] ?? [])) as $o => $option) {
                $translatedLabel = trim((string) ($label["a{$a}o{$o}"] ?? '')) ?: (string) ($option['label'] ?? '');
                $optionLabel[(string) ($attribute['key'] ?? $a)][(string) ($option['key'] ?? '')] = $translatedLabel;
                $options[] = $translatedLabel;
            }
            $outAttributes[] = [
                'name' => trim((string) ($label["a{$a}"] ?? '')) ?: (string) config('hid.translation.option_attribute', 'Payment options'),
                'options' => array_values(array_unique($options)),
            ];
        }

        $variations = [];
        foreach ((array) ($source['variations'] ?? []) as $variation) {
            if (! is_array($variation) || ($variation['status'] ?? 'publish') !== 'publish') {
                continue;
            }
            $values = [];
            foreach ($attributes as $a => $attribute) {
                $key = (string) ($attribute['key'] ?? $a);
                $chosen = (string) (((array) ($variation['attributes'] ?? []))[$key] ?? '');
                // Üres érték = „bármelyik” lehetőség.
                $values[] = $chosen === '' ? '' : ($optionLabel[$key][$chosen] ?? $chosen);
            }
            $variations[] = [
                'source_id' => (int) ($variation['id'] ?? 0),
                'options' => $values,
                'payment_type' => TourMapper::paymentOption($variation['label'] ?? null) ?? 'teljes',
            ];
        }

        foreach ($images as &$image) {
            $image['alt'] = (string) ($alt[(string) $image['source_id']] ?? '');
        }
        unset($image);

        return [
            'content' => [
                'title' => $result['title'],
                'slug' => $result['slug'],
                'short_description' => $result['short_description'],
                'description' => $result['description'],
                'seo_title' => $result['seo_title'],
                'seo_description' => $result['seo_description'],
            ],
            'attributes' => $outAttributes,
            'variations' => $variations,
            'images' => $images,
            'warnings' => TranslationCheck::numbers(
                ($source['short_description'] ?? '').' '.($source['description'] ?? ''),
                $result['short_description'].' '.$result['description'],
            ),
        ];
    }
}
