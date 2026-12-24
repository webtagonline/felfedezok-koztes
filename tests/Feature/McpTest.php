<?php

namespace Tests\Feature;

use App\Enums\PaymentType;
use App\Enums\RegistrationStatus;
use App\Enums\TourStatus;
use App\Enums\TourType;
use App\Enums\UserRole;
use App\Mcp\Servers\KikotoServer;
use App\Mcp\Tools\BerletekTool;
use App\Mcp\Tools\InaktivUgyfelekTool;
use App\Mcp\Tools\JelentkezesekTool;
use App\Mcp\Tools\JelentkezesRogziteseTool;
use App\Mcp\Tools\KiVagyokTool;
use App\Mcp\Tools\MegjegyzesHozzaadasaTool;
use App\Mcp\Tools\SzintlepesreErettUgyfelekTool;
use App\Mcp\Tools\TeendoLetrehozasaTool;
use App\Mcp\Tools\TuraAdatlapTool;
use App\Mcp\Tools\TuraLetrehozasaTool;
use App\Mcp\Tools\TuraMasolasaTool;
use App\Mcp\Tools\TurakTool;
use App\Mcp\Tools\UgyfelElozmenyeiTool;
use App\Mcp\Tools\UgyfelekKereseseTool;
use App\Mcp\Tools\VezetoiOsszesitoTool;
use App\Models\ActivityLog;
use App\Models\Person;
use App\Models\Registration;
use App\Models\Task;
use App\Models\Tour;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use ReflectionClass;
use Tests\TestCase;

class McpTest extends TestCase
{
    use RefreshDatabase;

    private function office(array $attributes = []): User
    {
        $user = User::factory()->create(array_merge(['name' => 'Orsi', 'role' => UserRole::Iroda, 'active' => true], $attributes));
        $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'])->save();

        return $user;
    }

    private function tour(array $attributes = []): Tour
    {
        return Tour::create(array_merge([
            'name' => 'Krk kajaktúra', 'type' => TourType::Tura, 'status' => TourStatus::Meghirdetett, 'is_sea' => true,
            'start_date' => today()->addDays(20), 'end_date' => today()->addDays(24),
            'capacity_min' => 4, 'capacity_max' => 8, 'price_full' => 200000, 'deposit_amount' => 60000,
        ], $attributes));
    }

    private function register(Tour $tour, string $email, RegistrationStatus $status = RegistrationStatus::Eloleg, int $headcount = 1, int $paid = 0): Registration
    {
        $person = Person::firstOrCreate(['email' => $email], ['last_name' => 'Teszt', 'first_name' => ucfirst(strtok($email, '@'))]);
        $registration = $tour->registrations()->create(['person_id' => $person->id, 'status' => $status, 'headcount' => $headcount]);

        if ($paid > 0) {
            $registration->payments()->create(['type' => PaymentType::Eloleg, 'amount' => $paid, 'paid_at' => now()]);
        }

        return $registration;
    }

    /* ---------- Hozzáférés ---------- */

    public function test_read_tools_are_marked_read_only_and_write_tools_are_not(): void
    {
        $server = new ReflectionClass(KikotoServer::class);
        $tools = $server->getProperty('tools')->getDefaultValue();

        $this->assertCount(16, $tools);

        foreach ($tools as $class) {
            $tool = app($class);
            $annotations = $tool->toArray()['annotations'];
            $writes = (new ReflectionClass($class))->getProperty('writes')->getDefaultValue();

            $this->assertSame(! $writes, $annotations['readOnlyHint'] ?? false, $class.' readOnlyHint');
            $this->assertFalse($annotations['openWorldHint'] ?? true, $class.' openWorldHint');
        }
    }

    public function test_tour_guide_and_user_without_two_factor_are_refused(): void
    {
        $guide = User::factory()->create(['role' => UserRole::Turavezeto, 'active' => true]);
        $guide->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'])->save();
        KikotoServer::actingAs($guide)->tool(KiVagyokTool::class)->assertHasErrors();

        $no2fa = User::factory()->create(['role' => UserRole::Iroda, 'active' => true]);
        KikotoServer::actingAs($no2fa)->tool(KiVagyokTool::class)->assertHasErrors();

        $inactive = $this->office(['active' => false]);
        KikotoServer::actingAs($inactive)->tool(KiVagyokTool::class)->assertHasErrors();

        KikotoServer::actingAs($this->office())->tool(KiVagyokTool::class)->assertOk()->assertSee('Orsi');
    }

    public function test_http_endpoint_requires_token_and_office_user(): void
    {
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate');

        $guide = User::factory()->create(['role' => UserRole::Turavezeto]);
        Passport::actingAs($guide, ['mcp:use']);

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertForbidden()
            ->assertJsonPath('error.code', -32003);
    }

    public function test_oauth_discovery_and_registration_only_for_chatgpt(): void
    {
        $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk()->assertJsonStructure(['resource', 'authorization_servers']);
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()
            ->assertJsonPath('code_challenge_methods_supported', ['S256'])
            ->assertJsonStructure(['authorization_endpoint', 'token_endpoint', 'registration_endpoint']);

        $this->postJson('/oauth/register', ['client_name' => 'Rossz', 'redirect_uris' => ['https://gonosz.example/cb']])
            ->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');

        $this->postJson('/oauth/register', ['client_name' => 'ChatGPT', 'redirect_uris' => ['https://chatgpt.com/connector_platform_oauth_redirect']])
            ->assertSuccessful()->assertJsonStructure(['client_id']);
    }

    /* ---------- Olvasás ---------- */

    public function test_tours_show_free_places_and_minimum(): void
    {
        $tour = $this->tour();
        $this->register($tour, 'anna@example.test', headcount: 2);
        $this->tour(['name' => 'Tisza-tó', 'is_sea' => false, 'capacity_max' => 2, 'capacity_min' => 1]);
        $this->register(Tour::where('name', 'Tisza-tó')->first(), 'bela@example.test', RegistrationStatus::Kifizetve, 2);

        KikotoServer::actingAs($this->office())->tool(TurakTool::class, ['csak_minimum_alatt' => true])
            ->assertOk()
            ->assertStructuredContentPath('talalat', 1)
            ->assertStructuredContentPath('turak.0.nev', 'Krk kajaktúra')
            ->assertStructuredContentPath('turak.0.letszam', 2)
            ->assertStructuredContentPath('turak.0.szabad_hely', 6)
            ->assertStructuredContentPath('turak.0.minimum_alatt', true);

        KikotoServer::actingAs($this->office(['email' => 'b@example.test']))->tool(TurakTool::class, ['csak_szabad_hellyel' => true, 'kategoria' => 'hazai'])
            ->assertOk()
            ->assertStructuredContentPath('talalat', 0);
    }

    public function test_registrations_with_balance_due_soon(): void
    {
        $tour = $this->tour(['installment_deadline' => today()->addDays(5)]);
        $this->register($tour, 'anna@example.test', paid: 60000);
        $this->register($tour, 'bela@example.test', RegistrationStatus::Kifizetve, paid: 200000);
        $this->register($tour, 'cili@example.test', RegistrationStatus::Lemondva);

        KikotoServer::actingAs($this->office())->tool(JelentkezesekTool::class, ['hatarido_napon_belul' => 7])
            ->assertOk()
            ->assertStructuredContentPath('talalat', 1)
            ->assertStructuredContentPath('osszes_hatralek_huf', 140000)
            ->assertStructuredContentPath('jelentkezesek.0.ugyfel.email', 'anna@example.test')
            ->assertStructuredContentPath('jelentkezesek.0.hatralek_huf', 140000);

        KikotoServer::actingAs($this->office(['email' => 'b@example.test']))->tool(JelentkezesekTool::class, ['kereses' => 'Teszt Bela'])
            ->assertOk()
            ->assertStructuredContentPath('talalat', 1);
    }

    public function test_health_data_and_free_text_notes_never_leave(): void
    {
        $tour = $this->tour();
        $registration = $this->register($tour, 'anna@example.test', paid: 60000);
        $registration->update(['internal_note' => 'BELSO-TITOK', 'customer_note' => 'UGYFEL-MEGJEGYZES']);
        $registration->person->update(['internal_note' => 'SZEMELY-TITOK']);
        $registration->participants()->create([
            'name' => 'Anna', 'form_completed' => true,
            'health_note' => 'EGESZSEG-TITOK', 'health_review_note' => 'FELULVIZSGALAT-TITOK',
            'emergency_name' => 'VESZ-KAPCSOLAT', 'training_data' => ['szulnev' => 'SZULNEV-TITOK'],
        ]);

        $user = $this->office();
        $secrets = ['EGESZSEG-TITOK', 'FELULVIZSGALAT-TITOK', 'VESZ-KAPCSOLAT', 'SZULNEV-TITOK', 'BELSO-TITOK', 'UGYFEL-MEGJEGYZES', 'SZEMELY-TITOK'];

        KikotoServer::actingAs($user)->tool(TuraAdatlapTool::class, ['tura_id' => $tour->id])
            ->assertOk()->assertStructuredContentPath('osszesito.adatlapok_kitoltve', 1)->assertDontSee($secrets);
        KikotoServer::actingAs($user)->tool(UgyfelElozmenyeiTool::class, ['ugyfel_id' => $registration->person_id])
            ->assertOk()->assertDontSee($secrets);
        KikotoServer::actingAs($user)->tool(JelentkezesekTool::class, [])->assertOk()->assertDontSee($secrets);
        KikotoServer::actingAs($user)->tool(UgyfelekKereseseTool::class, ['kereses' => 'anna'])->assertOk()->assertDontSee($secrets);
    }

    public function test_level_up_inactive_and_passes(): void
    {
        $user = $this->office();
        $person = Person::create(['email' => 'regi@example.test', 'level' => 'kezdo', 'newsletter' => true]);

        foreach ([10, 8, 6] as $monthsAgo) {
            $old = $this->tour(['name' => 'Régi '.$monthsAgo, 'level_min' => 'kezdo', 'status' => TourStatus::Lezajlott,
                'start_date' => today()->subMonths($monthsAgo), 'end_date' => today()->subMonths($monthsAgo)->addDays(2)]);
            $old->registrations()->create(['person_id' => $person->id, 'status' => RegistrationStatus::Kifizetve, 'headcount' => 1]);
        }

        KikotoServer::actingAs($user)->tool(SzintlepesreErettUgyfelekTool::class, [])
            ->assertOk()
            ->assertStructuredContentPath('talalat', 1)
            ->assertStructuredContentPath('ugyfelek.0.teljesitett_turak_ezen_a_szinten', 3)
            ->assertStructuredContentPath('ugyfelek.0.javasolt_szint', 'Középhaladó');

        KikotoServer::actingAs($user)->tool(InaktivUgyfelekTool::class, ['honap' => 5])
            ->assertOk()->assertStructuredContentPath('talalat', 1);
        KikotoServer::actingAs($user)->tool(InaktivUgyfelekTool::class, ['honap' => 12])
            ->assertOk()->assertStructuredContentPath('talalat', 0);

        $pass = $person->passes()->create(['name' => 'Medence 10 alkalom', 'total_sessions' => 10, 'expires_at' => today()->addDays(10)]);
        $pass->entitlements()->create(['person_id' => $person->id, 'status' => 'szabad', 'value_huf' => 5000]);

        KikotoServer::actingAs($user)->tool(BerletekTool::class, ['lejar_napon_belul' => 30])
            ->assertOk()
            ->assertStructuredContentPath('berletek.0.hatralevo_alkalmak', 1);
    }

    public function test_management_summary_compares_with_last_year(): void
    {
        $user = $this->office();
        $tour = $this->tour(['start_date' => today()->subDays(2), 'end_date' => today()->addDay()]);
        $this->register($tour, 'anna@example.test', RegistrationStatus::Kifizetve, 2, 400000);

        KikotoServer::actingAs($user)->tool(VezetoiOsszesitoTool::class, ['tol' => today()->subDays(10)->toDateString(), 'ig' => today()->toDateString()])
            ->assertOk()
            ->assertStructuredContentPath('idoszak.befizetesek_huf', 400000)
            ->assertStructuredContentPath('idoszak.uj_jelentkezett_fo', 2)
            ->assertStructuredContentPath('idoszak.turak.resztvevo_fo', 2)
            ->assertStructuredContentPath('tavalyi_idoszak.befizetesek_huf', 0);
    }

    /* ---------- Írás ---------- */

    public function test_create_tour_is_a_draft_and_logged_as_chatgpt(): void
    {
        $user = $this->office();

        KikotoServer::actingAs($user)->tool(TuraLetrehozasaTool::class, [
            'nev' => 'Őrségi kenutúra', 'kezdes' => today()->addMonths(3)->toDateString(), 'vege' => today()->addMonths(3)->addDays(2)->toDateString(),
            'teljes_ar_huf' => 89000, 'eloleg_huf' => 30000, 'max_letszam' => 12,
        ])->assertOk()->assertStructuredContentPath('tura.allapot', 'Tervezett');

        $tour = Tour::where('name', 'Őrségi kenutúra')->firstOrFail();
        $this->assertSame(TourStatus::Tervezett, $tour->status);
        $this->assertNull($tour->woo_product_id);

        $created = ActivityLog::where('event', 'created')->where('subject_type', $tour->getMorphClass())->where('subject_id', $tour->id)->first();
        $this->assertSame('chatgpt', $created->log);
        $this->assertSame($user->id, $created->causer_id);
        $this->assertSame('Orsi (ChatGPT)', $created->causer_name);
        $this->assertSame(1, ActivityLog::where('event', 'mcp_write')->where('log', 'chatgpt')->count());

        // Ugyanaz még egyszer: nem készül duplikátum.
        KikotoServer::actingAs($user)->tool(TuraLetrehozasaTool::class, [
            'nev' => 'Őrségi kenutúra', 'kezdes' => today()->addMonths(3)->toDateString(),
        ])->assertHasErrors();
        $this->assertSame(1, Tour::where('name', 'Őrségi kenutúra')->count());
    }

    public function test_copy_tour_shifts_dates_and_drops_webshop_link(): void
    {
        $source = $this->tour([
            'woo_product_id' => 555, 'woo_url' => 'https://felfedezok.hu/termek/krk', 'status' => TourStatus::Lezajlott,
            'start_date' => '2026-06-10', 'end_date' => '2026-06-14', 'installment_deadline' => '2026-05-10',
        ]);

        KikotoServer::actingAs($this->office())->tool(TuraMasolasaTool::class, [
            'forras_tura_id' => $source->id, 'uj_kezdes' => '2027-06-09', 'teljes_ar_huf' => 215000,
        ])->assertOk()->assertStructuredContentPath('eltolas_napokban', 364);

        $copy = Tour::where('id', '!=', $source->id)->firstOrFail();
        $this->assertSame('2027-06-13', $copy->end_date->toDateString());
        $this->assertSame('2027-05-09', $copy->installment_deadline->toDateString());
        $this->assertSame(215000, (int) $copy->price_full);
        $this->assertSame(TourStatus::Tervezett, $copy->status);
        $this->assertNull($copy->woo_product_id);
        $this->assertNull($copy->woo_url);
    }

    public function test_phone_registration_creates_person_and_respects_capacity(): void
    {
        $user = $this->office();
        $tour = $this->tour(['capacity_max' => 3]);
        $this->register($tour, 'anna@example.test', headcount: 2);

        KikotoServer::actingAs($user)->tool(JelentkezesRogziteseTool::class, [
            'tura_id' => $tour->id, 'email' => 'Uj.Ugyfel@Example.test', 'vezeteknev' => 'Új', 'keresztnev' => 'Ügyfél', 'telefon' => '06 30 123 4567', 'letszam' => 2,
        ])->assertHasErrors();

        KikotoServer::actingAs($user)->tool(JelentkezesRogziteseTool::class, [
            'tura_id' => $tour->id, 'email' => 'Uj.Ugyfel@Example.test', 'vezeteknev' => 'Új', 'keresztnev' => 'Ügyfél', 'telefon' => '06 30 123 4567', 'letszam' => 1,
        ])->assertOk()->assertStructuredContentPath('uj_ugyfel', true);

        $person = Person::where('email', 'uj.ugyfel@example.test')->firstOrFail();
        $this->assertSame('+36301234567', $person->phone);
        $registration = Registration::where('person_id', $person->id)->firstOrFail();
        $this->assertSame('telefon', $registration->source_channel);
        $this->assertSame(RegistrationStatus::Eloleg, $registration->status);
        $this->assertSame(0, $registration->payments()->count());

        // Ugyanaz az ügyfél ugyanarra a túrára másodszor nem.
        KikotoServer::actingAs($user)->tool(JelentkezesRogziteseTool::class, [
            'tura_id' => $tour->id, 'ugyfel_id' => $person->id, 'allapot' => 'varolistas',
        ])->assertHasErrors();
    }

    public function test_note_is_appended_and_task_created(): void
    {
        $user = $this->office();
        $tour = $this->tour(['notes' => 'Régi megjegyzés']);
        $registration = $this->register($tour, 'anna@example.test');

        KikotoServer::actingAs($user)->tool(MegjegyzesHozzaadasaTool::class, ['cel' => 'tura', 'azonosito' => $tour->id, 'szoveg' => 'Busz rendelve'])
            ->assertOk();
        $this->assertStringStartsWith("Régi megjegyzés\n[", $tour->fresh()->notes);
        $this->assertStringEndsWith('Orsi (ChatGPT)] Busz rendelve', $tour->fresh()->notes);

        KikotoServer::actingAs($user)->tool(TeendoLetrehozasaTool::class, [
            'cim' => 'Anna hívása a hátralék miatt', 'hatarido' => today()->addDays(2)->toDateString(), 'jelentkezes_id' => $registration->id,
        ])->assertOk()->assertStructuredContentPath('teendo.felelos', 'Orsi');

        $task = Task::firstOrFail();
        $this->assertSame($registration->id, $task->taskable_id);
        $this->assertSame($user->id, $task->created_by);
    }

    public function test_reset_two_factor_also_cuts_chatgpt(): void
    {
        $user = $this->office();
        $this->assertSame(0, $user->revokeChatGptAccess());
        $user->resetTwoFactor();

        KikotoServer::actingAs($user->fresh())->tool(KiVagyokTool::class)->assertHasErrors();
    }
}
