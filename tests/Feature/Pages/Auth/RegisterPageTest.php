<?php

namespace Tests\Feature\Pages\Auth;

use App\Events\AccountRegistered;
use App\Events\EmailVerificationRequested;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;

class RegisterPageTest extends AuthTestCase
{
    /**
     * @return array<string, string>
     */
    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ayşe Nur Kaya',
            'email' => 'Ayse.Kaya@fevehan.com',
            'phone_country' => 'TR',
            'phone' => '0532 111 22 33',
            'password' => 'akşamları mum yakarım',
            'marketing_consent' => 'on',
            'accept_terms' => '1',
        ], $overrides);
    }

    #[Test]
    public function the_register_page_opens_in_turkish(): void
    {
        $response = $this->get(route('register'))->assertOk();

        $this->assertTitle($response, 'Hesap Oluştur');
        $response->assertSee('Bir dakikada üye olun: ilk siparişinizde %10 indirim, her alışverişte puan.')
            ->assertSee('id="reg-name"', false)
            ->assertSee('name="phone_country"', false)
            ->assertSee('data-password-strength="reg-password"', false)
            ->assertSee('name="marketing_consent"', false)
            ->assertSee('name="accept_terms" value="1" required', false)
            ->assertSee('href="'.route('membership-agreement').'"', false)
            ->assertSee('İlk Siparişe %10')
            ->assertSee('class="tier-ladder"', false);
    }

    #[Test]
    public function the_register_page_opens_in_english(): void
    {
        $response = $this->get(route('en.register'))->assertOk();

        $this->assertTitle($response, $this->english('Hesap Oluştur'));
        $response->assertSee('Sign up in a minute: 10% off your first order, points on every purchase.')
            ->assertSee('10% Off Your First Order')
            ->assertSee('Already a member?');
    }

    #[Test]
    public function an_account_opens_and_the_verification_link_goes_out(): void
    {
        Event::fake([AccountRegistered::class, EmailVerificationRequested::class]);

        $this->post(route('register.store'), $this->form())
            ->assertStatus(303)
            ->assertRedirect(route('account'))
            ->assertSessionHas('status');

        $user = User::query()->where('email', 'ayse.kaya@fevehan.com')->firstOrFail();
        $this->assertSame('Ayşe Nur', $user->first_name);
        $this->assertSame('Kaya', $user->last_name);
        $this->assertSame('+905321112233', $user->phone);
        $this->assertSame('TR', $user->phone_country);
        $this->assertStringStartsWith('MUS-', (string) $user->customer_number);
        $this->assertTrue(Hash::check('akşamları mum yakarım', (string) $user->password));
        $this->assertTrue($user->marketing_email);
        $this->assertTrue($user->marketing_sms);
        $this->assertNotNull($user->marketing_consented_at);
        $this->assertNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);

        Event::assertDispatched(AccountRegistered::class, fn (AccountRegistered $event): bool => $event->user->is($user));
        Event::assertDispatched(EmailVerificationRequested::class, fn (EmailVerificationRequested $event): bool => $event->user->is($user));
    }

    #[Test]
    public function the_marketing_consent_is_left_off_unless_ticked(): void
    {
        $form = $this->form(['phone' => '']);
        unset($form['marketing_consent']);

        $this->post(route('register.store'), $form)->assertStatus(303);

        $user = User::query()->where('email', 'ayse.kaya@fevehan.com')->firstOrFail();
        $this->assertFalse($user->marketing_email);
        $this->assertNull($user->marketing_consented_at);
        $this->assertNull($user->phone);
    }

    #[Test]
    public function the_form_is_checked(): void
    {
        $this->post(route('register.store'), $this->form([
            'name' => 'Ayşe',
            'email' => 'elif.demir@fevehan.com',
            'phone' => '0212 000 00 00',
            'password' => 'kısa',
            'accept_terms' => '',
        ]))->assertSessionHasErrors(['name', 'email', 'phone', 'password', 'accept_terms']);

        $this->assertGuest();
        $this->assertSame(1, User::query()->where('email', 'elif.demir@fevehan.com')->count());
    }

    #[Test]
    public function the_errors_are_said_under_their_fields(): void
    {
        $this->from(route('register'))->post(route('register.store'), $this->form(['name' => 'Ayşe', 'accept_terms' => '']));

        $this->get(route('register'))
            ->assertSee('Adınızı ve soyadınızı birlikte yazın. Örnek: Elif Demir')
            ->assertSee('Devam etmek için üyelik sözleşmesini onaylayın.')
            ->assertSee('value="Ayşe"', false);
    }
}
