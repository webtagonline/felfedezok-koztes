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
        ],
        'explorersshop.hu' => [
            'url' => env('HID_EXPLORERSSHOP_URL', 'https://explorersshop.hu'),
            'secret' => env('HID_EXPLORERSSHOP_SECRET'),
            // Csak webshop: a rendelései a SHOP-rendelések közé kerülnek, szűrhetően.
            'tours' => false,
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
    ],

    // WooCommerce-állapotok.
    'paid_statuses' => ['processing', 'completed'],
    'awaiting_statuses' => ['on-hold'],
    'cancelled_statuses' => ['cancelled', 'failed'],
    'refunded_statuses' => ['refunded'],

    // A bérlet alkalmainak száma a termék nevéből: „10 alkalmas medencés bérlet”.
    'pass_sessions_pattern' => '/(\d+)\s*alkalm/u',

    // Az újrapróbálások és a szinkron átfedése (másodperc), hogy az órák eltérése miatt se maradjon ki változás.
    'cursor_overlap' => 300,
];
