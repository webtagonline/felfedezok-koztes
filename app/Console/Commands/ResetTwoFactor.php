<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Activity;
use Illuminate\Console\Command;

/** Vészhelyzetre (pl. az egyetlen irodai felhasználó elvesztette a telefonját és a tartalékkódokat). */
class ResetTwoFactor extends Command
{
    protected $signature = 'felfedezok:ketlepcsos-torles {email : A felhasználó e-mail-címe}';

    protected $description = 'Egy felhasználó kétlépcsős azonosításának visszaállítása (következő belépéskor újra be kell állítania)';

    public function handle(): int
    {
        $user = User::where('email', mb_strtolower(trim($this->argument('email'))))->first();

        if (! $user) {
            $this->error('Nincs ilyen e-mail-című felhasználó.');

            return self::FAILURE;
        }

        if (! $this->confirm("Visszaállítod {$user->name} ({$user->email}) kétlépcsős azonosítását?", true)) {
            return self::SUCCESS;
        }

        Activity::asSystem('Parancssor', function () use ($user) {
            $user->resetTwoFactor();
            Activity::log('updated', 'Kétlépcsős azonosítás visszaállítva parancssorból', $user);
        });

        $this->info('Kész. A következő belépéskor újra be kell állítania a hitelesítő alkalmazást.');

        return self::SUCCESS;
    }
}
