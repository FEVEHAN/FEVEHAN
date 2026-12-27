<?php

namespace Tests\Feature\Pages\AccountSecurity;

use App\Domain\Auth\AuthLinks;
use App\Mail\PasswordChanged;
use App\Models\NewsletterSubscriber;
use App\Models\Setting;
use App\Models\User;
use App\Support\Localization\Locales;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;

/**
 * The member's language (users.locale): it follows the sign-in on a
 * storefront page, the member chooses it in İletişim Tercihlerim, and the
 * account's messages and the newsletter subscription speak it.
 */
class MemberLanguageTest extends AccountSecurityTestCase
{
    #[Test]
    public function signing_in_on_an_english_page_makes_the_account_english(): void
    {
        $user = $this->customer();

        $this->post('/en/login/', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/en/account/');

        $this->assertSame('en', $user->fresh()->locale);
    }

    #[Test]
    public function signing_in_on_a_turkish_page_makes_the_account_turkish_again(): void
    {
        $user = $this->customer(['locale' => 'en']);

        $this->post('/giris/', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('account'));

        $this->assertSame('tr', $user->fresh()->locale);
    }

    #[Test]
    public function the_link_of_an_e_mail_counts_as_a_sign_in_too(): void
    {
        $user = $this->customer(['email_verified_at' => null]);
        $link = Locales::in('en', fn (): string => AuthLinks::verifyEmail($user->forceFill(['locale' => 'en'])));
        $user->forceFill(['locale' => 'tr'])->save();

        $this->assertStringContainsString('/en/', $link);
        $this->get($link)->assertOk();

        $this->assertAuthenticatedAs($user);
        $this->assertSame('en', $user->fresh()->locale);
    }

    #[Test]
    public function a_remembered_return_visit_does_not_change_the_language(): void
    {
        $user = $this->customer();
        $guard = Auth::guard('web');
        $recaller = $user->getAuthIdentifier().'|'.$user->getRememberToken().'|'.$user->getAuthPassword();

        $this->withCookie($guard->getRecallerName(), $recaller)->get('/en/account/')->assertOk();

        $this->assertAuthenticatedAs($user);
        $this->assertSame('tr', $user->fresh()->locale);
    }

    #[Test]
    public function opening_an_english_page_while_signed_in_changes_nothing(): void
    {
        $user = $this->customer();

        $this->actingAs($user)->get('/en/account/communication/')->assertOk()->assertSee('<html lang="en"', false);

        $this->assertSame('tr', $user->fresh()->locale);
    }

    #[Test]
    public function staff_keep_the_language_of_the_panel(): void
    {
        $staff = User::factory()->admin()->create(['locale' => 'tr']);

        $this->post('/en/login/', ['email' => $staff->email, 'password' => 'password']);

        $this->assertSame('tr', $staff->fresh()->locale);
        $this->assertFalse($staff->useLanguage('en'));
    }

    #[Test]
    public function a_language_that_is_off_is_never_taken(): void
    {
        $user = $this->customer();

        $this->assertFalse($user->useLanguage('de'));
        $this->assertSame('tr', $user->fresh()->locale);
    }

    #[Test]
    public function the_address_asked_before_signing_in_opens_in_the_language_signed_in_with(): void
    {
        $user = $this->customer();

        $this->get('/hesabim/siparisler/')->assertRedirect(route('login'));
        $this->post('/en/login/', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/en/account/orders/');
    }

    #[Test]
    public function the_page_offers_the_languages_that_are_on_each_in_its_own_name(): void
    {
        $user = $this->customer(['locale' => 'en']);

        $this->actingAs($user)->get('/hesabim/iletisim-tercihleri/')->assertOk()
            ->assertSee('İletişim Dili')
            ->assertSee('<option value="tr" translate="no" lang="tr">Türkçe</option>', false)
            ->assertSee('<option value="en" selected translate="no" lang="en">English</option>', false);

        $this->actingAs($user)->get('/en/account/communication/')->assertOk()
            ->assertSee('Language for Messages')
            ->assertSee('>Türkçe</option>', false);
    }

    #[Test]
    public function the_field_is_hidden_with_one_language_on(): void
    {
        Setting::put('languages', ['en' => ['active' => false]]);
        Locales::refresh();

        $this->actingAs($this->customer())->get('/hesabim/iletisim-tercihleri/')->assertOk()
            ->assertDontSee('name="language"', false)
            ->assertDontSee('İletişim Dili');
    }

    #[Test]
    public function saving_the_language_changes_the_account_and_its_newsletter_subscription(): void
    {
        $user = $this->customer();
        $subscriber = NewsletterSubscriber::query()->create(['email' => $user->email, 'locale' => 'tr', 'consented_at' => now(), 'confirmed_at' => now()]);

        $this->actingAs($user)->put(route('communication.update'), ['language' => 'en'])
            ->assertStatus(303)->assertRedirect(route('communication'))->assertSessionHas('status', 'Tercihleriniz kaydedildi.');

        $this->assertSame('en', $user->fresh()->locale);
        $this->assertSame('en', $subscriber->fresh()->locale);
    }

    #[Test]
    public function an_unknown_language_is_refused_in_the_language_of_the_page(): void
    {
        $user = $this->customer();

        $this->actingAs($user)->from('/hesabim/iletisim-tercihleri/')->put(route('communication.update'), ['language' => 'de'])
            ->assertSessionHasErrors(['language' => 'Listeden bir dil seçin.']);
        $this->actingAs($user)->from('/en/account/communication/')->put('/en/account/communication/', ['language' => 'de'])
            ->assertSessionHasErrors(['language' => 'Choose a language from the list.']);

        $this->assertSame('tr', $user->fresh()->locale);
    }

    #[Test]
    public function the_next_account_e_mail_goes_out_in_the_chosen_language(): void
    {
        Mail::fake();
        $user = $this->customer();

        $this->assertSame('Şifreniz Değişti', $this->subjectOf($user));

        $this->actingAs($user)->put(route('communication.update'), ['language' => 'en']);

        /* Changed on a Turkish page: the account's language decides, not the page's. */
        $this->actingAs($user->fresh())->post(route('account-security.password'), ['current_password' => 'password', 'password' => 'Kavanoz-Mum-2026!'])
            ->assertStatus(303)->assertSessionHasNoErrors();

        Mail::assertQueued(PasswordChanged::class, fn (PasswordChanged $mail): bool => $mail->locale === 'en' && $mail->hasTo($user->email));

        $html = (new PasswordChanged($user->fresh()))->render();

        $this->assertSame('Your Password Has Been Changed', $this->subjectOf($user->fresh()));
        $this->assertStringContainsString('<html lang="en"', $html);
        $this->assertStringContainsString('/en/', $html);
    }

    #[Test]
    public function a_new_account_takes_over_the_newsletter_subscription_of_its_address(): void
    {
        $subscriber = NewsletterSubscriber::query()->create(['email' => 'elif.demir@fevehan.com', 'locale' => 'en', 'consented_at' => now()]);

        $this->customer();

        $this->assertSame('tr', $subscriber->fresh()->locale);
        $this->assertSame('tr', User::languageOf('Elif.Demir@fevehan.com', 'en'));
        $this->assertSame('en', User::languageOf('nobody@fevehan.com', 'en'));
    }

    private function subjectOf(User $user): string
    {
        $mail = new PasswordChanged($user);

        return Locales::in((string) $mail->locale, fn (): string => $mail->subjectLine());
    }
}
