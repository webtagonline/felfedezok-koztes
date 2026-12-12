<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Szállásfoglalás állapota (a régi „Szállás foglalás” lap pipái). */
enum BookingStatus: string implements HasColor, HasLabel
{
    case Tervezett = 'tervezett';
    case Foglalva = 'foglalva';
    case Lement = 'lement';
    case Lemondva = 'lemondva';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tervezett => 'Még nincs foglalva',
            self::Foglalva => 'Foglalva',
            self::Lement => 'Lement',
            self::Lemondva => 'Lemondva',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Tervezett => 'warning',
            self::Foglalva => 'info',
            self::Lement => 'success',
            self::Lemondva => 'gray',
        };
    }
}
