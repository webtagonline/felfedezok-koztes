<?php

namespace App\Mcp\Tools;

use App\Enums\TourStatus;
use App\Mcp\Support\Present;
use App\Models\Pass;
use App\Models\Person;
use App\Models\Registration;
use App\Models\Tour;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('ugyfel-elozmenyei')]
#[Title('Ügyfél előzményei')]
#[Description('Egy ügyfél teljes története: minden jelentkezése (túra, dátum, típus, állapot, befizetés, hátralék), bérletei a hátralévő alkalmakkal, és összesítő (teljesített túrák, összes befizetés, első és utolsó túra). Az ügyfél azonosítóját az ugyfelek-keresese eszköz adja.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class UgyfelElozmenyeiTool extends KikotoTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'ugyfel_id' => $schema->integer()->min(1)->description('Az ügyfél azonosítója.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $data = $request->validate(['ugyfel_id' => ['required', 'integer']], [
            'ugyfel_id.required' => 'Add meg az ügyfél azonosítóját (ugyfel_id); az ugyfelek-keresese eszközzel kereshetsz.',
        ]);

        $person = Person::query()->find($data['ugyfel_id']);

        if (! $person) {
            return $this->fail('Nincs ilyen azonosítójú ügyfél: '.$data['ugyfel_id'].'.');
        }

        $registrations = Registration::query()
            ->withOverview()
            ->where('person_id', $person->id)
            ->get()
            ->sortByDesc(fn (Registration $r) => $r->tour?->start_date?->timestamp ?? 0)
            ->values();

        $today = $this->today();
        $completed = $registrations->filter(fn (Registration $r) => in_array($r->status, Tour::CONFIRMED_STATUSES, true)
            && $r->tour?->end_date?->lt($today) && $r->tour->status !== TourStatus::Elmaradt);
        $upcoming = $registrations->filter(fn (Registration $r) => in_array($r->status, Tour::CONFIRMED_STATUSES, true)
            && $r->tour?->start_date?->gte($today));

        $passes = Pass::query()->with('person')->where('person_id', $person->id)->orderByDesc('purchased_at')->get();

        return Response::structured([
            'ugyfel' => Present::person($person),
            'osszesito' => [
                'jelentkezesek' => $registrations->count(),
                'teljesitett_turak' => $completed->count(),
                'kozelgo_turak' => $upcoming->count(),
                'osszes_befizetes_huf' => $registrations->sum(fn (Registration $r) => $r->paidTotal()),
                'nyitott_hatralek_huf' => $upcoming->sum(fn (Registration $r) => $r->balance()),
                'elso_tura' => $completed->last()?->tour?->start_date?->toDateString(),
                'utolso_tura' => $completed->first()?->tour?->start_date?->toDateString(),
                'turatipusok' => $completed->countBy(fn (Registration $r) => Present::label($r->tour?->type) ?? 'egyéb')->all(),
            ],
            'jelentkezesek' => $registrations->map(fn (Registration $r) => Present::registration($r, withPerson: false) + [
                'tura_tipus' => Present::label($r->tour?->type),
                'tura_szint' => Present::label($r->tour?->level_min),
            ])->all(),
            'berletek' => $passes->map(fn (Pass $p) => Present::pass($p))->all(),
        ]);
    }
}
