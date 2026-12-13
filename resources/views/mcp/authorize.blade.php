@php
    /** @var \App\Models\User $user */
    $allowed = $user instanceof \App\Models\User && $user->canUseChatGpt();
    $redirectUri = request()->query('redirect_uri', $client->redirect_uris[0] ?? null);
    $redirectHost = $redirectUri ? parse_url($redirectUri, PHP_URL_HOST) : null;
@endphp
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Kapcsolat engedélyezése – Felfedezők kikötő</title>
    <style>
        :root { --piros: #f9001f; --szurke: #707eae; --sotet: #1b2559; --hatter: #f4f7fe; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px;
               background: var(--hatter); color: var(--sotet); font: 15px/1.55 "DM Sans", system-ui, -apple-system, "Segoe UI", sans-serif; }
        .kartya { width: 100%; max-width: 460px; background: #fff; border-radius: 20px; padding: 32px 28px;
                  box-shadow: 14px 17px 40px 4px rgba(112, 144, 176, .12); }
        .logo { display: block; height: 44px; margin: 0 auto 20px; }
        h1 { font-size: 22px; line-height: 1.3; margin: 0 0 6px; text-align: center; }
        .al { color: var(--szurke); text-align: center; margin: 0 0 22px; }
        ul { margin: 0 0 20px; padding-left: 20px; }
        li { margin: 4px 0; }
        .doboz { background: var(--hatter); border-radius: 12px; padding: 12px 14px; margin: 0 0 20px; font-size: 14px; }
        .doboz b { color: var(--sotet); }
        .hiba { background: #fff1f2; color: #9f1239; border-radius: 12px; padding: 12px 14px; margin: 0 0 20px; font-size: 14px; }
        .gombok { display: flex; gap: 12px; }
        .gombok form { flex: 1; margin: 0; }
        button { width: 100%; height: 46px; border-radius: 14px; font: 600 15px/1 inherit; font-family: inherit; cursor: pointer; }
        .elfogad { background: var(--piros); color: #fff; border: 0; }
        .elfogad:hover { filter: brightness(.94); }
        .elutasit { background: #fff; color: var(--sotet); border: 1px solid #e0e5f2; }
        .kis { color: var(--szurke); font-size: 12px; text-align: center; margin: 18px 0 0; word-break: break-all; }
    </style>
</head>
<body>
<main class="kartya">
    <img class="logo" src="{{ config('felfedezok.logo_url') }}" alt="Felfedezők">

    <h1>{{ $client->name }} kapcsolódna a kikötőhöz</h1>
    <p class="al">Bejelentkezve: <b>{{ $user->name }}</b> ({{ $user->email }})</p>

    @if ($allowed)
        <p>Ha engedélyezed, a ChatGPT a <b>te nevedben</b>:</p>
        <ul>
            <li>lekérdezheti a túrákat, jelentkezéseket, befizetéseket, ügyfeleket, bérleteket és hírlevél-adatokat,</li>
            <li>a te jóváhagyásoddal túrát, jelentkezést, megjegyzést és teendőt rögzíthet a kikötőben.</li>
        </ul>
        <div class="doboz">
            <b>Nem éri el</b> az egészségügyi adatokat és az adatlapok személyes részleteit, és
            <b>nem ír a webshopba</b>: amit rögzít, azt itt látod, és ember teszi közzé.
            Minden lépése a Naplóba kerül <b>ChatGPT</b> jelöléssel.
        </div>
    @else
        <div class="hiba">
            @if (! $user->isOffice())
                A ChatGPT-kapcsolatot csak irodai felhasználó engedélyezheti.
            @elseif (! $user->active)
                A felhasználód nem aktív.
            @else
                Előbb állítsd be a kétlépcsős azonosítást a profilodban, utána próbáld újra.
            @endif
        </div>
    @endif

    <div class="gombok">
        <form method="POST" action="{{ route('passport.authorizations.deny') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="state" value="">
            <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit" class="elutasit">Mégsem</button>
        </form>
        @if ($allowed)
            <form method="POST" action="{{ route('passport.authorizations.approve') }}">
                @csrf
                <input type="hidden" name="state" value="">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button type="submit" class="elfogad">Engedélyezem</button>
            </form>
        @endif
    </div>

    @if ($redirectHost)
        <p class="kis">Engedélyezés után ide térsz vissza: {{ $redirectHost }}</p>
    @endif
</main>
</body>
</html>
