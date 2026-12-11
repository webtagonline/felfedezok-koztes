<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Jelentkezés állapota */
enum RegistrationStatus: string implements HasLabel, HasColor
{
    case Varolistas = 'varolistas';
    case Eloleg = 'eloleg';
    case Kifizetve = 'kifizetve';
    case Lemondva = 'lemondva';
    case Visszaterites = 'visszaterites';
    case Atjelentkezett = 'atjelentkezett';

    public function getLabel(): string
    {
        return match ($this) {
            self::Varolistas => 'Várólistás',
            self::Eloleg => 'Előleget fizetett',
            self::Kifizetve => 'Kifizetve',
            self::Lemondva => 'Lemondva',
            self::Visszaterites => 'Visszatérítve',
            self::Atjelentkezett => 'Átjelentkezett',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Varolistas => 'gray',
            self::Eloleg => 'warning',
            self::Kifizetve => 'success',
            self::Lemondva => 'danger',
            self::Visszaterites => 'danger',
            self::Atjelentkezett => 'gray',
        };
    }
}
