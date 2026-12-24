<?php

namespace App\Services\Hid;

use App\Enums\TaskStatus;
use App\Enums\TourStatus;
use App\Models\SeatHold;
use App\Models\Task;
use App\Models\Tour;
use App\Models\TourPublication;
use App\Support\HidSites;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Közös helykezelés: a szabad helyeket a köztes rendszer tartja nyilván, a webshopok rendeléskor tőle kérnek helyet.
 *
 *  szabad hely = maximális létszám − helyet foglaló jelentkezések − élő zárolások
 *
 * Ha a túrának nincs megadva maximális létszáma, a köztes rendszer nem korlátoz („nem kezelt”): a webshop saját készlete dönt.
 * A létszám a túrához tartozik: az előleg és a teljes díj ugyanabból a keretből fogy, a 2. és 3. részlet nem foglal új helyet.
 */
class SeatService
{
    /** A webshop termékéhez tartozó túra: a magyar oldalon a termékazonosító, a társoldalon a megjelenés alapján. */
    public function tourFor(string $site, int $productId): ?Tour
    {
        if ($productId <= 0) {
            return null;
        }

        if (HidSites::value($site, 'mirror')) {
            return TourPublication::where('target_site', $site)->where('remote_product_id', $productId)->first()?->tour;
        }

        if (! HidSites::value($site, 'tours')) {
            return null;
        }

        return Tour::where('woo_product_id', $productId)->first();
    }

    /** Szabad helyek száma; null, ha a túrának nincs megadva maximális létszáma (nem kezelt). */
    public function free(Tour $tour): ?int
    {
        if ($tour->capacity_max === null) {
            return null;
        }

        $held = (int) SeatHold::where('tour_id', $tour->id)->active()->sum('seats');
        $taken = (int) $tour->registrations()->whereIn('status', Tour::CONFIRMED_STATUSES)->sum('headcount');

        return max(0, (int) $tour->capacity_max - $taken - $held);
    }

    /** Betelt, lezárt, lezajlott, elmaradt vagy már elkezdődött túra: új helyet nem lehet rá foglalni. */
    public function isClosed(Tour $tour): bool
    {
        return in_array($tour->status, [TourStatus::Betelt, TourStatus::Lezart, TourStatus::Lezajlott, TourStatus::Elmaradt], true)
            || ($tour->start_date !== null && $tour->start_date->lte(today()));
    }

    /** A webshopban megjelenítendő készlet: mint a szabad hely, de lezárt túrára 0 (a társoldalon se lehessen rá jelentkezni). */
    public function sellable(Tour $tour): ?int
    {
        return $this->isClosed($tour) ? 0 : $this->free($tour);
    }

    /** Foglal-e helyet a kosártétel: az előleg és a teljes díj igen, a további részletek nem. */
    public function takesSeat(array $item): bool
    {
        $type = $item['payment_type'] ?? null;

        if (! in_array($type, ['eloleg', 'reszlet', 'teljes'], true)) {
            $type = TourMapper::paymentOption($item['label'] ?? null) ?? TourMapper::paymentOption($item['name'] ?? null) ?? 'teljes';
        }

        return $type !== 'reszlet';
    }

    /**
     * Helyek ellenőrzése és zárolása a fizetés idejére.
     *
     * @param  array<int, array{product_id: int, quantity: int, label?: ?string, name?: ?string, payment_type?: ?string}>  $items
     * @return array{ok: bool, token: ?string, expires_at: ?string, items: array<int, array>}
     */
    public function hold(string $site, ?string $session, array $items): array
    {
        return DB::transaction(function () use ($site, $session, $items) {
            // Ugyanannak a kosárnak a korábbi próbálkozása (pl. sikertelen fizetés után újra megrendeli): a régi zárolás megszűnik.
            if ($session) {
                SeatHold::where('site', $site)->where('session', $session)->whereNull('woo_order_id')->delete();
            }

            $needs = [];
            foreach ($items as $item) {
                $productId = (int) ($item['product_id'] ?? 0);
                $quantity = max(0, (int) ($item['quantity'] ?? 0));
                $tour = $this->tourFor($site, $productId);

                if (! $tour || $quantity === 0 || ! $this->takesSeat($item)) {
                    continue;
                }

                $needs[$tour->id]['seats'] = ($needs[$tour->id]['seats'] ?? 0) + $quantity;
                $needs[$tour->id]['product_id'] = $productId;
            }

            $lines = [];
            $short = false;
            foreach ($needs as $tourId => $need) {
                // A sor zárolása: két egyidejű rendelés közül a második megvárja az elsőt, és már a csökkent helyszámot látja.
                $tour = Tour::whereKey($tourId)->lockForUpdate()->first();
                $free = $this->mayBook($site, $tour) ? $this->free($tour) : 0;

                $lines[$tourId] = [
                    'product_id' => $need['product_id'],
                    'tour_id' => $tourId,
                    'requested' => $need['seats'],
                    'free' => $free,
                    'managed' => $free !== null,
                    'ok' => $free === null || $need['seats'] <= $free,
                ];
                $short = $short || ! $lines[$tourId]['ok'];
            }

            if ($short) {
                return ['ok' => false, 'token' => null, 'expires_at' => null, 'items' => array_values($lines)];
            }

            $token = null;
            $expires = now()->addMinutes(max(1, (int) config('hid.hold_minutes', 30)));

            foreach ($lines as $tourId => $line) {
                if (! $line['managed']) {
                    continue;
                }
                $token ??= Str::random(40);
                SeatHold::create([
                    'tour_id' => $tourId, 'site' => $site, 'token' => $token, 'session' => $session,
                    'seats' => $line['requested'], 'expires_at' => $expires,
                ]);
            }

            return [
                'ok' => true,
                'token' => $token,
                'expires_at' => $token ? $expires->toIso8601String() : null,
                'items' => array_values($lines),
            ];
        });
    }

    /** A zárolás feloldása (a webshop jelzi, hogy a rendelés meghiúsult). */
    public function release(string $site, string $token): int
    {
        return $token === '' ? 0 : SeatHold::where('site', $site)->where('token', $token)->delete();
    }

    /**
     * A rendelés beolvasásakor: a kifizetett (vagy fizetésre váró) rendelés jelentkezéssé vált, a lemondott meghiúsult –
     * a zárolásra egyik esetben sincs már szükség. A még fizetés alatt álló rendelés zárolása megmarad a lejáratáig.
     */
    public function settle(string $site, array $order): void
    {
        $token = (string) ($order['hid_hold'] ?? '');
        if ($token === '') {
            return;
        }

        $status = (string) ($order['status'] ?? '');
        $final = array_merge(
            (array) config('hid.paid_statuses'), (array) config('hid.awaiting_statuses'),
            (array) config('hid.cancelled_statuses'), (array) config('hid.refunded_statuses'),
        );

        $holds = SeatHold::where('site', $site)->where('token', $token);

        in_array($status, $final, true)
            ? $holds->delete()
            : $holds->update(['woo_order_id' => (int) ($order['id'] ?? 0)]);
    }

    /** Túlfoglalás (pl. a zárolás lejárta után érkezett meg a fizetés, és közben betelt a túra): teendő az irodának. */
    public function flagOverbooking(Tour $tour): ?Task
    {
        if ($tour->capacity_max === null) {
            return null;
        }

        $taken = (int) $tour->registrations()->whereIn('status', Tour::CONFIRMED_STATUSES)->sum('headcount');
        if ($taken <= (int) $tour->capacity_max) {
            return null;
        }

        $title = 'Túlfoglalás: '.$taken.' fő a(z) '.(int) $tour->capacity_max.' helyre';

        return Task::query()
            ->where('taskable_type', $tour->getMorphClass())->where('taskable_id', $tour->id)
            ->where('status', TaskStatus::Nyitott)->where('title', 'like', 'Túlfoglalás:%')
            ->first()
            ?? Task::create([
                'title' => $title,
                'notes' => 'A túrára több jelentkezés érkezett, mint a maximális létszám. Ellenőrizd a jelentkezéseket, és egyeztess az érintettekkel.',
                'due_date' => today(),
                'status' => TaskStatus::Nyitott,
                'taskable_type' => $tour->getMorphClass(),
                'taskable_id' => $tour->id,
            ]);
    }

    /** A túra készletét újra el kell küldeni a webshopoknak (rendelés érkezett, a webshop közben maga is csökkentette). */
    public function touch(Tour $tour): void
    {
        Tour::whereKey($tour->id)->update(['stock_pushed' => null]);
        TourPublication::where('tour_id', $tour->id)->update(['stock_pushed' => null]);
    }

    /**
     * A társoldalon csak nyitott túrára lehet helyet foglalni. A magyar oldalon a termék maga dönt (ott az iroda
     * a terméket veszi le vagy állítja át), a köztes rendszer csak a létszámot nézi.
     */
    private function mayBook(string $site, Tour $tour): bool
    {
        return ! HidSites::value($site, 'mirror') || ! $this->isClosed($tour);
    }
}
