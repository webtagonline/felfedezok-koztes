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
        <span style="margin-left:auto; font-size:0.8rem; opacity:.7;">
            Piros: a minimum alatt · Zöld: elérte a minimumot · {{ count($columns) }} túra a következő {{ config('felfedezok.telitettseg_honapok', 4) }} hónapban
        </span>
    </div>

    @if (empty($columns))
        <div style="padding:24px; opacity:.7;">Nincs túra a kiválasztott időszakban.</div>
    @else
        <div style="display:flex; gap:10px; overflow-x:auto; padding-bottom:12px; align-items:flex-start;">
            @foreach ($columns as $col)
                @php
                    $bg = $col['ok'] ? '#dcfce7' : '#fee2e2';
                    $fg = $col['ok'] ? '#166534' : '#991b1b';
                    $border = $col['ok'] ? '#16a34a' : '#dc2626';
                @endphp
                <div style="flex:0 0 220px; border:1px solid rgba(127,127,127,.3); border-radius:8px; overflow:hidden;">
                    <a href="{{ $col['participantsUrl'] }}" style="display:block; background:{{ $bg }}; color:{{ $fg }}; border-bottom:3px solid {{ $border }}; padding:8px 10px; text-decoration:none;">
                        <div style="font-size:0.75rem; font-weight:600;">{{ $col['dates'] }} @if ($col['level']) · {{ $col['level'] }} @endif</div>
                        <div style="font-size:0.95rem; font-weight:700; line-height:1.25; margin:2px 0;">{{ $col['name'] }}</div>
                        <div style="font-size:0.78rem;">
                            <strong>{{ $col['headcount'] }} fő</strong> · min. {{ $col['minimum'] }}@if ($col['maximum']) · max. {{ $col['maximum'] }}@endif
                            @if ($col['tasks'] > 0) · {{ $col['tasks'] }} teendő @endif
                        </div>
                    </a>
                    <ol style="margin:0; padding:6px 10px 8px 28px; font-size:0.8rem; line-height:1.35;">
                        @forelse ($col['rows'] as $row)
                            <li style="margin:2px 0;">
                                <a href="{{ $row['url'] }}" style="color:inherit; text-decoration:none;">{{ $row['name'] }}</a>
                                @if ($row['notes'])
                                    <span style="opacity:.65;"> – {{ $row['notes'] }}</span>
                                @endif
                            </li>
                        @empty
                            <li style="list-style:none; margin-left:-18px; opacity:.6;">Még nincs jelentkező</li>
                        @endforelse
                    </ol>
                    <div style="padding:0 10px 8px; font-size:0.75rem;">
                        <a href="{{ $col['tourUrl'] }}" style="opacity:.7;">Túra adatlapja →</a>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
