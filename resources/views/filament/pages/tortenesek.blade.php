@php
    $tabs = $this->tabs();
    $rows = $this->rows();
    $backlog = $this->backlog();
@endphp

<x-filament-panels::page>
    @if ($backlog['pending'] > 50)
        <section class="fz-card" style="padding:14px 20px; border-left:4px solid #f9001f;">
            <p class="fz-navy" style="margin:0; font-weight:600;">
                {{ $backlog['pending'] }} webshop-értesítés vár feldolgozásra
                (a legrégebbi {{ \App\Filament\Pages\Tortenesek::ago($backlog['oldest'] ? \Illuminate\Support\Carbon::parse($backlog['oldest']) : null) }} jött).
            </p>
            @if ($backlog['syncing'])
                <p class="fz-muted" style="margin:4px 0 0; font-size:14px;">A szinkron rendben fut, a friss rendelések negyedóránként megjelennek. A várakozó értesítések a következő szinkronokkal maguktól elfogynak.</p>
            @else
                <p class="fz-muted" style="margin:4px 0 0; font-size:14px;">A szinkron több mint 40 perce nem futott: a szerver percenkénti cronja valószínűleg nincs beállítva, ezért a friss rendelések nem jelennek meg.</p>
            @endif
        </section>
    @endif

    <x-filament::tabs>
        @foreach ($tabs as $key => [$label, $count])
            <x-filament::tabs.item :active="$tab === $key" wire:click="$set('tab', '{{ $key }}')" :badge="$count ?: null">
                {{ $label }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>
    <p class="fz-muted" style="margin:-8px 0 0; font-size:13px;">A fülek melletti szám: az utóbbi 7 nap.</p>

    <section class="fz-card" style="padding:6px 20px;">
        @forelse ($rows as $row)
            <div style="display:flex; gap:16px; align-items:flex-start; padding:12px 0; {{ $loop->first ? '' : 'border-top:1px solid #eef1f8;' }}">
                <div style="min-width:130px;">
                    <div class="fz-navy" style="font-weight:600; font-size:14px;">{{ $row['mikor']?->format('Y.m.d. H:i') ?? '–' }}</div>
                    <div class="fz-muted" style="font-size:12px;">{{ \App\Filament\Pages\Tortenesek::ago($row['mikor']) }}</div>
                </div>
                <div style="flex:1; min-width:0;">
                    <div class="fz-navy" style="font-weight:700; font-size:15px;">
                        @if ($row['link'])
                            <a href="{{ $row['link'] }}" style="text-decoration:none;">{{ $row['cim'] }}</a>
                        @else
                            {{ $row['cim'] }}
                        @endif
                    </div>
                    <div style="font-size:14px; overflow-wrap:anywhere;">{{ $row['reszlet'] }}</div>
                </div>
                <div style="display:flex; flex-direction:column; align-items:flex-end; gap:4px; text-align:right;">
                    @if ($row['allapot'])
                        <x-filament::badge>{{ $row['allapot'] }}</x-filament::badge>
                    @endif
                    @if ($row['cimke'])
                        <span class="fz-muted" style="font-size:12px;">{{ $row['cimke'] }}</span>
                    @endif
                    @if ($row['osszeg'] !== null)
                        <span class="fz-navy" style="font-weight:600; font-size:14px; white-space:nowrap;">{{ number_format($row['osszeg'], 0, ',', ' ') }} Ft</span>
                    @endif
                </div>
            </div>
        @empty
            <p class="fz-muted" style="padding:14px 0; margin:0;">Még nincs adat.</p>
        @endforelse
    </section>
</x-filament-panels::page>
