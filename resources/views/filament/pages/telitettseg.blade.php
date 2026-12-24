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
        <span class="fz-legend" style="margin-left:auto;">
            <span><i class="fz-dot fz-dot-alert"></i>a minimum alatt</span>
            <span><i class="fz-dot fz-dot-ok"></i>elérte a minimumot</span>
            <span>{{ count($columns) }} túra a következő {{ config('felfedezok.telitettseg_honapok', 4) }} hónapban</span>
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
                    $bg = $col['ok'] ? 'var(--fz-ok-soft)' : 'var(--fz-alert-soft)';
                    $fg = $col['ok'] ? 'var(--fz-ok)' : 'var(--fz-alert)';
                @endphp
                @if ($col['month'] !== $lastMonth)
                    @php $lastMonth = $col['month']; @endphp
                    <div><span class="fz-tel-month">{{ $col['month'] }}</span></div>
                @endif
                <div class="fz-card fz-tel {{ $col['ok'] ? 'fz-tel-ok' : 'fz-tel-alert' }}">
                    <a href="{{ $col['participantsUrl'] }}" class="fz-tel-head">
                        <div class="fz-muted" style="font-size:13px; font-weight:500;">{{ $col['dates'] }} @if ($col['level']) · {{ $col['level'] }} @endif</div>
                        <div class="fz-navy" style="font-size:16px; font-weight:700; line-height:1.3; letter-spacing:-0.02em; margin:4px 0 10px;">{{ $col['name'] }}</div>
                        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                            <span style="background:{{ $bg }}; color:{{ $fg }}; border-radius:10px; padding:3px 10px; font-size:13px; font-weight:700;">{{ $col['headcount'] }} fő</span>
                            <span class="fz-muted" style="font-size:13px; font-weight:500;">min. {{ $col['minimum'] }}@if ($col['maximum']) · max. {{ $col['maximum'] }}@endif</span>
                            @if ($col['tasks'] > 0)<span class="fz-chip fz-chip-warn">{{ $col['tasks'] }} teendő</span>@endif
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
                                    {{-- A megjegyzések címkék: a hiányzó adatlap sárga, az előleg (még nincs teljesen kifizetve) kék. --}}
                                    @foreach (array_filter(explode(', ', (string) $row['notes'])) as $note)
                                        <span class="fz-chip {{ $note === 'adatlap hiányzik' ? 'fz-chip-warn' : ($note === 'előleg' ? 'fz-chip-info' : '') }}" style="margin-left:4px;">{{ $note }}</span>
                                    @endforeach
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
