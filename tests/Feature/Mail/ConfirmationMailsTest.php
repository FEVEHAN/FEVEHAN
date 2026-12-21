<?php

namespace Tests\Feature\Mail;

use App\Enums\Availability;
use App\Enums\FormType;
use App\Mail\AppointmentConfirmed;
use App\Mail\EventConfirmed;
use App\Mail\PreOrder;
use App\Mail\ReferralInvite;
use App\Mail\ReferralReward;
use App\Mail\SatisfactionSurvey;
use App\Models\FormSubmission;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Referral;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Pre-order, referral, visit, event and satisfaction e-mails
 * (75-emails.md) against the design system, Turkish and English.
 */
class ConfirmationMailsTest extends MailTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
    }

    private function elif(): User
    {
        return User::query()->where('email', 'elif.demir@fevehan.com')->firstOrFail();
    }

    private function order(): Order
    {
        return Order::query()->where('number', 'ORD-2026-000318')->firstOrFail();
    }

    private function submission(FormType $type): FormSubmission
    {
        return FormSubmission::factory()->create([
            'type' => $type,
            'name' => 'Elif Demir',
            'email' => 'elif.demir@fevehan.com',
            'locale' => 'tr',
            'data' => ['event_date' => '2027-02-20', 'quantity' => 120],
        ]);
    }

    public function test_pre_order_lists_only_the_products_not_out_yet(): void
    {
        $order = $this->order();
        $product = $this->product('kis-bahcesi');
        $product->update(['availability' => Availability::Preorder, 'available_at' => '2027-01-12']);
        OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'product_variant_id' => $product->variants()->value('id')]);

        $this->assertMatchesDesign(new PreOrder($order->fresh()));
        $this->assertMatchesDesign(new PreOrder($order->fresh()), 'en');
    }

    public function test_an_order_without_a_pre_order_product_has_no_such_mail(): void
    {
        $this->assertSame([], PreOrder::lines($this->order()));
    }

    public function test_the_referral_mails_match_the_design_system(): void
    {
        $elif = $this->elif();
        $elif->forceFill(['referral_code' => 'elif250'])->save();
        $elif->loyaltyAccount->update(['balance_available' => 1240]);
        $referral = (new Referral)->forceFill(['referred_name' => 'Deniz K.'])->setRelation('referrer', $elif->fresh());

        $this->assertMatchesDesign(new ReferralInvite($elif->fresh()));
        $this->assertMatchesDesign(new ReferralInvite($elif->fresh()), 'en');
        $this->assertMatchesDesign(new ReferralReward($referral, (int) config('loyalty.referral')));
        $this->assertMatchesDesign(new ReferralReward($referral, (int) config('loyalty.referral')), 'en');
    }

    public function test_the_appointment_and_event_mails_match_the_design_system(): void
    {
        $visit = fn (): AppointmentConfirmed => new AppointmentConfirmed(
            $this->submission(FormType::SpaceScenting),
            CarbonImmutable::parse('2026-12-22 14:00'),
            'Moda Cad. No.: 12, Kadıköy, İstanbul',
            'Görüşme yaklaşık bir saat sürer; deneme kokularını biz getiririz.',
        );
        $event = fn (): EventConfirmed => new EventConfirmed(
            $this->submission(FormType::Events),
            CarbonImmutable::parse('2027-02-15'),
            120,
            'Etiket taslağını iki gün içinde onayınıza gönderiyoruz.',
        );

        $this->assertMatchesDesign($visit());
        $this->assertMatchesDesign($event());

        $event()->locale('en')->assertHasSubject('Your Event Order Is Confirmed');
        $visit()->locale('en')->assertHasSubject('Your Visit Is Confirmed');
    }

    public function test_the_satisfaction_question_matches_the_design_system(): void
    {
        $this->assertMatchesDesign(new SatisfactionSurvey($this->order()));
        $this->assertMatchesDesign(new SatisfactionSurvey($this->order()), 'en');
    }
}
