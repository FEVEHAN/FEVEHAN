<?php

namespace Tests\Feature\Pages\AccountSecurity;

use App\Domain\Auth\TwoFactor;
use App\Events\TwoFactorEnabled;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two-step verification: turning it on from Güvenlik, the second step of a
 * sign-in (a code, a recovery code), and turning it off.
 */
class TwoFactorTest extends AccountSecurityTestCase
{
    private function secured(): User
    {
        $secret = (new Google2FA)->generateSecretKey(32);

        return $this->customer([
            'password' => Hash::make('gizli-parola-1'),
            'app_authentication_secret' => $secret,
            'app_authentication_recovery_codes' => [Hash::make('AAAAA-BBBBB'), Hash::make('CCCCC-DDDDD')],
        ]);
    }

    #[Test]
    public function the_customer_turns_it_on_with_the_apps_first_code_and_gets_recovery_codes_once(): void
    {
        Event::fake([TwoFactorEnabled::class]);
        $user = $this->customer();

        $this->actingAs($user)->post(route('two-factor.start'))->assertRedirect(route('account-security').'#sec-2fa');
        $page = $this->get(route('account-security'))->assertSee('Kuruluyor')->assertSee('data-', false);
        $secret = session('two_factor.setup');
        $this->assertNotNull($secret);
        $page->assertSee('<svg class="qr"', false);

        $this->post(route('two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $this->post(route('two-factor.confirm'), ['code' => (new Google2FA)->getCurrentOtp($secret)])
            ->assertRedirect(route('account-security').'#sec-2fa')
            ->assertSessionHas('recovery_codes', fn (array $codes): bool => count($codes) === TwoFactor::RECOVERY_CODES);

        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->assertCount(TwoFactor::RECOVERY_CODES, $user->fresh()->getAppAuthenticationRecoveryCodes());
        Event::assertDispatched(TwoFactorEnabled::class);

        $this->get(route('account-security'))->assertSee('<strong>İki adımlı doğrulama açık</strong>', false);
    }

    #[Test]
    public function a_right_password_waits_for_the_code_and_a_right_code_signs_in(): void
    {
        $user = $this->secured();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'gizli-parola-1'])
            ->assertRedirect(route('two-factor'));
        $this->assertGuest();

        $this->get(route('two-factor'))->assertOk()->assertSee('İkinci Adım');

        $this->post(route('two-factor.store'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('two-factor.store'), ['code' => (new Google2FA)->getCurrentOtp($user->app_authentication_secret)])
            ->assertRedirect(route('account'));
        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function a_code_works_once(): void
    {
        $user = $this->secured();
        $code = (new Google2FA)->getCurrentOtp($user->app_authentication_secret);
        $twoFactor = app(TwoFactor::class);

        $this->assertTrue($twoFactor->verifyCode($user, $code));
        $this->assertFalse($twoFactor->verifyCode($user, $code));
    }

    #[Test]
    public function a_recovery_code_signs_in_once_and_leaves_the_list(): void
    {
        $user = $this->secured();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'gizli-parola-1']);
        $this->post(route('two-factor.store'), ['recovery_code' => 'aaaaa-bbbbb'])->assertRedirect(route('account'));
        $this->assertAuthenticatedAs($user);
        $this->assertCount(1, $user->fresh()->getAppAuthenticationRecoveryCodes());

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'gizli-parola-1']);
        $this->post(route('two-factor.store'), ['recovery_code' => 'AAAAA-BBBBB'])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    #[Test]
    public function the_challenge_needs_a_right_password_first(): void
    {
        $this->get(route('two-factor'))->assertRedirect(route('login'));
        $this->post(route('two-factor.store'), ['code' => '123456'])->assertRedirect(route('login'));
    }

    #[Test]
    public function turning_it_off_and_new_recovery_codes_ask_for_the_password(): void
    {
        $user = $this->secured();
        $this->actingAs($user);

        $this->post(route('two-factor.disable'), ['confirm' => 'yanlis'])->assertSessionHasErrors('confirm');
        $this->assertTrue($user->fresh()->hasTwoFactor());

        $this->post(route('two-factor.regenerate'), ['confirm' => 'gizli-parola-1'])
            ->assertSessionHas('recovery_codes', fn (array $codes): bool => count($codes) === TwoFactor::RECOVERY_CODES);
        $this->assertCount(TwoFactor::RECOVERY_CODES, $user->fresh()->getAppAuthenticationRecoveryCodes());

        $this->post(route('two-factor.disable'), ['confirm' => 'gizli-parola-1'])->assertRedirect(route('account-security').'#sec-2fa');
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->assertNull($user->fresh()->getAppAuthenticationRecoveryCodes());
    }
}
