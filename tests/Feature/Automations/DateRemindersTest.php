<?php

namespace Tests\Feature\Automations;

use App\Mail\DateReminder;
use App\Models\Occasion;
use App\Models\Reminder;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * reminders:send: the important days and personal dates the customer
 * switched on go out their own days_before, once per date; the passed
 * important days move to their next date.
 */
class DateRemindersTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('tr');
        $this->travelTo('2026-12-18 09:00:00');
        Mail::fake();
    }

    private function customer(): User
    {
        return User::factory()->create(['marketing_email' => true, 'marketing_consented_at' => now()->subYear()]);
    }

    public function test_a_personal_date_goes_once_days_before_and_again_next_year(): void
    {
        $user = $this->customer();
        Reminder::factory()->for($user)->create(['remind_on' => '2027-12-25', 'days_before' => 7, 'repeats_yearly' => true]);

        $this->artisan('reminders:send')->assertSuccessful();
        Mail::assertNothingQueued();

        $this->travelTo('2026-12-18 09:00:00');
        Reminder::query()->update(['remind_on' => '2026-12-25']);
        $this->artisan('reminders:send')->assertSuccessful();
        $this->artisan('reminders:send')->assertSuccessful();

        Mail::assertQueued(DateReminder::class, 1);
        Mail::assertQueued(DateReminder::class, fn (DateReminder $mail): bool => $mail->daysLeft === 7 && str_contains($mail->subjectLine(), 'Annemin Doğum Günü: 7 Gün Kaldı'));

        $this->travelTo('2027-12-18 09:00:00');
        $this->artisan('reminders:send')->assertSuccessful();

        Mail::assertQueued(DateReminder::class, 2);
    }

    public function test_a_missed_send_day_goes_within_the_grace_days_but_not_after_the_date(): void
    {
        $user = $this->customer();
        Reminder::factory()->for($user)->create(['remind_on' => '2026-12-22', 'days_before' => 5, 'repeats_yearly' => false]);

        $this->travelTo('2026-12-19 09:00:00');
        $this->artisan('reminders:send')->assertSuccessful();
        Mail::assertQueued(DateReminder::class, 1);

        $late = User::factory()->create(['marketing_email' => true, 'marketing_consented_at' => now()->subYear()]);
        Reminder::factory()->for($late)->create(['remind_on' => '2026-12-10', 'days_before' => 3, 'repeats_yearly' => false]);
        $this->artisan('reminders:send')->assertSuccessful();

        Mail::assertQueued(DateReminder::class, 1);
    }

    public function test_an_important_day_uses_its_own_date_and_moves_on_after_it_passes(): void
    {
        $occasion = Occasion::factory()->create(['key' => 'valentines', 'next_date' => '2026-12-21']);
        $user = $this->customer();
        Reminder::factory()->for($user)->create(['kind' => 'occasion', 'occasion_id' => $occasion->getKey(), 'title' => null, 'remind_on' => '2026-12-21', 'days_before' => 3]);

        $this->artisan('reminders:send')->assertSuccessful();
        Mail::assertQueued(DateReminder::class, fn (DateReminder $mail): bool => $mail->daysLeft === 3 && str_contains($mail->subjectLine(), 'Anneler Günü'));

        $this->travelTo('2026-12-22 09:00:00');
        $this->artisan('reminders:send')->assertSuccessful();

        $this->assertSame('2027-12-21', $occasion->refresh()->next_date->toDateString());
        Mail::assertQueued(DateReminder::class, 1);
    }

    public function test_switched_off_reminders_and_customers_without_consent_get_nothing(): void
    {
        $off = $this->customer();
        Reminder::factory()->for($off)->inactive()->create(['remind_on' => '2026-12-25']);
        $noConsent = User::factory()->create(['marketing_email' => false]);
        Reminder::factory()->for($noConsent)->create(['remind_on' => '2026-12-25']);

        $this->artisan('reminders:send')->assertSuccessful();

        Mail::assertNothingQueued();
    }

    public function test_the_switch_in_the_automations_settings_turns_it_off(): void
    {
        config(['automations.reminders.enabled' => false]);
        Reminder::factory()->for($this->customer())->create(['remind_on' => '2026-12-25']);

        $this->artisan('reminders:send')->assertSuccessful();

        Mail::assertNothingQueued();
    }

    public function test_the_moving_days_follow_their_rules_and_the_diyanet_list(): void
    {
        $mothers = Occasion::factory()->create(['key' => 'mothers_day', 'next_date' => '2026-05-10']);
        $fathers = Occasion::factory()->create(['key' => 'fathers_day', 'next_date' => '2026-06-21']);
        $ramadan = Occasion::factory()->create(['key' => 'ramadan_bayram', 'next_date' => '2026-03-20']);
        $unlisted = Occasion::factory()->create(['key' => 'kurban_bayram', 'next_date' => '2027-05-16']);

        $this->travelTo('2027-06-30 09:00:00');
        $this->artisan('reminders:send')->assertSuccessful();

        $this->assertSame('2028-05-14', $mothers->refresh()->next_date->toDateString(), 'Second Sunday of May.');
        $this->assertSame('2028-06-18', $fathers->refresh()->next_date->toDateString(), 'Third Sunday of June.');
        $this->assertSame('2026-03-20', $ramadan->refresh()->next_date->toDateString(), 'No Diyanet date for 2028: left as it is.');
        $this->assertTrue($ramadan->needsDate());
        $this->assertTrue($unlisted->refresh()->needsDate());
    }
}
