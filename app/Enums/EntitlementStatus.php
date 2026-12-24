<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Alkalom, utalvány állapota */
enum EntitlementStatus: string implements HasLabel, HasColor
{
    case Szabad = 'szabad';
    case Felhasznalt = 'felhasznalt';
    case Lejart = 'lejart';

    public function getLabel(): string
    {
        return match ($this) {
            self::Szabad => 'Beváltható',
            self::Felhasznalt => 'Beváltva',
            self::Lejart => 'Lejárt',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Szabad => 'success',
            self::Felhasznalt => 'gray',
            self::Lejart => 'danger',
        };
    }
}
