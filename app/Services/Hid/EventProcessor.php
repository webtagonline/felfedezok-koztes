<?php

namespace App\Services\Hid;

use App\Models\HidEvent;
use Throwable;

/** A webshop értesítéseinek feldolgozása: eseményfajtánként csoportosítva, azonosító szerint lekéri és beolvassa a tételeket. */
class EventProcessor
{
    public function process(string $site, int $limit = 500): array
    {
        $events = HidEvent::where('source_site', $site)
            ->whereIn('status', ['pending', 'failed'])
            ->where('attempts', '<', HidEvent::MAX_ATTEMPTS)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($events->isEmpty()) {
            return [];
        }

        $sync = SyncService::forSite($site);
        $done = [];

        // Előbb a termékek és a rendelések, hogy a résztvevők már meglévő jelentkezéshez kerüljenek.
        $order = ['product', 'order', 'participants_of_order', 'participant', 'subscriber', 'campaign'];

        foreach ($order as $type) {
            $group = $events->where('event', $type);
            if ($group->isEmpty()) {
                continue;
            }

            $ids = $group->pluck('object_id')->unique()->values()->all();

            try {
                match ($type) {
                    'product' => $sync->fetchProducts($ids),
                    'order' => $sync->fetchOrders($ids),
                    'participants_of_order' => $sync->fetchParticipants($ids, 'order_ids'),
                    'participant' => $sync->fetchParticipants($ids),
                    'subscriber' => $sync->fetchSubscribers($ids),
                    'campaign' => $sync->fetchCampaigns($ids),
                };

                HidEvent::whereIn('id', $group->pluck('id'))->update(['status' => 'done', 'processed_at' => now(), 'error' => null]);
                $done[$type] = count($ids);
            } catch (Throwable $e) {
                HidEvent::whereIn('id', $group->pluck('id'))->update([
                    'status' => 'failed',
                    'error' => mb_substr($e->getMessage(), 0, 2000),
                ]);
                HidEvent::whereIn('id', $group->pluck('id'))->increment('attempts');
                report($e);
            }
        }

        // Ismeretlen eseményfajta: nincs mit tenni vele.
        HidEvent::whereIn('id', $events->whereNotIn('event', $order)->pluck('id'))->update(['status' => 'ignored', 'processed_at' => now()]);

        return $done;
    }
}
