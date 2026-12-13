@php
    $p = $log->properties ?? [];
    $fmt = function ($value) {
        if (is_null($value)) return '–';
        if (is_bool($value)) return $value ? 'igen' : 'nem';
        if (is_array($value)) return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return (string) $value;
    };
    $rowStyle = 'border-top:1px solid #e9edf7;';
    $cell = 'padding:8px 6px; vertical-align:top; font-size:13px;';
@endphp

<div style="display:flex; flex-direction:column; gap:14px;">
    <div style="font-size:14px;">
        <div class="fz-navy" style="font-weight:700;">{{ $log->description }}</div>
        <div class="fz-muted" style="font-weight:500; margin-top:2px;">
            {{ $log->causer_name ?? 'Rendszer' }}
            @if ($log->subject_label) · {{ $log->subject_label }} @endif
            @if ($log->source_site) · {{ $log->source_site }} @endif
            @if ($log->external_ref) · {{ $log->external_ref }} @endif
            @if ($log->ip) · IP: {{ $log->ip }} @endif
        </div>
    </div>

    @if (isset($p['old']) || isset($p['new']))
        <table style="width:100%; border-collapse:collapse;">
            <thead>
                <tr class="fz-muted" style="text-align:left;">
                    <th style="{{ $cell }} font-weight:500;">Mező</th>
                    <th style="{{ $cell }} font-weight:500;">Előtte</th>
                    <th style="{{ $cell }} font-weight:500;">Utána</th>
                </tr>
            </thead>
            <tbody>
                @foreach (array_keys(($p['new'] ?? []) + ($p['old'] ?? [])) as $field)
                    <tr style="{{ $rowStyle }}">
                        <td class="fz-navy" style="{{ $cell }} font-weight:700;">{{ $field }}</td>
                        <td style="{{ $cell }} color:#a3aed0; text-decoration:line-through;">{{ $fmt($p['old'][$field] ?? null) }}</td>
                        <td class="fz-navy" style="{{ $cell }}">{{ $fmt($p['new'][$field] ?? null) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @elseif (isset($p['attributes']))
        <table style="width:100%; border-collapse:collapse;">
            <tbody>
                @foreach ($p['attributes'] as $field => $value)
                    <tr style="{{ $rowStyle }}">
                        <td class="fz-navy" style="{{ $cell }} font-weight:700; width:35%;">{{ $field }}</td>
                        <td class="fz-navy" style="{{ $cell }}">{{ $fmt($value) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @foreach (['payload' => 'A webshop által küldött adat', 'events' => 'Értesítések', 'results' => 'Eredmény'] as $key => $title)
        @if (isset($p[$key]))
            <div>
                <div class="fz-navy" style="font-weight:700; font-size:14px; margin-bottom:6px;">{{ $title }}</div>
                <pre style="background:#f4f7fe; border-radius:14px; padding:14px; font-size:12px; line-height:1.5; max-height:420px; overflow:auto; white-space:pre-wrap; word-break:break-word;">{{ json_encode($p[$key], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
            </div>
        @endif
    @endforeach

    @if (! $p)
        <div class="fz-muted" style="font-size:13px;">Nincs további részlet.</div>
    @endif
</div>
