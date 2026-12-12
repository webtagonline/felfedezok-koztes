<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * HMAC-SHA256 aláírás mindkét irányban.
 * Aláírt szöveg: METÓDUS \n útvonal \n rendezett lekérdezés \n időbélyeg \n sha256(törzs).
 * Az időbélyeg legfeljebb 5 percet térhet el, így egy elkapott kérés később nem játszható vissza.
 */
class FZHID_Signature
{
    const MAX_SKEW = 300;

    public static function canonical_query(array $params)
    {
        unset($params['rest_route']);
        ksort($params);

        return http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    public static function sign($method, $path, array $query, $timestamp, $body, $secret)
    {
        $payload = strtoupper($method) . "\n" . $path . "\n" . self::canonical_query($query) . "\n" . $timestamp . "\n" . hash('sha256', (string) $body);

        return hash_hmac('sha256', $payload, $secret);
    }

    /** A köztes rendszertől érkező REST-kérés ellenőrzése. */
    public static function verify_request(WP_REST_Request $request)
    {
        $secret = FZHID_Settings::get('secret');
        if (! $secret) {
            return new WP_Error('fzhid_no_secret', 'A híd nincs beállítva.', ['status' => 503]);
        }

        $timestamp = (int) $request->get_header('x_hid_timestamp');
        $signature = (string) $request->get_header('x_hid_signature');

        if (! $timestamp || abs(time() - $timestamp) > self::MAX_SKEW) {
            return new WP_Error('fzhid_stale', 'Lejárt vagy hiányzó időbélyeg.', ['status' => 401]);
        }

        $expected = self::sign(
            $request->get_method(),
            $request->get_route(),
            $request->get_query_params(),
            $timestamp,
            $request->get_body(),
            $secret
        );

        if (! hash_equals($expected, $signature)) {
            return new WP_Error('fzhid_bad_signature', 'Érvénytelen aláírás.', ['status' => 401]);
        }

        return true;
    }
}
