<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Fizetési mód */
enum PaymentGateway: string implements HasLabel
{
    case Barion = 'barion';
    case Stripe = 'stripe';
    case Kupon = 'kupon';
    case Atutalas = 'atutalas';
    case Keszpenz = 'keszpenz';
    case Kezi = 'kezi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Barion => 'Barion',
            self::Stripe => 'Stripe',
            self::Kupon => 'Kupon / bérlet',
            self::Atutalas => 'Átutalás',
            self::Keszpenz => 'Készpénz a helyszínen',
            self::Kezi => 'Kézi',
        };
    }
}
