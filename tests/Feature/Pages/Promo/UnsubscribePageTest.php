<?php

namespace Tests\Feature\Pages\Promo;

use App\Models\NewsletterSubscriber;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

class UnsubscribePageTest extends PromoPageTestCase
{
    use SeedsCustomers;

    private const EMAIL = 'elif.demir@fevehan.com';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCustomers();
    }

    /** @param  TestResponse<Response>  $response */
    private function assertBackOnPreferences(TestResponse $response): string
    {
        $response->assertStatus(303);
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith(route('unsubscribe'), $location);
        $this->assertStringContainsString('signature=', $location);

        return $location;
    }

    public function test_the_preferences_open_from_the_signed_link(): void
    {
        $response = $this->get(NewsletterSubscriber::preferencesUrl(self::EMAIL, 'tr'));

        $response->assertOk();
        $this->assertTitle($response, 'E-posta Tercihleri');
        $response->assertSee('<strong>elif.demir@fevehan.com</strong>', false);
        $response->assertSee('Kampanya ve Yenilikler');
        $response->assertSee('name="marketing_email" value="1" checked', false);
        $response->assertSee('name="marketing_frequency" value="twice" checked', false);
        $response->assertSee('name="notify_refill" value="1" checked', false);
        $response->assertSee('name="notify_occasions" value="1" checked', false);
        $response->assertSee('name="notify_abandoned_cart" value="1" checked', false);
        $response->assertSee('Tüm Pazarlama E-postalarından Çık');
        $response->assertSee('Sipariş E-postaları Sürer');
        $response->assertSee('noindex', false);
        $this->assertStringNotContainsString(self::EMAIL, (string) parse_url(NewsletterSubscriber::preferencesUrl(self::EMAIL), PHP_URL_QUERY));
    }

    public function test_the_preferences_are_in_english(): void
    {
        $response = $this->get(NewsletterSubscriber::preferencesUrl(self::EMAIL, 'en'));

        $response->assertOk();
        $this->assertTitle($response, 'Email Preferences');
        $response->assertSee('Save Preferences');
    }

    public function test_an_unsigned_or_unknown_link_is_refused(): void
    {
        $this->get(route('unsubscribe', ['t' => Crypt::encryptString(self::EMAIL)]))->assertForbidden();
        $this->get(URL::signedRoute('unsubscribe', ['t' => 'bozuk']))->assertNotFound();
        $this->get(NewsletterSubscriber::preferencesUrl('kimse@fevehan.com'))->assertNotFound();
        $this->post(route('unsubscribe.update', ['t' => Crypt::encryptString(self::EMAIL)]), ['unsubscribe_all' => '1'])->assertForbidden();

        $this->assertTrue((bool) User::query()->where('email', self::EMAIL)->value('marketing_email'));
    }

    public function test_the_choices_are_saved_on_the_account_and_the_subscription(): void
    {
        $subscriber = NewsletterSubscriber::query()->forEmail(self::EMAIL)->first()
            ?? NewsletterSubscriber::factory()->create(['email' => self::EMAIL]);

        $response = $this->post(NewsletterSubscriber::preferencesUrl(self::EMAIL), [
            'marketing_frequency' => 'once',
            'notify_refill' => '1',
            'notify_occasions' => '1',
            'notify_abandoned_cart' => '1',
        ]);

        $location = $this->assertBackOnPreferences($response);

        $user = User::query()->where('email', self::EMAIL)->firstOrFail();
        $this->assertFalse((bool) $user->marketing_email);
        $this->assertSame('once', $user->notification_preferences['marketing_frequency']);
        $this->assertTrue($user->notification_preferences['refill']);
        $this->assertTrue($user->notification_preferences['abandoned_cart']);
        $this->assertFalse($user->notification_preferences['back_in_stock']);
        $this->assertTrue($user->notification_preferences['occasions']);
        $this->assertNotNull($subscriber->fresh()->unsubscribed_at);

        $page = $this->get($location);
        $page->assertOk();
        $page->assertSee('Tercihleriniz kaydedildi.');
        $page->assertSee('name="marketing_frequency" value="once" checked', false);
        $page->assertDontSee('name="marketing_email" value="1" checked', false);
    }

    public function test_campaigns_can_be_turned_back_on(): void
    {
        $subscriber = NewsletterSubscriber::factory()->unsubscribed()->create(['email' => 'okur@fevehan.com']);

        $this->assertBackOnPreferences($this->post(NewsletterSubscriber::preferencesUrl('okur@fevehan.com'), [
            'marketing_email' => '1',
            'marketing_frequency' => 'twice',
        ]));

        $subscriber->refresh();
        $this->assertTrue($subscriber->isActive());
        $this->assertSame('twice', $subscriber->preferences['marketing_frequency']);
        $this->assertFalse($subscriber->preferences['abandoned_cart']);
    }

    public function test_a_subscriber_without_an_account_is_asked_only_about_the_reminder_that_can_reach_them(): void
    {
        $subscriber = NewsletterSubscriber::factory()->create(['email' => 'okur@fevehan.com']);

        $this->get(NewsletterSubscriber::preferencesUrl('okur@fevehan.com'))->assertOk()
            ->assertSee('name="notify_abandoned_cart" value="1" checked', false)
            ->assertDontSee('name="notify_back_in_stock"', false)
            ->assertDontSee('name="notify_refill"', false)
            ->assertDontSee('name="notify_occasions"', false);

        $this->assertBackOnPreferences($this->post(NewsletterSubscriber::preferencesUrl('okur@fevehan.com'), ['marketing_email' => '1', 'marketing_frequency' => 'once']));

        $this->assertFalse($subscriber->refresh()->preferences['abandoned_cart']);
        $this->assertArrayNotHasKey('back_in_stock', $subscriber->preferences);
    }

    public function test_everything_stops_in_one_step(): void
    {
        $subscriber = NewsletterSubscriber::factory()->create(['email' => 'okur@fevehan.com']);

        $location = $this->assertBackOnPreferences($this->post(NewsletterSubscriber::preferencesUrl('okur@fevehan.com'), ['unsubscribe_all' => '1']));

        $subscriber->refresh();
        $this->assertNotNull($subscriber->unsubscribed_at);
        $this->assertSame([false], array_values(array_unique(array_filter($subscriber->preferences, 'is_bool'))));
        $this->get($location)->assertSee('Tüm pazarlama e-postalarından çıktınız. Sipariş e-postaları gelmeye devam eder.');
    }

    public function test_a_mail_client_can_unsubscribe_in_one_click(): void
    {
        $user = User::query()->where('email', self::EMAIL)->firstOrFail();

        $this->post(NewsletterSubscriber::preferencesUrl(self::EMAIL), ['List-Unsubscribe' => 'One-Click'])->assertNoContent();

        $user->refresh();
        $this->assertFalse((bool) $user->marketing_email);
        $this->assertFalse($user->notification_preferences['occasions']);
        $this->assertFalse($user->notification_preferences['refill']);
    }
}
