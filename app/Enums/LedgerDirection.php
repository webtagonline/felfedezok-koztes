<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Irány */
enum LedgerDirection: string implements HasLabel, HasColor
{
    case Bevetel = 'bevetel';
    case Kiadas = 'kiadas';

    public function getLabel(): string
    {
        return match ($this) {
            self::Bevetel => 'Bevétel',
            self::Kiadas => 'Kiadás',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Bevetel => 'success',
            self::Kiadas => 'danger',
        };
    }
}
