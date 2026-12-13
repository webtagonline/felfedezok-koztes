<?php

namespace App\Mcp\Tools;

use App\Enums\TourStatus;
use App\Enums\TourType;
use App\Mcp\Support\Present;
use App\Models\Payment;
use App\Models\Registration;
use App\Models\Tour;
use App\Models\User;
use Carbon\CarbonImmutable;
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

#[Name('vezetoi-osszesito')]
#[Title('Vezetői összesítő')]
#[Description('Vezetői számok egy időszakra, a tavalyi azonos időszakkal összevetve: befizetések (bevétel), új jelentkezések és fők, túrák száma és átlagos telítettsége, elmaradt és minimum alatt maradt túrák, visszatérő vendégek aránya, létszám túratípusonként. Heti vagy havi összefoglalóhoz is ezt használd. Alapból az év eleje óta.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class VezetoiOsszesitoTool extends KikotoTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'tol' => $schema->string()->format('date')->description('Az időszak első napja (ÉÉÉÉ-HH-NN). Alapból az év első napja.'),
            'ig' => $schema->string()->format('date')->description('Az időszak utolsó napja (ÉÉÉÉ-HH-NN). Alapból ma.'),
            'osszehasonlitas' => $schema->boolean()->description('Legyen-e összevetés a tavalyi azonos időszakkal (alap: igen).'),
        ];
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $data = $request->validate([
            'tol' => ['nullable', 'date'],
            'ig' => ['nullable', 'date'],
            'osszehasonlitas' => ['nullable', 'boolean'],
        ]);

        $to = $this->date($data['ig'] ?? null, $this->today());
        $from = $this->date($data['tol'] ?? null, $to->startOfYear());

        if ($to->lt($from)) {
            return $this->fail('Az „ig” dátum nem lehet korábbi a „tol” dátumnál.');
        }

        $current = $this->metrics($from, $to);
        $result = ['idoszak' => $current];

        if ($data['osszehasonlitas'] ?? true) {
            $previous = $this->metrics($from->subYear(), $to->subYear());
            $result['tavalyi_idoszak'] = $previous;
            $result['valtozas'] = [
                'befizetesek_huf' => $this->change($current['befizetesek_huf'], $previous['befizetesek_huf']),
                'uj_jelentkezesek' => $this->change($current['uj_jelentkezesek'], $previous['uj_jelentkezesek']),
                'uj_jelentkezett_fo' => $this->change($current['uj_jelentkezett_fo'], $previous['uj_jelentkezett_fo']),
                'turak' => $this->change($current['turak']['megtartott'], $previous['turak']['megtartott']),
                'resztvevo_fo' => $this->change($current['turak']['resztvevo_fo'], $previous['turak']['resztvevo_fo']),
            ];
        }

        return Response::structured($result);
    }

    private function metrics(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $end = $to->endOfDay();

        // Befizetések a fizetés napja szerint (a visszatérítés negatív tétel, így levonódik).
        $payments = (int) Payment::query()->whereBetween('paid_at', [$from, $end])->sum('amount');

        // Új jelentkezések a beérkezés napja szerint (a később lemondottak is: a kereslet mércéje).
        $newRegistrations = Registration::query()->whereBetween('created_at', [$from, $end]);
        $newConfirmed = (clone $newRegistrations)->whereIn('status', Tour::CONFIRMED_STATUSES);

        // Visszatérő vendég: az időszakban visszaigazolt jelentkezése van, és volt már korábbi is.
        $personIds = (clone $newConfirmed)->whereNotNull('person_id')->distinct()->pluck('person_id');
        $returning = $personIds->isEmpty() ? 0 : Registration::query()
            ->whereIn('person_id', $personIds)
            ->whereIn('status', Tour::CONFIRMED_STATUSES)
            ->where('created_at', '<', $from)
            ->distinct()->count('person_id');

        // Túrák a kezdőnap szerint.
        $tours = Tour::query()
            ->withOverview()
            ->whereNotIn('type', [TourType::Berlet, TourType::Utalvany])
            ->whereDate('start_date', '>=', $from)
            ->whereDate('start_date', '<=', $to)
            ->get();
        $held = $tours->filter(fn (Tour $t) => $t->status !== TourStatus::Elmaradt);
        $withCapacity = $held->filter(fn (Tour $t) => (int) $t->capacity_max > 0);

        return [
            'tol' => $from->toDateString(),
            'ig' => $to->toDateString(),
            'befizetesek_huf' => $payments,
            'uj_jelentkezesek' => (clone $newRegistrations)->count(),
            'uj_jelentkezett_fo' => (int) (clone $newRegistrations)->sum('headcount'),
            'ebbol_visszaigazolt_fo' => (int) (clone $newConfirmed)->sum('headcount'),
            'vendegek' => $personIds->count(),
            'visszatero_vendegek' => $returning,
            'visszatero_arany_szazalek' => $personIds->count() ? round($returning / $personIds->count() * 100, 1) : null,
            'turak' => [
                'osszes' => $tours->count(),
                'megtartott' => $held->count(),
                'elmaradt' => $tours->count() - $held->count(),
                'minimum_alatt' => $held->filter(fn (Tour $t) => $t->confirmedHeadcount() < $t->minimum())->count(),
                'resztvevo_fo' => $held->sum(fn (Tour $t) => $t->confirmedHeadcount()),
                'atlagos_telitettseg_szazalek' => $withCapacity->isEmpty() ? null
                    : round($withCapacity->avg(fn (Tour $t) => min(1, $t->confirmedHeadcount() / (int) $t->capacity_max)) * 100, 1),
                'fo_turatipusonkent' => $held->groupBy(fn (Tour $t) => Present::label($t->type) ?? 'egyéb')
                    ->map(fn ($group) => $group->sum(fn (Tour $t) => $t->confirmedHeadcount()))
                    ->all(),
            ],
        ];
    }

    /** @return array{elteres: int|float, szazalek: ?float} */
    private function change(int|float $now, int|float $before): array
    {
        return [
            'elteres' => $now - $before,
            'szazalek' => $before ? round(($now - $before) / abs($before) * 100, 1) : null,
        ];
    }
}
