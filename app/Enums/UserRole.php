<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Szerep */
enum UserRole: string implements HasLabel
{
    case Iroda = 'iroda';
    case Turavezeto = 'turavezeto';

    public function getLabel(): string
    {
        return match ($this) {
            self::Iroda => 'Iroda',
            self::Turavezeto => 'Túravezető',
        };
    }
}
