<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Az egészségügyi nyilatkozat elbírálása. */
enum HealthReview: string implements HasColor, HasLabel
{
    case Elfogadva = 'elfogadva';
    case Egyeztetni = 'egyeztetni';

    public function getLabel(): string
    {
        return match ($this) {
            self::Elfogadva => 'Elfogadva',
            self::Egyeztetni => 'Egyeztetni kell',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Elfogadva => 'success',
            self::Egyeztetni => 'warning',
        };
    }
}
