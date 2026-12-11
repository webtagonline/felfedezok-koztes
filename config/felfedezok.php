<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Létszámküszöbök túratípusonként
    |--------------------------------------------------------------------------
    |
    | A túrán kézzel felülírható. Az "also" alatt piros, a "felso"-től zöld,
    | a kettő között sárga a telítettség jelzése.
    |
    */
    'kuszobok' => [
        'tura' => ['also' => 6, 'felso' => 10],
        'kepzes' => ['also' => 4, 'felso' => 8],
        'medences' => ['also' => 4, 'felso' => 8],
        'edzes' => ['also' => 4, 'felso' => 8],
        'tabor' => ['also' => 8, 'felso' => 14],
        'expedicio' => ['also' => 4, 'felso' => 8],
        'egyeb' => ['also' => 4, 'felso' => 8],
    ],

    /*
    | Ennyi napra előre mutatja a telítettség nézet a túrákat.
    */
    'telitettseg_napok' => 14,

    /*
    | Egy túrához rendelhető túravezetők legnagyobb száma.
    */
    'max_turavezeto' => 4,

];
