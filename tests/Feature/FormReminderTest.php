<?php

namespace Tests\Feature;

use App\Enums\RegistrationStatus;
use App\Enums\TourStatus;
use App\Enums\TourType;
use App\Enums\UserRole;
use App\Filament\Pages\Levelsablonok;
use App\Filament\Resources\Tours\Pages\EditTour;
use App\Filament\Resources\Tours\RelationManagers\ParticipantSheetRelationManager;
use App\Mail\FormReminderMail;
use App\Models\ActivityLog;
use App\Models\Person;
use App\Models\Tour;
use App\Models\User;
use App\Support\FormReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class FormReminderTest extends TestCase
{
    use RefreshDatabase;

    private function office(): User
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $office = User::where('role', UserRole::Iroda)->firstOrFail();
        $office->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($office->refresh());

        return $office;
    }

    public function test_reminder_goes_to_the_buyer_with_the_edited_text_and_never_carries_health_data(): void
    {
        $this->office();
        Mail::fake();

        $tour = Tour::create(['name' => 'Krk tengeri túra', 'type' => TourType::Tura, 'status' => TourStatus::Meghirdetett,
            'start_date' => '2027-05-10', 'end_date' => '2027-05-14']);
        $anna = Person::create(['email' => 'anna@example.test', 'last_name' => 'Kis', 'first_name' => 'Anna']);
        $bela = Person::create(['email' => 'bela@example.test', 'last_name' => 'Nagy', 'first_name' => 'Béla']);
        $cili = Person::create(['email' => 'cili@example.test', 'last_name' => 'Tóth', 'first_name' => 'Cili']);
        $dani = Person::create(['email' => 'dani@example.test', 'last_name' => 'Vad', 'first_name' => 'Dani']);

        // Anna: két hely, az egyik adatlap megvan, a másik hiányzik (egészségügyi megjegyzéssel a félkész soron).
        $annaRegistration = $anna->registrations()->create(['tour_id' => $tour->id, 'status' => RegistrationStatus::Eloleg, 'headcount' => 2]);
        $annaRegistration->participants()->create(['name' => 'Kis Anna', 'form_completed' => true]);
        $missing = $annaRegistration->participants()->create(['name' => 'Kis Zoé', 'form_completed' => false, 'health_note' => 'EGESZSEG-TITOK']);
        // Béla: egy hely, még adatlap-sor sincs.
        $bela->registrations()->create(['tour_id' => $tour->id, 'status' => RegistrationStatus::Kifizetve, 'headcount' => 1]);
        // Cili: minden megvan; Dani: lemondta. Egyikük sem kap levelet.
        $cili->registrations()->create(['tour_id' => $tour->id, 'status' => RegistrationStatus::Kifizetve, 'headcount' => 1])
            ->participants()->create(['name' => 'Tóth Cili', 'form_completed' => true]);
        $dani->registrations()->create(['tour_id' => $tour->id, 'status' => RegistrationStatus::Lemondva, 'headcount' => 1]);

        // A levél szövege a Beállítások > Levélsablonok oldalon szerkeszthető.
        Livewire::test(Levelsablonok::class)
            ->assertSee(FormReminder::SUBJECT)
            ->callAction('szerkesztes', data: [
                'subject' => 'Adatlap: {tura}',
                'body' => "Szia {keresztnev}!\n{hianyzo} hiányzik ({idopont}).\n{link}",
                'link' => 'https://felfedezok.hu/fiokom/turaim/',
                'reply_to' => 'iroda@example.test',
            ])
            ->assertHasNoActionErrors();
        $this->assertSame('Adatlap: {tura}', FormReminder::template()['subject']);

        $sheet = Livewire::test(ParticipantSheetRelationManager::class, ['ownerRecord' => $tour, 'pageClass' => EditTour::class])
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$missing])
            ->assertSee('anna@example.test')
            ->assertTableActionVisible('emlekezteto', $missing)
            ->assertTableActionHidden('emlekezteto', $annaRegistration->participants()->where('form_completed', true)->first());

        // Egy vevőnek, a sor gombjával.
        $sheet->callTableAction('emlekezteto', $missing)->assertHasNoTableActionErrors();

        Mail::assertSent(FormReminderMail::class, function (FormReminderMail $mail) {
            $html = $mail->render();

            return $mail->hasTo('anna@example.test')
                && $mail->hasReplyTo('iroda@example.test')
                && $mail->mailSubject === 'Adatlap: Krk tengeri túra'
                && str_contains($mail->body, "Szia Anna!\n1 adatlap hiányzik (2027.05.10. – 2027.05.14.).")
                && str_contains($html, 'href="https://felfedezok.hu/fiokom/turaim/"')
                && ! str_contains($html, 'EGESZSEG-TITOK');
        });
        Mail::assertSentCount(1);
        $this->assertNotNull($annaRegistration->refresh()->form_reminded_at);
        $log = ActivityLog::where('event', 'emlekezteto')->firstOrFail();
        $this->assertStringNotContainsString('EGESZSEG-TITOK', json_encode($log->toArray(), JSON_UNESCAPED_UNICODE));

        // Tömegesen: vevőnként egy levél, csak annak, akinek hiányzik adatlapja és helyet foglal.
        $this->assertSame(['anna@example.test', 'bela@example.test'], FormReminder::pending($tour)->map(fn ($r) => $r->person->email)->sort()->values()->all());
        $sheet->callTableAction('emlekezteto_mind')->assertHasNoTableActionErrors();

        Mail::assertSentCount(3);
        Mail::assertSent(FormReminderMail::class, fn (FormReminderMail $mail) => $mail->hasTo('bela@example.test'));
        Mail::assertNotSent(FormReminderMail::class, fn (FormReminderMail $mail) => $mail->hasTo('cili@example.test') || $mail->hasTo('dani@example.test'));
    }

    public function test_template_page_warns_until_mail_is_configured_and_sends_a_test_mail(): void
    {
        $office = $this->office();
        Mail::fake();

        config(['mail.default' => 'log']);
        $this->get('/levelsablonok')->assertOk()->assertSee('A levélküldés még nincs beállítva')->assertSee('{keresztnev}');

        config(['mail.default' => 'sendmail']);
        $this->get('/levelsablonok')->assertOk()->assertDontSee('A levélküldés még nincs beállítva');

        Livewire::test(Levelsablonok::class)->callAction('proba')->assertHasNoActionErrors();
        Mail::assertSent(FormReminderMail::class, fn (FormReminderMail $mail) => $mail->hasTo($office->email)
            && str_starts_with($mail->mailSubject, '[Próba] ')
            && str_contains($mail->body, FormReminder::LINK));
    }
}
