<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Számított jelzés: piros, sárga vagy zöld. */
enum Signal: string implements HasLabel, HasColor
{
    case Piros = 'piros';
    case Sarga = 'sarga';
    case Zold = 'zold';

    public function getLabel(): string
    {
        return match ($this) {
            self::Piros => 'Piros',
            self::Sarga => 'Sárga',
            self::Zold => 'Zöld',
        };
    }

    /** A vendég neve előtt megjelenő jel. */
    public function getIcon(): string
    {
        return match ($this) {
            self::Piros => 'heroicon-s-x-circle',
            self::Sarga => 'heroicon-s-exclamation-circle',
            self::Zold => 'heroicon-s-check-circle',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Piros => 'danger',
            self::Sarga => 'warning',
            self::Zold => 'success',
        };
    }
}
