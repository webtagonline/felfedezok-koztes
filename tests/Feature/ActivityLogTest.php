<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Person;
use App\Models\Registration;
use App\Models\Tour;
use App\Models\User;
use App\Support\Activity;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private function tour(): Tour
    {
        return Tour::create(['name' => 'Krk', 'type' => 'tura', 'status' => 'meghirdetett', 'start_date' => now()->addMonth(), 'end_date' => now()->addMonth()->addDays(3), 'price_full' => 150000]);
    }

    public function test_user_change_is_logged_with_old_and_new_value(): void
    {
        $user = User::factory()->create(['name' => 'Orsi', 'role' => 'iroda']);
        $tour = $this->tour();
        $this->actingAs($user);

        $tour->update(['capacity_min' => 8]);

        $log = ActivityLog::where('event', 'updated')->latest('id')->first();
        $this->assertSame('felhasznalo', $log->log);
        $this->assertSame('Orsi', $log->causer_name);
        $this->assertSame($user->id, $log->causer_id);
        $this->assertSame('Krk', $log->subject_label);
        $this->assertSame(8, $log->properties['new']['capacity_min']);
        $this->assertArrayHasKey('capacity_min', $log->properties['old']);
        $this->assertSame(1, $tour->activities()->where('event', 'updated')->count());
    }

    public function test_health_data_never_reaches_the_log(): void
    {
        $person = Person::create(['email' => 'a@example.test', 'last_name' => 'Teszt']);
        $registration = Registration::create(['person_id' => $person->id, 'tour_id' => $this->tour()->id, 'headcount' => 1, 'status' => 'eloleg']);
        $participant = $registration->participants()->create(['name' => 'Teszt Anna', 'health_note' => 'Asztmás.']);
        $participant->update(['health_note' => 'Béta-blokkoló.']);

        $all = ActivityLog::pluck('properties')->toJson(JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Asztmás', $all);
        $this->assertStringNotContainsString('Béta-blokkoló', $all);
        $this->assertStringContainsString('rejtett adat', $all);
    }

    public function test_webshop_payload_is_logged_once_and_masked(): void
    {
        $row = ['id' => 7136, 'nev' => 'Szűcs Zoltán', 'egeszseg_reszletek' => 'Cukorbeteg.'];

        Activity::received('felfedezok.hu', 'participant', 7136, $row);
        Activity::received('felfedezok.hu', 'participant', 7136, $row);
        Activity::received('felfedezok.hu', 'participant', 7136, ['nev' => 'Szűcs Zoltán Péter'] + $row);

        $logs = ActivityLog::where('external_ref', 'felfedezok.hu:participant:7136')->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame('webshop', $logs[0]->log);
        $this->assertSame('Webshop (felfedezok.hu)', $logs[0]->causer_name);
        $this->assertSame(Activity::MASK, $logs[0]->properties['payload']['egeszseg_reszletek']);
        $this->assertStringContainsString('megváltozott', $logs[1]->description);
    }

    public function test_changes_made_by_the_webshop_are_attributed_to_it(): void
    {
        $tour = $this->tour();
        Activity::asWebshop('felfedezok.hu', fn () => $tour->update(['price_full' => 160000]));

        $log = ActivityLog::where('event', 'updated')->latest('id')->first();
        $this->assertSame('webshop', $log->log);
        $this->assertNull($log->causer_id);
        $this->assertSame('felfedezok.hu', $log->source_site);
    }

    public function test_muted_block_writes_nothing(): void
    {
        Activity::muted(fn () => $this->tour());

        $this->assertSame(0, ActivityLog::count());
    }

    public function test_login_is_logged(): void
    {
        $user = User::factory()->create(['name' => 'Zoli']);
        event(new Login('web', $user, false));

        $log = ActivityLog::where('event', 'login')->first();
        $this->assertSame('Zoli', $log->causer_name);
        $this->assertSame('felhasznalo', $log->log);
    }

    public function test_entries_older_than_retention_are_prunable(): void
    {
        $old = ActivityLog::create(['log' => 'rendszer', 'event' => 'sync', 'description' => 'régi']);
        $old->forceFill(['created_at' => now()->subDays(181)])->save();
        ActivityLog::create(['log' => 'rendszer', 'event' => 'sync', 'description' => 'friss']);

        $this->artisan('model:prune', ['--model' => [ActivityLog::class]])->assertSuccessful();

        $this->assertSame(['friss'], ActivityLog::pluck('description')->all());
    }
}
