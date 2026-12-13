<?php

namespace App\Providers\Filament;

use App\Support\PanelTheme;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/** Túravezetői felület telefonra: csak a saját túrák és résztvevőik. */
class TuravezetoPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return PanelTheme::apply($panel)
            ->id('tv')
            ->path('tv')
            ->login()
            ->profile()
            // A túravezetők egészségügyi adatot is látnak: náluk is kötelező a kétlépcsős azonosítás.
            ->multiFactorAuthentication([
                AppAuthentication::make()
                    ->brandName('Felfedezők kikötő')
                    ->recoverable()
                    ->recoveryCodeCount(8),
            ], isRequired: true)
            ->passwordReset()
            ->brandName('Felfedezők – túravezetők')
            ->topNavigation()
            ->discoverResources(in: app_path('Filament/Tv/Resources'), for: 'App\\Filament\\Tv\\Resources')
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
