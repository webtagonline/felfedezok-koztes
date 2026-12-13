<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\Present;
use App\Models\NewsletterCampaign;
use App\Models\NewsletterList;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('hirlevel-kampanyok')]
#[Title('Hírlevél-kampányok és listák')]
#[Description('A Mailster hírlevél-kampányok eredményei (kiküldve, megnyitás, kattintás, leiratkozás, arányok) és a listák feliratkozói, valamint a feliratkozók megoszlása állapot szerint. Kampányt küldeni vagy listát módosítani ezen a kapcsolaton nem lehet.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class HirlevelKampanyokTool extends KikotoTool
{
    /** A Mailster feliratkozói állapotai. */
    private const SUBSCRIBER_STATUSES = [0 => 'megerősítésre vár', 1 => 'feliratkozott', 2 => 'leiratkozott', 3 => 'visszapattant', 4 => 'hibás'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'tol' => $schema->string()->format('date')->description('Csak az ettől a naptól kiküldött kampányok (ÉÉÉÉ-HH-NN). Alapból az utóbbi 12 hónap.'),
            'webshop' => $schema->string()->enum(array_keys(config('hid.sites', [])))->description('Csak ennek a webshopnak a kampányai.'),
            'limit' => $schema->integer()->min(1)->max(200)->description('Legfeljebb ennyi kampány (alap: 30).'),
        ];
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $data = $request->validate([
            'tol' => ['nullable', 'date'],
            'webshop' => ['nullable', 'string', 'max:40'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ]);

        $from = $this->date($data['tol'] ?? null, $this->today()->subMonths(12));
        $site = $data['webshop'] ?? null;

        $campaigns = NewsletterCampaign::query()
            ->when($site, fn (Builder $q) => $q->where('source_site', $site))
            ->where(fn (Builder $q) => $q->where('finished_at', '>=', $from)->orWhere('scheduled_at', '>=', $from)
                ->orWhere(fn (Builder $n) => $n->whereNull('finished_at')->whereNull('scheduled_at')))
            ->orderByDesc('finished_at')->orderByDesc('scheduled_at')
            ->limit($this->limit($request, 30))
            ->get();

        $sent = $campaigns->where('sent', '>', 0);

        return Response::structured([
            'idoszak_kezdete' => $from->toDateString(),
            'osszesito' => [
                'kampanyok' => $campaigns->count(),
                'kikuldve' => (int) $sent->sum('sent'),
                'atlagos_megnyitasi_arany_szazalek' => $sent->sum('sent') ? round($sent->sum('opens') / $sent->sum('sent') * 100, 1) : null,
                'atlagos_kattintasi_arany_szazalek' => $sent->sum('sent') ? round($sent->sum('clicks') / $sent->sum('sent') * 100, 1) : null,
            ],
            'kampanyok' => $campaigns->map(fn (NewsletterCampaign $c) => Present::campaign($c))->all(),
            'listak' => NewsletterList::query()
                ->when($site, fn (Builder $q) => $q->where('source_site', $site))
                ->orderByDesc('subscribers')
                ->get()
                ->map(fn (NewsletterList $l) => ['id' => $l->id, 'webshop' => $l->source_site, 'nev' => $l->name, 'feliratkozok' => (int) $l->subscribers])
                ->all(),
            'feliratkozok_allapot_szerint' => NewsletterSubscriber::query()
                ->when($site, fn (Builder $q) => $q->where('source_site', $site))
                ->selectRaw('status, count(*) as db')->groupBy('status')->pluck('db', 'status')
                ->mapWithKeys(fn ($count, $status) => [self::SUBSCRIBER_STATUSES[(int) $status] ?? (string) $status => (int) $count])
                ->all(),
        ]);
    }
}
