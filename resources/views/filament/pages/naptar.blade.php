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
        <section>
            <h2 style="font-size:1.1rem; font-weight:700; margin:8px 0;">
                {{ $month['date']->year }}. {{ $honapNevek[$month['date']->month - 1] }}
                <span style="font-weight:400; opacity:.6; font-size:0.85rem;">· {{ count($month['tours']) }} túra</span>
            </h2>

            @forelse ($month['tours'] as $tour)
                @php
                    $bg = $tour['ok'] ? '#dcfce7' : '#fee2e2';
                    $fg = $tour['ok'] ? '#166534' : '#991b1b';
                    $border = $tour['ok'] ? '#16a34a' : '#dc2626';
                @endphp
                <a href="{{ $tour['url'] }}" style="display:grid; grid-template-columns:110px 1fr 160px 90px; gap:12px; align-items:center; background:{{ $bg }}; color:{{ $fg }}; border-left:4px solid {{ $border }}; border-radius:6px; padding:8px 12px; margin-bottom:6px; text-decoration:none;">
                    <span style="font-weight:600;">{{ $tour['dates'] }}</span>
                    <span>
                        <strong>{{ $tour['name'] }}</strong>
                        <span style="opacity:.7; font-size:0.8rem;"> · {{ $tour['type'] }}@if ($tour['guides']) · {{ $tour['guides'] }}@endif</span>
                    </span>
                    <span style="font-size:0.85rem;"><strong>{{ $tour['headcount'] }} fő</strong> · min. {{ $tour['minimum'] }}@if ($tour['maximum']) · max. {{ $tour['maximum'] }}@endif</span>
                    <span style="font-size:0.8rem; text-align:right;">@if ($tour['tasks'] > 0){{ $tour['tasks'] }} teendő @endif</span>
                </a>
            @empty
                <div style="opacity:.6; font-size:0.85rem; margin-bottom:6px;">Nincs túra ebben a hónapban.</div>
            @endforelse
        </section>
    @endforeach
</x-filament-panels::page>
