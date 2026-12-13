<?php

namespace App\Mcp\Tools;

use App\Enums\TourStatus;
use App\Filament\Resources\Tours\TourResource;
use App\Mcp\Support\Present;
use App\Models\Tour;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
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

#[Name('tura-masolasa')]
#[Title('Túra másolása új dátumra (tervezet)')]
#[Description('Egy meglévő (pl. tavalyi) túra másolata új kezdőnappal, „tervezett” állapotban: ugyanaz a hossz, típus, szint, létszám, ár, logisztika; a határidők ugyanannyival tolódnak. A jelentkezők, túravezetők és a webshop-kapcsolat nem másolódik, a webshopban nem jelenik meg. Csak a felhasználó kifejezett kérésére hívd.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[IsOpenWorld(false)]
class TuraMasolasaTool extends KikotoTool
{
    protected bool $writes = true;

    /** Ezek a mezők nem másolódnak: webshop-kapcsolat, azonosítók, túrához kötött linkek. */
    private const NOT_COPIED = [
        'woo_product_id', 'woo_status', 'woo_url', 'woo_modified_at', 'woo_categories',
        'code', 'photo_folder_url', 'group_link_url', 'status',
        'start_date', 'end_date', 'registration_deadline', 'installment_deadline',
    ];

    public function schema(JsonSchema $schema): array
    {
        return [
            'forras_tura_id' => $schema->integer()->min(1)->description('A másolandó túra azonosítója.')->required(),
            'uj_kezdes' => $schema->string()->format('date')->description('Az új túra első napja (ÉÉÉÉ-HH-NN).')->required(),
            'uj_nev' => $schema->string()->description('Új név, ha más legyen, mint az eredetié.'),
            'teljes_ar_huf' => $schema->integer()->min(0)->description('Új teljes díj forintban, ha változik.'),
            'eloleg_huf' => $schema->integer()->min(0)->description('Új előleg forintban, ha változik.'),
        ];
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $data = $request->validate([
            'forras_tura_id' => ['required', 'integer'],
            'uj_kezdes' => ['required', 'date'],
            'uj_nev' => ['nullable', 'string', 'min:3', 'max:200'],
            'teljes_ar_huf' => ['nullable', 'integer', 'min:0'],
            'eloleg_huf' => ['nullable', 'integer', 'min:0'],
        ], [
            'forras_tura_id.required' => 'Add meg a másolandó túra azonosítóját (forras_tura_id); a turak eszközzel kereshetsz (korábbi időszakra is).',
            'uj_kezdes.required' => 'Add meg az új kezdőnapot (uj_kezdes, ÉÉÉÉ-HH-NN).',
        ]);

        $source = Tour::query()->find($data['forras_tura_id']);

        if (! $source || ! $source->start_date) {
            return $this->fail('Nincs ilyen (dátummal rendelkező) túra: '.$data['forras_tura_id'].'.');
        }

        $start = $this->date($data['uj_kezdes']);

        if ($start->lt($this->today())) {
            return $this->fail('Múltbeli kezdőnapra nem másolok túrát.');
        }

        $name = $data['uj_nev'] ?? $source->name;
        $existing = Tour::query()->where('name', $name)->whereDate('start_date', $start)->first();

        if ($existing) {
            return $this->fail('Ezzel a névvel és kezdőnappal már van túra (#'.$existing->id.'): '.Present::url(TourResource::class, $existing->id));
        }

        $shiftDays = (int) round($source->start_date->copy()->startOfDay()->diffInDays($start, false));
        $shift = fn (?Carbon $date) => $date?->copy()->addDays($shiftDays);

        $attributes = collect($source->only($source->getFillable()))->except(self::NOT_COPIED)->all();

        $tour = Tour::create(array_merge($attributes, [
            'name' => $name,
            'start_date' => $start,
            'end_date' => $shift($source->end_date) ?? $start,
            'registration_deadline' => $shift($source->registration_deadline),
            'installment_deadline' => $shift($source->installment_deadline),
            'status' => TourStatus::Tervezett,
        ], array_filter([
            'price_full' => $data['teljes_ar_huf'] ?? null,
            'deposit_amount' => $data['eloleg_huf'] ?? null,
        ], fn ($value) => $value !== null)));

        $this->subject = $tour;

        return Response::structured([
            'rogzitve' => true,
            'uzenet' => 'A túra másolata tervezetként elkészült a kikötőben. A webshopban még nem jelenik meg; a túravezetőket és a jelentkezést az iroda állítja be.',
            'forras' => Present::tourRef($source),
            'eltolas_napokban' => $shiftDays,
            'tura' => Present::tourDetails($tour->fresh(['guides', 'location'])),
        ]);
    }
}
