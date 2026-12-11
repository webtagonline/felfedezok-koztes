@php
    $honapNevek = ['január', 'február', 'március', 'április', 'május', 'június', 'július', 'augusztus', 'szeptember', 'október', 'november', 'december'];
    $month = $this->month();
    $colors = [
        'success' => ['#dcfce7', '#166534'],
        'warning' => ['#fef3c7', '#92400e'],
        'danger' => ['#fee2e2', '#991b1b'],
    ];
@endphp

<x-filament-panels::page>
    <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
        <x-filament::button color="gray" size="sm" wire:click="elozo" icon="heroicon-o-chevron-left">Előző</x-filament::button>
        <div style="font-size:1.25rem; font-weight:600; min-width:180px; text-align:center;">
            {{ $month->year }}. {{ $honapNevek[$month->month - 1] }}
        </div>
        <x-filament::button color="gray" size="sm" wire:click="kovetkezo" icon="heroicon-o-chevron-right" icon-position="after">Következő</x-filament::button>
        <x-filament::button color="gray" size="sm" wire:click="maiHonap">Mai hónap</x-filament::button>

        <div style="margin-left:auto; display:flex; gap:12px; font-size:0.8rem;">
            <span><span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:#16a34a;"></span> megtelt / jó</span>
            <span><span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:#d97706;"></span> figyelni kell</span>
            <span><span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:#dc2626;"></span> minimum alatt</span>
        </div>
    </div>

    <div style="display:grid; grid-template-columns:repeat(7, minmax(0, 1fr)); gap:4px;">
        @foreach (['hétfő', 'kedd', 'szerda', 'csütörtök', 'péntek', 'szombat', 'vasárnap'] as $napNev)
            <div style="font-size:0.75rem; font-weight:600; text-transform:uppercase; opacity:.6; padding:4px;">{{ $napNev }}</div>
        @endforeach

        @foreach ($this->weeks() as $week)
            @foreach ($week as $day)
                <div style="min-height:110px; border:1px solid rgba(127,127,127,.25); border-radius:6px; padding:4px; {{ $day['inMonth'] ? '' : 'opacity:.45;' }} {{ $day['isToday'] ? 'outline:2px solid #dc2626;' : '' }}">
                    <div style="font-size:0.75rem; font-weight:600; margin-bottom:4px;">{{ $day['date']->day }}</div>
                    @foreach ($day['tours'] as $tour)
                        @php([$bg, $fg] = $colors[$tour['signal']->getColor()] ?? ['#e5e7eb', '#111827'])
                        <a href="{{ $tour['url'] }}"
                           title="{{ $tour['name'] }} – {{ $tour['headcount'] }}{{ $tour['capacity'] ? ' / '.$tour['capacity'] : '' }} fő"
                           style="display:block; background:{{ $bg }}; color:{{ $fg }}; border-radius:4px; padding:2px 4px; margin-bottom:3px; font-size:0.72rem; line-height:1.25; text-decoration:none; overflow:hidden; white-space:nowrap; text-overflow:ellipsis;">
                            @if ($tour['isStart'])<strong>{{ $tour['headcount'] }}{{ $tour['capacity'] ? '/'.$tour['capacity'] : '' }}</strong> @endif{{ $tour['name'] }}
                            @if ($tour['tasks'] > 0 && $tour['isStart']) · {{ $tour['tasks'] }} teendő @endif
                        </a>
                    @endforeach
                </div>
            @endforeach
        @endforeach
    </div>
</x-filament-panels::page>
