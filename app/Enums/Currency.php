<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Pénznem. A nem forintos összeg az MNB-árfolyamon forintban is tárolódik. */
enum Currency: string implements HasLabel
{
    case HUF = 'HUF';
    case EUR = 'EUR';
    case GBP = 'GBP';

    public function getLabel(): string
    {
        return $this->value;
    }

    public function symbol(): string
    {
        return match ($this) {
            self::HUF => 'Ft',
            self::EUR => '€',
            self::GBP => '£',
        };
    }
}
