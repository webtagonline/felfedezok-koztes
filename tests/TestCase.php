<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** @var array{0: string, 1: string}|null */
    private static ?array $oauthKeys = null;

    protected function setUp(): void
    {
        parent::setUp();

        // A ChatGPT-kapcsolat (OAuth) aláírókulcsai: a szerveren a storage mappában vannak (passport:keys),
        // a tesztekben futásonként egyszer készülnek, és a beállításból olvassa őket a Passport.
        self::$oauthKeys ??= (function (): array {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($key, $private);

            return [$private, openssl_pkey_get_details($key)['key']];
        })();

        config(['passport.private_key' => self::$oauthKeys[0], 'passport.public_key' => self::$oauthKeys[1]]);
    }
}
