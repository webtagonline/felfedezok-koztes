<?php

namespace App\Filament\Pages;

use App\Models\Person;
use App\Services\PersonMerger;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;
use UnitEnum;

/**
 * Valószínűleg ugyanaz a személy két (vagy több) rekordon: azonos telefonszám vagy azonos név.
 * A megtartandó ügyfélnél „Ezt tartsd meg” → a többi beleolvad; „Nem ugyanaz” → a csoport eltűnik.
 */
class DuplikaltUgyfelek extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|UnitEnum|null $navigationGroup = 'Túrák';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Duplikált ügyfelek';

    protected static ?string $title = 'Duplikált ügyfelek';

    protected static ?string $slug = 'duplikalt-ugyfelek';

    protected string $view = 'filament.pages.duplikalt-ugyfelek';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isOffice();
    }

    public static function getNavigationBadge(): ?string
    {
        $count = count((new static)->groups());

        return $count > 0 ? (string) $count : null;
    }

    /**
     * Csoportok: azonos (legalább 9 jegyű) telefonszám vagy azonos név (ékezet, „dr.” és kis/nagybetű nélkül).
     *
     * @return list<array{reason: string, people: list<array>}>
     */
    public function groups(): array
    {
        $people = Person::query()
            ->withCount('registrations')
            ->get(['id', 'email', 'last_name', 'first_name', 'phone', 'level', 'created_at']);

        $distinct = DB::table('person_distinct_pairs')->get(['person_id', 'other_person_id'])
            ->flatMap(fn ($p) => [$p->person_id.'-'.$p->other_person_id => true, $p->other_person_id.'-'.$p->person_id => true])
            ->all();

        $buckets = [];
        foreach ($people as $person) {
            $phone = preg_replace('/\D+/', '', (string) $person->phone);
            if (strlen($phone) >= 9) {
                $buckets['tel:'.substr($phone, -9)][] = $person;
            }

            $name = $this->nameKey($person);
            if (mb_strlen($name) >= 6 && str_contains($name, ' ')) {
                $buckets['nev:'.$name][] = $person;
            }
        }

        $groups = [];
        $seen = [];
        foreach ($buckets as $key => $members) {
            $members = collect($members)->unique('id')->values();
            if ($members->count() < 2) {
                continue;
            }

            // Ha minden pár „nem ugyanaz”-nak van jelölve, a csoport nem jelenik meg.
            $pairs = $members->pluck('id')->crossJoin($members->pluck('id'))->filter(fn ($p) => $p[0] < $p[1]);
            if ($pairs->every(fn ($p) => isset($distinct[$p[0].'-'.$p[1]]))) {
                continue;
            }

            $ids = $members->pluck('id')->sort()->implode(',');
            if (isset($seen[$ids])) {
                $groups[$seen[$ids]]['reason'] = 'azonos telefonszám és név';

                continue;
            }

            $seen[$ids] = count($groups);
            $groups[] = [
                'reason' => str_starts_with($key, 'tel:') ? 'azonos telefonszám' : 'azonos név',
                'people' => $members->sortByDesc('registrations_count')->map(fn (Person $p) => [
                    'id' => $p->id,
                    'name' => $p->full_name,
                    'email' => $p->email,
                    'phone' => $p->phone,
                    'level' => $p->level?->getLabel(),
                    'registrations' => (int) $p->registrations_count,
                    'created' => $p->created_at?->format('Y.m.d.'),
                ])->values()->all(),
            ];
        }

        // Előre a telefonszám szerinti (biztosabb) egyezések.
        usort($groups, fn ($a, $b) => [str_contains($b['reason'], 'telefon'), count($b['people'])] <=> [str_contains($a['reason'], 'telefon'), count($a['people'])]);

        return $groups;
    }

    /** A csoport többi tagja beleolvad a megtartott ügyfélbe. */
    public function keep(int $keepId, array $ids): void
    {
        $keep = Person::find($keepId);
        if (! $keep) {
            return;
        }

        $merged = 0;
        try {
            foreach (Person::whereIn('id', array_diff(array_map('intval', $ids), [$keepId]))->get() as $drop) {
                app(PersonMerger::class)->merge($keep->fresh(), $drop);
                $merged++;
            }
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('Az összevonás nem sikerült')->body($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()
            ->title("Összevonva: {$merged} ügyfél → {$keep->full_name}")
            ->body('A jelentkezések, befizetések, adatlapok és bérletek átkerültek; a régi e-mail-cím az ügyfél további címe lett.')
            ->success()
            ->send();
    }

    /** „Nem ugyanaz a személy”: a csoport párjai többé nem jelennek meg. */
    public function distinct(array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        foreach ($ids as $a) {
            foreach ($ids as $b) {
                if ($a < $b) {
                    DB::table('person_distinct_pairs')->insertOrIgnore([
                        'person_id' => $a, 'other_person_id' => $b, 'user_id' => auth()->id(),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }

        Notification::make()->title('Megjelölve: nem ugyanaz a személy')->success()->send();
    }

    private function nameKey(Person $person): string
    {
        $name = Str::lower(Str::ascii(trim(($person->last_name ?? '').' '.($person->first_name ?? ''))));
        $name = preg_replace('/\b(dr|ifj|id|prof)\b\.?/', ' ', $name);

        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z ]/', ' ', $name)));
    }
}
