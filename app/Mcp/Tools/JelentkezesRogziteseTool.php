<?php

namespace App\Mcp\Tools;

use App\Enums\RegistrationStatus;
use App\Enums\TourStatus;
use App\Mcp\Support\Present;
use App\Models\Person;
use App\Models\Registration;
use App\Models\Tour;
use App\Models\User;
use App\Services\Hid\PhoneNormalizer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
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

#[Name('jelentkezes-rogzitese')]
#[Title('Telefonos / e-mailes jelentkezés rögzítése')]
#[Description('Telefonon, e-mailben vagy személyesen érkezett jelentkezést rögzít a kikötőben egy túrára: meglévő ügyfélhez (ugyfel_id) vagy e-mail-cím alapján (ha nincs ilyen ügyfél, létrehozza). Befizetést, webshop-rendelést és számlát nem készít, e-mailt nem küld. Megtelt túrára csak várólistára vehető fel. Csak a felhasználó kifejezett kérésére hívd.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[IsOpenWorld(false)]
class JelentkezesRogziteseTool extends KikotoTool
{
    protected bool $writes = true;

    private const CHANNELS = ['telefon', 'email', 'szemelyes', 'egyeb'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'tura_id' => $schema->integer()->min(1)->description('A túra azonosítója.')->required(),
            'ugyfel_id' => $schema->integer()->min(1)->description('Meglévő ügyfél azonosítója. Ha nincs, az e-mail-cím kötelező.'),
            'email' => $schema->string()->format('email')->description('Az ügyfél e-mail-címe (ha nincs ugyfel_id).'),
            'vezeteknev' => $schema->string()->description('Új ügyfélnél a vezetéknév.'),
            'keresztnev' => $schema->string()->description('Új ügyfélnél a keresztnév.'),
            'telefon' => $schema->string()->description('Új ügyfélnél a telefonszám.'),
            'letszam' => $schema->integer()->min(1)->max(50)->description('Hány főre szól (alap: 1).'),
            'csatorna' => $schema->string()->enum(self::CHANNELS)->description('Honnan jött a jelentkezés (alap: telefon).'),
            'allapot' => $schema->string()->enum([RegistrationStatus::Eloleg->value, RegistrationStatus::Varolistas->value])->description('eloleg: helyet foglal (az irodai alapértelmezés); varolistas: várólistára kerül.'),
            'fizetesi_hatarido' => $schema->string()->format('date')->description('Egyedi fizetési határidő (ÉÉÉÉ-HH-NN); üresen a túráé érvényes.'),
        ];
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $data = $request->validate([
            'tura_id' => ['required', 'integer'],
            'ugyfel_id' => ['nullable', 'integer', 'required_without:email'],
            'email' => ['nullable', 'email:rfc', 'max:190', 'required_without:ugyfel_id'],
            'vezeteknev' => ['nullable', 'string', 'max:100'],
            'keresztnev' => ['nullable', 'string', 'max:100'],
            'telefon' => ['nullable', 'string', 'max:40'],
            'letszam' => ['nullable', 'integer', 'min:1', 'max:50'],
            'csatorna' => ['nullable', 'in:'.implode(',', self::CHANNELS)],
            'allapot' => ['nullable', 'in:eloleg,varolistas'],
            'fizetesi_hatarido' => ['nullable', 'date'],
        ], [
            'tura_id.required' => 'Add meg a túra azonosítóját (tura_id).',
            'ugyfel_id.required_without' => 'Add meg a meglévő ügyfél azonosítóját (ugyfel_id) vagy az e-mail-címét (email).',
            'email.required_without' => 'Add meg a meglévő ügyfél azonosítóját (ugyfel_id) vagy az e-mail-címét (email).',
        ]);

        $tour = Tour::query()->withOverview()->find($data['tura_id']);

        if (! $tour) {
            return $this->fail('Nincs ilyen azonosítójú túra: '.$data['tura_id'].'.');
        }

        if (in_array($tour->status, [TourStatus::Lezart, TourStatus::Lezajlott, TourStatus::Elmaradt], true)
            || ($tour->start_date && $tour->start_date->lt($this->today()))) {
            return $this->fail('Erre a túrára már nem lehet jelentkezést rögzíteni (állapota: '.Present::label($tour->status).', kezdés: '.$tour->start_date?->toDateString().').');
        }

        $headcount = (int) ($data['letszam'] ?? 1);
        $status = RegistrationStatus::from($data['allapot'] ?? RegistrationStatus::Eloleg->value);
        $free = $tour->capacity_max !== null ? max(0, (int) $tour->capacity_max - $tour->confirmedHeadcount()) : null;

        if ($status !== RegistrationStatus::Varolistas && $free !== null && $headcount > $free) {
            return $this->fail('A túrán csak '.$free.' szabad hely van, '.$headcount.' főt nem lehet helyfoglalással felvenni. Rögzítheted várólistára (allapot: varolistas).');
        }

        if (filled($data['ugyfel_id'] ?? null)) {
            $person = Person::query()->find($data['ugyfel_id']);

            if (! $person) {
                return $this->fail('Nincs ilyen azonosítójú ügyfél: '.$data['ugyfel_id'].'.');
            }
        } else {
            $person = Person::query()->where('email', mb_strtolower(trim($data['email'])))->first();
        }

        if ($person && Registration::query()->where('person_id', $person->id)->where('tour_id', $tour->id)
            ->whereIn('status', [...Tour::CONFIRMED_STATUSES, RegistrationStatus::Varolistas])->exists()) {
            return $this->fail($person->full_name.' már jelentkezett erre a túrára. Nézd meg a jelentkezesek eszközzel (tura_id: '.$tour->id.', ugyfel_id: '.$person->id.').');
        }

        $newPerson = $person === null;

        $registration = DB::transaction(function () use ($person, $data, $tour, $headcount, $status) {
            $person ??= Person::create([
                'email' => $data['email'],
                'last_name' => $data['vezeteknev'] ?? null,
                'first_name' => $data['keresztnev'] ?? null,
                'phone' => PhoneNormalizer::normalize($data['telefon'] ?? null),
                'source_site' => $tour->source_site ?: 'felfedezok.hu',
            ]);

            return Registration::create([
                'person_id' => $person->id,
                'tour_id' => $tour->id,
                'headcount' => $headcount,
                'status' => $status,
                'source_channel' => $data['csatorna'] ?? 'telefon',
                'payment_deadline' => $this->date($data['fizetesi_hatarido'] ?? null),
            ]);
        });

        $this->subject = $registration;
        $registration = Registration::query()->withOverview()->find($registration->id);

        return Response::structured([
            'rogzitve' => true,
            'uzenet' => 'A jelentkezés rögzítve a kikötőben. Befizetés, webshop-rendelés és visszaigazoló e-mail nem készült – a díjbekérés az iroda dolga.',
            'uj_ugyfel' => $newPerson,
            'jelentkezes' => Present::registration($registration),
        ]);
    }
}
