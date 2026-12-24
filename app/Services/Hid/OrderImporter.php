<?php

namespace App\Services\Hid;

use App\Support\HidSites;
use App\Enums\Currency;
use App\Enums\EntitlementStatus;
use App\Enums\PaymentGateway;
use App\Enums\PaymentType;
use App\Enums\RegistrationStatus;
use App\Enums\TourType;
use App\Enums\TourStatus;
use App\Models\ExchangeRate;
use App\Models\Pass;
use App\Models\PassEntitlement;
use App\Models\Payment;
use App\Models\Registration;
use App\Models\ShopOrder;
use App\Models\Tour;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * WooCommerce-rendelés beolvasása.
 *  - Túratétel → jelentkezés (ügyfél + túra) és befizetés (rendelési tételenként egy), visszatérítés negatív befizetésként.
 *  - Bérlet → bérlet az ügyfélnél; minden más (felszerelés, explorersshop.hu) → SHOP-rendelés.
 *  - A rendelésből generált kuponok (ajándékutalvány, bérletalkalom) → a vevő „Bérletek és utalványok” füle;
 *    ha egy rendelésben ilyet váltanak be, az ott beváltottként jelenik meg.
 * Többször lefuttatva is ugyanazt az eredményt adja (a WooCommerce-azonosítók alapján frissít).
 */
class OrderImporter
{
    /** @var Closure(int): ?Tour|null Hiányzó túratermék lekérése és beolvasása (értesítés vagy migráció közben). */
    private ?Closure $productFetcher = null;

    public function withProductFetcher(?Closure $fetcher): static
    {
        $this->productFetcher = $fetcher;

        return $this;
    }

    /** @return array{registrations: int, payments: int, shop: int, passes: int, skipped: int} */
    public function import(array $order, string $site): array
    {
        $stats = ['registrations' => 0, 'payments' => 0, 'shop' => 0, 'passes' => 0, 'vouchers' => 0, 'skipped' => 0];
        $toursSite = (bool) HidSites::value($site, 'tours');
        // Társoldal (angol oldal): a termékei a magyar túrák megjelenései, a rendelései ugyanabba a túrába kerülnek.
        $mirrorSite = (bool) HidSites::value($site, 'mirror');
        $seats = new SeatService;

        DB::transaction(function () use ($order, $site, $toursSite, $mirrorSite, $seats, &$stats) {
            $status = (string) ($order['status'] ?? '');
            $isPaid = in_array($status, config('hid.paid_statuses'), true) || in_array($status, config('hid.refunded_statuses'), true);
            $isAwaiting = in_array($status, config('hid.awaiting_statuses'), true);
            $isCancelled = in_array($status, config('hid.cancelled_statuses'), true);

            $person = PersonResolver::fromBilling($order['billing'] ?? [], (int) ($order['customer_id'] ?? 0), $site);
            [$currency, $rate, $rateNote] = $this->currency($order);
            $shopItems = [];
            $tourItemIds = [];
            $touched = [];
            $passes = [];

            foreach ($order['items'] ?? [] as $item) {
                $tour = match (true) {
                    $toursSite => $this->tourFor($item, $site),
                    $mirrorSite => $seats->tourFor($site, (int) ($item['product_id'] ?? 0)),
                    default => null,
                };
                if ($tour) {
                    $tourItemIds[(int) ($item['id'] ?? 0)] = $tour->id;
                }

                if (! $tour) {
                    $productType = $toursSite ? $this->guessType($item) : null;
                    if ($productType === 'berlet' && $person && $isPaid) {
                        $passes[] = $this->pass($order, $item, $person->id);
                        $stats['passes']++;
                    } else {
                        $shopItems[] = $item;
                    }

                    continue;
                }

                if (! $person) {
                    $stats['skipped']++;

                    continue;
                }

                $existing = Registration::where('person_id', $person->id)->where('tour_id', $tour->id)->first();

                // Lemondott vagy sikertelen rendelés: a tételhez tartozó befizetés törlődik, új jelentkezés nem jön létre.
                if (! $isPaid && ! $isAwaiting) {
                    Payment::where('source_site', $site)->where('woo_item_id', $item['id'])->delete();
                    if ($existing) {
                        $touched[$existing->id] = $existing;
                    }
                    $stats['skipped']++;

                    continue;
                }

                $registration = $existing ?? Registration::create([
                    'person_id' => $person->id,
                    'tour_id' => $tour->id,
                    'headcount' => max(1, (int) $item['quantity']),
                    'status' => RegistrationStatus::Eloleg,
                    'source_channel' => $site,
                    'customer_note' => ($order['customer_note'] ?? '') ?: null,
                ]);
                $stats['registrations'] += $existing ? 0 : 1;

                // A jelentkezés dátuma a (legkorábbi) rendelés dátuma, nem az átvételé.
                $orderedAt = $this->date($order['date_created'] ?? null);
                if ($orderedAt && (! $registration->created_at || $orderedAt->lt($registration->created_at))) {
                    $registration->created_at = $orderedAt;
                    $registration->saveQuietly();
                }

                $type = $this->paymentType($item);

                // Az előleg vagy a teljes díj tétele mondja meg, hány helyet foglalt; a 2. részletnél ez nem változik.
                if (in_array($type, [PaymentType::Eloleg, PaymentType::Teljes], true) && (int) $item['quantity'] > $registration->headcount) {
                    $registration->headcount = (int) $item['quantity'];
                }

                // Devizás rendelésnél (angol oldal, EUR) a kedvezmény is forintra váltva kerül a jelentkezésre.
                $discount = (int) round(max(0, (float) $item['subtotal'] - (float) $item['total']) * ($rate ?? 1));
                if ($discount > $registration->discount_total) {
                    $registration->discount_total = $discount;
                }

                if (! $registration->customer_note && ! empty($order['customer_note'])) {
                    $registration->customer_note = $order['customer_note'];
                }
                $registration->save();

                if ($isPaid) {
                    $gross = (float) $item['total'] + (float) $item['total_tax'];

                    Payment::updateOrCreate(['source_site' => $site, 'woo_item_id' => (int) $item['id']], [
                        'registration_id' => $registration->id,
                        'woo_order_id' => (int) $order['id'],
                        'type' => $type,
                        'quantity' => max(1, (int) $item['quantity']),
                        'gateway' => $this->gateway($order),
                        'amount' => (int) round($gross * ($rate ?? 1)),
                        // Devizás befizetés: az eredeti összeg és az árfolyam is megmarad (a forintösszeg ebből számolódik).
                        'currency' => $currency,
                        'original_amount' => $rate !== null ? round($gross, 2) : null,
                        'exchange_rate' => $rate,
                        'paid_at' => $this->date($order['date_paid'] ?? null) ?? $this->date($order['date_created'] ?? null),
                        'woo_status' => $status,
                        'invoice_number' => $this->invoiceNumber($order),
                        'invoice_url' => $this->invoiceUrl($order),
                    ] + ($rateNote !== null ? ['note' => $rateNote] : []));
                    $stats['payments']++;
                } else {
                    // Fizetésre vár (pl. átutalás): a jelentkezés megvan, befizetés még nincs.
                    Payment::where('source_site', $site)->where('woo_item_id', $item['id'])->delete();
                }

                $touched[$registration->id] = $registration;
            }

            // Lemondott / sikertelen rendelés: a hozzá rögzített visszatérítések is törlődnek (nettó nem mozdult pénz).
            if (! $isPaid && ! $isAwaiting) {
                Payment::where('source_site', $site)->where('woo_order_id', (int) $order['id'])->whereNotNull('woo_refund_id')->delete();
            }

            // Visszatérítések: negatív befizetés az első túrás jelentkezésen.
            $refundTarget = $isPaid ? (reset($touched) ?: null) : null;
            foreach ($order['refunds'] ?? [] as $refund) {
                if (! $refundTarget) {
                    break;
                }
                Payment::updateOrCreate(['source_site' => $site, 'woo_refund_id' => (int) $refund['id']], [
                    'registration_id' => $refundTarget->id,
                    'woo_order_id' => (int) $order['id'],
                    'type' => PaymentType::Teljes,
                    'gateway' => $this->gateway($order),
                    'amount' => -1 * (int) round(abs((float) $refund['amount']) * ($rate ?? 1)),
                    'currency' => $currency,
                    'original_amount' => $rate !== null ? -1 * round(abs((float) $refund['amount']), 2) : null,
                    'exchange_rate' => $rate,
                    'paid_at' => $this->date($refund['date'] ?? null),
                    'woo_status' => 'refund',
                    'note' => trim('Visszatérítés '.($refund['reason'] ?? '')),
                ]);
            }

            foreach ($touched as $registration) {
                $this->refreshHeadcount($registration->fresh());
                $this->refreshStatus($registration->fresh(), $status);
            }

            // Közös helykezelés: a pénztárban zárolt hely a jelentkezéssel véglegessé vált (vagy a rendelés meghiúsult),
            // a webshopok készlete újra kimegy, és ha a túra túltelt, teendő készül az irodának.
            $seats->settle($site, $order);
            foreach (array_unique(array_map(fn ($registration) => (int) $registration->tour_id, $touched)) as $tourId) {
                if ($tour = Tour::find($tourId)) {
                    $seats->touch($tour);
                    $seats->flagOverbooking($tour);
                }
            }

            // Minden rendelés bekerül a Webshop-rendelések közé (a túrás is), a tételeknél jelölve, melyik túra.
            $shopTotal = array_sum(array_map(fn ($i) => (float) $i['total'] + (float) $i['total_tax'], $shopItems));
            $kind = match (true) {
                $tourItemIds === [] => 'shop',
                $shopItems === [] => 'tura',
                default => 'vegyes',
            };

            $shopOrder = ShopOrder::firstOrNew(['source_site' => $site, 'woo_order_id' => (int) $order['id']]);
            $shopOrder->fill($this->withoutJsonNoise($shopOrder, [
                    'number' => $order['number'] ?? null,
                    'person_id' => $person?->id,
                    'status' => $status,
                    'kind' => $kind,
                    'currency' => $order['currency'] ?? 'HUF',
                    'total' => (float) ($order['total'] ?? 0),
                    'shop_total' => $toursSite || $mirrorSite ? $shopTotal : (float) ($order['total'] ?? 0),
                    'total_refunded' => (float) ($order['total_refunded'] ?? 0),
                    // Visszatérítések egyenként: a bevétel a visszatérítés napján csökken (mint a WooCommerce-statisztikában).
                    'refunds' => array_values(array_map(fn ($refund) => [
                        'id' => (int) ($refund['id'] ?? 0),
                        'amount' => round(abs((float) ($refund['amount'] ?? 0)), 2),
                        'date' => $this->date($refund['date'] ?? null)?->toDateTimeString(),
                    ], $order['refunds'] ?? [])),
                    'payment_method' => $order['payment_method_title'] ?? $order['payment_method'] ?? null,
                    'ordered_at' => $this->date($order['date_created'] ?? null),
                    'paid_at' => $this->date($order['date_paid'] ?? null),
                    'items' => array_map(fn ($i) => [
                        'product_id' => $i['product_id'], 'name' => $i['name'], 'quantity' => $i['quantity'],
                        'total' => round((float) $i['total'] + (float) $i['total_tax'], 2),
                        'tour_id' => $tourItemIds[(int) ($i['id'] ?? 0)] ?? null,
                    ], $order['items'] ?? []),
                    'coupons' => $order['coupons'] ?? [],
                    'invoice_number' => $this->invoiceNumber($order),
            ], ['items', 'coupons', 'refunds']))->save();
            if ($kind !== 'tura') {
                $stats['shop']++;
            }

            // A rendelésből generált kuponok (ajándékutalvány, bérletalkalom) a vevőnél jelennek meg…
            if ($person) {
                $stats['vouchers'] += $this->vouchers($order, $site, $person->id, $rate, $passes);
            }
            // …és amit ebben a rendelésben váltottak be, az beváltottként.
            $this->redeem($order, $site, $isPaid || $isAwaiting, reset($touched) ?: null);
        });

        return $stats;
    }

    /**
     * A létszám a rendelésekből: az előleg- és teljes díjas tételek mennyiségének összege
     * (két külön rendelés egy-egy főre = 2 fő; a 2. részlet nem új hely).
     */
    public function refreshHeadcount(Registration $registration): void
    {
        $seats = (int) $registration->payments()->where('amount', '>', 0)
            ->whereIn('type', [PaymentType::Eloleg, PaymentType::Teljes])->sum('quantity');

        if ($seats > 0 && $seats !== (int) $registration->headcount) {
            $registration->update(['headcount' => $seats]);
        }
    }

    /**
     * Az automatikusan kezelt állapotokat (előleg / kifizetve) a befizetésekből számolja.
     * A kézzel beállított állapotot (várólista, átjelentkezett) nem írja felül.
     */
    public function refreshStatus(Registration $registration, string $orderStatus): void
    {
        $auto = [RegistrationStatus::Eloleg, RegistrationStatus::Kifizetve, RegistrationStatus::Lemondva, RegistrationStatus::Visszaterites];
        if (! in_array($registration->status, $auto, true)) {
            return;
        }

        $paid = (int) $registration->payments()->sum('amount');
        $hasPayments = $registration->payments()->where('amount', '>', 0)->exists();
        $due = $registration->amountDue();
        $orderPaid = in_array($orderStatus, config('hid.paid_statuses'), true);
        // Csak előleget fizetett: van befizetése, és mind előleg típusú (2. részlet / teljes díj nincs).
        $depositOnly = $registration->payments()->where('amount', '>', 0)->exists()
            && ! $registration->payments()->where('amount', '>', 0)->where('type', '!=', PaymentType::Eloleg)->exists();

        // Teljesen kifizetett helyek: a „teljes díj” és a „2. részlet” tételek mennyisége.
        $fullyPaidSeats = (int) $registration->payments()->where('amount', '>', 0)
            ->whereIn('type', [PaymentType::Teljes, PaymentType::Reszlet])->sum('quantity');
        $seatsCovered = $orderPaid && $fullyPaidSeats > 0 && $fullyPaidSeats >= (int) $registration->headcount;

        // Kedvezménnyel (kupon, tagi ár, kosárkedvezmény) fizetett teljes díj: a különbözet kedvezmény, nem hátralék.
        // (Devizás befizetésnél az EUR-ár nem a forintár átváltása, ott a különbözet nem kedvezmény.)
        $foreign = $registration->payments()->whereNotNull('original_amount')->exists();
        if ($seatsCovered && $due > $paid && $paid > 0 && ! $foreign) {
            $registration->discount_total = (int) $registration->discount_total + ($due - $paid);
            $due = $registration->amountDue();
        }

        $registration->status = match (true) {
            in_array($orderStatus, config('hid.refunded_statuses'), true) && $paid <= 0 => RegistrationStatus::Visszaterites,
            ! $hasPayments && in_array($orderStatus, config('hid.cancelled_statuses'), true) => RegistrationStatus::Lemondva,
            $due > 0 && $paid >= $due => RegistrationStatus::Kifizetve,
            $seatsCovered => RegistrationStatus::Kifizetve,
            // Nincs fizetendő (bérlettel, kuponnal, 0 Ft-ért foglalt alkalom), vagy a túrának nincs ára,
            // de a rendelés fizetve és nem csak előleg ment be: kifizetett.
            $due <= 0 && $orderPaid && ! $depositOnly => RegistrationStatus::Kifizetve,
            default => RegistrationStatus::Eloleg,
        };

        if ($registration->status === RegistrationStatus::Lemondva && ! $registration->cancelled_at) {
            $registration->cancelled_at = today();
        }

        $registration->save();
    }

    private function tourFor(array $item, string $site): ?Tour
    {
        $productId = (int) $item['product_id'];
        $tour = $productId > 0 ? Tour::where('woo_product_id', $productId)->first() : null;

        if (! $tour && $productId > 0 && $this->productFetcher) {
            $tour = ($this->productFetcher)($productId);
        }

        // A terméket azóta törölték (vagy nem kérhető le), de a tétel neve dátumos túra: a rendelésből készül el.
        return $tour ?? $this->tourFromItem($item, $site);
    }

    /** Túra a rendelési tételből, ha a webshopban már nincs meg a termék. */
    private function tourFromItem(array $item, string $site): ?Tour
    {
        $productId = (int) $item['product_id'];
        $name = (string) ($item['name'] ?? '');

        // A változatos termék tételneve: „TERMÉK - Felnőtt” / „TERMÉK - Előleg”: a változat neve lejön.
        foreach ((array) ($item['attributes'] ?? []) as $value) {
            $value = trim((string) $value);
            if ($value !== '' && str_ends_with($name, ' - '.$value)) {
                $name = mb_substr($name, 0, mb_strlen($name) - mb_strlen(' - '.$value));
            }
        }

        $parsed = TourMapper::parseName($name);
        $type = TourMapper::type(['name' => $name, 'categories' => []]);

        if ($productId <= 0 || $parsed === null || in_array($type, config('hid.non_tour_types', []), true)) {
            return null;
        }

        $tour = Tour::firstOrNew(['woo_product_id' => $productId]);

        if (! $tour->exists) {
            $tour->fill([
                'source_site' => $site,
                'name' => $parsed['name'],
                'start_date' => $parsed['start'],
                'end_date' => $parsed['end'],
                'type' => TourType::tryFrom($type) ?? TourType::Tura,
                'status' => $parsed['end']->lt(today()) ? TourStatus::Lezajlott : TourStatus::Meghirdetett,
                'woo_status' => 'torolt',
            ]);

            // Teljes díjas tételből az ár is ismert.
            if ($this->paymentType($item) === PaymentType::Teljes && (int) $item['quantity'] > 0 && (float) $item['subtotal'] > 0) {
                $tour->price_full = (int) round((float) $item['subtotal'] / (int) $item['quantity']);
            }

            $tour->save();
        }

        return $tour;
    }

    private function guessType(array $item): string
    {
        return TourMapper::type(['name' => $item['name'] ?? '', 'categories' => []]);
    }

    private function paymentType(array $item): PaymentType
    {
        // A társoldalra feltöltött változat a típusát külön is hordozza (a felirata szabadon átírható).
        if ($type = PaymentType::tryFrom((string) ($item['payment_type'] ?? ''))) {
            return $type;
        }

        foreach ((array) ($item['attributes'] ?? []) as $value) {
            if ($type = TourMapper::paymentOption($value)) {
                return PaymentType::from($type);
            }
        }

        return PaymentType::from(TourMapper::paymentOption($item['name'] ?? '') ?? 'teljes');
    }

    /**
     * A rendelés pénzneme. Forintnál nincs átváltás; EUR/GBP esetén az adatbázis árfolyama, annak híján a tartalék
     * árfolyam (config/felfedezok.php) – ilyenkor a befizetés megjegyzésében látszik, hogy becsült.
     *
     * @return array{0: Currency, 1: ?float, 2: ?string} pénznem, árfolyam (forintnál null), megjegyzés
     */
    private function currency(array $order): array
    {
        $currency = Currency::tryFrom(strtoupper((string) ($order['currency'] ?? 'HUF'))) ?? Currency::HUF;
        if ($currency === Currency::HUF) {
            return [$currency, null, null];
        }

        $paidAt = $this->date($order['date_paid'] ?? null) ?? $this->date($order['date_created'] ?? null);
        $rate = ExchangeRate::rateFor($currency->value, $paidAt);
        if ($rate) {
            return [$currency, (float) $rate, null];
        }

        $fallback = (float) config('felfedezok.tartalek_arfolyam.'.$currency->value, 0);
        if ($fallback <= 0) {
            throw new \RuntimeException("Nincs {$currency->value}-árfolyam a rendelés napjára, és tartalék árfolyam sincs beállítva.");
        }

        return [$currency, $fallback, "Becsült árfolyam ({$fallback} Ft/{$currency->value}): a rendelés napjára nincs árfolyam az adatbázisban."];
    }

    private function gateway(array $order): PaymentGateway
    {
        $method = strtolower((string) ($order['payment_method'] ?? ''));

        return match (true) {
            str_contains($method, 'barion') => PaymentGateway::Barion,
            str_contains($method, 'stripe') => PaymentGateway::Stripe,
            $method === 'bacs' => PaymentGateway::Atutalas,
            $method === 'cod' => PaymentGateway::Keszpenz,
            (float) ($order['total'] ?? 0) <= 0 && ! empty($order['coupons']) => PaymentGateway::Kupon,
            default => PaymentGateway::Kezi,
        };
    }

    private function pass(array $order, array $item, int $personId): Pass
    {
        preg_match(config('hid.pass_sessions_pattern'), (string) $item['name'], $m);

        return Pass::updateOrCreate(
            ['woo_order_id' => (int) $order['id'], 'person_id' => $personId, 'name' => $item['name']],
            [
                'total_sessions' => (int) ($m[1] ?? 0) * max(1, (int) $item['quantity']),
                'purchased_at' => $this->date($order['date_paid'] ?? null) ?? $this->date($order['date_created'] ?? null),
            ],
        );
    }

    /**
     * A rendelésből keletkezett kuponok (a webshopban a Smart Coupons generálja: ajándékutalvány, bérletalkalom)
     * kuponkódonként egy sorral a vevő „Bérletek és utalványok” fülére kerülnek. Az érték a vásárláskori összeg,
     * a lejárat és a beváltottság a webshopbeli kuponé. Újraolvasva ugyanazt a sort frissíti (a kód egyedi).
     *
     * @param  list<Pass>  $passes  az ebben a rendelésben vett bérletek
     */
    private function vouchers(array $order, string $site, int $personId, ?float $rate, array $passes): int
    {
        $coupons = array_values(array_filter(
            (array) ($order['generated_coupons'] ?? []),
            fn ($coupon) => is_array($coupon) && $this->code($coupon['code'] ?? '') !== '',
        ));
        if ($coupons === []) {
            return 0;
        }

        // Mi a neve: ha a rendelésben egyetlen bérlet van (és utalvány nincs), a bérlet alkalmai; különben az utalványtétel neve.
        $voucherItems = array_values(array_filter((array) ($order['items'] ?? []), fn ($item) => $this->guessType($item) === 'utalvany'));
        $pass = count($passes) === 1 && $voucherItems === [] ? $passes[0] : null;
        $label = match (true) {
            $pass !== null => null,
            count($voucherItems) === 1 => mb_substr((string) $voucherItems[0]['name'], 0, 250),
            $voucherItems !== [] => 'Ajándékutalvány',
            default => 'Kupon',
        };
        $buyerEmail = mb_strtolower(trim((string) ($order['billing']['email'] ?? '')));

        foreach ($coupons as $coupon) {
            $code = $this->code($coupon['code']);
            $entitlement = PassEntitlement::firstOrNew(['coupon_code' => $code]);
            $recipient = mb_strtolower(trim((string) ($coupon['email'] ?? '')));
            $amount = (float) ($coupon['amount'] ?? 0);

            $entitlement->fill([
                // Ha az iroda közben másik vendéghez tette át (pl. a megajándékozotthoz), ott marad.
                'person_id' => $entitlement->exists ? $entitlement->person_id : $personId,
                'pass_id' => $entitlement->pass_id ?? $pass?->id,
                'label' => $entitlement->label ?: $label,
                'source_site' => $site,
                'woo_order_id' => (int) $order['id'],
                'recipient_email' => $recipient !== '' && $recipient !== $buyerEmail ? mb_substr($recipient, 0, 250) : null,
                'value_huf' => $amount > 0 ? (int) round($amount * ($rate ?? 1)) : $entitlement->value_huf,
                'expires_at' => $this->date($coupon['date_expires'] ?? null)?->toDateString() ?? $entitlement->expires_at,
            ]);

            $exists = ($coupon['exists'] ?? true) !== false;
            if (($this->usedUp($coupon) || ! $exists) && ! $entitlement->used_order_id) {
                $usedIn = $this->redeemingOrder($site, $code, (int) $order['id']);
                if ($usedIn) {
                    $entitlement->fill([
                        'status' => EntitlementStatus::Felhasznalt,
                        'used_order_id' => $usedIn->woo_order_id,
                        'used_at' => $usedIn->ordered_at,
                        'used_registration_id' => Payment::where('source_site', $site)->where('woo_order_id', $usedIn->woo_order_id)
                            ->whereNotNull('registration_id')->value('registration_id'),
                    ]);
                } elseif ($exists) {
                    $entitlement->status = EntitlementStatus::Felhasznalt;
                } elseif (! $entitlement->exists || $entitlement->status === EntitlementStatus::Szabad) {
                    // A kupon már nincs meg a webshopban, és beváltó rendelés sem ismert: nem váltható be.
                    $entitlement->status = EntitlementStatus::Lejart;
                }
            }

            $entitlement->save();
        }

        return count($coupons);
    }

    /**
     * Beváltás: a rendelésben használt kuponok közül azok, amelyek a webshopból jöttek (utalvány, bérletalkalom),
     * beváltottá válnak ezzel a rendeléssel. Lemondott vagy sikertelen rendelésnél újra beválthatók lesznek.
     */
    private function redeem(array $order, string $site, bool $live, ?Registration $registration): void
    {
        $orderId = (int) $order['id'];
        $codes = $live ? array_values(array_unique(array_filter(array_map(fn ($code) => $this->code($code), (array) ($order['coupons'] ?? []))))) : [];

        PassEntitlement::where('source_site', $site)->where('used_order_id', $orderId)
            ->when($codes !== [], fn ($query) => $query->whereNotIn('coupon_code', $codes))
            ->get()
            ->each(fn (PassEntitlement $entitlement) => $entitlement->update([
                'status' => EntitlementStatus::Szabad, 'used_order_id' => null, 'used_at' => null, 'used_registration_id' => null,
            ]));

        if ($codes === []) {
            return;
        }

        $states = [];
        foreach ((array) ($order['used_coupons'] ?? []) as $state) {
            if (is_array($state)) {
                $states[$this->code($state['code'] ?? '')] = $state;
            }
        }

        PassEntitlement::where('source_site', $site)->whereIn('coupon_code', $codes)->get()
            ->each(function (PassEntitlement $entitlement) use ($order, $orderId, $registration, $states) {
                // Többször használható kupon (pl. egyenleg), amelyen még maradt: nem számít beváltottnak.
                $state = $states[$entitlement->coupon_code] ?? null;
                if ($state && ($state['exists'] ?? true) !== false && ! $this->usedUp($state)) {
                    return;
                }

                $entitlement->update([
                    'status' => EntitlementStatus::Felhasznalt,
                    'used_order_id' => $orderId,
                    'used_at' => $this->date($order['date_created'] ?? null),
                    'used_registration_id' => $registration?->id,
                ]);
            });
    }

    /** A webshop szerint elfogyott-e a kupon: elérte a használati korlátját, vagy az egyenlege nulla. */
    private function usedUp(array $coupon): bool
    {
        $limit = (int) ($coupon['usage_limit'] ?? 0);

        return ($limit > 0 && (int) ($coupon['usage_count'] ?? 0) >= $limit)
            || (($coupon['discount_type'] ?? '') === 'smart_coupon' && isset($coupon['balance']) && (float) $coupon['balance'] <= 0);
    }

    /** A már átvett rendelések közül az, amelyik ezt a kupont használta (a lemondottak nem számítanak). */
    private function redeemingOrder(string $site, string $code, int $exceptOrderId): ?ShopOrder
    {
        return ShopOrder::where('source_site', $site)
            ->where('woo_order_id', '!=', $exceptOrderId)
            // Előszűrés szövegként (a kis- és nagybetű nem számít); a pontos egyezést lejjebb a kódok összevetése adja.
            ->whereRaw('LOWER(CAST(coupons AS CHAR)) LIKE ?', ['%'.$code.'%'])
            ->whereNotIn('status', (array) config('hid.cancelled_statuses'))
            ->orderByDesc('ordered_at')
            ->get()
            ->first(fn (ShopOrder $candidate) => in_array($code, array_map(fn ($used) => $this->code($used), (array) $candidate->coupons), true));
    }

    private function code(mixed $code): string
    {
        return mb_strtolower(trim((string) $code));
    }

    private function invoiceNumber(array $order): ?string
    {
        foreach ((array) ($order['invoice_meta'] ?? []) as $key => $value) {
            if ($value !== '' && preg_match('/(name|number|szam|invoice_id)$/i', $key) && ! str_starts_with((string) $value, 'http')) {
                return mb_substr((string) $value, 0, 190);
            }
        }

        return null;
    }

    private function invoiceUrl(array $order): ?string
    {
        foreach ((array) ($order['invoice_meta'] ?? []) as $value) {
            if (str_starts_with((string) $value, 'http')) {
                return mb_substr((string) $value, 0, 250);
            }
        }

        return null;
    }

    /**
     * A JSON-mezők változatlan tartalma ne számítson módosításnak. Az adatbázis a mentett JSON-t átrendezheti
     * (kulcssorrend, 94000 ↔ 94000.0), ettől minden újraolvasás „módosítás” lenne a naplóban: ilyenkor a meglévő érték marad.
     */
    private function withoutJsonNoise(ShopOrder $existing, array $attributes, array $jsonKeys): array
    {
        if (! $existing->exists) {
            return $attributes;
        }

        foreach ($jsonKeys as $key) {
            if ($existing->{$key} !== null && $this->canonical($existing->{$key}) === $this->canonical($attributes[$key] ?? null)) {
                $attributes[$key] = $existing->{$key};
            }
        }

        return $attributes;
    }

    private function canonical(mixed $value): string
    {
        $normalize = function (mixed $item) use (&$normalize): mixed {
            if (is_array($item)) {
                $item = array_map($normalize, $item);
                if (! array_is_list($item)) {
                    ksort($item);
                }

                return $item;
            }

            return is_int($item) || is_float($item) ? (float) $item : $item;
        };

        return (string) json_encode($normalize($value ?? []));
    }

    private function date(?string $value): ?Carbon
    {
        return $value ? Carbon::parse($value)->setTimezone(config('app.timezone')) : null;
    }
}
