<?php

namespace Tests\Feature\Pages\Auth;

use App\Domain\Auth\AuthLinks;
use App\Events\PasswordChanged;
use App\Events\PasswordResetRequested;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\Test;

class PasswordResetPageTest extends AuthTestCase
{
    #[Test]
    public function the_forgotten_password_page_opens_in_both_languages(): void
    {
        $response = $this->get(route('forgot-password'))->assertOk();

        $this->assertTitle($response, 'Şifre Yenileme');
        $response->assertSee('Şifrenizi mi Unuttunuz?')
            ->assertSee('E-posta adresinizi yazın; şifre yenileme bağlantısı gönderelim. Bağlantı 60 dakika geçerlidir.')
            ->assertSee('id="fp-email"', false)
            ->assertSee('Hâlâ Giremiyor musunuz?')
            ->assertSee('href="'.route('contact').'"', false);

        $english = $this->get(route('en.forgot-password'))->assertOk();
        $this->assertTitle($english, $this->english('Şifre Yenileme'));
        $english->assertSee('Enter your email address and we will send you a password reset link. The link is valid for 60 minutes.');
    }

    #[Test]
    public function a_registered_address_gets_a_link_and_every_address_the_same_answer(): void
    {
        Event::fake([PasswordResetRequested::class]);

        $this->post(route('forgot-password.store'), ['email' => 'elif.demir@fevehan.com'])
            ->assertStatus(303)
            ->assertRedirect(route('forgot-password'))
            ->assertSessionHas('status', 'Bu adres kayıtlıysa şifre yenileme bağlantısını gönderdik. Bağlantı 60 dakika geçerlidir.');

        Event::assertDispatched(PasswordResetRequested::class, fn (PasswordResetRequested $event): bool => $event->user->is($this->elif)
            && Password::broker()->tokenExists($this->elif, $event->token));

        $this->post(route('forgot-password.store'), ['email' => 'kimse@fevehan.com'])
            ->assertStatus(303)
            ->assertSessionHas('status', 'Bu adres kayıtlıysa şifre yenileme bağlantısını gönderdik. Bağlantı 60 dakika geçerlidir.');

        Event::assertDispatchedTimes(PasswordResetRequested::class, 1);
    }

    #[Test]
    public function the_address_is_checked(): void
    {
        $this->post(route('forgot-password.store'), ['email' => 'elif'])->assertSessionHasErrors('email');
    }

    #[Test]
    public function the_link_opens_the_new_password_form(): void
    {
        $token = Password::broker()->createToken($this->elif);

        $response = $this->get(AuthLinks::resetPassword($this->elif, $token))->assertOk();

        $this->assertTitle($response, 'Şifre Yenileme');
        $response->assertSee('Yeni Şifrenizi Belirleyin')
            ->assertSee('<strong>elif.demir@fevehan.com</strong> hesabı için.', false)
            ->assertSee('name="token" value="'.$token.'"', false)
            ->assertSee('name="password_confirmation"', false)
            ->assertSee('name="logout_other_devices" checked', false)
            ->assertSee('Güçlü Bir Şifre');
    }

    #[Test]
    public function a_wrong_or_spent_link_shows_the_expired_page(): void
    {
        $this->get(route('reset-password', ['t' => 'uydurma', 'email' => 'elif.demir@fevehan.com']))
            ->assertForbidden()
            ->assertSee('Bu Bağlantının Süresi Dolmuş')
            ->assertSee('id="le-email"', false);
    }

    #[Test]
    public function a_new_password_is_saved_and_signs_in(): void
    {
        Event::fake([PasswordChanged::class]);
        $token = Password::broker()->createToken($this->elif);

        $this->post(route('reset-password.store'), [
            'token' => $token,
            'email' => 'elif.demir@fevehan.com',
            'password' => 'yeni ve uzun bir şifre',
            'password_confirmation' => 'yeni ve uzun bir şifre',
            'logout_other_devices' => 'on',
        ])->assertStatus(303)->assertRedirect(route('account'));

        $this->elif->refresh();
        $this->assertTrue(Hash::check('yeni ve uzun bir şifre', (string) $this->elif->password));
        $this->assertTrue($this->elif->password_changed_at->isToday());
        $this->assertFalse(Password::broker()->tokenExists($this->elif, $token));
        $this->assertAuthenticatedAs($this->elif);
        Event::assertDispatched(PasswordChanged::class);
    }

    #[Test]
    public function the_passwords_must_match_and_be_long_enough(): void
    {
        $token = Password::broker()->createToken($this->elif);

        $this->post(route('reset-password.store'), [
            'token' => $token,
            'email' => 'elif.demir@fevehan.com',
            'password' => 'kısa',
            'password_confirmation' => 'başka',
        ])->assertSessionHasErrors('password');

        $this->assertGuest();
    }

    #[Test]
    public function an_order_account_sets_its_first_password_this_way(): void
    {
        Event::fake([PasswordResetRequested::class]);
        $user = $this->orderAccount();

        $this->post(route('forgot-password.store'), ['email' => 'misafir@fevehan.com'])->assertStatus(303);

        Event::assertDispatched(PasswordResetRequested::class, fn (PasswordResetRequested $event): bool => $event->user->is($user));
    }
}
