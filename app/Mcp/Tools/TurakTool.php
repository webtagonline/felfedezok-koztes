<?php

namespace App\Mcp\Tools;

use App\Enums\TourStatus;
use App\Enums\TourType;
use App\Mcp\Support\Present;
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

#[Name('turak')]
#[Title('Túrák listája')]
#[Description('Túrák egy időszakban, létszámmal, szabad helyekkel, minimumlétszámmal és árakkal. Szűrhető kategóriára (tengeri, hazai, képzés), állapotra, névre; kérhető csak a minimum alatti vagy csak a szabad hellyel rendelkező túrák listája. Alapból a mától számított 6 hónap túrái.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class TurakTool extends KikotoTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'tol' => $schema->string()->format('date')->description('Ettől a kezdőnaptól (ÉÉÉÉ-HH-NN). Alapból ma.'),
            'ig' => $schema->string()->format('date')->description('Eddig a kezdőnapig (ÉÉÉÉ-HH-NN). Alapból ma + 6 hónap.'),
            'kategoria' => $schema->string()->enum(['tengeri', 'hazai', 'kepzes'])->description('tengeri, hazai (nem tengeri túrák) vagy kepzes (képzés és medencés alkalom).'),
            'allapot' => $schema->string()->enum(array_column(TourStatus::cases(), 'value'))->description('Csak ilyen állapotú túrák.'),
            'kereses' => $schema->string()->description('Részlet a túra nevéből vagy kódjából.'),
            'csak_minimum_alatt' => $schema->boolean()->description('Csak azok, amelyek még nem érték el a minimumlétszámot.'),
            'csak_szabad_hellyel' => $schema->boolean()->description('Csak azok, ahol van még szabad hely.'),
            'limit' => $schema->integer()->min(1)->max(200)->description('Legfeljebb ennyi túra (alap: 50).'),
        ];
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $data = $request->validate([
            'tol' => ['nullable', 'date'],
            'ig' => ['nullable', 'date'],
            'kategoria' => ['nullable', 'in:tengeri,hazai,kepzes'],
            'allapot' => ['nullable', 'in:'.implode(',', array_column(TourStatus::cases(), 'value'))],
            'kereses' => ['nullable', 'string', 'max:100'],
            'csak_minimum_alatt' => ['nullable', 'boolean'],
            'csak_szabad_hellyel' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ]);

        $from = $this->date($data['tol'] ?? null, $this->today());
        $to = $this->date($data['ig'] ?? null, $from->addMonths(6));

        if ($to->lt($from)) {
            return $this->fail('Az „ig” dátum nem lehet korábbi a „tol” dátumnál.');
        }

        $tours = Tour::query()
            ->withOverview()
            ->whereNotIn('type', [TourType::Berlet, TourType::Utalvany])
            ->whereDate('start_date', '>=', $from)
            ->whereDate('start_date', '<=', $to)
            ->category($data['kategoria'] ?? null)
            ->when($data['allapot'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($data['kereses'] ?? null, fn (Builder $q, string $search) => $q->where(fn (Builder $w) => $w
                ->where('name', 'like', '%'.$search.'%')->orWhere('code', 'like', '%'.$search.'%')))
            ->orderBy('start_date')
            ->get()
            ->map(fn (Tour $tour) => Present::tour($tour))
            ->when($data['csak_minimum_alatt'] ?? false, fn ($c) => $c->where('minimum_alatt', true))
            ->when($data['csak_szabad_hellyel'] ?? false, fn ($c) => $c->filter(fn (array $t) => $t['szabad_hely'] === null || $t['szabad_hely'] > 0))
            ->values();

        $limit = $this->limit($request);

        return Response::structured([
            'idoszak' => ['tol' => $from->toDateString(), 'ig' => $to->toDateString()],
            'talalat' => $tours->count(),
            'megjelenitve' => min($limit, $tours->count()),
            'turak' => $tours->take($limit)->all(),
        ]);
    }
}
