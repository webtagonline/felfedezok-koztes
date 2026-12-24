@php
    $columns = $this->columns();
    $filters = ['mind' => 'Mind', 'tengeri' => 'Tengeri túrák', 'hazai' => 'Hazai túrák', 'kepzes' => 'Képzések'];
@endphp

<x-filament-panels::page>
    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
        @foreach ($filters as $key => $label)
            <x-filament::button
                size="sm"
                :color="$kategoria === $key ? 'primary' : 'gray'"
                wire:click="setKategoria('{{ $key }}')">
                {{ $label }}
            </x-filament::button>
        @endforeach
        <span class="fz-muted" style="margin-left:auto; font-size:14px; font-weight:500;">
            Piros: a minimum alatt · Zöld: elérte a minimumot · {{ count($columns) }} túra a következő {{ config('felfedezok.telitettseg_honapok', 4) }} hónapban
        </span>
    </div>

    @if (empty($columns))
        <div class="fz-card fz-muted" style="padding:24px;">Nincs túra a kiválasztott időszakban.</div>
    @else
        {{-- Túránként egy kártya, egymás alatt: balra a túra és a létszám, jobbra a résztvevők több hasábban. --}}
        <div style="display:flex; flex-direction:column; gap:14px;">
            @php $lastMonth = null; @endphp
            @foreach ($columns as $col)
                @php
                    $bg = $col['ok'] ? '#e6f8ef' : '#fff0f2';
                    $fg = $col['ok'] ? '#05a660' : '#f9001f';
                @endphp
                @if ($col['month'] !== $lastMonth)
                    @php $lastMonth = $col['month']; @endphp
                    <div class="fz-muted" style="font-size:13px; font-weight:600; text-transform:uppercase; letter-spacing:.04em; margin:6px 4px -4px;">{{ $col['month'] }}</div>
                @endif
                <div class="fz-card" style="display:flex; flex-wrap:wrap; overflow:hidden;">
                    <a href="{{ $col['participantsUrl'] }}" style="flex:1 1 280px; max-width:360px; display:block; padding:16px 20px; text-decoration:none; border-right:1px solid #e9edf7;">
                        <div class="fz-muted" style="font-size:13px; font-weight:500;">{{ $col['dates'] }} @if ($col['level']) · {{ $col['level'] }} @endif</div>
                        <div class="fz-navy" style="font-size:16px; font-weight:700; line-height:1.3; letter-spacing:-0.02em; margin:4px 0 10px;">{{ $col['name'] }}</div>
                        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                            <span style="background:{{ $bg }}; color:{{ $fg }}; border-radius:10px; padding:3px 10px; font-size:13px; font-weight:700;">{{ $col['headcount'] }} fő</span>
                            <span class="fz-muted" style="font-size:13px; font-weight:500;">min. {{ $col['minimum'] }}@if ($col['maximum']) · max. {{ $col['maximum'] }}@endif</span>
                            @if ($col['tasks'] > 0)<span style="color:#f9001f; font-size:13px; font-weight:500;">{{ $col['tasks'] }} teendő</span>@endif
                        </div>
                        @if ($col['minimum'] > 0)
                            <div style="height:8px; background:#eff4fb; border-radius:21px; margin-top:12px; overflow:hidden;">
                                <div style="height:8px; width:{{ min(100, (int) round($col['headcount'] / max(1, $col['maximum'] ?: $col['minimum']) * 100)) }}%; background:{{ $fg }}; border-radius:21px;"></div>
                            </div>
                        @endif
                    </a>
                    <div style="flex:3 1 320px; min-width:0; padding:12px 20px 14px;">
                        <ol class="fz-navy" style="margin:0; padding-left:22px; columns:230px; column-gap:36px; font-size:14px; line-height:1.5; font-weight:700; letter-spacing:-0.02em;">
                            @forelse ($col['rows'] as $row)
                                <li style="margin:2px 0; break-inside:avoid;">
                                    <a href="{{ $row['url'] }}" style="color:inherit; text-decoration:none;">{{ $row['name'] }}</a>
                                    @if ($row['notes'])
                                        <span class="fz-muted" style="font-weight:500;"> – {{ $row['notes'] }}</span>
                                    @endif
                                </li>
                            @empty
                                <li class="fz-muted" style="list-style:none; margin-left:-18px; font-weight:500;">Még nincs jelentkező</li>
                            @endforelse
                        </ol>
                        <div style="margin-top:8px; font-size:13px; font-weight:500;">
                            <a href="{{ $col['tourUrl'] }}" style="color:#707eae;">Túra adatlapja →</a>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
