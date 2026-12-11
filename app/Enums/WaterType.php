<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Víztípus */
enum WaterType: string implements HasLabel
{
    case Tenger = 'tenger';
    case Folyo = 'folyo';
    case To = 'to';
    case Medence = 'medence';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tenger => 'Tenger',
            self::Folyo => 'Folyó',
            self::To => 'Tó',
            self::Medence => 'Medence',
        };
    }
}
