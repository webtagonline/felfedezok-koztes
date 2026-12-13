<?php

/*
|--------------------------------------------------------------------------
| ChatGPT (MCP) kapcsolat
|--------------------------------------------------------------------------
|
| A köztes rendszer MCP-végpontja: https://kikoto.felfedezok.hu/mcp
| Belépés OAuth 2.1-gyel (Laravel Passport). A ChatGPT magát regisztrálja
| (dinamikus kliensregisztráció), de csak az itt engedélyezett címekre
| kérhet visszairányítást.
|
*/

$list = fn (?string $value, array $default) => $value === null || trim($value) === ''
    ? $default
    : array_values(array_filter(array_map('trim', explode(',', $value))));

return [

    // Ide irányíthat vissza a belépés után a kliens. A ChatGPT mindkét címe
    // (https://chatgpt.com/connector_platform_oauth_redirect és
    // https://chatgpt.com/connector/oauth/…) ez alá esik.
    'redirect_domains' => $list(env('MCP_REDIRECT_DOMAINS'), ['https://chatgpt.com']),

    // Asztali kliensek saját sémái (pl. claude, cursor). Alapból egy sincs engedélyezve.
    'custom_schemes' => $list(env('MCP_CUSTOM_SCHEMES'), []),

    // Az OAuth-kiadó azonosítója; üresen az APP_URL.
    'authorization_server' => env('MCP_AUTHORIZATION_SERVER', env('APP_URL')),

    // Böngészőből érkező hívásnál ezek az eredetek engedélyezettek (az APP_URL mindig).
    'allowed_origins' => $list(env('MCP_ALLOWED_ORIGINS'), []),

    'tool_search' => [
        'max_tool_calls' => 10,
        'max_output_bytes' => 65_536,
    ],

    'clients' => [],

    /*
    | Saját beállítások
    */

    // Egy lista-lekérdezés legfeljebb ennyi sort ad vissza.
    'max_rows' => (int) env('MCP_MAX_ROWS', 200),

    // A hozzáférési token élettartama órában, a frissítő tokené napban.
    'token_hours' => (int) env('MCP_TOKEN_HOURS', 8),
    'refresh_days' => (int) env('MCP_REFRESH_DAYS', 30),
];
