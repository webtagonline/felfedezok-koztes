@php
    $names = ['products' => 'Túratermékek', 'orders' => 'Rendelések', 'participants' => 'Résztvevői adatlapok', 'mailster' => 'Mailster', 'customers' => 'Vásárlók'];
@endphp

<x-filament-panels::page>
    @foreach ($this->sites() as $site)
        @php
            $hasError = $site['configured'] && (collect($site['states'])->contains(fn ($state) => filled($state->last_error)) || $site['failed']->isNotEmpty());
        @endphp
        <section class="fz-card {{ ! $site['configured'] ? 'fz-site-off' : ($hasError ? 'fz-site-alert' : 'fz-site-ok') }}" style="padding:20px 24px;">
            <h2 class="fz-navy" style="font-size:20px; font-weight:700; letter-spacing:-0.02em; margin:0 0 4px; display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                {{ $site['site'] }}
                @if (! $site['configured'])
                    <span class="fz-chip">nincs beállítva</span>
                @elseif ($hasError)
                    <span class="fz-chip fz-chip-alert">hiba a szinkronban</span>
                @else
                    <span class="fz-chip fz-chip-ok">összekötve</span>
                @endif
                @if ($site['configured'] && $site['pending'] > 0)
                    <span class="fz-chip fz-chip-warn">{{ $site['pending'] }} értesítés feldolgozásra vár</span>
                @endif
            </h2>

            @if (! $site['configured'])
                <p class="fz-muted" style="font-size:14px; font-weight:500;">Nincs beállítva (a szerver .env fájljában hiányzik a titkos kulcs).</p>
            @else
                <p class="fz-muted" style="font-size:14px; font-weight:500; margin:0 0 14px;">
                    Utolsó értesítés: {{ $site['last_event']?->format('Y.m.d. H:i') ?? 'még nem jött' }}
                    · feldolgozásra vár: {{ $site['pending'] }}
                </p>

                <table class="fz-table">
                    <thead>
                        <tr>
                            <th>Adat</th>
                            <th>Utolsó szinkron</th>
                            <th>Eredmény</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($site['states'] as $state)
                            <tr class="{{ $state->last_error ? 'fz-row-alert' : '' }}">
                                <td class="fz-navy" style="font-weight:700;">{{ $names[$state->resource] ?? $state->resource }}</td>
                                <td class="fz-navy">{{ $state->last_synced_at?->format('Y.m.d. H:i') ?? '–' }}</td>
                                <td>
                                    @if ($state->last_error)
                                        <span style="color:var(--fz-alert); font-weight:600;">{{ \Illuminate\Support\Str::limit($state->last_error, 160) }}</span>
                                    @else
                                        <span class="fz-muted" style="font-weight:500;">{{ collect($state->last_result ?? [])->map(fn ($v, $k) => "$k: $v")->implode(' · ') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="fz-muted">Még nem futott szinkron. Az első átvétel: <code>php artisan hid:migrate</code></td></tr>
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
