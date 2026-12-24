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
        <span style="flex:1;"></span>
        <x-filament::button size="sm" :color="$nezet === 'naptar' ? 'primary' : 'gray'" wire:click="setNezet('naptar')" icon="heroicon-o-calendar-days">Naptár</x-filament::button>
        <x-filament::button size="sm" :color="$nezet === 'lista' ? 'primary' : 'gray'" wire:click="setNezet('lista')" icon="heroicon-o-list-bullet">Lista</x-filament::button>
    </div>

    @if ($nezet === 'naptar')
        @php
            $calendar = $this->calendar();
            $month = $this->month();
            $napok = ['Hétfő', 'Kedd', 'Szerda', 'Csütörtök', 'Péntek', 'Szombat', 'Vasárnap'];
        @endphp
        <section class="fz-card" style="padding:20px 24px;">
            <h2 class="fz-navy" style="font-size:20px; font-weight:700; letter-spacing:-0.02em; margin:0 0 12px;">
                {{ $month->year }}. {{ $honapNevek[$month->month - 1] }}
                <span class="fz-muted" style="font-weight:500; font-size:14px;">· {{ $calendar['count'] }} túra</span>
            </h2>

            <div style="overflow-x:auto;">
                <div style="min-width:760px;">
                    <div style="display:grid; grid-template-columns:repeat(7, minmax(0, 1fr));">
                        @foreach ($napok as $nap)
                            <div class="fz-muted" style="padding:6px 8px; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:0.02em;">{{ $nap }}</div>
                        @endforeach
                    </div>

                    @foreach ($calendar['weeks'] as $week)
                        <div style="display:grid; grid-template-columns:repeat(7, minmax(0, 1fr)); grid-template-rows:28px repeat({{ $week['lanes'] }}, 28px) 8px; border-top:1px solid #e9edf7;">
                            @foreach ($week['days'] as $i => $day)
                                <div style="grid-column:{{ $i + 1 }}; grid-row:1 / -1; {{ $i > 0 ? 'border-left:1px solid #eef1f8;' : '' }} background:{{ $day['today'] ? '#fff6e0' : ($day['inMonth'] ? 'transparent' : '#f7f9fd') }};"></div>
                                <div style="grid-column:{{ $i + 1 }}; grid-row:1; padding:5px 8px 0; font-size:13px; font-weight:700; color:{{ $day['today'] ? '#f9001f' : ($day['inMonth'] ? '#2b3674' : '#c3cbe0') }};">
                                    {{ $day['date']->day }}@if ($day['today']) <span style="font-weight:500; font-size:11px;">ma</span>@endif
                                </div>
                            @endforeach

                            @foreach ($week['segments'] as $segment)
                                @php
                                    $bg = $segment['ok'] ? '#e6f8ef' : '#fff0f2';
                                    $fg = $segment['ok'] ? '#05a660' : '#f9001f';
                                    $radius = ($segment['continued'] ? '0' : '8px').' '.($segment['continues'] ? '0' : '8px').' '.($segment['continues'] ? '0' : '8px').' '.($segment['continued'] ? '0' : '8px');
                                @endphp
                                <a href="{{ $segment['url'] }}" title="{{ $segment['title'] }}"
                                   style="grid-column:{{ $segment['from'] + 1 }} / span {{ $segment['span'] }}; grid-row:{{ $segment['lane'] + 2 }}; margin:2px {{ $segment['continues'] ? '0' : '3px' }} 2px {{ $segment['continued'] ? '0' : '3px' }}; padding:3px 8px; border-radius:{{ $radius }}; background:{{ $bg }}; color:{{ $fg }}; {{ $segment['continued'] ? '' : 'border-left:3px solid '.$fg.';' }} font-size:12.5px; font-weight:700; line-height:18px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; text-decoration:none; position:relative;">
                                    {{ $segment['continued'] ? '… ' : '' }}{{ $segment['name'] }} <span style="font-weight:500;">· {{ $segment['headcount'] }} fő</span>
                                </a>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>

            <p class="fz-muted" style="margin:12px 0 0; font-size:13px;">
                <span style="display:inline-block; width:10px; height:10px; border-radius:50%; background:#05a660;"></span> elérte a minimumlétszámot
                <span style="display:inline-block; width:10px; height:10px; border-radius:50%; background:#f9001f; margin-left:12px;"></span> még nem érte el
                · A túrára kattintva az adatlapja nyílik meg; a részletek az egérmutató alatt látszanak.
            </p>
        </section>
    @endif

    @foreach ($nezet === 'lista' ? $this->months() : [] as $month)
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
