<?php

namespace App\Mcp\Tools;

use App\Enums\TourStatus;
use App\Mcp\Support\Present;
use App\Models\Person;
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

#[Name('inaktiv-ugyfelek')]
#[Title('Inaktív ügyfelek')]
#[Description('Korábban már túrázó ügyfelek, akik N hónapja (alap: 12) nem voltak túrán és jelenleg sincs jelentkezésük – megkereséshez, visszacsábító kampányhoz. Kérhető csak a hírlevélre feliratkozottak listája.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class InaktivUgyfelekTool extends KikotoTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'honap' => $schema->integer()->min(1)->max(120)->description('Legalább ennyi hónapja nem volt túrán (alap: 12).'),
            'csak_hirlevel' => $schema->boolean()->description('Csak a hírlevélre feliratkozottak.'),
            'limit' => $schema->integer()->min(1)->max(200)->description('Legfeljebb ennyi ügyfél (alap: 50).'),
        ];
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $data = $request->validate([
            'honap' => ['nullable', 'integer', 'min:1', 'max:120'],
            'csak_hirlevel' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ]);

        $cutoff = $this->today()->subMonths((int) ($data['honap'] ?? 12));
        // Szűrőkben Builder, betöltésnél Relation érkezik: ezért nincs típus.
        $confirmed = fn ($r) => $r->whereIn('status', Tour::CONFIRMED_STATUSES);

        $people = Person::query()
            ->whereHas('registrations', fn (Builder $r) => $confirmed($r)->whereHas('tour', fn (Builder $t) => $t->where('status', '!=', TourStatus::Elmaradt)))
            ->whereDoesntHave('registrations', fn (Builder $r) => $confirmed($r)->whereHas('tour', fn (Builder $t) => $t->whereDate('start_date', '>=', $cutoff)))
            ->when($data['csak_hirlevel'] ?? false, fn (Builder $q) => $q->where('newsletter', true))
            ->withCount(['registrations as teljesitett_turak' => $confirmed])
            ->with(['registrations' => fn ($r) => $confirmed($r)->with('tour')])
            ->get()
            ->map(function (Person $p) {
                $last = $p->registrations->map(fn ($r) => $r->tour)->filter()->sortByDesc(fn ($t) => $t->start_date?->timestamp ?? 0)->first();

                return Present::person($p) + [
                    'teljesitett_turak' => (int) $p->teljesitett_turak,
                    'utolso_tura' => $last ? Present::tourRef($last) : null,
                ];
            })
            ->sortByDesc(fn (array $row) => $row['teljesitett_turak'])
            ->values();

        $limit = $this->limit($request);

        return Response::structured([
            'utolso_tura_elott' => $cutoff->toDateString(),
            'talalat' => $people->count(),
            'ugyfelek' => $people->take($limit)->all(),
        ]);
    }
}
