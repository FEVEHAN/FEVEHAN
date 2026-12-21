<?php

namespace Tests\Feature\Pages\AccountSecurity;

use PHPUnit\Framework\Attributes\Test;

/**
 * İletişim Tercihlerim: the consents per channel with their İYS date, the
 * reminders and their channel, and leaving every campaign message at once.
 */
class CommunicationPageTest extends AccountSecurityTestCase
{
    #[Test]
    public function the_turkish_page_shows_the_consents(): void
    {
        $user = $this->customer([
            'marketing_email' => true,
            'marketing_consented_at' => '2026-03-12 10:00:00',
            'notification_preferences' => ['refill' => true, 'back_in_stock' => false, 'channel' => 'sms'],
        ]);

        $response = $this->actingAs($user)->get('/hesabim/iletisim-tercihleri/')->assertOk();

        $this->assertTitle($response, 'İletişim Tercihlerim');
        $response
            ->assertSee('İzinleriniz İleti Yönetim Sistemine 12 Mart 2026’da kaydedildi', false)
            ->assertSee('name="marketing[email]" value="1" checked', false)
            ->assertSee('name="marketing[sms]" value="1">', false)
            ->assertSee('name="notify[refill]" value="1" checked', false)
            ->assertSee('name="notify[back_in_stock]" value="1">', false)
            ->assertSee('name="notify_channel" value="sms" checked', false)
            ->assertSee('name="unsubscribe_all" value="1"', false);
    }

    #[Test]
    public function the_english_page_renders_and_hides_the_iys_note_without_consent(): void
    {
        $response = $this->actingAs($this->customer())->get('/en/account/communication/')->assertOk();

        $this->assertTitle($response, 'My Contact Preferences');
        $response->assertSee('Save Preferences')->assertDontSee('Registered with İYS');
    }

    #[Test]
    public function a_guest_is_sent_to_sign_in(): void
    {
        $this->get('/hesabim/iletisim-tercihleri/')->assertRedirect(route('login'));
    }

    #[Test]
    public function the_preferences_are_saved_with_the_consent_date(): void
    {
        $user = $this->customer(['notification_preferences' => ['occasions' => true, 'other' => 'kept']]);

        $this->actingAs($user)->put(route('communication.update'), [
            'marketing' => ['email' => '1', 'sms' => '1'],
            'notify' => ['refill' => '1'],
            'notify_channel' => 'both',
        ])->assertStatus(303)->assertRedirect(route('communication'))->assertSessionHas('status');

        $user->refresh();
        $this->assertTrue((bool) $user->marketing_email);
        $this->assertTrue((bool) $user->marketing_sms);
        $this->assertFalse((bool) $user->marketing_phone);
        $this->assertNotNull($user->marketing_consented_at);
        $this->assertSame(true, $user->notification_preferences['refill']);
        $this->assertSame(false, $user->notification_preferences['occasions']);
        $this->assertSame('both', $user->notification_preferences['channel']);
        $this->assertSame('kept', $user->notification_preferences['other']);
    }

    #[Test]
    public function leaving_every_campaign_turns_all_consents_off(): void
    {
        $user = $this->customer(['marketing_email' => true, 'marketing_sms' => true, 'marketing_phone' => true]);

        $this->actingAs($user)->put(route('communication.update'), [
            'marketing' => ['email' => '1'],
            'unsubscribe_all' => '1',
        ])->assertStatus(303);

        $user->refresh();
        $this->assertFalse((bool) $user->marketing_email);
        $this->assertFalse((bool) $user->marketing_sms);
        $this->assertFalse((bool) $user->marketing_phone);
    }

    #[Test]
    public function an_unknown_channel_is_refused(): void
    {
        $user = $this->customer();

        $this->actingAs($user)->from(route('communication'))->put(route('communication.update'), ['notify_channel' => 'fax'])
            ->assertRedirect(route('communication'))
            ->assertSessionHasErrors('notify_channel');
    }
}
