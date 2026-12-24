<?php

namespace App\Providers;

use App\Models\Registration;
use App\Models\TeamEvent;
use App\Models\Tour;
use App\Models\User;
use Filament\Support\Assets\Css;
use Filament\Support\Facades\FilamentAsset;
use App\Support\Activity;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Relations\Relation;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Carbon\CarbonInterval;
use Laravel\Passport\Passport;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Minden adat látsszon: a szakaszok teljes szélességűek (nem kerülnek két keskeny oszlopba),
        // a táblázatok szövege tördelődik, nem vágódik le.
        Section::configureUsing(fn (Section $section) => $section->columnSpanFull());
        TextColumn::configureUsing(fn (TextColumn $column) => $column->wrap());

        // A teendők és a napló rövid, stabil nevekkel hivatkoznak a gazdájukra, nem osztálynévvel.
        Relation::enforceMorphMap([
            'tour' => Tour::class,
            'registration' => Registration::class,
            'team_event' => TeamEvent::class,
            'user' => User::class,
            'payment' => \App\Models\Payment::class,
            'participant' => \App\Models\Participant::class,
            'person' => \App\Models\Person::class,
            'guide' => \App\Models\Guide::class,
            'task' => \App\Models\Task::class,
            'ledger_entry' => \App\Models\LedgerEntry::class,
            'boat' => \App\Models\Boat::class,
            'tour_booking' => \App\Models\TourBooking::class,
            'pass' => \App\Models\Pass::class,
            'pass_entitlement' => \App\Models\PassEntitlement::class,
            'location' => \App\Models\Location::class,
            'tour_family' => \App\Models\TourFamily::class,
            'shop_order' => \App\Models\ShopOrder::class,
        ]);

        // Napló: belépés, kilépés, sikertelen belépés (jelszó nélkül).
        // A belépés eseményekor a felhasználó még nincs beállítva, ezért kifejezetten őt adjuk meg szereplőnek.
        $asUser = fn ($user) => $user instanceof User ? ['log' => 'felhasznalo', 'causer_id' => $user->id, 'causer_name' => $user->name] : [];
        Event::listen(Login::class, fn (Login $e) => Activity::log('login', 'Belépett', $e->user instanceof User ? $e->user : null, [], $asUser($e->user)));
        Event::listen(Logout::class, fn (Logout $e) => $e->user ? Activity::log('logout', 'Kilépett', $e->user instanceof User ? $e->user : null, [], $asUser($e->user)) : null);
        Event::listen(Failed::class, fn (Failed $e) => Activity::asSystem('Belépési kísérlet', fn () => Activity::log(
            'login_failed',
            'Sikertelen belépés: '.mb_substr((string) ($e->credentials['email'] ?? ''), 0, 120),
        )));

        // Éles környezetben minden link https (a ChatGPT OAuth-címei is ebből készülnek).
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // ChatGPT (MCP): saját, magyar engedélyező oldal; rövid életű hozzáférési token,
        // a frissítő tokennel a ChatGPT magától megújítja.
        Passport::authorizationView('mcp.authorize');
        Passport::tokensCan(array_merge(Passport::$scopes ?? [], [
            'mcp:use' => 'A kikötő használata ChatGPT-ből',
            // Ha a kliens frissítő tokent ezzel a névvel kér, ne utasítsuk el (a Passport magától is ad).
            'offline_access' => 'Frissítő token',
        ]));
        Passport::tokensExpireIn(CarbonInterval::hours(max(1, (int) config('mcp.token_hours', 8))));
        Passport::refreshTokensExpireIn(CarbonInterval::days(max(1, (int) config('mcp.refresh_days', 30))));

        // A stíluslap címe a tartalmával együtt változzon (…css?v=<lenyomat>): a szerver egy hétig gyorsítótárazhatóként adja ki,
        // ezért változatlan címmel a böngészők frissítés után is a régi stílust mutatnák az új oldalakhoz.
        $theme = resource_path('css/felfedezok-theme.css');
        FilamentAsset::appVersion(is_file($theme) ? substr((string) md5_file($theme), 0, 12) : null);

        // Horizon UI-alapú megjelenés a felfedezok.hu pirosával; a `php artisan filament:assets` másolja ki (deploy.sh).
        FilamentAsset::register([
            Css::make('felfedezok-theme', resource_path('css/felfedezok-theme.css')),
        ]);
    }
}
