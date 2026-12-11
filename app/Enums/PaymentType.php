<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Fizetés típusa */
enum PaymentType: string implements HasLabel
{
    case Eloleg = 'eloleg';
    case Reszlet = 'reszlet';
    case Teljes = 'teljes';

    public function getLabel(): string
    {
        return match ($this) {
            self::Eloleg => 'Előleg',
            self::Reszlet => 'Részlet',
            self::Teljes => 'Teljes díj',
        };
    }
}
