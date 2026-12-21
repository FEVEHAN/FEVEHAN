<?php

namespace Tests\Feature\Mail;

use App\Enums\LoyaltyTier;
use App\Mail\PointsEarned;
use App\Mail\PointsExpiring;
use App\Mail\TierUpgraded;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Loyalty e-mails (75-emails.md › Puan; docs/30-operations/50-loyalty.md)
 * against the design system, Turkish and English: Elif, a Gümüş member
 * with 1.240 points, every rule read from config/loyalty.php.
 */
class LoyaltyMailsTest extends MailTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->elif()->loyaltyAccount->update(['balance_available' => 1240]);
    }

    private function elif(): User
    {
        return User::query()->where('email', 'elif.demir@fevehan.com')->firstOrFail();
    }

    private function order(): Order
    {
        $order = Order::query()->where('number', 'ORD-2026-000287')->firstOrFail();
        $order->update(['points_rate' => 1.5]);

        return $order->fresh();
    }

    public function test_points_earned_matches_the_design_system(): void
    {
        $this->assertMatchesDesign(new PointsEarned($this->elif(), 196, $this->order()));
        $this->assertMatchesDesign(new PointsEarned($this->elif(), 196, $this->order()), 'en');
    }

    public function test_points_earned_without_an_order_names_no_order(): void
    {
        $mail = new PointsEarned($this->elif(), 50);

        $mail->assertHasSubject('50 Puan Kazandınız');
        $mail->assertSeeInHtml('Bekleyen 50 puanınız artık kullanılabilir.');
        $mail->assertDontSeeInHtml('Bu Sipariş');
    }

    public function test_tier_upgraded_matches_the_design_system(): void
    {
        $this->assertMatchesDesign(new TierUpgraded($this->elif(), 'gold'));
        $this->assertMatchesDesign(new TierUpgraded($this->elif(), LoyaltyTier::Gold), 'en');
    }

    public function test_tier_upgraded_to_silver_lists_silver_perks(): void
    {
        $mail = new TierUpgraded($this->elif(), LoyaltyTier::Silver);

        $mail->assertHasSubject('Artık Gümüş Üyesiniz');
        $mail->assertSeeInHtml("Her 10\u{00A0}TL’ye 1,5 puan<br>Her siparişte ücretsiz kargo<br>Doğum gününüzde 200 puan", false);
        $this->assertSame("Her 10\u{00A0}TL’ye 1,5 puan ve her siparişte ücretsiz kargo.", $mail->preheader());
    }

    public function test_points_expiring_matches_the_design_system(): void
    {
        $expiresAt = CarbonImmutable::parse('2026-12-31');

        $this->assertMatchesDesign(new PointsExpiring($this->elif(), 200, $expiresAt));
        $this->assertMatchesDesign(new PointsExpiring($this->elif(), 200, $expiresAt), 'en');
    }
}
