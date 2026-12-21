<?php

namespace Tests\Feature\Mail;

use App\Mail\CouponAssigned;
use App\Mail\NewsletterConfirm;
use App\Mail\NewsletterWelcome;
use App\Models\Coupon;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Newsletter and coupon e-mails (75-emails.md › Bülten) against the design
 * system, Turkish and English. The welcome and the coupon are commercial
 * messages: opt-out link in the footer and the one-click headers.
 */
class NewsletterMailsTest extends MailTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->travelTo(CarbonImmutable::parse('2026-12-16 14:00'));
    }

    private function subscriber(): NewsletterSubscriber
    {
        return NewsletterSubscriber::factory()->create(['email' => 'zeynep@fevehan.com', 'first_name' => 'Zeynep', 'confirmed_at' => null]);
    }

    private function coupon(string $code): Coupon
    {
        return Coupon::query()->where('code', $code)->firstOrFail();
    }

    public function test_newsletter_confirm_matches_the_design_system(): void
    {
        $subscriber = $this->subscriber();
        $mail = new NewsletterConfirm($subscriber);

        $this->assertFalse($mail->isMarketing());
        $this->assertMatchesDesign($mail);
        /* The link is built in the subscriber's language. */
        $subscriber->update(['locale' => 'en']);
        $this->assertMatchesDesign(new NewsletterConfirm($subscriber->fresh()), 'en');
    }

    public function test_newsletter_welcome_matches_the_design_system(): void
    {
        $subscriber = $this->subscriber();

        $this->assertMatchesDesign(new NewsletterWelcome($subscriber, $this->coupon('HOSGELDIN10')));
        $this->assertMatchesDesign(new NewsletterWelcome($subscriber->fresh(), $this->coupon('HOSGELDIN10')), 'en');
    }

    public function test_newsletter_welcome_carries_the_one_click_opt_out(): void
    {
        $mail = new NewsletterWelcome($this->subscriber(), $this->coupon('HOSGELDIN10'));
        $headers = $mail->headers()->text;

        $this->assertStringContainsString('/e-posta-tercihleri/?', $headers['List-Unsubscribe']);
        $this->assertSame('List-Unsubscribe=One-Click', $headers['List-Unsubscribe-Post']);
        $this->assertStringContainsString('Abonelikten çıkın', $mail->render());
    }

    public function test_coupon_assigned_matches_the_design_system(): void
    {
        $elif = fn (): User => User::query()->where('email', 'elif.demir@fevehan.com')->firstOrFail();

        $this->assertMatchesDesign(new CouponAssigned($this->coupon('DOGUMGUNU15'), $elif()));
        $this->assertMatchesDesign(new CouponAssigned($this->coupon('DOGUMGUNU15'), $elif()), 'en');
    }

    public function test_a_free_shipping_coupon_says_so(): void
    {
        $mail = new CouponAssigned($this->coupon('KARGO0'), User::query()->where('email', 'elif.demir@fevehan.com')->firstOrFail());
        $html = $mail->render();

        $this->assertSame('Size Özel Ücretsiz Kargo Kuponu', $mail->subjectLine());
        $this->assertStringContainsString('<strong>Ücretsiz Kargo</strong>', $html);
        $this->assertStringContainsString('Hesabınıza bir kupon ekledik.', $html);
        $this->assertStringNotContainsString('ve üzeri sepetlerde', $html);
    }
}
