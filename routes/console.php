<?php

use Illuminate\Support\Facades\Schedule;

// Billingo-számlák beolvasása a havi bevételhez (az előző 45 nap, hogy a késve kiállított számlák is bekerüljenek).
Schedule::command('billingo:sync')->dailyAt('05:10')->withoutOverlapping();

// Webshopok (felfedezok-hid): a változások negyedóránként, az azonnali értesítések mellett biztonsági hálóként.
Schedule::command('hid:sync')->everyFifteenMinutes()->withoutOverlapping(30)->runInBackground();

// Angol oldal: a fordításra küldött túrák lefordítása és feltöltése, a magyar változások átvezetése.
Schedule::command('hid:forditas')->everyMinute()->withoutOverlapping(30)->runInBackground();

// Közös helykezelés: a megváltozott szabad helyszám kiküldése a webshopoknak; félóránként minden közelgő túráé újra.
Schedule::command('hid:keszlet')->everyMinute()->withoutOverlapping(10);
Schedule::command('hid:keszlet --mind')->everyThirtyMinutes()->withoutOverlapping(10);

// A feladatsor feldolgozása cronból, külön háttérfolyamat nélkül.
Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping();

// Napló: a 180 napnál régebbi bejegyzések törlése, naponta.
Schedule::command('model:prune', ['--model' => [\App\Models\ActivityLog::class]])->dailyAt('03:20');

