<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Szint */
enum Level: string implements HasLabel
{
    case Kezdo = 'kezdo';
    case Kozephalado = 'kozephalado';
    case Halado = 'halado';

    public function getLabel(): string
    {
        return match ($this) {
            self::Kezdo => 'Kezdő',
            self::Kozephalado => 'Középhaladó',
            self::Halado => 'Haladó',
        };
    }
}
