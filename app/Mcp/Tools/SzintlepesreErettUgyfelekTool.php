<?php

namespace App\Mcp\Tools;

use App\Enums\Level;
use App\Enums\TourStatus;
use App\Mcp\Support\Present;
use App\Models\Person;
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

#[Name('szintlepesre-erett-ugyfelek')]
#[Title('Szintlépésre érett ügyfelek')]
#[Description('Azok az ügyfelek, akik a jelenlegi szintjükön (kezdő vagy középhaladó; szint nélkül kezdőnek számít) az utóbbi időszakban legalább N túrát teljesítettek, így ajánlható nekik a következő szint. Csak javaslat, a szintet az iroda állítja át.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SzintlepesreErettUgyfelekTool extends KikotoTool
{
    private const NEXT = ['kezdo' => 'kozephalado', 'kozephalado' => 'halado'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'min_tura' => $schema->integer()->min(1)->max(20)->description('Legalább ennyi teljesített túra a jelenlegi szinten (alap: 3).'),
            'honap' => $schema->integer()->min(1)->max(120)->description('Ennyi hónapra visszamenőleg számít (alap: 24).'),
            'limit' => $schema->integer()->min(1)->max(200)->description('Legfeljebb ennyi ügyfél (alap: 50).'),
        ];
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $data = $request->validate([
            'min_tura' => ['nullable', 'integer', 'min:1', 'max:20'],
            'honap' => ['nullable', 'integer', 'min:1', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ]);

        $minTours = (int) ($data['min_tura'] ?? 3);
        $today = $this->today();
        $since = $today->subMonths((int) ($data['honap'] ?? 24));

        $registrations = Registration::query()
            ->with(['tour', 'person'])
            ->whereIn('status', Tour::CONFIRMED_STATUSES)
            ->whereNotNull('person_id')
            ->whereHas('tour', fn (Builder $t) => $t
                ->whereDate('end_date', '<', $today)
                ->whereDate('start_date', '>=', $since)
                ->where('status', '!=', TourStatus::Elmaradt))
            ->whereHas('person', fn (Builder $p) => $p->whereNull('level')->orWhereIn('level', array_keys(self::NEXT)))
            ->get();

        $rows = $registrations
            ->groupBy('person_id')
            ->map(function ($items) {
                /** @var Person $person */
                $person = $items->first()->person;
                $level = $person->level?->value ?? Level::Kezdo->value;
                $atLevel = $items->filter(fn (Registration $r) => $r->tour->level_min?->value === $level
                    || $r->tour->level_max?->value === $level
                    || ($level === Level::Kezdo->value && $r->tour->level_min === null && $r->tour->level_max === null));

                return ['person' => $person, 'level' => $level, 'count' => $atLevel->count(), 'last' => $atLevel->max(fn (Registration $r) => $r->tour->start_date)];
            })
            ->filter(fn (array $row) => $row['count'] >= $minTours)
            ->sortByDesc('count')
            ->values();

        $limit = $this->limit($request);

        return Response::structured([
            'feltetel' => ['min_tura' => $minTours, 'idoszak_kezdete' => $since->toDateString()],
            'talalat' => $rows->count(),
            'ugyfelek' => $rows->take($limit)->map(fn (array $row) => Present::person($row['person']) + [
                'jelenlegi_szint' => Level::from($row['level'])->getLabel(),
                'javasolt_szint' => Level::from(self::NEXT[$row['level']])->getLabel(),
                'teljesitett_turak_ezen_a_szinten' => $row['count'],
                'utolso_tura' => $row['last']?->toDateString(),
            ])->all(),
        ]);
    }
}
