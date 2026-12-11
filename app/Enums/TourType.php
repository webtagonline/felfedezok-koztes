<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Túra típusa */
enum TourType: string implements HasLabel
{
    case Tura = 'tura';
    case Kepzes = 'kepzes';
    case Medences = 'medences';
    case Edzes = 'edzes';
    case Tabor = 'tabor';
    case Expedicio = 'expedicio';
    case Berlet = 'berlet';
    case Utalvany = 'utalvany';
    case Egyeb = 'egyeb';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tura => 'Túra',
            self::Kepzes => 'Képzés',
            self::Medences => 'Medencés kurzus',
            self::Edzes => 'Edzés',
            self::Tabor => 'Tábor',
            self::Expedicio => 'Expedíció',
            self::Berlet => 'Bérlet',
            self::Utalvany => 'Utalvány',
            self::Egyeb => 'Egyéb',
        };
    }
}
