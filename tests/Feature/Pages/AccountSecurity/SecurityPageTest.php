<?php

namespace Tests\Feature\Pages\AccountSecurity;

use App\Models\LoginActivity;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * Güvenlik: the checklist from the account's real state, the ways in, the
 * devices, the sign-in history with a refused attempt, and the forms.
 */
class SecurityPageTest extends AccountSecurityTestCase
{
    #[Test]
    public function the_turkish_page_shows_the_state_and_the_history(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $user = $this->customer(['phone_verified_at' => now(), 'password_changed_at' => '2026-09-03 10:00:00']);
        $this->history($user);

        $response = $this->actingAs($user)->get('/hesabim/guvenlik/')->assertOk();

        $this->assertTitle($response, 'Güvenlik');
        $response
            ->assertSee('Hesabınızı Güçlendirin; 2 Adım Kaldı')
            ->assertSee('<strong>E-posta doğrulandı</strong>', false)
            ->assertSee('Son değişiklik 3 Eylül 2026; sızdırılmış şifre listelerinde yok.')
            ->assertSee('+90 532 ••• •• 00 · hesap kurtarma için')
            ->assertSee('<strong>İki adımlı doğrulama kapalı</strong>', false)
            ->assertSee('<span class="badge badge--success">Bu Cihaz</span>', false)
            ->assertSee('Engellenen Bir Giriş Denemesi')
            ->assertSee('14 Aralık’ta Amsterdam’dan yanlış şifreyle giriş denendi ve engellendi.', false)
            ->assertSee('<span class="badge badge--danger">Engellendi</span>', false)
            ->assertSee('Windows · Chrome · E-posta kodu')
            ->assertSee('action="'.route('account-security.sessions').'"', false)
            ->assertSee('name="sign_out_others" value="1"', false)
            ->assertSee('name="alerts[new_device]" value="1" checked disabled', false);
    }

    #[Test]
    public function the_english_page_renders(): void
    {
        $response = $this->actingAs($this->customer())->get('/en/account/security/')->assertOk();

        $this->assertTitle($response, 'Security');
        $response->assertSee('Two-Step Verification')->assertSee('This Device');
    }

    #[Test]
    public function a_guest_is_sent_to_sign_in(): void
    {
        $this->get('/hesabim/guvenlik/')->assertRedirect(route('login'));
    }

    #[Test]
    public function the_other_devices_are_signed_out(): void
    {
        $user = $this->customer();
        $token = $user->remember_token;

        $this->actingAs($user)->post(route('account-security.sessions'), ['sign_out_others' => '1'])
            ->assertStatus(303)
            ->assertRedirect(route('account-security').'#sec-devices')
            ->assertSessionHas('status');

        $this->assertNotSame($token, $user->fresh()->remember_token);
    }

    #[Test]
    public function an_unknown_device_is_said_to_be_signed_out_already(): void
    {
        $this->actingAs($this->customer())->post(route('account-security.sessions'), ['sign_out_device' => 'nope'])
            ->assertStatus(303)
            ->assertSessionHas('warning');
    }

    private function history(User $user): void
    {
        foreach ([
            [now()->setDate(2026, 12, 16)->setTime(11, 42), 'Mac · Safari', 'TR|İstanbul', true, 'password'],
            [now()->setDate(2026, 12, 14)->setTime(3, 12), 'Linux · Firefox', 'NL|Amsterdam', false, 'password'],
            [now()->setDate(2026, 12, 13)->setTime(21, 15), 'Windows · Chrome', 'TR|Ankara', true, 'code'],
        ] as [$at, $device, $place, $ok, $method]) {
            LoginActivity::query()->create([
                'user_id' => $user->getKey(), 'method' => $method, 'succeeded' => $ok, 'device' => $device,
                'ip_address' => '127.0.0.1', 'location' => $place, 'created_at' => $at,
            ]);
        }
    }
}
