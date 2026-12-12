<?php

namespace App\Providers;

use App\Models\Registration;
use App\Models\TeamEvent;
use App\Models\Tour;
use App\Models\User;
use Filament\Support\Assets\Css;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // A teendők rövid, stabil nevekkel hivatkoznak a gazdájukra, nem osztálynévvel.
        Relation::enforceMorphMap([
            'tour' => Tour::class,
            'registration' => Registration::class,
            'team_event' => TeamEvent::class,
            'user' => User::class,
        ]);

        // Horizon UI-alapú megjelenés a felfedezok.hu pirosával; a `php artisan filament:assets` másolja ki (deploy.sh).
        FilamentAsset::register([
            Css::make('felfedezok-theme', resource_path('css/felfedezok-theme.css')),
        ]);
    }
}
