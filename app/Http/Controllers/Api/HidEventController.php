<?php

namespace App\Http\Controllers\Api;

use App\Jobs\ProcessHidEvents;
use App\Models\HidEvent;
use App\Support\Activity;
use App\Support\HidSites;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** A webshop értesítéseit fogadja („order 1234 megváltozott”), és sorba teszi a feldolgozáshoz. */
class HidEventController
{
    public const EVENTS = ['ping', 'product', 'order', 'participants_of_order', 'participant', 'subscriber', 'campaign'];

    public function __invoke(Request $request): JsonResponse
    {
        $site = $request->attributes->get('hid_site');
        // Amit ettől az oldaltól nem kérünk (pl. a bolt termékmentései), azt el sem tesszük, és a naplóba sem kerül.
        $accepts = HidSites::accepts($site);
        $events = collect($request->input('events', []))
            ->filter(fn ($e) => is_array($e) && in_array($e['event'] ?? null, self::EVENTS, true)
                && ($e['event'] === 'ping' || in_array($e['event'], $accepts, true)))
            ->take(500);

        $stored = 0;
        foreach ($events as $event) {
            if ($event['event'] === 'ping') {
                continue;
            }

            // Ugyanarra a tételre már várakozó értesítés elég egyszer (pl. készletváltozásnál sokszor jön).
            $pending = HidEvent::where('source_site', $site)->where('event', $event['event'])
                ->where('object_id', (int) ($event['id'] ?? 0))->where('status', 'pending')->exists();

            if (! $pending) {
                HidEvent::create([
                    'source_site' => $site,
                    'event' => $event['event'],
                    'object_id' => (int) ($event['id'] ?? 0),
                    'occurred_at' => isset($event['at']) ? Carbon::parse($event['at']) : now(),
                ]);
            }
            $stored++;
        }

        if ($stored > 0) {
            ProcessHidEvents::dispatch($site);

            Activity::asWebshop($site, fn () => Activity::log(
                'notified',
                'Értesítés: '.$events->where('event', '!=', 'ping')->map(fn ($e) => $e['event'].' #'.($e['id'] ?? '?'))->take(10)->implode(', ').($stored > 10 ? ' …' : ''),
                null,
                ['events' => $events->values()->all()],
            ));
        }

        return response()->json(['ok' => true, 'received' => $stored, 'accepts' => $accepts], 202);
    }
}
