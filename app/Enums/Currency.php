<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Pénznem */
enum Currency: string implements HasLabel
{
    case Huf = 'HUF';
    case Eur = 'EUR';

    public function getLabel(): string
    {
        return match ($this) {
            self::Huf => 'HUF',
            self::Eur => 'EUR',
        };
    }
}
