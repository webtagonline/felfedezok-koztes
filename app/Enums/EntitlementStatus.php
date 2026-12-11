<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Alkalom állapota */
enum EntitlementStatus: string implements HasLabel, HasColor
{
    case Szabad = 'szabad';
    case Felhasznalt = 'felhasznalt';
    case Lejart = 'lejart';

    public function getLabel(): string
    {
        return match ($this) {
            self::Szabad => 'Szabad',
            self::Felhasznalt => 'Felhasznált',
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
