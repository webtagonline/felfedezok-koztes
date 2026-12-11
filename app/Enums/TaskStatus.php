<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Teendő állapota */
enum TaskStatus: string implements HasLabel, HasColor
{
    case Nyitott = 'nyitott';
    case Kesz = 'kesz';

    public function getLabel(): string
    {
        return match ($this) {
            self::Nyitott => 'Nyitott',
            self::Kesz => 'Kész',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Nyitott => 'warning',
            self::Kesz => 'success',
        };
    }
}
