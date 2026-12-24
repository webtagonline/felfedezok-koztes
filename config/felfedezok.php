<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Minimumlétszám túratípusonként
    |--------------------------------------------------------------------------
    |
    | A túrán kézzel felülírható ("Minimum létszám"). Amíg a túra nem éri el,
    | piros, onnan zöld a jelzése.
    |
    */
    'minimumok' => [
        'tura' => 6,
        'kepzes' => 4,
        'medences' => 4,
        'edzes' => 4,
        'tabor' => 8,
        'expedicio' => 4,
        'egyeb' => 4,
    ],

    /*
    | Ennyi hónapra előre mutatja a telítettség és a naptár a túrákat.
    */
    'telitettseg_honapok' => 4,

    /*
    | Egy túrához rendelhető túravezetők legnagyobb száma.
    */
    'max_turavezeto' => 4,


    // Logó és favicon a panelek fejlécéhez (a felfedezok.hu saját logója).
    'logo_url' => env('FELFEDEZOK_LOGO_URL', 'https://felfedezok.hu/wp-content/uploads/2020/12/expolerslogo.png'),
    'favicon_url' => env('FELFEDEZOK_FAVICON_URL'),

    /*
    | Kétlépcsős belépés (hitelesítő alkalmazás). Alapból kötelező mindkét felületen.
    | FELFEDEZOK_KETLEPCSOS=false: átmenetileg kikapcsolva – belépéskor nem kér kódot és nem kéri a beállítását
    | (a már beállított kulcsok megmaradnak, visszakapcsoláskor újra érvényesek). Amíg ki van kapcsolva,
    | a ChatGPT-kapcsolat szünetel, és az irodai felület tetején figyelmeztetés látszik.
    */
    'ketlepcsos' => filter_var(env('FELFEDEZOK_KETLEPCSOS', true), FILTER_VALIDATE_BOOL),

    /*
    | Tartalék árfolyam a devizás webshop-rendelésekhez (angol oldal, EUR), ha az adott napra nincs
    | árfolyam az adatbázisban. Az így számolt befizetés megjegyzésében látszik, hogy becsült.
    */
    'tartalek_arfolyam' => [
        'EUR' => (float) env('FELFEDEZOK_EUR_ARFOLYAM', 400),
        'GBP' => (float) env('FELFEDEZOK_GBP_ARFOLYAM', 470),
    ],

    // Napló: ennyi napig őrzi a bejegyzéseket (a napi takarítás törli a régebbieket).
    'log_retention_days' => (int) env('FELFEDEZOK_LOG_RETENTION_DAYS', 180),
];
