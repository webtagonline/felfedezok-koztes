<?php

namespace App\Filament\Pages;

use App\Filament\Resources\People\PersonResource;
use App\Filament\Resources\Registrations\RegistrationResource;
use App\Filament\Resources\Tours\TourResource;
use App\Models\HidEvent;
use App\Models\HidSyncState;
use App\Models\NewsletterList;
use App\Models\NewsletterSubscriber;
use App\Models\Participant;
use App\Models\Registration;
use App\Models\ShopOrder;
use App\Support\HidSites;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use UnitEnum;

/** A legfrissebb történések a webshopból: rendelések, jelentkezések, adatlapok, hírlevél-feliratkozások, fülekre bontva. */
class Tortenesek extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bolt';

    protected static string|UnitEnum|null $navigationGroup = 'Túrák';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Történések';

    protected static ?string $title = 'Történések';

    protected static ?string $slug = 'tortenesek';

    protected string $view = 'filament.pages.tortenesek';

    private const LIMIT = 60;

    private const SUBSCRIBER_STATUSES = [0 => 'megerősítésre vár', 1 => 'feliratkozott', 2 => 'leiratkozott', 3 => 'visszapattant', 4 => 'hibás'];

    #[Url(as: 'ful')]
    public string $tab = 'rendelesek';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isOffice();
    }

    public function tabs(): array
    {
        $since = now()->subDays(7);

        return [
            'rendelesek' => ['Rendelések', ShopOrder::whereNotIn('source_site', self::shopSites())->where('ordered_at', '>=', $since)->count()],
            'bolt' => ['Bolt-vásárlások ('.implode(', ', self::shopSites()).')', ShopOrder::whereIn('source_site', self::shopSites())->where('ordered_at', '>=', $since)->count()],
            // Az adatlapnál a hozzá tartozó jelentkezés (rendelés) dátuma számít: az átvett régi adatlapok ne látsszanak frissnek.
            'adatlapok' => ['Adatlapok', Participant::whereHas('registration', fn ($q) => $q->where('created_at', '>=', $since))->count()],
            'hirlevel' => ['Hírlevél-feliratkozások', NewsletterSubscriber::where('subscribed_at', '>=', $since)->count()],
        ];
    }

    /** A webshopból várakozó (még fel nem dolgozott) értesítések: ha sok, a cron nem fut. */
    public function backlog(): array
    {
        $lastSync = HidSyncState::max('last_synced_at');

        return [
            'pending' => HidEvent::where('status', 'pending')->count(),
            'oldest' => HidEvent::where('status', 'pending')->min('created_at'),
            // Ha az utolsó szinkron friss, a cron fut: a sor csak feldolgozásra vár, a rendelések közben is megjönnek.
            'syncing' => $lastSync !== null && Carbon::parse($lastSync)->gt(now()->subMinutes(40)),
        ];
    }

    public function rows(): array
    {
        return match ($this->tab) {
            'bolt' => $this->orders(self::shopSites()),
            'adatlapok' => $this->participants(),
            'hirlevel' => $this->subscribers(),
            default => $this->orders(),
        };
    }

    /** A bolt (nem túrákat áruló, nem társoldal) webshopjai: jelenleg az explorersshop.hu. */
    public static function shopSites(): array
    {
        return array_keys(array_filter(HidSites::all(), fn ($site) => is_array($site) && empty($site['tours']) && empty($site['mirror'])));
    }

    /** A túrás webshop(ok) rendelései, vagy a megadott oldalaké (a bolt füle). */
    private function orders(?array $sites = null): array
    {
        return ShopOrder::with('person')
            ->when($sites !== null, fn ($query) => $query->whereIn('source_site', $sites), fn ($query) => $query->whereNotIn('source_site', self::shopSites()))
            ->orderByDesc('ordered_at')->limit(self::LIMIT)->get()
            ->map(fn (ShopOrder $o) => [
                'mikor' => $o->ordered_at,
                'cim' => '#'.($o->number ?? $o->woo_order_id).' · '.($o->person?->full_name ?? '–'),
                'link' => $o->person ? PersonResource::getUrl('edit', ['record' => $o->person_id]) : null,
                'reszlet' => collect($o->items)->map(fn ($i) => $i['quantity'].' × '.$i['name'])->implode(', '),
                'cimke' => ['tura' => 'Túra', 'shop' => 'Termék', 'vegyes' => 'Túra + termék'][$o->kind] ?? $o->kind,
                'allapot' => \App\Filament\Resources\ShopOrders\ShopOrderResource::STATUSES[$o->displayStatus()] ?? $o->status,
                'szin' => match ($o->displayStatus()) {
                    'processing', 'completed' => 'success',
                    'on-hold', 'pending' => 'warning',
                    'cancelled', 'failed', 'refunded' => 'danger',
                    default => 'gray',
                },
                'tone' => \App\Support\RowTone::orderKind($o),
                'cimkeSzin' => $o->kind === 'shop' ? 'violet' : 'info',
                'osszeg' => (int) $o->total,
            ])->all();
    }

    private function participants(): array
    {
        // Csak név és túra: egészségügyi vagy más adatlap-részlet itt nem jelenik meg.
        return Participant::with('registration.tour')->orderByDesc('id')->limit(self::LIMIT)->get()
            ->map(fn (Participant $p) => [
                'mikor' => $p->registration?->created_at,
                'cim' => $p->name ?: '–',
                'link' => $p->registration?->tour ? TourResource::getUrl('edit', ['record' => $p->registration->tour_id]) : null,
                'reszlet' => $p->registration?->tour ? $p->registration->tour->start_date?->format('Y.m.d.').' '.$p->registration->tour->name : '–',
                'cimke' => $p->form_completed ? 'kitöltve' : 'hiányos',
                'cimkeSzin' => $p->form_completed ? 'ok' : 'warn',
                'tone' => $p->form_completed ? \App\Support\RowTone::OK : \App\Support\RowTone::WARN,
                'allapot' => null,
                'osszeg' => null,
            ])->all();
    }

    private function subscribers(): array
    {
        $lists = NewsletterList::pluck('name', 'mailster_id');

        return NewsletterSubscriber::with('person')->orderByDesc('subscribed_at')->limit(self::LIMIT)->get()
            ->map(fn (NewsletterSubscriber $s) => [
                'mikor' => $s->subscribed_at,
                'cim' => trim(($s->last_name ?? '').' '.($s->first_name ?? '')) ?: $s->email,
                'link' => $s->person_id ? PersonResource::getUrl('edit', ['record' => $s->person_id]) : null,
                'reszlet' => $s->email.(($s->lists ?? []) ? ' · '.collect($s->lists)->map(fn ($id) => $lists[$id] ?? "#{$id}")->implode(', ') : ''),
                'cimke' => $s->source_site,
                'allapot' => self::SUBSCRIBER_STATUSES[(int) $s->status] ?? (string) $s->status,
                'szin' => match ((int) $s->status) {
                    1 => 'success',
                    0 => 'warning',
                    default => 'gray',
                },
                'tone' => match ((int) $s->status) {
                    1 => \App\Support\RowTone::OK,
                    0 => \App\Support\RowTone::WARN,
                    default => \App\Support\RowTone::MUTED,
                },
                'osszeg' => null,
            ])->all();
    }

    public static function ago(?Carbon $time): string
    {
        return $time ? $time->locale('hu')->diffForHumans() : '–';
    }
}
