<?php

namespace Tests\Feature\Pages\Auth;

use App\Events\LoginCodeRequested;
use App\Models\LoginCode;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;

class LoginCodePageTest extends AuthTestCase
{
    /** Asks for a code for Elif and returns the code the e-mail carries. */
    private function requestCode(): string
    {
        Event::fake([LoginCodeRequested::class]);

        $this->post(route('verify-code.resend'), ['email' => 'elif.demir@fevehan.com'])
            ->assertStatus(303)
            ->assertRedirect(route('verify-code'));

        $code = null;
        Event::assertDispatched(LoginCodeRequested::class, function (LoginCodeRequested $event) use (&$code): bool {
            $code = $event->code;

            return $event->email === 'elif.demir@fevehan.com';
        });

        return (string) $code;
    }

    #[Test]
    public function without_an_address_the_page_asks_for_one(): void
    {
        $response = $this->get(route('verify-code'))->assertOk();

        $this->assertTitle($response, 'Giriş Kodu');
        $response->assertSee('E-postanıza Kod Gönderelim')
            ->assertSee('id="vc-email"', false)
            ->assertSee('Giriş Kodu Gönder');
    }

    #[Test]
    public function a_code_is_sent_and_the_page_counts_down(): void
    {
        $code = $this->requestCode();

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $stored = LoginCode::query()->where('email', 'elif.demir@fevehan.com')->latest('id')->firstOrFail();
        $this->assertNotSame($code, $stored->code_hash);
        $this->assertTrue($stored->matches($code));

        $this->get(route('verify-code'))
            ->assertOk()
            ->assertSee('E-postanızı Kontrol Edin')
            ->assertSee('<strong>elif.demir@fevehan.com</strong> adresine 6 haneli bir kod gönderdik. Kod 10 dakika geçerlidir.', false)
            ->assertSee('class="input code-input" id="otp" name="code"', false)
            ->assertSee('data-countdown="60"', false)
            ->assertSee('Yeniden Gönder (60 sn.)');
    }

    #[Test]
    public function the_page_opens_in_english(): void
    {
        $this->requestCode();

        $response = $this->get(route('en.verify-code'))->assertOk();

        $this->assertTitle($response, $this->english('Giriş Kodu'));
        $response->assertSee('We’ve sent a 6-digit code to <strong>elif.demir@fevehan.com</strong>. The code is valid for 10 minutes.', false)
            ->assertSee('Resend (60 sec.)');
    }

    #[Test]
    public function an_unknown_address_gets_the_same_page_and_no_e_mail(): void
    {
        Event::fake([LoginCodeRequested::class]);

        $this->post(route('verify-code.resend'), ['email' => 'kimse@fevehan.com'])->assertStatus(303)->assertRedirect(route('verify-code'));

        Event::assertNotDispatched(LoginCodeRequested::class);
        $this->get(route('verify-code'))->assertSee('<strong>kimse@fevehan.com</strong> adresine 6 haneli bir kod gönderdik.', false);
    }

    #[Test]
    public function the_right_code_signs_in_and_works_once(): void
    {
        $code = $this->requestCode();

        $this->post(route('verify-code.store'), ['code' => substr($code, 0, 3).' '.substr($code, 3)])
            ->assertStatus(303)
            ->assertRedirect(route('account'));

        $this->assertAuthenticatedAs($this->elif);
        $this->assertDatabaseHas('login_activities', ['user_id' => $this->elif->id, 'method' => 'code', 'succeeded' => true]);
        $this->assertNotNull(LoginCode::query()->where('email', 'elif.demir@fevehan.com')->latest('id')->value('used_at'));
    }

    #[Test]
    public function a_wrong_code_is_refused_and_five_tries_spend_it(): void
    {
        $code = $this->requestCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->post(route('verify-code.store'), ['code' => $wrong])
            ->assertStatus(303)
            ->assertSessionHasErrors(['code' => 'Kod yanlış. E-postadaki 6 haneli kodu yeniden yazın.']);

        foreach (range(2, 5) as $try) {
            $this->post(route('verify-code.store'), ['code' => $wrong]);
        }

        $this->post(route('verify-code.store'), ['code' => $code])->assertTooManyRequests();
        $this->travel(61)->seconds();

        $this->post(route('verify-code.store'), ['code' => $code])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    #[Test]
    public function the_code_must_be_six_digits(): void
    {
        $this->requestCode();

        $this->post(route('verify-code.store'), ['code' => '12a'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    #[Test]
    public function an_expired_code_does_not_work(): void
    {
        $code = $this->requestCode();

        $this->travel(11)->minutes();

        $this->post(route('verify-code.store'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    #[Test]
    public function another_code_waits_for_the_countdown(): void
    {
        $this->requestCode();

        $this->post(route('verify-code.resend'), ['resend' => '1'])->assertTooManyRequests();
        Event::assertDispatchedTimes(LoginCodeRequested::class, 1);

        $this->travel(61)->seconds();

        $this->post(route('verify-code.resend'), ['resend' => '1'])
            ->assertStatus(303)
            ->assertSessionHas('status', 'Yeni bir kod gönderdik. Önceki kod artık geçersiz.');
        Event::assertDispatchedTimes(LoginCodeRequested::class, 2);
        $this->assertSame(1, LoginCode::query()->where('email', 'elif.demir@fevehan.com')->usable()->count());
    }
}
