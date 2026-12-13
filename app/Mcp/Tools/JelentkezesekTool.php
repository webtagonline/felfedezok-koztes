<?php

namespace App\Mcp\Tools;

use App\Enums\RegistrationStatus;
use App\Mcp\Support\Present;
use App\Models\Registration;
use App\Models\Tour;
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

#[Name('jelentkezesek')]
#[Title('Jelentkezések')]
#[Description('Jelentkezések keresése: ki jelentkezett, kinek van hátraléka, kinek jár le a fizetési határideje a következő napokban, kik jelentkeztek egy adott nap óta. Alapból a még el nem kezdődött túrák élő (nem lemondott) jelentkezései. Egy jelentkezésnél: ügyfél, túra, létszám, fizetendő, befizetett, hátralék, határidő, kitöltött adatlapok.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class JelentkezesekTool extends KikotoTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'tura_id' => $schema->integer()->min(1)->description('Csak ennek a túrának a jelentkezései.'),
            'ugyfel_id' => $schema->integer()->min(1)->description('Csak ennek az ügyfélnek a jelentkezései.'),
            'kereses' => $schema->string()->description('Részlet az ügyfél nevéből, e-mail-címéből vagy telefonszámából.'),
            'allapot' => $schema->string()->enum(array_column(RegistrationStatus::cases(), 'value'))->description('Csak ilyen állapotú jelentkezések (pl. eloleg, kifizetve, varolistas, lemondva).'),
            'csak_hatralekos' => $schema->boolean()->description('Csak akiknek még van fizetnivalójuk.'),
            'hatarido_napon_belul' => $schema->integer()->min(0)->max(365)->description('Csak hátralékosok, akiknek a fizetési határideje ennyi napon belül van (vagy már lejárt).'),
            'jelentkezett_ota' => $schema->string()->format('date')->description('Csak az ezen a napon vagy azóta beérkezett jelentkezések (ÉÉÉÉ-HH-NN).'),
            'korabbi_turak_is' => $schema->boolean()->description('A már elkezdődött vagy lezajlott túrák jelentkezései is (alap: nem).'),
            'limit' => $schema->integer()->min(1)->max(200)->description('Legfeljebb ennyi jelentkezés (alap: 50).'),
        ];
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $data = $request->validate([
            'tura_id' => ['nullable', 'integer'],
            'ugyfel_id' => ['nullable', 'integer'],
            'kereses' => ['nullable', 'string', 'max:100'],
            'allapot' => ['nullable', 'in:'.implode(',', array_column(RegistrationStatus::cases(), 'value'))],
            'csak_hatralekos' => ['nullable', 'boolean'],
            'hatarido_napon_belul' => ['nullable', 'integer', 'min:0', 'max:365'],
            'jelentkezett_ota' => ['nullable', 'date'],
            'korabbi_turak_is' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ]);

        $today = $this->today();
        $dueWithin = $data['hatarido_napon_belul'] ?? null;
        $onlyDebtors = ($data['csak_hatralekos'] ?? false) || $dueWithin !== null;
        $since = $this->date($data['jelentkezett_ota'] ?? null);
        $includePast = ($data['korabbi_turak_is'] ?? false) || filled($data['tura_id'] ?? null) || filled($data['ugyfel_id'] ?? null);

        $statuses = filled($data['allapot'] ?? null)
            ? [$data['allapot']]
            : array_map(fn (RegistrationStatus $s) => $s->value, [...Tour::CONFIRMED_STATUSES, RegistrationStatus::Varolistas]);

        if ($onlyDebtors && blank($data['allapot'] ?? null)) {
            $statuses = array_map(fn (RegistrationStatus $s) => $s->value, Tour::CONFIRMED_STATUSES);
        }

        $rows = Registration::query()
            ->withOverview()
            ->whereIn('status', $statuses)
            ->when($data['tura_id'] ?? null, fn (Builder $q, int $id) => $q->where('tour_id', $id))
            ->when($data['ugyfel_id'] ?? null, fn (Builder $q, int $id) => $q->where('person_id', $id))
            ->when($since, fn (Builder $q) => $q->where('created_at', '>=', $since))
            ->when(! $includePast, fn (Builder $q) => $q->whereHas('tour', fn (Builder $t) => $t->whereDate('start_date', '>=', $today)))
            ->when($data['kereses'] ?? null, fn (Builder $q, string $search) => $q->whereHas('person', fn (Builder $p) => $this->searchPeople($p, $search)))
            ->get()
            ->when($onlyDebtors, fn ($c) => $c->filter(fn (Registration $r) => $r->balance() > 0))
            ->when($dueWithin !== null, fn ($c) => $c->filter(fn (Registration $r) => $r->effectiveDeadline() !== null
                && $r->effectiveDeadline()->lte($today->addDays($dueWithin))))
            ->sortBy([
                fn (Registration $a, Registration $b) => ($a->tour?->start_date?->timestamp ?? 0) <=> ($b->tour?->start_date?->timestamp ?? 0),
                fn (Registration $a, Registration $b) => $a->id <=> $b->id,
            ])
            ->values();

        $limit = $this->limit($request);

        return Response::structured([
            'talalat' => $rows->count(),
            'megjelenitve' => min($limit, $rows->count()),
            'osszes_hatralek_huf' => $rows->sum(fn (Registration $r) => $r->balance()),
            'jelentkezesek' => $rows->take($limit)->map(fn (Registration $r) => Present::registration($r))->all(),
        ]);
    }
}
