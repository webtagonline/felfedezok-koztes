<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Túra állapota */
enum TourStatus: string implements HasLabel, HasColor
{
    case Tervezett = 'tervezett';
    case Meghirdetett = 'meghirdetett';
    case Betelt = 'betelt';
    case Lezart = 'lezart';
    case Lezajlott = 'lezajlott';
    case Elmaradt = 'elmaradt';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tervezett => 'Tervezett',
            self::Meghirdetett => 'Meghirdetett',
            self::Betelt => 'Betelt',
            self::Lezart => 'Jelentkezés lezárva',
            self::Lezajlott => 'Lezajlott',
            self::Elmaradt => 'Elmaradt',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Tervezett => 'gray',
            self::Meghirdetett => 'info',
            self::Betelt => 'success',
            self::Lezart => 'warning',
            self::Lezajlott => 'gray',
            self::Elmaradt => 'danger',
        };
    }
}
