<?php

namespace App\Mcp\Tools;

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

#[Name('ugyfelek-keresese')]
#[Title('Ügyfél keresése')]
#[Description('Ügyfél (jelentkező) keresése név, e-mail-cím vagy telefonszám alapján. Visszaadja az azonosítót, elérhetőséget, szintet, hírlevél-feliratkozást és a jelentkezések számát. Az előzményekhez használd utána az ugyfel-elozmenyei eszközt.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class UgyfelekKereseseTool extends KikotoTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'kereses' => $schema->string()->description('Név (vagy részlete), e-mail-cím vagy telefonszám.')->required(),
            'limit' => $schema->integer()->min(1)->max(200)->description('Legfeljebb ennyi ügyfél (alap: 20).'),
        ];
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $data = $request->validate([
            'kereses' => ['required', 'string', 'min:2', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ], ['kereses.required' => 'Adj meg legalább 2 karaktert a kereséshez (név, e-mail vagy telefonszám).']);

        $confirmed = fn (Builder $q) => $q->whereIn('status', Tour::CONFIRMED_STATUSES);

        $people = $this->searchPeople(Person::query(), $data['kereses'])
            ->withCount(['registrations', 'registrations as visszaigazolt_jelentkezesek' => $confirmed])
            ->orderBy('last_name')->orderBy('first_name')
            ->limit($this->limit($request, 20))
            ->get();

        return Response::structured([
            'talalat' => $people->count(),
            'ugyfelek' => $people->map(fn (Person $p) => Present::person($p) + [
                'jelentkezesek' => (int) $p->registrations_count,
                'visszaigazolt_jelentkezesek' => (int) $p->visszaigazolt_jelentkezesek,
            ])->all(),
        ]);
    }
}
