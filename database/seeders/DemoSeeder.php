<?php

namespace Database\Seeders;

use App\Enums\LedgerCategory;
use App\Enums\LedgerDirection;
use App\Enums\PaymentGateway;
use App\Enums\PaymentType;
use App\Enums\RegistrationStatus;
use App\Enums\TaskStatus;
use App\Enums\TourType;
use App\Enums\UserRole;
use App\Enums\WaterType;
use App\Models\Guide;
use App\Models\LedgerEntry;
use App\Models\Location;
use App\Models\Person;
use App\Models\Tour;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Bemutató adatok a tesztpéldányhoz. Élesben NEM futtatandó:
 * php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([['Sárga Sportive', 'Sportive'], ['Valley Etain', 'Valley Etain 17.7'], ['North Shore', 'North Shore Atlantic'], ['Tiwok 1', 'Tiwok']] as [$name, $model]) {
            \App\Models\Boat::firstOrCreate(['name' => $name], ['model' => $model, 'seats' => 'egyes']);
        }

        $office = User::firstOrCreate(['email' => 'iroda@example.test'], [
            'name' => 'Iroda Teszt', 'password' => 'jelszo123', 'role' => UserRole::Iroda,
        ]);
        $tvUser = User::firstOrCreate(['email' => 'tv@example.test'], [
            'name' => 'Túravezető Teszt', 'password' => 'jelszo123', 'role' => UserRole::Turavezeto,
        ]);

        $guide = Guide::firstOrCreate(['name' => 'Túravezető Teszt'], ['user_id' => $tvUser->id, 'daily_fee' => 30000]);
        $guide2 = Guide::firstOrCreate(['name' => 'Segítő Teszt'], ['daily_fee' => 20000]);

        $vis = Location::firstOrCreate(['name' => 'Vis'], ['country' => 'Horvátország', 'water_type' => WaterType::Tenger]);
        $drava = Location::firstOrCreate(['name' => 'Dráva'], ['country' => 'Magyarország', 'water_type' => WaterType::Folyo]);

        $tours = [
            ['name' => 'Vis – tengeri kajaktúra', 'location_id' => $vis->id, 'is_sea' => true, 'type' => TourType::Tura, 'start' => 5, 'days' => 6, 'price' => 290000, 'max' => 12],
            ['name' => 'Dráva hétvége', 'location_id' => $drava->id, 'is_sea' => false, 'type' => TourType::Tura, 'start' => 9, 'days' => 2, 'price' => 69000, 'max' => 14],
            ['name' => 'Medencés kurzus', 'location_id' => null, 'is_sea' => false, 'type' => TourType::Medences, 'start' => 12, 'days' => 1, 'price' => 12000, 'max' => 8],
        ];

        foreach ($tours as $i => $t) {
            $tour = Tour::create([
                'name' => $t['name'], 'location_id' => $t['location_id'], 'is_sea' => $t['is_sea'], 'type' => $t['type'],
                'start_date' => today()->addDays($t['start']), 'end_date' => today()->addDays($t['start'] + $t['days'] - 1),
                'price_full' => $t['price'], 'deposit_amount' => (int) ($t['price'] * 0.3), 'capacity_max' => $t['max'],
                'installment_deadline' => today()->addDays(max(1, $t['start'] - 3)),
            ]);
            $tour->guides()->attach([$guide->id => ['position' => 1, 'role' => 'vezeto'], $guide2->id => ['position' => 2, 'role' => 'segito']]);

            foreach (range(1, [7, 3, 9][$i]) as $n) {
                $person = Person::firstOrCreate(['email' => "vendeg{$i}{$n}@example.test"], [
                    'last_name' => 'Vendég', 'first_name' => "{$i}-{$n}", 'phone' => '+36301234567',
                ]);
                $full = $n % 3 !== 0;
                $registration = $tour->registrations()->create([
                    'person_id' => $person->id,
                    'headcount' => 1,
                    'status' => $full ? RegistrationStatus::Kifizetve : RegistrationStatus::Eloleg,
                ]);
                $registration->payments()->create([
                    'type' => $full ? PaymentType::Teljes : PaymentType::Eloleg,
                    'gateway' => PaymentGateway::Barion,
                    'amount' => $full ? $t['price'] : (int) ($t['price'] * 0.3),
                    'paid_at' => now()->subDays($n),
                    'woo_order_id' => 20000 + $i * 100 + $n,
                ]);
                $registration->participants()->create([
                    'name' => $person->full_name,
                    'form_completed' => $n % 2 === 0,
                    'own_boat' => $n === 1,
                ]);
            }

            $tour->tasks()->create(['title' => 'Busz visszaigazolása', 'due_date' => today()->addDays($t['start'] - 2), 'status' => TaskStatus::Nyitott, 'assigned_user_id' => $office->id]);

            LedgerEntry::create([
                'tour_id' => $tour->id, 'direction' => LedgerDirection::Kiadas, 'category' => LedgerCategory::UzemanyagUszoda,
                'entry_date' => today(), 'currency' => 'HUF', 'original_amount' => 45000, 'note' => 'Bemutató tétel',
            ]);
        }
    }
}
