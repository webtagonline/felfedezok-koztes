<?php

namespace Tests\Feature;

use App\Enums\RegistrationStatus;
use App\Enums\TourStatus;
use App\Enums\TourType;
use App\Filament\Pages\Tortenesek;
use App\Models\NewsletterSubscriber;
use App\Models\Person;
use App\Models\ShopOrder;
use App\Models\Tour;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TortenesekTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_tab_lists_the_latest_items(): void
    {
        $person = Person::create(['email' => 'anna@example.test', 'last_name' => 'Kis', 'first_name' => 'Anna']);
        $tour = Tour::create(['name' => 'Krk', 'type' => TourType::Tura, 'status' => TourStatus::Meghirdetett, 'start_date' => today()->addMonth()]);
        $registration = $person->registrations()->create(['tour_id' => $tour->id, 'status' => RegistrationStatus::Eloleg]);
        $registration->participants()->create(['name' => 'Kis Anna', 'health_note' => 'EGESZSEG-TITOK']);
        ShopOrder::create(['source_site' => 'felfedezok.hu', 'woo_order_id' => 23117, 'number' => '23117', 'person_id' => $person->id,
            'status' => 'processing', 'kind' => 'tura', 'total' => 199000, 'ordered_at' => now(), 'items' => [['name' => '2027.04.12-17: Costa Brava', 'quantity' => 1, 'total' => 199000]]]);
        NewsletterSubscriber::create(['source_site' => 'felfedezok.hu', 'mailster_id' => 5, 'email' => 'anna@example.test', 'status' => 1, 'subscribed_at' => now()]);

        $page = new Tortenesek;

        ShopOrder::create(['source_site' => 'explorersshop.hu', 'woo_order_id' => 501, 'number' => '501', 'person_id' => $person->id,
            'status' => 'completed', 'kind' => 'shop', 'total' => 12900, 'ordered_at' => now(), 'items' => [['name' => 'Szárazzsák 20 l', 'quantity' => 1, 'total' => 12900]]]);

        // A Rendelések fülön a túrás webshop rendelései, a bolt fülén az explorersshop.hu vásárlásai; jelentkezés-fül nincs.
        $this->assertSame(['rendelesek', 'bolt', 'adatlapok', 'hirlevel'], array_keys($page = (new Tortenesek)->tabs()));
        $this->assertStringContainsString('explorersshop.hu', $page['bolt'][0]);

        foreach (['rendelesek' => '#23117', 'bolt' => 'Szárazzsák', 'adatlapok' => 'Kis Anna', 'hirlevel' => 'anna@example.test'] as $tab => $expected) {
            $page->tab = $tab;
            $rows = $page->rows();
            $this->assertNotEmpty($rows, $tab);
            $this->assertStringContainsString($expected, json_encode($rows, JSON_UNESCAPED_UNICODE), $tab);
            $this->assertStringNotContainsString('EGESZSEG-TITOK', json_encode($rows, JSON_UNESCAPED_UNICODE), $tab);
        }

        $this->assertSame(1, $page->tabs()['rendelesek'][1]);
        $this->assertSame(1, $page->tabs()['bolt'][1]);
        $page->tab = 'rendelesek';
        $this->assertStringNotContainsString('Szárazzsák', json_encode($page->rows(), JSON_UNESCAPED_UNICODE));
    }
}
