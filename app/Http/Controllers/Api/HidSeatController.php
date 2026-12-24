<?php

namespace App\Http\Controllers\Api;

use App\Services\Hid\SeatService;
use App\Support\Activity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Közös helykezelés a webshopok pénztárának: a megrendelés gomb megnyomásakor a bővítmény itt kérdezi meg,
 * van-e elég hely, és a fizetés idejére itt zárolja. Aláírt kérés (VerifyHidSignature).
 *
 * A válasz mindig 200: „ok: false” azt jelenti, hogy nincs elég hely. Bármi más (időtúllépés, 5xx) a bővítmény
 * szemében kapcsolati hiba: akkor a rendelést átengedi, és e-mailt küld az adminnak.
 */
class HidSeatController
{
    public function hold(Request $request, SeatService $seats): JsonResponse
    {
        $site = (string) $request->attributes->get('hid_site');

        $items = collect($request->input('items', []))
            ->filter(fn ($item) => is_array($item) && (int) ($item['product_id'] ?? 0) > 0)
            ->take(50)
            ->map(fn (array $item) => [
                'product_id' => (int) $item['product_id'],
                'quantity' => (int) ($item['quantity'] ?? 1),
                'label' => isset($item['label']) ? mb_substr((string) $item['label'], 0, 250) : null,
                'name' => isset($item['name']) ? mb_substr((string) $item['name'], 0, 250) : null,
                'payment_type' => isset($item['payment_type']) ? (string) $item['payment_type'] : null,
            ])
            ->values()
            ->all();

        $session = $request->input('session');
        $result = $seats->hold($site, is_string($session) && $session !== '' ? mb_substr($session, 0, 64) : null, $items);

        if (! $result['ok']) {
            Activity::asWebshop($site, fn () => Activity::log(
                'seats_refused',
                'Nincs elég hely: a pénztár nem engedte tovább a rendelést',
                null,
                ['items' => $result['items']],
            ));
        }

        return response()->json($result);
    }

    public function release(Request $request, SeatService $seats): JsonResponse
    {
        $released = $seats->release((string) $request->attributes->get('hid_site'), (string) $request->input('token', ''));

        return response()->json(['ok' => true, 'released' => $released]);
    }
}
