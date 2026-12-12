<?php

namespace App\Services\Hid;

/**
 * Ugyanaz az aláírás, mint a WordPress-bővítményben (FZHID_Signature):
 * METÓDUS \n útvonal \n rendezett lekérdezés \n időbélyeg \n sha256(törzs), HMAC-SHA256-tal.
 */
class Signature
{
    public const MAX_SKEW = 300;

    public static function canonicalQuery(array $query): string
    {
        unset($query['rest_route']);
        ksort($query);

        return http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public static function sign(string $method, string $path, array $query, int $timestamp, string $body, string $secret): string
    {
        $payload = strtoupper($method)."\n".$path."\n".static::canonicalQuery($query)."\n".$timestamp."\n".hash('sha256', $body);

        return hash_hmac('sha256', $payload, $secret);
    }
}
