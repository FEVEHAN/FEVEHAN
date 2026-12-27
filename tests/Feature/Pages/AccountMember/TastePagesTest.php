<?php

namespace Tests\Feature\Pages\AccountMember;

use App\Models\Reminder;
use PHPUnit\Framework\Attributes\Test;

/** The scent profile and reminders. */
class TastePagesTest extends AccountMemberTestCase
{
    private function personal(): Reminder
    {
        return $this->elif->reminders()->where('kind', 'personal')->orderBy('id')->firstOrFail();
    }

    #[Test]
    public function a_guest_is_sent_to_sign_in(): void
    {
        $this->get(route('scent-profile'))->assertRedirect();
        $this->get(route('reminders'))->assertRedirect();
    }

    #[Test]
    public function the_scent_profile_page_shows_the_identity_and_the_form(): void
    {
        $response = $this->actingAs($this->elif)->get(route('scent-profile'))->assertOk();

        $this->assertTitle($response, 'Koku Profilim');
        $response->assertSee('id="sp-edit"', false)
            ->assertSee('12 Ekim’deki Koku Bulucu yanıtlarınız')
            ->assertSee('name="strength"', false)
            ->assertSee('name="delete_profile"', false);

        $english = $this->actingAs($this->elif)->get(route('en.scent-profile'))->assertOk();
        $this->assertTitle($english, $this->english('Koku Profilim'));
    }

    #[Test]
    public function the_scent_profile_is_saved(): void
    {
        $this->actingAs($this->elif)
            ->post(route('scent-profile.update'), [
                'families' => ['fresh', 'floral'],
                'avoid' => ['vanilla'],
                'strength' => 'light',
                'rooms' => ['bath'],
                'use_profile' => '1',
            ])
            ->assertStatus(303)
            ->assertRedirect(route('scent-profile'))
            ->assertSessionHasNoErrors();

        $profile = $this->elif->fresh()->scent_profile;
        $this->assertSame(['fresh', 'floral'], $profile['families']);
        $this->assertSame(['vanilla'], $profile['avoid']);
        $this->assertSame('light', $profile['strength']);
        $this->assertSame(['bath'], $profile['rooms']);
    }

    #[Test]
    public function the_scent_profile_refuses_unknown_choices(): void
    {
        $this->actingAs($this->elif)
            ->post(route('scent-profile.update'), ['families' => ['nope'], 'avoid' => ['garlic'], 'strength' => 'huge', 'rooms' => ['attic']])
            ->assertSessionHasErrors(['families.0', 'avoid.0', 'strength', 'rooms.0']);
    }

    #[Test]
    public function the_scent_profile_is_deleted(): void
    {
        $this->actingAs($this->elif)
            ->post(route('scent-profile.update'), ['delete_profile' => '1'])
            ->assertStatus(303);

        $this->assertNull($this->elif->fresh()->scent_profile);
        $this->actingAs($this->elif)->get(route('scent-profile'))->assertOk();
    }

    #[Test]
    public function the_reminders_page_lists_upcoming_days_and_the_forms(): void
    {
        $response = $this->actingAs($this->elif)->get(route('reminders'))->assertOk();

        $this->assertTitle($response, 'Hatırlatıcılar');
        $response->assertSee('Annemin Doğum Günü')
            ->assertSee('name="occasions[valentines]"', false)
            ->assertSee('data-submit-on-change', false)
            ->assertSee('name="remind_days_before"', false)
            ->assertSee('Hatırlatıcı Ekle');

        $this->actingAs($this->elif)->get(route('reminders', ['edit' => $this->personal()->getKey()]))->assertOk()
            ->assertSee('Hatırlatıcıyı Kaydet')
            ->assertSee('name="edit" value="'.$this->personal()->getKey().'"', false);

        $english = $this->actingAs($this->elif)->get(route('en.reminders'))->assertOk();
        $this->assertTitle($english, $this->english('Hatırlatıcılar'));
    }

    #[Test]
    public function the_reminders_page_says_when_no_reminder_would_go(): void
    {
        $this->actingAs($this->elif)->get(route('reminders'))->assertOk()
            ->assertDontSee('E-posta İzniniz Kapalı')
            ->assertDontSee('Bazı Hatırlatmalar Kapalı');

        $this->elif->forceFill(['notification_preferences' => ['occasions' => false]])->save();
        $this->actingAs($this->elif)->get(route('reminders'))->assertOk()
            ->assertSee('Bazı Hatırlatmalar Kapalı')
            ->assertSee(route('communication').'#cm-remind', false);

        $this->elif->forceFill(['marketing_email' => false])->save();
        $this->actingAs($this->elif)->get(route('reminders'))->assertOk()
            ->assertSee('E-posta İzniniz Kapalı')
            ->assertSee(route('communication').'#cm-promo', false)
            ->assertDontSee('Bazı Hatırlatmalar Kapalı');
    }

    #[Test]
    public function a_personal_reminder_is_added_edited_toggled_and_deleted(): void
    {
        $this->actingAs($this->elif)
            ->post(route('reminders.update'), ['title' => 'Deniz’in Doğum Günü', 'date' => '2027-04-02', 'remind_days_before' => 7, 'recipient' => 'friend', 'yearly' => '1'])
            ->assertStatus(303)
            ->assertRedirect(route('reminders'))
            ->assertSessionHasNoErrors();

        $reminder = $this->elif->reminders()->where('title', 'Deniz’in Doğum Günü')->firstOrFail();
        $this->assertTrue($reminder->repeats_yearly);
        $this->assertSame(7, (int) $reminder->days_before);

        $this->actingAs($this->elif)
            ->post(route('reminders.update'), ['edit' => $reminder->getKey(), 'title' => 'Deniz', 'date' => '2027-04-03', 'remind_days_before' => 14])
            ->assertStatus(303);

        $reminder->refresh();
        $this->assertSame('Deniz', $reminder->title);
        $this->assertFalse($reminder->repeats_yearly);
        $this->assertSame(14, (int) $reminder->days_before);

        $this->actingAs($this->elif)->post(route('reminders.update'), ['reminder' => $reminder->getKey()])->assertStatus(303);
        $this->assertFalse($reminder->fresh()->is_active);

        $this->actingAs($this->elif)->post(route('reminders.update'), ['reminder' => $reminder->getKey(), 'active' => [$reminder->getKey() => '1']])->assertStatus(303);
        $this->assertTrue($reminder->fresh()->is_active);

        $this->actingAs($this->elif)->post(route('reminders.update'), ['delete_reminder' => $reminder->getKey()])->assertStatus(303);
        $this->assertModelMissing($reminder);
    }

    #[Test]
    public function a_reminder_needs_a_title_and_a_day_that_has_not_passed(): void
    {
        $this->actingAs($this->elif)
            ->post(route('reminders.update'), ['title' => '', 'date' => '2026-12-01', 'remind_days_before' => 5])
            ->assertSessionHasErrors(['title', 'date', 'remind_days_before']);
    }

    #[Test]
    public function the_special_days_are_switched_on_and_off(): void
    {
        $this->actingAs($this->elif)
            ->post(route('reminders.update'), ['save_occasions' => '1', 'occasions' => ['valentines' => '1', 'teachers_day' => '1']])
            ->assertStatus(303);

        $active = $this->elif->reminders()->where('kind', 'occasion')->where('is_active', true)->with('occasion')->get()->pluck('occasion.key')->sort()->values()->all();

        $this->assertSame(['teachers_day', 'valentines'], $active);
    }

    #[Test]
    public function someone_elses_reminder_is_not_found(): void
    {
        $reminder = $this->personal();
        $stranger = $this->stranger();

        $this->actingAs($stranger)->post(route('reminders.update'), ['delete_reminder' => $reminder->getKey()])->assertNotFound();
        $this->actingAs($stranger)->post(route('reminders.update'), ['edit' => $reminder->getKey(), 'title' => 'X', 'date' => '2027-04-03', 'remind_days_before' => 7])->assertNotFound();

        $this->assertModelExists($reminder);
    }
}
