<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Túravezetői szerep */
enum GuideRole: string implements HasLabel
{
    case Vezeto = 'vezeto';
    case Segito = 'segito';

    public function getLabel(): string
    {
        return match ($this) {
            self::Vezeto => 'Vezető',
            self::Segito => 'Segítő',
        };
    }
}
