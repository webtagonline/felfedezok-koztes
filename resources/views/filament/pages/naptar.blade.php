@php
    $honapNevek = ['január', 'február', 'március', 'április', 'május', 'június', 'július', 'augusztus', 'szeptember', 'október', 'november', 'december'];
    $filters = ['mind' => 'Mind', 'tengeri' => 'Tengeri túrák', 'hazai' => 'Hazai túrák', 'kepzes' => 'Képzések'];
@endphp

<x-filament-panels::page>
    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
        <x-filament::button color="gray" size="sm" wire:click="elozo" icon="heroicon-o-chevron-left">Előző hónap</x-filament::button>
        <x-filament::button color="gray" size="sm" wire:click="maiHonap">Mai hónap</x-filament::button>
        <x-filament::button color="gray" size="sm" wire:click="kovetkezo" icon="heroicon-o-chevron-right" icon-position="after">Következő hónap</x-filament::button>
        <span style="width:16px;"></span>
        @foreach ($filters as $key => $label)
            <x-filament::button size="sm" :color="$kategoria === $key ? 'primary' : 'gray'" wire:click="setKategoria('{{ $key }}')">{{ $label }}</x-filament::button>
        @endforeach
    </div>

    @foreach ($this->months() as $month)
        <section class="fz-card" style="padding:20px 24px;">
            <h2 class="fz-navy" style="font-size:20px; font-weight:700; letter-spacing:-0.02em; margin:0 0 12px;">
                {{ $month['date']->year }}. {{ $honapNevek[$month['date']->month - 1] }}
                <span class="fz-muted" style="font-weight:500; font-size:14px;">· {{ count($month['tours']) }} túra</span>
            </h2>

            @forelse ($month['tours'] as $tour)
                @php
                    $bg = $tour['ok'] ? '#e6f8ef' : '#fff0f2';
                    $fg = $tour['ok'] ? '#05a660' : '#f9001f';
                @endphp
                <a href="{{ $tour['url'] }}" style="display:grid; grid-template-columns:12px 110px 1fr 170px 90px; gap:14px; align-items:center; padding:12px 4px; border-top:1px solid #e9edf7; text-decoration:none; font-size:14px; letter-spacing:-0.02em;">
                    <span style="width:10px; height:10px; border-radius:50%; background:{{ $fg }};"></span>
                    <span class="fz-navy" style="font-weight:700;">{{ $tour['dates'] }}</span>
                    <span>
                        <span class="fz-navy" style="font-weight:700;">{{ $tour['name'] }}</span>
                        <span class="fz-muted" style="font-weight:500;"> · {{ $tour['type'] }}@if ($tour['guides']) · {{ $tour['guides'] }}@endif</span>
                    </span>
                    <span><span style="background:{{ $bg }}; color:{{ $fg }}; border-radius:10px; padding:3px 10px; font-weight:700;">{{ $tour['headcount'] }} fő</span> <span class="fz-muted" style="font-weight:500;">min. {{ $tour['minimum'] }}@if ($tour['maximum']) · max. {{ $tour['maximum'] }}@endif</span></span>
                    <span style="text-align:right; color:#f9001f; font-weight:500;">@if ($tour['tasks'] > 0){{ $tour['tasks'] }} teendő @endif</span>
                </a>
            @empty
                <div class="fz-muted" style="font-size:14px; font-weight:500;">Nincs túra ebben a hónapban.</div>
            @endforelse
        </section>
    @endforeach
</x-filament-panels::page>
