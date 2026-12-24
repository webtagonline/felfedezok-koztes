<?php

namespace App\Http\Controllers\Api;

use App\Models\TourPublication;
use App\Services\Hid\TourPublisher;
use App\Services\Translation\OpenAiTranslator;
use App\Support\Activity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * „Küldés fordításra”: a magyar webshop termékszerkesztője kéri, hogy a túra kerüljön fel az angol oldalra.
 * A kérés sorba kerül; a fordítást és a feltöltést az időzített feladat végzi (hid:forditas), és amikor elkészült,
 * a köztes rendszer visszaküldi a webshopnak az angol termék linkjét.
 */
class HidTranslateController
{
    public function __invoke(Request $request, TourPublisher $publisher, OpenAiTranslator $translator): JsonResponse
    {
        $site = (string) $request->attributes->get('hid_site');
        $ids = collect((array) $request->input('product_ids', [$request->input('product_id')]))
            ->map(fn ($id) => (int) $id)->filter(fn (int $id) => $id > 0)->unique()->take(50)->values();

        if ($ids->isEmpty()) {
            return response()->json(['ok' => false, 'error' => 'Hiányzik a termék azonosítója.'], 422);
        }
        if (! TourPublisher::targetFor($site)) {
            return response()->json(['ok' => false, 'error' => 'Az angol oldal összekötése nincs beállítva a köztes rendszerben.'], 422);
        }
        if (! $translator->configured()) {
            return response()->json(['ok' => false, 'error' => 'A köztes rendszerben nincs megadva az OpenAI-kulcs (OPENAI_API_KEY), ezért nem tud fordítani.'], 422);
        }

        $force = $request->boolean('force');
        $by = $request->input('by');
        $results = [];

        foreach ($ids as $id) {
            try {
                $publication = $publisher->request($site, $id, $force, is_string($by) ? $by : null);
                $results[] = ['product_id' => $id, 'ok' => true] + $publication->toLink() + [
                    'queued' => $publication->status === TourPublication::SORBAN,
                ];
            } catch (Throwable $e) {
                report($e);
                $results[] = ['product_id' => $id, 'ok' => false, 'error' => mb_substr($e->getMessage(), 0, 300)];
            }
        }

        Activity::asWebshop($site, fn () => Activity::log(
            'translate_requested',
            'Fordításra küldve: '.$ids->map(fn ($id) => '#'.$id)->implode(', ').($force ? ' (újrafordítás)' : ''),
            null,
            ['by' => $by, 'force' => $force],
        ));

        return response()->json(['ok' => true, 'results' => $results], 202);
    }
}
