<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Ki és hol fizeti a transzfert vagy a szállást. */
enum PayMode: string implements HasLabel
{
    case Elore = 'elore';
    case Helyszinen = 'helyszinen';
    case Maga = 'maga';
    case Benne = 'benne';

    public function getLabel(): string
    {
        return match ($this) {
            self::Elore => 'Előre, nekünk',
            self::Helyszinen => 'A helyszínen, készpénzben',
            self::Maga => 'Maga intézi és fizeti',
            self::Benne => 'Benne van a részvételi díjban',
        };
    }
}
