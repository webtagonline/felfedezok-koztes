<?php

namespace App\Mcp\Tools;

use App\Enums\TaskStatus;
use App\Mcp\Support\Present;
use App\Models\Registration;
use App\Models\Task;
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

#[Name('teendo-letrehozasa')]
#[Title('Teendő létrehozása')]
#[Description('Teendőt (emlékeztetőt) hoz létre a kikötőben határidővel és felelőssel, opcionálisan egy túrához vagy jelentkezéshez kötve – pl. „hívd fel X-et a hátralék miatt”. Alapból a felhasználó a felelős. Csak a felhasználó kifejezett kérésére hívd.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[IsOpenWorld(false)]
class TeendoLetrehozasaTool extends KikotoTool
{
    protected bool $writes = true;

    public function schema(JsonSchema $schema): array
    {
        return [
            'cim' => $schema->string()->description('A teendő rövid címe.')->required(),
            'leiras' => $schema->string()->description('Részletek (egészségügyi vagy más érzékeny adat nélkül).'),
            'hatarido' => $schema->string()->format('date')->description('Határidő (ÉÉÉÉ-HH-NN).'),
            'felelos_email' => $schema->string()->format('email')->description('A felelős irodai munkatárs e-mail-címe (alap: a felhasználó maga).'),
            'tura_id' => $schema->integer()->min(1)->description('Ehhez a túrához kötve.'),
            'jelentkezes_id' => $schema->integer()->min(1)->description('Ehhez a jelentkezéshez kötve.'),
        ];
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $data = $request->validate([
            'cim' => ['required', 'string', 'min:3', 'max:200'],
            'leiras' => ['nullable', 'string', 'max:2000'],
            'hatarido' => ['nullable', 'date'],
            'felelos_email' => ['nullable', 'email:rfc'],
            'tura_id' => ['nullable', 'integer', 'prohibits:jelentkezes_id'],
            'jelentkezes_id' => ['nullable', 'integer'],
        ], [
            'cim.required' => 'Add meg a teendő címét (cim).',
            'tura_id.prohibits' => 'A teendő vagy túrához, vagy jelentkezéshez köthető, egyszerre a kettőhöz nem.',
        ]);

        $assignee = $user;

        if (filled($data['felelos_email'] ?? null)) {
            $assignee = User::query()->where('email', mb_strtolower(trim($data['felelos_email'])))->first();

            if (! $assignee || ! $assignee->active || ! $assignee->isOffice()) {
                return $this->fail('Nincs ilyen e-mail-című aktív irodai felhasználó: '.$data['felelos_email'].'.');
            }
        }

        $owner = null;

        if (filled($data['tura_id'] ?? null)) {
            $owner = Tour::query()->find($data['tura_id']);
            if (! $owner) {
                return $this->fail('Nincs ilyen azonosítójú túra: '.$data['tura_id'].'.');
            }
        } elseif (filled($data['jelentkezes_id'] ?? null)) {
            $owner = Registration::query()->find($data['jelentkezes_id']);
            if (! $owner) {
                return $this->fail('Nincs ilyen azonosítójú jelentkezés: '.$data['jelentkezes_id'].'.');
            }
        }

        $task = new Task([
            'title' => $data['cim'],
            'notes' => $data['leiras'] ?? null,
            'due_date' => $this->date($data['hatarido'] ?? null),
            'assigned_user_id' => $assignee->id,
            'status' => TaskStatus::Nyitott,
            'created_by' => $user->id,
        ]);
        if ($owner) {
            $owner->tasks()->save($task);
        } else {
            $task->save();
        }

        $this->subject = $task;

        return Response::structured([
            'rogzitve' => true,
            'teendo' => Present::task($task->fresh('assignee')),
            'kapcsolodik' => $owner instanceof Tour ? ['tura' => Present::tourRef($owner)]
                : ($owner instanceof Registration ? ['jelentkezes_id' => $owner->id] : null),
        ]);
    }
}
