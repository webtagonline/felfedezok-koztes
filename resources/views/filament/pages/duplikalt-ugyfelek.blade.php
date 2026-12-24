@php
    $groups = $this->groups();
@endphp

<x-filament-panels::page>
    <p class="fz-muted" style="font-size:14px; font-weight:500; margin:0;">
        Valószínűleg ugyanaz a személy több rekordon (más e-mail-címmel vásárolt). Válaszd ki, melyiket tartsd meg:
        a többi jelentkezései, befizetései, adatlapjai, bérletei és webshop-rendelései átkerülnek hozzá, a régi e-mail-címe
        pedig a további címe lesz (a webshop új rendelései is hozzá futnak be). Ha nem ugyanaz a személy, jelöld meg.
    </p>

    @forelse ($groups as $group)
        {{-- Akinek a legtöbb jelentkezése van, azt érdemes megtartani: zöld kiemelést kap (holtversenynél senki). --}}
        @php
            $ids = array_column($group['people'], 'id');
            $counts = array_column($group['people'], 'registrations');
            $top = $counts ? max($counts) : 0;
            $best = ($top > 0 && count(array_keys($counts, $top)) === 1) ? $ids[array_search($top, $counts)] : null;
        @endphp
        <section class="fz-card" style="padding:18px 22px;" wire:key="group-{{ implode('-', $ids) }}">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:10px;">
                <span class="fz-chip fz-chip-info" style="text-transform:uppercase; letter-spacing:.04em;">{{ $group['reason'] }}</span>
                <x-filament::button color="gray" size="sm" icon="heroicon-o-x-mark"
                    wire:click="distinct([{{ implode(',', $ids) }}])"
                    wire:confirm="Biztosan nem ugyanaz a személy? A csoport eltűnik a listából.">
                    Nem ugyanaz
                </x-filament::button>
            </div>

            <div style="overflow-x:auto;">
                <table class="fz-table">
                    <thead>
                        <tr>
                            <th>Név</th>
                            <th>E-mail</th>
                            <th>Telefon</th>
                            <th>Szint</th>
                            <th style="text-align:right;">Jelentkezés</th>
                            <th>Felvéve</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($group['people'] as $person)
                            <tr class="{{ $person['id'] === $best ? 'fz-row-ok' : '' }}">
                                <td style="font-weight:700;" class="fz-navy">
                                    <a href="{{ \App\Filament\Resources\People\PersonResource::getUrl('edit', ['record' => $person['id']]) }}" target="_blank">{{ $person['name'] }}</a>
                                    @if ($person['id'] === $best)<span class="fz-chip fz-chip-ok" style="margin-left:6px;">legtöbb jelentkezés</span>@endif
                                </td>
                                <td style="word-break:break-all;">{{ $person['email'] }}</td>
                                <td style="white-space:nowrap;">{{ $person['phone'] ?? '–' }}</td>
                                <td>{{ $person['level'] ?? '–' }}</td>
                                <td style="text-align:right; font-weight:700;" class="fz-navy">{{ $person['registrations'] }}</td>
                                <td style="white-space:nowrap;">{{ $person['created'] }}</td>
                                <td style="text-align:right;">
                                    <x-filament::button size="sm" icon="heroicon-o-arrows-pointing-in"
                                        wire:click="keep({{ $person['id'] }}, [{{ implode(',', $ids) }}])"
                                        wire:confirm="{{ $person['name'] }} ({{ $person['email'] }}) marad meg, a többi ügyfél beleolvad. Nem visszavonható. Mehet?">
                                        Ezt tartsd meg
                                    </x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @empty
        <section class="fz-card" style="padding:20px 24px;">
            <p class="fz-navy" style="margin:0; font-weight:600;">Nincs duplikált ügyfélgyanú.</p>
        </section>
    @endforelse
</x-filament-panels::page>
