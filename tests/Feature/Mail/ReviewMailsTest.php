<?php

namespace Tests\Feature\Mail;

use App\Enums\CouponType;
use App\Enums\OrderStatus;
use App\Enums\ReviewStatus;
use App\Mail\DeliveredReview;
use App\Mail\ReviewPublished;
use App\Mail\ReviewRejected;
use App\Mail\ReviewReminder;
use App\Mail\ReviewRemoved;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Review;

/**
 * Review e-mails (75-emails.md › Değerlendirme) against the design system,
 * Turkish and English: Elif's order ORD-2026-000318, delivered on
 * 17 December, and her review of Amber ve Sedir.
 */
class ReviewMailsTest extends MailTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
    }

    private function delivered(): Order
    {
        $order = Order::query()->where('number', 'ORD-2026-000318')->firstOrFail();
        $order->update(['status' => OrderStatus::Delivered, 'delivered_at' => '2026-12-17 14:00']);

        return $order->fresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function review(array $attributes): Review
    {
        $order = $this->delivered();
        $variant = $this->variant('amber-ve-sedir', 'medium');

        return Review::factory()->create([
            'user_id' => $order->user_id,
            'order_id' => $order->id,
            'product_id' => $variant->product_id,
            'product_variant_id' => $variant->id,
            'rating' => 5,
            ...$attributes,
        ]);
    }

    public function test_delivered_review_matches_the_design_system(): void
    {
        $this->assertMatchesDesign(new DeliveredReview($this->delivered()));
        $this->assertMatchesDesign(new DeliveredReview($this->delivered()), 'en');
    }

    public function test_delivered_review_links_each_score_to_the_signed_form(): void
    {
        $html = (new DeliveredReview($this->delivered()))->render();

        $this->assertMatchesRegularExpression('~href="https://fevehan\.com/degerlendir/ord-2026-000318/\?expires=\d+&amp;signature=[a-f0-9]+&amp;rating=5"~', $html);
    }

    public function test_review_reminder_matches_the_design_system(): void
    {
        $this->assertMatchesDesign(new ReviewReminder($this->delivered()));
        $this->assertMatchesDesign(new ReviewReminder($this->delivered()), 'en');
    }

    public function test_review_published_matches_the_design_system(): void
    {
        $coupon = Coupon::factory()->create([
            'code' => 'YORUM-TEST', 'type' => CouponType::Percent, 'value' => 10, 'min_basket' => 50000,
        ]);
        $attributes = ['status' => ReviewStatus::Published, 'rewarded_points' => 25, 'reward_coupon_id' => $coupon->id];

        $turkish = $this->review([...$attributes,
            'title' => 'Tam kış kokusu',
            'body' => 'Salonda iki saat yaktım, kapattıktan sonra bile koku kaldı.',
            'reply' => 'Güzel yorumunuz için teşekkürler Elif Hanım. İlk yakışta 2 saat kuralı tam da bunun için: yüzey eşit erir, koku daha uzun kalır.',
        ]);
        $this->assertMatchesDesign(new ReviewPublished($turkish));

        $turkish->update([
            'title' => 'The perfect winter scent',
            'body' => 'I burned it for two hours in the living room and the scent lingered even after I put it out.',
            'reply' => 'Thank you for your lovely review, Elif. The 2-hour rule for the first burn is there for exactly this reason: the surface melts evenly and the scent lasts longer.',
            'locale' => 'en',
        ]);

        $this->assertMatchesDesign(new ReviewPublished($turkish->fresh()), 'en');
    }

    public function test_review_published_without_a_coupon_names_only_the_points(): void
    {
        $review = $this->review(['rewarded_points' => 25, 'reply' => null]);
        $html = (new ReviewPublished($review))->render();

        $this->assertStringContainsString('Hesabınıza 25 puan ekledik.', $html);
        $this->assertStringNotContainsString('Mağazanın Yanıtı', $html);
        $this->assertSame('Değerlendirmeniz ürün sayfasında.', (new ReviewPublished($review))->preheader());
    }

    public function test_review_rejected_matches_the_design_system(): void
    {
        $attributes = ['status' => ReviewStatus::Rejected, 'created_at' => '2026-12-12 20:10'];

        $turkish = $this->review([...$attributes,
            'reject_reason' => 'Değerlendirme bir sağlık iddiası içeriyor (“baş ağrımı geçirdi”). Ürünlerimiz tıbbi ürün değildir; bu tür ifadeler yayınlanamaz.',
        ]);
        $this->assertMatchesDesign(new ReviewRejected($turkish));

        $turkish->update([
            'reject_reason' => 'The review makes a health claim (“it cured my headache”). Our products are not medical products, so such statements cannot be published.',
            'locale' => 'en',
        ]);

        $this->assertMatchesDesign(new ReviewRejected($turkish->fresh()), 'en');
    }

    public function test_review_removed_matches_the_design_system(): void
    {
        $attributes = ['status' => ReviewStatus::Removed, 'created_at' => '2026-12-12 20:10'];

        $turkish = $this->review([...$attributes,
            'reject_reason' => 'Değerlendirme bir sağlık iddiası içeriyor (“baş ağrımı geçirdi”). Ürünlerimiz tıbbi ürün değildir; bu tür ifadeler yayınlanamaz.',
        ]);
        $this->assertMatchesDesign(new ReviewRemoved($turkish));

        $turkish->update([
            'reject_reason' => 'The review makes a health claim (“it cured my headache”). Our products are not medical products, so such statements cannot be published.',
            'locale' => 'en',
        ]);

        $this->assertMatchesDesign(new ReviewRemoved($turkish->fresh()), 'en');
    }
}
