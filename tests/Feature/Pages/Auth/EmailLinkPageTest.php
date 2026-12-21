<?php

namespace Tests\Feature\Pages\Auth;

use App\Domain\Auth\AuthLinks;
use App\Domain\Auth\WelcomeCoupon;
use App\Enums\CouponSource;
use App\Events\CouponAssigned;
use App\Events\EmailVerificationRequested;
use App\Events\PasswordResetRequested;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;

class EmailLinkPageTest extends AuthTestCase
{
    private function newMember(): User
    {
        return User::factory()->unverified()->create(['email' => 'yeni.uye@fevehan.com', 'first_name' => 'Deniz', 'last_name' => 'Ak']);
    }

    #[Test]
    public function the_verification_link_verifies_signs_in_and_gives_the_welcome_code(): void
    {
        Event::fake([CouponAssigned::class]);
        $user = $this->newMember();

        $response = $this->get(AuthLinks::verifyEmail($user))->assertOk();

        $this->assertTitle($response, 'E-posta Doğrulama');
        $response->assertSee('Adresiniz Doğrulandı')
            ->assertSee('<strong>yeni.uye@fevehan.com</strong> artık hesabınıza bağlı.', false)
            ->assertSee('İlk Siparişe %10')
            ->assertSee('Hoş geldin kodunuz e-postanızda ve Kuponlarım’da; ödeme adımında kendiliğinden listelenir.', false)
            ->assertSee('aria-labelledby="ev-next"', false)
            ->assertSee('href="'.route('scent-profile').'"', false);

        $this->assertNotNull($user->refresh()->email_verified_at);
        $this->assertAuthenticatedAs($user);
        $coupon = $user->coupons()->where('source', CouponSource::Welcome)->firstOrFail();
        $this->assertStringStartsWith(WelcomeCoupon::PREFIX, $coupon->code);
        $this->assertSame(10, $coupon->value);
        Event::assertDispatched(CouponAssigned::class, fn (CouponAssigned $event): bool => $event->coupon->is($coupon));

        $this->get(AuthLinks::verifyEmail($user))->assertOk();
        $this->assertSame(1, $user->coupons()->where('source', CouponSource::Welcome)->count());
    }

    #[Test]
    public function the_verified_page_opens_in_english(): void
    {
        $user = $this->newMember();
        $user->forceFill(['locale' => 'en'])->save();

        $response = $this->get(AuthLinks::verifyEmail($user))->assertOk();

        $this->assertTitle($response, $this->english('E-posta Doğrulama'));
        $response->assertSee('<strong>yeni.uye@fevehan.com</strong> is now linked to your account.', false)
            ->assertSee('10% Off Your First Order');
    }

    #[Test]
    public function a_customer_who_ordered_before_gets_no_welcome_code(): void
    {
        $this->elif->forceFill(['email_verified_at' => null])->save();

        $this->get(AuthLinks::verifyEmail($this->elif))->assertOk()->assertDontSee('İlk Siparişe %10');

        $this->assertSame(0, $this->elif->coupons()->where('source', CouponSource::Welcome)->count());
    }

    #[Test]
    public function an_altered_or_expired_link_shows_the_expired_page(): void
    {
        $user = $this->newMember();
        $link = AuthLinks::verifyEmail($user);

        $this->get(str_replace('signature=', 'signature=0', $link))
            ->assertForbidden()
            ->assertSee('Bu Bağlantının Süresi Dolmuş')
            ->assertSee('Bağlantıların Geçerlilik Süresi')
            ->assertSee('24 saat');

        $this->travel(25)->hours();
        $this->get($link)->assertForbidden();
        $this->assertNull($user->refresh()->email_verified_at);
        $this->assertGuest();
    }

    #[Test]
    public function the_expired_link_page_opens_in_both_languages(): void
    {
        $response = $this->get(route('link-expired'))->assertOk();

        $this->assertTitle($response, 'E-posta Bağlantısı');
        $response->assertSee('id="le-validity-caption"', false)
            ->assertSee('60 dakika')
            ->assertSee('7 gün');

        $english = $this->get(route('en.link-expired'))->assertOk();
        $this->assertTitle($english, $this->english('E-posta Bağlantısı'));
        $english->assertSee('60 minutes')->assertSee('24 hours')->assertSee('7 days');
    }

    #[Test]
    public function a_fresh_link_suits_the_account(): void
    {
        Event::fake([EmailVerificationRequested::class, PasswordResetRequested::class]);
        $member = $this->newMember();
        $orderAccount = $this->orderAccount();

        $this->post(route('link-expired.store'), ['email' => 'yeni.uye@fevehan.com'])
            ->assertStatus(303)
            ->assertRedirect(route('link-expired'))
            ->assertSessionHas('link_sent');
        Event::assertDispatched(EmailVerificationRequested::class, fn (EmailVerificationRequested $event): bool => $event->user->is($member));

        $this->post(route('link-expired.store'), ['email' => 'misafir@fevehan.com'])->assertStatus(303);
        Event::assertDispatched(PasswordResetRequested::class, fn (PasswordResetRequested $event): bool => $event->user->is($orderAccount));

        $this->post(route('link-expired.store'), ['email' => 'kimse@fevehan.com'])->assertStatus(303)->assertSessionHas('link_sent');
        $this->post(route('link-expired.store'), ['email' => 'kimse'])->assertSessionHasErrors('email');
    }

    #[Test]
    public function a_signed_in_customer_asks_for_the_link_again(): void
    {
        Event::fake([EmailVerificationRequested::class]);
        $user = $this->newMember();

        $this->actingAs($user)->from(route('profile'))->post(route('verification.send'))
            ->assertStatus(303)
            ->assertRedirect(route('profile'));

        Event::assertDispatched(EmailVerificationRequested::class);
    }

    #[Test]
    public function the_activation_link_sets_the_first_password(): void
    {
        $user = $this->orderAccount();
        $order = Order::query()->with('items')->latest('id')->firstOrFail();
        $order->forceFill(['user_id' => $user->id])->save();
        $link = AuthLinks::activateAccount($user);

        $response = $this->get($link)->assertOk();

        $this->assertTitle($response, 'Hesabı Etkinleştir');
        $response->assertSee('Şifrenizi Belirleyin')
            ->assertSee('value="misafir@fevehan.com"', false)
            ->assertSee('readonly', false)
            ->assertSee('data-password-strength="act-password"', false)
            ->assertSee($order->number)
            ->assertSee('class="thumb-row"', false);

        $this->post(str_replace(route('activate-account'), route('activate-account.store'), $link), [
            'password' => 'misafirin yeni şifresi',
            'marketing_consent' => 'on',
        ])->assertStatus(303)->assertRedirect(route('account'));

        $user->refresh();
        $this->assertTrue(Hash::check('misafirin yeni şifresi', (string) $user->password));
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->marketing_email);
        $this->assertAuthenticatedAs($user);

        $this->get($link)->assertForbidden()->assertSee('Bu Bağlantının Süresi Dolmuş');
    }

    #[Test]
    public function the_activation_password_is_checked(): void
    {
        $user = $this->orderAccount();
        $link = AuthLinks::activateAccount($user);

        $this->post(str_replace(route('activate-account'), route('activate-account.store'), $link), ['password' => 'kısa'])
            ->assertSessionHasErrors('password');

        $this->assertFalse($user->refresh()->hasPassword());
    }

    #[Test]
    public function the_activation_page_opens_in_english(): void
    {
        $user = $this->orderAccount();
        $user->forceFill(['locale' => 'en'])->save();

        $response = $this->get(AuthLinks::activateAccount($user))->assertOk();

        $this->assertTitle($response, $this->english('Hesabı Etkinleştir'));
        $response->assertSee($this->english('Şifrenizi Belirleyin'));
    }
}
