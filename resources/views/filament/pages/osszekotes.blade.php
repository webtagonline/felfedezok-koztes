@php
    $names = ['products' => 'Túratermékek', 'orders' => 'Rendelések', 'participants' => 'Résztvevői adatlapok', 'mailster' => 'Mailster', 'customers' => 'Vásárlók'];
@endphp

<x-filament-panels::page>
    @foreach ($this->sites() as $site)
        <section class="fz-card" style="padding:20px 24px;">
            <h2 class="fz-navy" style="font-size:20px; font-weight:700; letter-spacing:-0.02em; margin:0 0 4px;">{{ $site['site'] }}</h2>

            @if (! $site['configured'])
                <p class="fz-muted" style="font-size:14px; font-weight:500;">Nincs beállítva (a szerver .env fájljában hiányzik a titkos kulcs).</p>
            @else
                <p class="fz-muted" style="font-size:14px; font-weight:500; margin:0 0 14px;">
                    Utolsó értesítés: {{ $site['last_event']?->format('Y.m.d. H:i') ?? 'még nem jött' }}
                    · feldolgozásra vár: {{ $site['pending'] }}
                </p>

                <table style="width:100%; font-size:14px; border-collapse:collapse;">
                    <thead>
                        <tr class="fz-muted" style="text-align:left; font-weight:500;">
                            <th style="padding:8px 4px; font-weight:500;">Adat</th>
                            <th style="padding:8px 4px; font-weight:500;">Utolsó szinkron</th>
                            <th style="padding:8px 4px; font-weight:500;">Eredmény</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($site['states'] as $state)
                            <tr style="border-top:1px solid #e9edf7;">
                                <td class="fz-navy" style="padding:10px 4px; font-weight:700;">{{ $names[$state->resource] ?? $state->resource }}</td>
                                <td class="fz-navy" style="padding:10px 4px;">{{ $state->last_synced_at?->format('Y.m.d. H:i') ?? '–' }}</td>
                                <td style="padding:10px 4px;">
                                    @if ($state->last_error)
                                        <span style="color:#f9001f; font-weight:500;">{{ \Illuminate\Support\Str::limit($state->last_error, 160) }}</span>
                                    @else
                                        <span class="fz-muted" style="font-weight:500;">{{ collect($state->last_result ?? [])->map(fn ($v, $k) => "$k: $v")->implode(' · ') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="fz-muted" style="padding:10px 4px;">Még nem futott szinkron. Az első átvétel: <code>php artisan hid:migrate</code></td></tr>
                        @endforelse
                    </tbody>
                </table>

                @if ($site['failed']->isNotEmpty())
                    <h3 class="fz-navy" style="font-size:15px; font-weight:700; margin:18px 0 6px;">Elakadt értesítések (újrapróbálja)</h3>
                    <ul style="font-size:13px; margin:0; padding-left:18px;">
                        @foreach ($site['failed'] as $event)
                            <li class="fz-muted">{{ $event->event }} #{{ $event->object_id }} – {{ $event->attempts }}. próba – {{ \Illuminate\Support\Str::limit($event->error, 140) }}</li>
                        @endforeach
                    </ul>
                @endif
            @endif
        </section>
    @endforeach
</x-filament-panels::page>
