<?php

namespace App\Mcp\Tools;

use App\Enums\Level;
use App\Enums\TourStatus;
use App\Enums\TourType;
use App\Filament\Resources\Tours\TourResource;
use App\Mcp\Support\Present;
use App\Models\Location;
use App\Models\Tour;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tura-letrehozasa')]
#[Title('Új túra (tervezet)')]
#[Description('Új túrát rögzít a kikötőben „tervezett” állapotban. A webshopban nem jelenik meg: a terméket az iroda hozza létre és teszi közzé, miután átnézte. Csak a felhasználó kifejezett kérésére, a megadott adatokkal hívd; előtte foglald össze az adatokat. Ha egy tavalyi túrát kell új dátummal újra meghirdetni, a tura-masolasa eszköz kényelmesebb.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[IsOpenWorld(false)]
class TuraLetrehozasaTool extends KikotoTool
{
    protected bool $writes = true;

    /** A webshop-termékként külön kezelt típusok itt nem választhatók. */
    public static function tourTypes(): array
    {
        return array_values(array_diff(array_column(TourType::cases(), 'value'), [TourType::Berlet->value, TourType::Utalvany->value]));
    }

    public function schema(JsonSchema $schema): array
    {
        $levels = array_column(Level::cases(), 'value');

        return [
            'nev' => $schema->string()->description('A túra neve, dátum nélkül (pl. „Tisza-tavi kenutúra”).')->required(),
            'kezdes' => $schema->string()->format('date')->description('Első nap (ÉÉÉÉ-HH-NN).')->required(),
            'vege' => $schema->string()->format('date')->description('Utolsó nap (ÉÉÉÉ-HH-NN). Egynapos túránál elhagyható.'),
            'tipus' => $schema->string()->enum(self::tourTypes())->description('A túra típusa (alap: tura).'),
            'tengeri' => $schema->boolean()->description('Tengeri túra-e (alap: nem).'),
            'szint_min' => $schema->string()->enum($levels)->description('Legalacsonyabb ajánlott szint.'),
            'szint_max' => $schema->string()->enum($levels)->description('Legmagasabb ajánlott szint.'),
            'min_letszam' => $schema->integer()->min(1)->max(500)->description('Minimumlétszám (üresen a túratípus alapértéke).'),
            'max_letszam' => $schema->integer()->min(1)->max(500)->description('Maximális létszám.'),
            'teljes_ar_huf' => $schema->integer()->min(0)->description('A teljes részvételi díj forintban, fejenként.'),
            'eloleg_huf' => $schema->integer()->min(0)->description('Az előleg forintban, fejenként.'),
            'jelentkezesi_hatarido' => $schema->string()->format('date')->description('Jelentkezési határidő (ÉÉÉÉ-HH-NN).'),
            'reszletfizetesi_hatarido' => $schema->string()->format('date')->description('A teljes díj befizetésének határideje (ÉÉÉÉ-HH-NN).'),
            'helyszin' => $schema->string()->description('A helyszín neve, ahogy a kikötőben szerepel (ha nincs ilyen, a túra helyszín nélkül készül el).'),
            'gyulekezo' => $schema->string()->description('Gyülekezési pont.'),
            'megjegyzes' => $schema->string()->description('Irodai megjegyzés a túrához (személyes vagy egészségügyi adat nélkül).'),
        ];
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $levels = implode(',', array_column(Level::cases(), 'value'));

        $data = $request->validate([
            'nev' => ['required', 'string', 'min:3', 'max:200'],
            'kezdes' => ['required', 'date'],
            'vege' => ['nullable', 'date'],
            'tipus' => ['nullable', 'in:'.implode(',', self::tourTypes())],
            'tengeri' => ['nullable', 'boolean'],
            'szint_min' => ['nullable', 'in:'.$levels],
            'szint_max' => ['nullable', 'in:'.$levels],
            'min_letszam' => ['nullable', 'integer', 'min:1', 'max:500'],
            'max_letszam' => ['nullable', 'integer', 'min:1', 'max:500'],
            'teljes_ar_huf' => ['nullable', 'integer', 'min:0'],
            'eloleg_huf' => ['nullable', 'integer', 'min:0'],
            'jelentkezesi_hatarido' => ['nullable', 'date'],
            'reszletfizetesi_hatarido' => ['nullable', 'date'],
            'helyszin' => ['nullable', 'string', 'max:200'],
            'gyulekezo' => ['nullable', 'string', 'max:255'],
            'megjegyzes' => ['nullable', 'string', 'max:2000'],
        ], [
            'nev.required' => 'Add meg a túra nevét (nev).',
            'kezdes.required' => 'Add meg a túra első napját (kezdes, ÉÉÉÉ-HH-NN).',
        ]);

        $start = $this->date($data['kezdes']);
        $end = $this->date($data['vege'] ?? null, $start);

        if ($end->lt($start)) {
            return $this->fail('A túra vége (vege) nem lehet korábbi a kezdésnél.');
        }

        if ($start->lt($this->today())) {
            return $this->fail('Múltbeli kezdőnappal nem hozok létre túrát.');
        }

        if (isset($data['min_letszam'], $data['max_letszam']) && $data['min_letszam'] > $data['max_letszam']) {
            return $this->fail('A minimumlétszám nem lehet nagyobb a maximális létszámnál.');
        }

        if (isset($data['eloleg_huf'], $data['teljes_ar_huf']) && $data['eloleg_huf'] > $data['teljes_ar_huf']) {
            return $this->fail('Az előleg nem lehet nagyobb a teljes díjnál.');
        }

        $existing = Tour::query()->where('name', $data['nev'])->whereDate('start_date', $start)->first();

        if ($existing) {
            return $this->fail('Ezzel a névvel és kezdőnappal már van túra (#'.$existing->id.'): '.Present::url(TourResource::class, $existing->id));
        }

        $location = filled($data['helyszin'] ?? null)
            ? Location::query()->where('name', $data['helyszin'])->first()
                ?? Location::query()->where('name', 'like', '%'.$data['helyszin'].'%')->first()
            : null;

        $tour = Tour::create([
            'name' => $data['nev'],
            'start_date' => $start,
            'end_date' => $end,
            'type' => $data['tipus'] ?? TourType::Tura->value,
            'is_sea' => (bool) ($data['tengeri'] ?? false),
            'level_min' => $data['szint_min'] ?? null,
            'level_max' => $data['szint_max'] ?? null,
            'capacity_min' => $data['min_letszam'] ?? null,
            'capacity_max' => $data['max_letszam'] ?? null,
            'price_full' => $data['teljes_ar_huf'] ?? null,
            'deposit_amount' => $data['eloleg_huf'] ?? null,
            'registration_deadline' => $this->date($data['jelentkezesi_hatarido'] ?? null),
            'installment_deadline' => $this->date($data['reszletfizetesi_hatarido'] ?? null),
            'location_id' => $location?->id,
            'meeting_point' => $data['gyulekezo'] ?? null,
            'notes' => $data['megjegyzes'] ?? null,
            'status' => TourStatus::Tervezett,
        ]);

        $this->subject = $tour;

        return Response::structured([
            'rogzitve' => true,
            'uzenet' => 'A túra tervezetként elkészült a kikötőben. A webshopban még nem jelenik meg.',
            'helyszin_megtalalva' => filled($data['helyszin'] ?? null) ? $location !== null : null,
            'tura' => Present::tourDetails($tour->fresh(['guides', 'location'])),
        ]);
    }
}
