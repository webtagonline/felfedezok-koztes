@php
    $template = $this->template();
@endphp

<x-filament-panels::page>
    @unless ($this->mailerReady())
        <div style="background:#fff8e1; border:1px solid #f5d67b; color:#6b4e00; border-radius:14px; padding:12px 16px; font-size:14px; font-weight:500;">
            <strong>A levélküldés még nincs beállítva.</strong>
            A levelek most nem mennek ki, csak a szerver naplójába íródnak. A küldés módját és a feladót a szerver .env fájljában kell megadni (MAIL_MAILER, MAIL_FROM_ADDRESS, MAIL_FROM_NAME).
        </div>
    @endunless

    <section class="fz-card" style="padding:20px 24px;">
        <h2 class="fz-navy" style="font-size:20px; font-weight:700; letter-spacing:-0.02em; margin:0 0 4px;">Adatlap-emlékeztető</h2>
        <p class="fz-muted" style="font-size:14px; font-weight:500; margin:0 0 16px;">
            Ezt a levelet kapja a vevő, amikor a túra Adatlapok fülén emlékeztetőt küldtök neki. A szöveget a „Szöveg szerkesztése” gombbal lehet átírni.
        </p>

        <table style="width:100%; font-size:14px; border-collapse:collapse;">
            <tr style="border-top:1px solid #e9edf7; background-color:var(--fz-stripe);">
                <td class="fz-muted" style="padding:10px 4px; width:170px; font-weight:500; vertical-align:top;">Feladó</td>
                <td class="fz-navy" style="padding:10px 4px; font-weight:700;">{{ $this->sender() }}</td>
            </tr>
            <tr style="border-top:1px solid #e9edf7;">
                <td class="fz-muted" style="padding:10px 4px; font-weight:500; vertical-align:top;">Válaszcím</td>
                <td class="fz-navy" style="padding:10px 4px; font-weight:700;">{{ $template['reply_to'] ?: 'a feladó címe' }}</td>
            </tr>
            <tr style="border-top:1px solid #e9edf7;">
                <td class="fz-muted" style="padding:10px 4px; font-weight:500; vertical-align:top;">Tárgy</td>
                <td class="fz-navy" style="padding:10px 4px; font-weight:700;">{{ $template['subject'] }}</td>
            </tr>
            <tr style="border-top:1px solid #e9edf7;">
                <td class="fz-muted" style="padding:10px 4px; font-weight:500; vertical-align:top;">Szöveg</td>
                <td style="padding:10px 4px;"><div class="fz-navy" style="white-space:pre-wrap; line-height:1.6; background-color:var(--fz-head); border:1px solid var(--fz-line); border-radius:12px; padding:14px 16px;">{{ $template['body'] }}</div></td>
            </tr>
            <tr style="border-top:1px solid #e9edf7;">
                <td class="fz-muted" style="padding:10px 4px; font-weight:500; vertical-align:top;">A {link} helyére</td>
                <td class="fz-navy" style="padding:10px 4px; font-weight:700; overflow-wrap:anywhere;">{{ $template['link'] }}</td>
            </tr>
        </table>
    </section>

    <section class="fz-card" style="padding:20px 24px;">
        <h2 class="fz-navy" style="font-size:16px; font-weight:700; margin:0 0 8px;">Használható jelölők</h2>
        <table style="font-size:14px; border-collapse:collapse;">
            @foreach (\App\Support\FormReminder::PLACEHOLDERS as $key => $meaning)
                <tr>
                    <td style="padding:4px 16px 4px 4px;"><span class="fz-chip fz-chip-info" style="font-family:monospace;">{{ $key }}</span></td>
                    <td class="fz-muted" style="padding:4px; font-weight:500;">{{ $meaning }}</td>
                </tr>
            @endforeach
        </table>
    </section>
</x-filament-panels::page>
