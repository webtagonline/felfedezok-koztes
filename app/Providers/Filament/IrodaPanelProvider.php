<?php

namespace App\Providers\Filament;

use App\Support\PanelTheme;
use App\Support\TwoFactor;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/** Irodai felület: a napi munkafelület öt nézetével. */
class IrodaPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        // Kétlépcsős azonosítás hitelesítő alkalmazással, kötelező: első belépéskor be kell állítani.
        // (FELFEDEZOK_KETLEPCSOS=false átmenetileg kikapcsolja, lásd config/felfedezok.php.)
        TwoFactor::apply($panel);

        return PanelTheme::apply($panel)
            ->default()
            ->id('iroda')
            ->path('')
            ->login()
            ->passwordReset()
            ->profile()
            ->brandName('Felfedezők – iroda')
            ->navigationGroups([
                NavigationGroup::make('Túrák'),
                NavigationGroup::make('Pénzügy'),
                NavigationGroup::make('Hírlevél'),
                NavigationGroup::make('Beállítások')->collapsed(),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->pages([Dashboard::class])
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
