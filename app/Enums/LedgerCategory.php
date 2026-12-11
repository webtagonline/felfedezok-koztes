<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Kategória */
enum LedgerCategory: string implements HasLabel
{
    case SzallasBevetel = 'szallas_bevetel';
    case TranszportBevetel = 'transzport_bevetel';
    case EgyebBevetel = 'egyeb_bevetel';
    case UzemanyagUszoda = 'uzemanyag_uszoda';
    case Autopalya = 'autopalya';
    case TuravezetoDij = 'turavezeto_dij';
    case Biztositas = 'biztositas';
    case Kompdij = 'kompdij';
    case Szallasdij = 'szallasdij';
    case EgyebKoltseg = 'egyeb_koltseg';
    case TvEgyeb = 'tv_egyeb';
    case AruBeszerzes = 'aru_beszerzes';

    public function getLabel(): string
    {
        return match ($this) {
            self::SzallasBevetel => 'Szállás (bevétel)',
            self::TranszportBevetel => 'Transzport (bevétel)',
            self::EgyebBevetel => 'Egyéb bevétel',
            self::UzemanyagUszoda => 'Üzemanyag vagy uszodabérlés',
            self::Autopalya => 'Autópályadíj',
            self::TuravezetoDij => 'Túravezetői díj',
            self::Biztositas => 'Utas- vagy extrém sport biztosítás',
            self::Kompdij => 'Kompdíj',
            self::Szallasdij => 'Szállásdíj',
            self::EgyebKoltseg => 'Egyéb költség',
            self::TvEgyeb => 'TV, egyéb',
            self::AruBeszerzes => 'Áru beszerzése (SHOP)',
        };
    }
}
