<?php

namespace Tests\Feature\Pages\Auth;

use App\Domain\Auth\SignInRecorder;
use App\Domain\Cart\CartService;
use App\Events\NewDeviceLogin;
use App\Models\Cart;
use App\Models\LoginActivity;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;

class LoginPageTest extends AuthTestCase
{
    #[Test]
    public function the_sign_in_page_opens_in_turkish(): void
    {
        $response = $this->get(route('login'))->assertOk();

        $this->assertTitle($response, 'Giriş Yap');
        $response->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('Tekrar Hoş Geldiniz')
            ->assertSee('autocomplete="username webauthn"', false)
            ->assertSee('data-passkey-login', false)
            ->assertSee('E-postama Giriş Kodu Gönder')
            ->assertSee("Her 10\u{00A0}TL’ye 1 puan; Gümüş ve Altın’da daha fazlası. 100 puan 10,00\u{00A0}TL.", false)
            ->assertSee('Doğum gününüzde 100 puan; Gümüş’te 200, Altın’da 300.', false)
            ->assertSee('Giriş Yapmadan Sipariş Verdiyseniz');
    }

    #[Test]
    public function the_sign_in_page_opens_in_english(): void
    {
        $response = $this->get(route('en.login'))->assertOk();

        $this->assertTitle($response, 'Sign In');
        $response->assertSee('Welcome Back')
            ->assertSee('Don’t have an account?', false)
            ->assertSee("1 point for every TRY\u{00A0}10; more with Silver and Gold.", false)
            ->assertSee('100 points on your birthday; 200 for Silver, 300 for Gold.', false)
            ->assertSee('Sign In: details');
    }

    #[Test]
    public function a_signed_in_customer_is_sent_to_the_account(): void
    {
        $this->actingAs($this->elif)->get(route('login'))->assertRedirect(route('account'));
    }

    #[Test]
    public function the_right_password_signs_in_and_is_written_down(): void
    {
        $this->post(route('login.store'), ['email' => ' Elif.Demir@fevehan.com ', 'password' => 'password', 'remember' => 'on'])
            ->assertStatus(303)
            ->assertRedirect(route('account'))
            ->assertCookie(SignInRecorder::DEVICE_COOKIE);

        $this->assertAuthenticatedAs($this->elif);
        $activity = LoginActivity::query()->where('user_id', $this->elif->id)->latest('id')->firstOrFail();
        $this->assertTrue($activity->succeeded);
        $this->assertSame('password', $activity->method);
        $this->assertNotNull($this->elif->refresh()->last_login_at);
        $this->assertSame(1, $this->elif->devices()->count());
    }

    #[Test]
    public function a_wrong_password_does_not_say_which_field_was_wrong(): void
    {
        $this->from(route('login'))
            ->post(route('login.store'), ['email' => 'elif.demir@fevehan.com', 'password' => 'yanlis-sifre'])
            ->assertStatus(303)
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('credentials')
            ->assertSessionDoesntHaveErrors(['email', 'password']);

        $this->followingRedirects()
            ->post(route('login.store'), ['email' => 'elif.demir@fevehan.com', 'password' => 'yanlis-sifre'])
            ->assertOk()
            ->assertSee('Giriş Yapılamadı')
            ->assertSee('E-posta adresi ya da şifre yanlış.')
            ->assertSee('value="elif.demir@fevehan.com"', false);

        $this->assertGuest();
        $this->assertDatabaseHas('login_activities', ['user_id' => $this->elif->id, 'succeeded' => false]);
    }

    #[Test]
    public function an_unknown_address_gets_the_same_answer(): void
    {
        $this->post(route('login.store'), ['email' => 'kimse@fevehan.com', 'password' => 'password'])
            ->assertStatus(303)
            ->assertSessionHasErrors('credentials');

        $this->assertGuest();
    }

    #[Test]
    public function the_fields_are_checked(): void
    {
        $this->post(route('login.store'), ['email' => 'elif', 'password' => ''])
            ->assertSessionHasErrors(['email', 'password']);

        $this->assertGuest();
    }

    #[Test]
    public function a_new_device_is_told_by_e_mail(): void
    {
        Event::fake([NewDeviceLogin::class]);
        $this->elif->devices()->create(['token_hash' => hash('sha256', str_repeat('a', 40)), 'name' => 'iPhone · Safari', 'last_login_at' => now()->subWeek()]);

        $this->post(route('login.store'), ['email' => 'elif.demir@fevehan.com', 'password' => 'password'])->assertStatus(303);

        Event::assertDispatched(NewDeviceLogin::class, fn (NewDeviceLogin $event): bool => $event->user->is($this->elif));
    }

    #[Test]
    public function a_known_device_signs_in_quietly(): void
    {
        Event::fake([NewDeviceLogin::class]);
        $token = str_repeat('b', 40);
        $this->elif->devices()->create(['token_hash' => hash('sha256', $token), 'name' => 'Mac · Safari', 'last_login_at' => now()->subWeek()]);

        $this->withCookie(SignInRecorder::DEVICE_COOKIE, $token)
            ->post(route('login.store'), ['email' => 'elif.demir@fevehan.com', 'password' => 'password'])
            ->assertStatus(303);

        Event::assertNotDispatched(NewDeviceLogin::class);
        $this->assertSame(1, $this->elif->devices()->count());
    }

    #[Test]
    public function the_guest_cart_joins_the_account(): void
    {
        $guest = new Cart;
        $guest->forceFill(['session_id' => 'misafir-sepeti', 'points' => 0, 'gift_wrap' => false])->save();
        Cart::query()->where('user_id', $this->elif->id)->delete();

        $this->withSession([CartService::SESSION_TOKEN => 'misafir-sepeti'])
            ->post(route('login.store'), ['email' => 'elif.demir@fevehan.com', 'password' => 'password'])
            ->assertStatus(303);

        $this->assertSame($this->elif->id, $guest->refresh()->user_id);
    }

    #[Test]
    public function signing_out_ends_the_session(): void
    {
        $this->actingAs($this->elif)->post(route('logout'))->assertStatus(303)->assertRedirect(route('home'));

        $this->assertGuest();
    }
}
