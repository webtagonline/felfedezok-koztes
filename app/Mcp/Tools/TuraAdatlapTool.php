<?php

namespace App\Mcp\Tools;

use App\Enums\RegistrationStatus;
use App\Mcp\Support\Present;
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

#[Name('tura-adatlap')]
#[Title('Túra adatlapja')]
#[Description('Egy túra minden irodai adata: dátumok, árak, határidők, logisztika, túravezetők, és a jelentkezők listája befizetéssel, hátralékkal, adatlap-állapottal, valamint pénzügyi összesítő. A túra azonosítóját a turak eszköz adja.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class TuraAdatlapTool extends KikotoTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'tura_id' => $schema->integer()->min(1)->description('A túra azonosítója.')->required(),
            'lemondottak_is' => $schema->boolean()->description('A lemondott / visszatérített / átjelentkezett jelentkezések is látszódjanak (alap: nem).'),
        ];
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $data = $request->validate([
            'tura_id' => ['required', 'integer'],
            'lemondottak_is' => ['nullable', 'boolean'],
        ], ['tura_id.required' => 'Add meg a túra azonosítóját (tura_id); a turak eszközzel kereshetsz.']);

        $tour = Tour::query()->withOverview()->find($data['tura_id']);

        if (! $tour) {
            return $this->fail('Nincs ilyen azonosítójú túra: '.$data['tura_id'].'. Keresd meg a turak eszközzel.');
        }

        $registrations = Registration::query()
            ->withOverview()
            ->where('tour_id', $tour->id)
            ->orderBy('created_at')
            ->get();

        $active = $registrations->filter(fn (Registration $r) => in_array($r->status, Tour::CONFIRMED_STATUSES, true)
            || $r->status === RegistrationStatus::Varolistas);
        $shown = ($data['lemondottak_is'] ?? false) ? $registrations : $active;
        $confirmed = $registrations->filter(fn (Registration $r) => in_array($r->status, Tour::CONFIRMED_STATUSES, true));

        return Response::structured([
            'tura' => Present::tourDetails($tour),
            'osszesito' => [
                'visszaigazolt_jelentkezes' => $confirmed->count(),
                'visszaigazolt_fo' => (int) $confirmed->sum('headcount'),
                'varolistan_fo' => (int) $registrations->where('status', RegistrationStatus::Varolistas)->sum('headcount'),
                'lemondott_jelentkezes' => $registrations->count() - $active->count(),
                'fizetendo_huf' => $confirmed->sum(fn (Registration $r) => $r->amountDue()),
                'befizetve_huf' => $confirmed->sum(fn (Registration $r) => $r->paidTotal()),
                'hatralek_huf' => $confirmed->sum(fn (Registration $r) => $r->balance()),
                'adatlapok_kitoltve' => $confirmed->sum(fn (Registration $r) => $r->completedForms()),
                'adatlap_hianyzik_fo' => $confirmed->sum(fn (Registration $r) => max(0, (int) $r->headcount - $r->completedForms())),
            ],
            'jelentkezesek' => $shown->map(fn (Registration $r) => Present::registration($r, withTour: false))->values()->all(),
        ]);
    }
}
