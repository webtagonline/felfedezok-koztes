<?php

namespace App\Mcp\Tools;

use App\Filament\Resources\People\PersonResource;
use App\Filament\Resources\Registrations\RegistrationResource;
use App\Filament\Resources\Tours\TourResource;
use App\Mcp\Support\Present;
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
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('megjegyzes-hozzaadasa')]
#[Title('Irodai megjegyzés hozzáfűzése')]
#[Description('Irodai megjegyzést fűz egy túrához, jelentkezéshez vagy ügyfélhez, dátummal és a felhasználó nevével. A meglévő megjegyzést nem írja felül, csak hozzáír. Egészségügyi vagy más érzékeny személyes adatot ne írj bele. Csak a felhasználó kifejezett kérésére hívd.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[IsOpenWorld(false)]
class MegjegyzesHozzaadasaTool extends KikotoTool
{
    protected bool $writes = true;

    /** Melyik tételhez, melyik mezőbe. */
    private const TARGETS = [
        'tura' => [Tour::class, 'notes', TourResource::class],
        'jelentkezes' => [Registration::class, 'internal_note', RegistrationResource::class],
        'ugyfel' => [Person::class, 'internal_note', PersonResource::class],
    ];

    public function schema(JsonSchema $schema): array
    {
        return [
            'cel' => $schema->string()->enum(array_keys(self::TARGETS))->description('Mihez: tura, jelentkezes vagy ugyfel.')->required(),
            'azonosito' => $schema->integer()->min(1)->description('A túra, jelentkezés vagy ügyfél azonosítója.')->required(),
            'szoveg' => $schema->string()->description('A megjegyzés szövege.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $data = $request->validate([
            'cel' => ['required', 'in:'.implode(',', array_keys(self::TARGETS))],
            'azonosito' => ['required', 'integer'],
            'szoveg' => ['required', 'string', 'min:2', 'max:2000'],
        ], [
            'cel.required' => 'Add meg, mihez szól a megjegyzés (cel: tura, jelentkezes vagy ugyfel).',
            'azonosito.required' => 'Add meg a tétel azonosítóját (azonosito).',
            'szoveg.required' => 'Add meg a megjegyzés szövegét (szoveg).',
        ]);

        [$class, $field, $resource] = self::TARGETS[$data['cel']];
        $model = $class::query()->find($data['azonosito']);

        if (! $model) {
            return $this->fail('Nincs ilyen azonosítójú tétel ('.$data['cel'].'): '.$data['azonosito'].'.');
        }

        $line = '['.now()->format('Y.m.d. H:i').' – '.$user->name.' (ChatGPT)] '.trim($data['szoveg']);
        $current = trim((string) $model->getAttribute($field));
        $model->forceFill([$field => $current === '' ? $line : $current."\n".$line])->save();

        $this->subject = $model;

        return Response::structured([
            'rogzitve' => true,
            'cel' => $data['cel'],
            'azonosito' => $model->getKey(),
            'megjegyzes' => $line,
            'kikoto_link' => Present::url($resource, $model->getKey()),
        ]);
    }
}
