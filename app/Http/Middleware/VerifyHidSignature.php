<?php

namespace App\Http\Middleware;

use App\Support\HidSites;
use App\Services\Hid\Signature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A webshop (felfedezok-hid bővítmény) kérésének ellenőrzése: ismert oldal, friss időbélyeg, helyes HMAC-aláírás. */
class VerifyHidSignature
{
    public const PATH = '/api/hid/events';

    public function handle(Request $request, Closure $next): Response
    {
        $site = (string) $request->header('X-Hid-Site');
        $secret = HidSites::value($site, 'secret');
        $timestamp = (int) $request->header('X-Hid-Timestamp');

        if (! $secret) {
            return response()->json(['error' => 'Ismeretlen oldal.'], 403);
        }

        if (! $timestamp || abs(time() - $timestamp) > Signature::MAX_SKEW) {
            return response()->json(['error' => 'Lejárt időbélyeg.'], 401);
        }

        // Az aláírás a tényleges útvonalra szól (/api/hid/events, /api/hid/seats/hold …), így egy kérés másik végpontra nem játszható át.
        $expected = Signature::sign($request->method(), '/'.ltrim($request->path(), '/'), $request->query(), $timestamp, $request->getContent(), $secret);

        if (! hash_equals($expected, (string) $request->header('X-Hid-Signature'))) {
            return response()->json(['error' => 'Érvénytelen aláírás.'], 401);
        }

        $request->attributes->set('hid_site', $site);

        return $next($request);
    }
}
