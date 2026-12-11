<?php

use Illuminate\Support\Facades\Schedule;

// Billingo-számlák beolvasása a havi bevételhez (az előző 45 nap, hogy a késve kiállított számlák is bekerüljenek).
Schedule::command('billingo:sync')->dailyAt('05:10')->withoutOverlapping();

// A feladatsor feldolgozása cronból, külön háttérfolyamat nélkül.
Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping();
