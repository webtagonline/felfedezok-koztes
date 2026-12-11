<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Csapatépítő állapota */
enum TeamEventStatus: string implements HasLabel, HasColor
{
    case Ajanlatkeres = 'ajanlatkeres';
    case AjanlatKiment = 'ajanlat_kiment';
    case Megrendelve = 'megrendelve';
    case Lezajlott = 'lezajlott';
    case Elmaradt = 'elmaradt';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ajanlatkeres => 'Ajánlatkérés',
            self::AjanlatKiment => 'Ajánlat kiment',
            self::Megrendelve => 'Megrendelve',
            self::Lezajlott => 'Lezajlott',
            self::Elmaradt => 'Elmaradt',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Ajanlatkeres => 'gray',
            self::AjanlatKiment => 'info',
            self::Megrendelve => 'success',
            self::Lezajlott => 'gray',
            self::Elmaradt => 'danger',
        };
    }
}
