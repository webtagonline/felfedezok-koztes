<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Könyv */
enum LedgerBook: string implements HasLabel
{
    case Tura = 'tura';
    case Shop = 'shop';
    case Csapatepito = 'csapatepito';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tura => 'Túrák',
            self::Shop => 'SHOP',
            self::Csapatepito => 'Csapatépítők',
        };
    }
}
