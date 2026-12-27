<?php

namespace Tests\Feature\Pages\Promo;

use App\Events\NewsletterConfirmed;
use App\Events\NewsletterSubscribed;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Support\Localization\Locales;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;

class NewsletterPageTest extends PromoPageTestCase
{
    use SeedsCustomers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCustomers();
        Validator::fakeDnsLookups();
        Event::fake([NewsletterSubscribed::class, NewsletterConfirmed::class]);
    }

    public function test_the_sign_up_page_is_in_turkish(): void
    {
        $response = $this->get(route('newsletter'));

        $response->assertOk();
        $this->assertTitle($response, 'Bülten');
        $response->assertSee('Abone Olun');
        $response->assertSee('name="email"', false);
        $response->assertSee('name="first_name"', false);
        $response->assertSee('name="marketing_consent"', false);
        $response->assertSee('Ticari elektronik ileti almak istiyorum.');
        $response->assertSee('Neler Gelir?');
        $response->assertSee('%10 indirim kodu ne zaman gelir?');
        $response->assertDontSee('E-postanızı Kontrol Edin');
        $response->assertDontSee('Bültene Katılın');
    }

    public function test_the_sign_up_page_is_in_english(): void
    {
        $response = $this->get(Locales::in('en', fn (): string => route('newsletter')));

        $response->assertOk();
        $this->assertTitle($response, 'Newsletter');
        $response->assertSee('Subscribe');
    }

    public function test_a_sign_up_is_recorded_and_sends_the_confirmation(): void
    {
        $response = $this->from(route('newsletter'))->post(route('newsletter.store'), [
            'email' => '  Yeni.Okur@Fevehan.com ',
            'first_name' => 'Deniz',
            'marketing_consent' => '1',
        ]);

        $response->assertStatus(303);
        $response->assertRedirect(route('newsletter'));

        $subscriber = NewsletterSubscriber::query()->where('email', 'yeni.okur@fevehan.com')->firstOrFail();
        $this->assertSame('Deniz', $subscriber->first_name);
        $this->assertSame('newsletter', $subscriber->source);
        $this->assertNotNull($subscriber->consented_at);
        $this->assertNull($subscriber->confirmed_at);
        Event::assertDispatched(NewsletterSubscribed::class, fn (NewsletterSubscribed $event): bool => $event->subscriber->is($subscriber));

        $page = $this->get(route('newsletter'));
        $page->assertSee('E-postanızı Kontrol Edin');
        $page->assertSee('Onay bağlantısı gönderdik. Bağlantıya basmadan size kampanya e-postası göndermeyiz; bağlantı 7 gün geçerlidir.');
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
    }

    public function test_a_confirmed_address_gets_the_same_answer_and_nothing_is_sent(): void
    {
        $subscriber = NewsletterSubscriber::factory()->create(['email' => 'okur@fevehan.com']);

        $response = $this->post(route('newsletter.store'), ['email' => 'okur@fevehan.com', 'marketing_consent' => '1']);

        $response->assertStatus(303);
        $response->assertRedirect(route('newsletter'));
        $response->assertSessionHas('newsletter_sent', true);
        Event::assertNotDispatched(NewsletterSubscribed::class);
        $this->assertTrue($subscriber->fresh()->isActive());
    }

    public function test_a_sign_up_needs_a_valid_address_and_the_consent(): void
    {
        $this->from(route('newsletter'))->post(route('newsletter.store'), ['email' => 'okur@', 'marketing_consent' => '1'])
            ->assertSessionHasErrors(['email' => 'E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com']);

        $this->from(route('newsletter'))->post(route('newsletter.store'), ['email' => 'okur@fevehan.com'])
            ->assertSessionHasErrors(['marketing_consent' => 'Abone olmak için ticari elektronik ileti iznini onaylayın.']);

        $this->assertDatabaseMissing('newsletter_subscribers', ['email' => 'okur@fevehan.com']);
        Event::assertNotDispatched(NewsletterSubscribed::class);
    }

    public function test_an_error_of_the_footer_form_is_shown_at_the_footer_form(): void
    {
        $this->from('/hakkimizda/')->post(route('newsletter.store'), ['form' => 'footer', 'email' => 'yanlis', 'marketing_consent' => '1'])
            ->assertRedirect(url('/hakkimizda').'#ft-news')
            ->assertSessionHasErrorsIn('footer', ['email'])
            ->assertSessionDoesntHaveErrors(['email']);

        $this->followingRedirects()->from('/hakkimizda/')->post(route('newsletter.store'), ['form' => 'footer', 'email' => 'yanlis', 'marketing_consent' => '1'])
            ->assertSee('id="nl-error"', false);
    }

    public function test_the_confirmation_link_confirms_once_and_shows_the_welcome_code(): void
    {
        $user = User::query()->where('email', 'elif.demir@fevehan.com')->firstOrFail();
        $user->forceFill(['marketing_email' => false])->save();
        NewsletterSubscriber::query()->forEmail($user->email)->delete();
        $subscriber = NewsletterSubscriber::factory()->unconfirmed()->create(['email' => $user->email]);

        $response = $this->get($subscriber->confirmUrl());

        $response->assertOk();
        $this->assertTitle($response, 'Abonelik Onaylandı');
        $response->assertSee('Aboneliğiniz Onaylandı');
        $response->assertSee('<strong>elif.demir@fevehan.com</strong>', false);
        $response->assertSee('Hoş Geldiniz Hediyeniz');
        $response->assertSee('data-copy="HOSGELDIN10"', false);
        $response->assertSee('Son gün 31 Ocak 2027');
        $response->assertSee('aria-label="İndirim Kodu kopyala"', false);
        $response->assertSee('noindex', false);

        $this->assertNotNull($subscriber->fresh()->confirmed_at);
        $this->assertTrue((bool) $user->fresh()->marketing_email);
        $this->assertSame($user->getKey(), $subscriber->fresh()->user_id);

        $this->get($subscriber->confirmUrl())->assertOk();
        Event::assertDispatchedTimes(NewsletterConfirmed::class, 1);
    }

    public function test_the_confirmation_page_is_in_english(): void
    {
        $subscriber = NewsletterSubscriber::factory()->unconfirmed()->create(['locale' => 'en']);

        $response = $this->get($subscriber->confirmUrl());

        $response->assertOk();
        $this->assertTitle($response, 'Subscription Confirmed');
        $response->assertSee('Your Subscription Is Confirmed');
    }

    public function test_an_unsigned_or_expired_confirmation_link_goes_back_to_the_sign_up(): void
    {
        $subscriber = NewsletterSubscriber::factory()->unconfirmed()->create();

        $this->get(route('newsletter-confirm', ['t' => $subscriber->getRawOriginal('token')]))
            ->assertRedirect(route('newsletter'));

        $link = $subscriber->confirmUrl();
        $this->travel(NewsletterSubscriber::CONFIRM_DAYS + 1)->days();
        $this->get($link)->assertRedirect(route('newsletter'));

        $this->get(URL::signedRoute('newsletter-confirm', ['t' => 'yok']))->assertRedirect(route('newsletter'));

        $this->assertNull($subscriber->fresh()->confirmed_at);
        Event::assertNotDispatched(NewsletterConfirmed::class);
        $this->get(route('newsletter'))->assertSee('Onay Bağlantısı Açılamadı');
    }
}
