<?php

namespace App\Mcp\Tools;

use App\Enums\EntitlementStatus;
use App\Mcp\Support\Present;
use App\Models\Pass;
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

#[Name('berletek')]
#[Title('Bérletek')]
#[Description('Bérletek a hátralévő alkalmakkal és a lejárattal. Szűrhető ügyfélre és arra, hogy mely bérletek járnak le a következő N napban; alapból csak azok, amelyeken van még fel nem használt alkalom.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class BerletekTool extends KikotoTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'ugyfel_id' => $schema->integer()->min(1)->description('Csak ennek az ügyfélnek a bérletei.'),
            'lejar_napon_belul' => $schema->integer()->min(0)->max(365)->description('Csak a ma és ennyi nap múlva között lejáró bérletek.'),
            'elhasznaltak_is' => $schema->boolean()->description('A már teljesen felhasznált vagy lejárt bérletek is (alap: nem).'),
            'limit' => $schema->integer()->min(1)->max(200)->description('Legfeljebb ennyi bérlet (alap: 50).'),
        ];
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $data = $request->validate([
            'ugyfel_id' => ['nullable', 'integer'],
            'lejar_napon_belul' => ['nullable', 'integer', 'min:0', 'max:365'],
            'elhasznaltak_is' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ]);

        $today = $this->today();
        $within = $data['lejar_napon_belul'] ?? null;

        $passes = Pass::query()
            ->with('person')
            ->when($data['ugyfel_id'] ?? null, fn (Builder $q, int $id) => $q->where('person_id', $id))
            ->when($within !== null, fn (Builder $q) => $q->whereDate('expires_at', '>=', $today)->whereDate('expires_at', '<=', $today->addDays($within)))
            ->when(! ($data['elhasznaltak_is'] ?? false), fn (Builder $q) => $q
                ->whereHas('entitlements', fn (Builder $e) => $e->where('status', EntitlementStatus::Szabad))
                ->where(fn (Builder $w) => $w->whereNull('expires_at')->orWhereDate('expires_at', '>=', $today)))
            ->orderByRaw('expires_at is null')
            ->orderBy('expires_at')
            ->limit($this->limit($request))
            ->get();

        return Response::structured([
            'talalat' => $passes->count(),
            'osszes_hatralevo_alkalom' => $passes->sum(fn (Pass $p) => $p->remainingSessions()),
            'berletek' => $passes->map(fn (Pass $p) => Present::pass($p))->all(),
        ]);
    }
}
