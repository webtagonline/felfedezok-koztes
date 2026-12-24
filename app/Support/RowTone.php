<?php

namespace App\Support;

use App\Enums\EntitlementStatus;
use App\Enums\HealthReview;
use App\Enums\RegistrationStatus;
use App\Enums\Signal;
use App\Enums\TaskStatus;
use App\Enums\TourStatus;
use App\Models\Participant;
use App\Models\PassEntitlement;
use App\Models\Payment;
use App\Models\Registration;
use App\Models\ShopOrder;
use App\Models\Task;
use App\Models\Tour;
use Illuminate\Support\HtmlString;

/**
 * Sorok állapot szerinti kiemelése a táblákban: a sor bal szélén színes sáv, a figyelmet kérő soroknál halvány háttér.
 * Egységes jelentés mindenhol: zöld = rendben, sárga = figyelni kell, piros = lejárt vagy baj van, halvány = lezárt.
 * A színeket a resources/css/felfedezok-theme.css adja (fz-row-*).
 */
class RowTone
{
    public const OK = 'fz-row-ok';

    public const WARN = 'fz-row-warn';

    public const ALERT = 'fz-row-alert';

    public const MUTED = 'fz-row-muted';

    public const INFO = 'fz-row-info';

    public const VIOLET = 'fz-row-violet';

    /** Túra: zöld, ha megvan a minimum; sárga, ha még nincs; piros, ha 30 napon belül indul és nincs meg. */
    public static function tour(Tour $tour): ?string
    {
        if ($tour->status === TourStatus::Elmaradt) {
            return self::MUTED;
        }
        if (! $tour->start_date || $tour->start_date->lt(today())) {
            return null;
        }
        if ($tour->signal() === Signal::Zold) {
            return self::OK;
        }

        return $tour->start_date->lte(today()->addDays(30)) ? self::ALERT : self::WARN;
    }

    /** Jelentkezés: zöld = kifizetve; sárga = van hátralék; piros = a hátralék határideje lejárt; halvány = lemondott. */
    public static function registration(Registration $registration): ?string
    {
        if (in_array($registration->status, [RegistrationStatus::Lemondva, RegistrationStatus::Visszaterites, RegistrationStatus::Atjelentkezett], true)) {
            return self::MUTED;
        }
        if ($registration->status === RegistrationStatus::Varolistas) {
            return self::INFO;
        }
        if ($registration->balance() > 0) {
            $deadline = $registration->effectiveDeadline();

            return $deadline && $deadline->lt(today()) ? self::ALERT : self::WARN;
        }

        return $registration->status === RegistrationStatus::Kifizetve ? self::OK : null;
    }

    /** Előlegek doboz: piros = van hátralékos és a határidő lejárt; sárga = van hátralékos; zöld = mindenki befizette. */
    public static function installments(int $deposit, int $missing, mixed $deadline): ?string
    {
        if ($missing > 0) {
            return $deadline && $deadline->lt(today()) ? self::ALERT : self::WARN;
        }

        return $deposit > 0 ? self::OK : null;
    }

    /** Webshop-rendelés állapota: sárga = fizetésre vár; halvány = törölt, sikertelen vagy visszatérített. */
    public static function order(ShopOrder $order): ?string
    {
        return match ($order->displayStatus()) {
            'cancelled', 'failed', 'refunded' => self::MUTED,
            'on-hold', 'pending' => self::WARN,
            default => null,
        };
    }

    /** Rendelés a történésekben: az állapot kiemelése, különben a fajta színe (kék = túra, lila = termék). */
    public static function orderKind(ShopOrder $order): string
    {
        return self::order($order) ?? ($order->kind === 'shop' ? self::VIOLET : self::INFO);
    }

    /** Befizetés: a visszatérítés (negatív összeg) piros. */
    public static function payment(Payment $payment): ?string
    {
        return (int) $payment->amount < 0 ? self::ALERT : null;
    }

    /** Teendő: piros = lejárt; sárga = három napon belül esedékes; halvány = kész. */
    public static function task(Task $task): ?string
    {
        if ($task->status === TaskStatus::Kesz) {
            return self::MUTED;
        }
        if (! $task->due_date) {
            return null;
        }
        if ($task->due_date->lt(today())) {
            return self::ALERT;
        }

        return $task->due_date->lte(today()->addDays(3)) ? self::WARN : null;
    }

    /** Adatlap: piros = egészségügyi egyeztetés kell; sárga = hiányzik az adatlap; zöld = rendben. */
    public static function participant(Participant $participant): string
    {
        if ($participant->health_review === HealthReview::Egyeztetni) {
            return self::ALERT;
        }

        return $participant->form_completed ? self::OK : self::WARN;
    }

    /** Bérletalkalom, utalvány: zöld = beváltható; halvány = beváltva; piros = lejárt. */
    public static function entitlement(PassEntitlement $entitlement): string
    {
        return match ($entitlement->displayStatus()) {
            EntitlementStatus::Szabad => self::OK,
            EntitlementStatus::Felhasznalt => self::MUTED,
            EntitlementStatus::Lejart => self::ALERT,
        };
    }

    /**
     * Jelmagyarázat a táblák és oldalak fölé.
     *
     * @param  array<string, string>  $items  szín (ok, warn, alert, info, violet, muted) => felirat
     */
    public static function legend(array $items): HtmlString
    {
        $html = '';
        foreach ($items as $tone => $label) {
            $html .= '<span><i class="fz-dot fz-dot-'.e($tone).'"></i>'.e($label).'</span>';
        }

        return new HtmlString('<span class="fz-legend">'.$html.'</span>');
    }
}
