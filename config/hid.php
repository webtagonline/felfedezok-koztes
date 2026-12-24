<?php

/*
 * Összekötés a webshopokkal (felfedezok-hid WordPress-bővítmény).
 * A titkos kulcs mindkét oldalon ugyanaz: itt a .env-ben, a WordPressben a bővítmény beállításaiban vagy a wp-config.php-ban.
 */
return [

    'sites' => [
        'felfedezok.hu' => [
            'url' => env('HID_FELFEDEZOK_URL', 'https://felfedezok.hu'),
            'secret' => env('HID_FELFEDEZOK_SECRET'),
            // Ezen az oldalon vannak a túrák és a résztvevői adatlapok (rendeles tábla).
            'tours' => true,
            // A túrák lefordítva erre a társoldalra kerülnek (a bővítmény „Küldés fordításra” gombja).
            'translate_to' => env('HID_FELFEDEZOK_TRANSLATE_TO', 'explorerskayaking.com'),
            // A köztes rendszer visszaírja a szabad helyek számát a webshop készletébe (a bővítményben is be kell kapcsolni).
            'push_stock' => filter_var(env('HID_FELFEDEZOK_PUSH_STOCK', false), FILTER_VALIDATE_BOOL),
        ],
        'explorersshop.hu' => [
            'url' => env('HID_EXPLORERSSHOP_URL', 'https://explorersshop.hu'),
            'secret' => env('HID_EXPLORERSSHOP_SECRET'),
            // Csak webshop: a rendelései a SHOP-rendelések közé kerülnek, szűrhetően.
            'tours' => false,
        ],
        'explorerskayaking.com' => [
            'url' => env('HID_EXPLORERSKAYAKING_URL', 'https://explorerskayaking.com'),
            'secret' => env('HID_EXPLORERSKAYAKING_SECRET'),
            // Társoldal: a túrái a felfedezok.hu túráinak lefordított változatai. A termékeiből nem lesz új túra;
            // a rendelései ugyanabba a túrába kerülnek, mint a magyar oldaléi (tour_publications alapján).
            'tours' => false,
            'mirror' => true,
            'push_stock' => filter_var(env('HID_EXPLORERSKAYAKING_PUSH_STOCK', false), FILTER_VALIDATE_BOOL),
        ],
    ],

    // A túratermékek neve dátummal kezdődik: „2027.01.25-30: FUERTEVENTURA…”, „2026.08.29-09.06: …”, „2026.11.19: …”.
    // „2027.01.25-30: NÉV”, „2026.12.30-01.02: NÉV”, „2025.11.16-2026.02.08: NÉV”, „2027.02.14-tól: NÉV”,
    // és a régi „2021.05.01. NÉV” (kettőspont nélkül) alak is.
    'tour_name_pattern' => '/^\s*(\d{4})\.(\d{1,2})\.(\d{1,2})\.?(?:\s*[-–]\s*(?:(\d{4})\.)?(?:(\d{1,2})\.)?(\d{1,2})\.?)?(?:\s*-?\s*(?:tól|től|ig)\b)?(?:\s*[:–-]\s*|\s+)(\S.*)$/u',

    // Termékkategória (slug) → túratípus. Ami itt nem szerepel és dátummal kezdődik, az „túra”.
    'type_by_category' => [
        'felnott-tengeri-kajak-oktatas' => 'kepzes',
        'egyeb-kepzes' => 'kepzes',
        'tura-es-kepzes' => 'kepzes',
        'ks1' => 'kepzes',
        'ks2' => 'kepzes',
        'ks3' => 'kepzes',
        'workshop' => 'kepzes',
        'medences-edzes' => 'medences',
        'edzes' => 'edzes',
        'edzesek' => 'edzes',
        'magan-edzes' => 'edzes',
        'romai-edzes' => 'edzes',
        'berlet' => 'berlet',
        'medences-berlet' => 'berlet',
        'medences-edzes-berlet' => 'berlet',
        'rakonczay' => 'expedicio',
        'ajandekutalvany' => 'utalvany',
        'utalvany' => 'utalvany',
    ],

    // Ezek a típusok nem túrák: a rendelésük bérletként vagy utalványként, illetve SHOP-rendelésként kerül be.
    'non_tour_types' => ['berlet', 'utalvany'],

    // Tengeri túrát jelző kategóriák (a Telítettség és a Naptár „Tengeri túrák” szűrőjéhez).
    'sea_categories' => [
        'tengeri-kajak-turak', 'adriai-tenger', 'horvatorszag', 'gorogorszag', 'krk', 'kefalonia', 'zakynthos',
        'vis', 'dugi-otok', 'korzika', 'elba', 'costa-brava', 'wales', 'rab', 'losinj', 'skocia', 'dania',
        'franciaorszag', 'deseda-to',
    ],

    // Szint kategóriák.
    'level_by_category' => [
        'kezdo' => 'kezdo',
        'rovid' => 'kezdo',
        'kozephalado' => 'kozephalado',
        'halado' => 'halado',
        'hard-core-kajaktura' => 'halado',
    ],

    // Lezajlott túrák kategóriája.
    'past_category' => 'lezajlott',

    // A fizetési változat felirata → befizetés típusa (kisbetűs részszöveg alapján).
    'payment_options' => [
        'előleg' => 'eloleg',
        'eloleg' => 'eloleg',
        'részlet' => 'reszlet',
        'reszlet' => 'reszlet',
        'teljes' => 'teljes',
        // Az angol oldal változatnevei (a feltöltött változatok a típusukat külön is hordozzák; ez tartalék).
        'deposit' => 'eloleg',
        '2nd' => 'reszlet',
        '3rd' => 'reszlet',
        'instal' => 'reszlet',
        'full' => 'teljes',
    ],

    // WooCommerce-állapotok.
    'paid_statuses' => ['processing', 'completed'],
    'awaiting_statuses' => ['on-hold'],
    'cancelled_statuses' => ['cancelled', 'failed'],
    'refunded_statuses' => ['refunded'],

    // A bérlet alkalmainak száma a termék nevéből: „10 alkalmas medencés bérlet”.
    'pass_sessions_pattern' => '/(\d+)\s*alkalm/u',

    // Közös helykezelés: ennyi percig tart a pénztárban zárolt hely, ha a fizetés nem fejeződik be.
    'hold_minutes' => (int) env('HID_HOLD_MINUTES', 30),

    /*
    | Fordítás az angol oldalra: az OpenAI modelljét a köztes rendszer közvetlenül hívja (Responses API).
    | A kulcs a szerver .env fájljában van (OPENAI_API_KEY), a díját az OpenAI fogyasztás szerint számlázza.
    | A hangnem és a szószedet: resources/forditas/hangnem.md és szoszedet.md.
    */
    'translation' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-6.2-sol'),
        'base_url' => rtrim((string) env('OPENAI_BASE_URL', 'https://api.openai.com/v1'), '/'),
        'timeout' => (int) env('OPENAI_TIMEOUT', 240),
        // A változatokat összefogó jellemző neve az angol terméken.
        'option_attribute' => env('HID_OPTION_ATTRIBUTE', 'Payment options'),
    ],

    // Az újrapróbálások és a szinkron átfedése (másodperc), hogy az órák eltérése miatt se maradjon ki változás.
    'cursor_overlap' => 300,
];
