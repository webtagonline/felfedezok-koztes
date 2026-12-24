<?php

namespace App\Support;

use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Panel;
use Filament\View\PanelsRenderHook;

/**
 * Kétlépcsős belépés hitelesítő alkalmazással. Alapból kötelező mindkét felületen;
 * a .env FELFEDEZOK_KETLEPCSOS=false sora átmenetileg kikapcsolja (lásd config/felfedezok.php).
 *
 * Kikapcsolva: belépéskor nem kér kódot és nem kéri a beállítását; a már beállított kulcsok megmaradnak.
 * Közben a ChatGPT-kapcsolat szünetel (User::canUseChatGpt), és a felület tetején figyelmeztetés látszik,
 * hogy az „átmenetileg” ne maradjon úgy.
 */
final class TwoFactor
{
    public static function enabled(): bool
    {
        return (bool) config('felfedezok.ketlepcsos', true);
    }

    public static function apply(Panel $panel): Panel
    {
        if (self::enabled()) {
            return $panel->multiFactorAuthentication([
                AppAuthentication::make()
                    ->brandName('Felfedezők kikötő')
                    ->recoverable()
                    ->recoveryCodeCount(8),
            ], isRequired: true);
        }

        return $panel->renderHook(PanelsRenderHook::CONTENT_START, fn (): string => self::warning());
    }

    public static function warning(): string
    {
        return '<div role="alert" style="margin:0 0 1rem;padding:.75rem 1rem;border-radius:.75rem;background:#fef3c7;color:#78350f;font-size:.875rem;line-height:1.4">'
            .'<strong>A kétlépcsős belépés ki van kapcsolva.</strong> '
            .'Most jelszóval is be lehet lépni, a ChatGPT-kapcsolat ezalatt szünetel. '
            .'Visszakapcsolás: a szerveren a .env fájlban FELFEDEZOK_KETLEPCSOS=true, majd frissítés (deploy).'
            .'</div>';
    }
}
