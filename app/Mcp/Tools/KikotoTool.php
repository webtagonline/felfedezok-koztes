<?php

namespace App\Mcp\Tools;

use App\Models\User;
use App\Support\Activity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

/**
 * Közös alap minden ChatGPT-eszközhöz.
 *
 *  - Hívásonként újra ellenőrzi, hogy a felhasználó használhatja-e a ChatGPT-t.
 *  - A futás alatt a szereplő „Név (ChatGPT)”: a modellváltozások és maga a hívás
 *    is ezzel a jelöléssel kerül a Naplóba.
 *  - Az írási eszközök csak a kikötőbe írnak, a webshopba soha.
 */
abstract class KikotoTool extends Tool
{
    /** Ír-e az eszköz (a Naplóban „ChatGPT rögzítés”, egyébként „ChatGPT lekérdezés”). */
    protected bool $writes = false;

    /** Az írási eszköz által létrehozott/módosított tétel, hogy a naplóbejegyzés hozzá kötődjön. */
    protected ?Model $subject = null;

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->canUseChatGpt()) {
            return Response::error($user instanceof User && ! \App\Support\TwoFactor::enabled()
                ? $user->chatGptBlockReason()
                : 'Ehhez nincs jogosultságod: a ChatGPT-kapcsolatot csak aktív irodai felhasználó használhatja, beállított kétlépcsős azonosítással.');
        }

        return Activity::asChatGpt($user, function () use ($request, $user) {
            $this->subject = null;
            $result = $this->run($request, $user);

            Activity::log(
                $this->writes ? 'mcp_write' : 'mcp_read',
                'ChatGPT: '.$this->title(),
                $this->subject,
                ['eszkoz' => $this->name(), 'parameterek' => Activity::maskArray($request->all())],
            );

            return $result;
        });
    }

    abstract protected function run(Request $request, User $user): Response|ResponseFactory;

    /* ---------- Segédek ---------- */

    protected function limit(Request $request, int $default = 50): int
    {
        return max(1, min((int) ($request->get('limit') ?? $default), (int) config('mcp.max_rows', 200)));
    }

    protected function date(?string $value, ?CarbonImmutable $default = null): ?CarbonImmutable
    {
        return filled($value) ? CarbonImmutable::parse($value, config('app.timezone'))->startOfDay() : $default;
    }

    protected function today(): CarbonImmutable
    {
        return CarbonImmutable::today(config('app.timezone'));
    }

    /**
     * Ügyfélkeresés név, e-mail vagy telefon alapján; több szónál ("Kiss Péter")
     * minden szónak illeszkednie kell valamelyik mezőre.
     */
    protected function searchPeople(Builder $query, string $search): Builder
    {
        $words = preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $digits = preg_replace('/\D+/', '', $search);

        return $query->where(function (Builder $q) use ($words, $digits) {
            foreach ($words as $word) {
                $q->where(fn (Builder $w) => $w
                    ->where('last_name', 'like', '%'.$word.'%')
                    ->orWhere('first_name', 'like', '%'.$word.'%')
                    ->orWhere('email', 'like', '%'.$word.'%'));
            }

            // Telefonszám: elég az utolsó számjegyek egyezése (a tárolt alak +36…).
            if (strlen((string) $digits) >= 6) {
                $q->orWhere('phone', 'like', '%'.substr($digits, -9).'%');
            }
        });
    }

    /** Hiba, amelyből a ChatGPT érti, mit kell másképp kérnie. */
    protected function fail(string $message): Response
    {
        return Response::error($message);
    }
}
