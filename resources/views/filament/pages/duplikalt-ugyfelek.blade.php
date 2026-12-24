@php($groups = $this->groups())

<x-filament-panels::page>
    <p class="fz-muted" style="font-size:14px; font-weight:500; margin:0;">
        Valószínűleg ugyanaz a személy több rekordon (más e-mail-címmel vásárolt). Válaszd ki, melyiket tartsd meg:
        a többi jelentkezései, befizetései, adatlapjai, bérletei és webshop-rendelései átkerülnek hozzá, a régi e-mail-címe
        pedig a további címe lesz (a webshop új rendelései is hozzá futnak be). Ha nem ugyanaz a személy, jelöld meg.
    </p>

    @forelse ($groups as $group)
        @php($ids = array_column($group['people'], 'id'))
        <section class="fz-card" style="padding:18px 22px;" wire:key="group-{{ implode('-', $ids) }}">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:10px;">
                <span class="fz-muted" style="font-size:13px; font-weight:600; text-transform:uppercase; letter-spacing:.04em;">{{ $group['reason'] }}</span>
                <x-filament::button color="gray" size="sm" icon="heroicon-o-x-mark"
                    wire:click="distinct([{{ implode(',', $ids) }}])"
                    wire:confirm="Biztosan nem ugyanaz a személy? A csoport eltűnik a listából.">
                    Nem ugyanaz
                </x-filament::button>
            </div>

            <div style="overflow-x:auto;">
                <table style="width:100%; font-size:14px; border-collapse:collapse;">
                    <thead>
                        <tr class="fz-muted" style="text-align:left;">
                            <th style="padding:6px 4px; font-weight:500;">Név</th>
                            <th style="padding:6px 4px; font-weight:500;">E-mail</th>
                            <th style="padding:6px 4px; font-weight:500;">Telefon</th>
                            <th style="padding:6px 4px; font-weight:500;">Szint</th>
                            <th style="padding:6px 4px; font-weight:500; text-align:right;">Jelentkezés</th>
                            <th style="padding:6px 4px; font-weight:500;">Felvéve</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($group['people'] as $person)
                            <tr style="border-top:1px solid #eef1f8;">
                                <td style="padding:8px 4px; font-weight:600;" class="fz-navy">
                                    <a href="{{ \App\Filament\Resources\People\PersonResource::getUrl('edit', ['record' => $person['id']]) }}" target="_blank">{{ $person['name'] }}</a>
                                </td>
                                <td style="padding:8px 4px; word-break:break-all;">{{ $person['email'] }}</td>
                                <td style="padding:8px 4px; white-space:nowrap;">{{ $person['phone'] ?? '–' }}</td>
                                <td style="padding:8px 4px;">{{ $person['level'] ?? '–' }}</td>
                                <td style="padding:8px 4px; text-align:right;">{{ $person['registrations'] }}</td>
                                <td style="padding:8px 4px; white-space:nowrap;">{{ $person['created'] }}</td>
                                <td style="padding:8px 4px; text-align:right;">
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
