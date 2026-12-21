<?php

namespace Tests\Feature\Mail;

use App\Enums\OrderStatus;
use App\Mail\LowStockAlert;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\StockAlert;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * The shop team's e-mail (75-emails.md › Ekip): the daily critical stock
 * digest against the design system, Turkish and English.
 */
class TeamMailsTest extends MailTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->travelTo(CarbonImmutable::parse('2027-06-01 09:00'));
    }

    /**
     * Amber ve Sedir (3 of 10, 10 sold in two weeks), Lavanta Oda Kokusu
     * (4 of 8, 9 sold) and the sold-out incense with 18 people waiting.
     *
     * @return Collection<int, ProductVariant>
     */
    private function lowStock(): Collection
    {
        $amber = $this->variant('amber-ve-sedir', 'medium');
        $amber->update(['sku' => 'MUM-AMS-220', 'stock' => 3, 'low_stock_threshold' => 10]);
        $lavender = $this->variant('lavanta-oda-kokusu', '250 ml');
        $lavender->update(['sku' => 'ODA-LAV-250', 'stock' => 4, 'low_stock_threshold' => 8]);
        $incense = $this->variant('beyaz-ada-cayi', '20 çubuk');
        $incense->update(['sku' => 'TUT-BAC-20', 'stock' => 0, 'low_stock_threshold' => 12]);
        $incense->product->update(['name' => ['tr' => 'Beyaz Ada Çayı Tütsü', 'en' => 'White Sage Incense']]);

        $order = Order::factory()->create(['status' => OrderStatus::Delivered, 'placed_at' => now()->subDays(3)]);
        OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $amber->product_id, 'product_variant_id' => $amber->id, 'quantity' => 10]);
        OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $lavender->product_id, 'product_variant_id' => $lavender->id, 'quantity' => 9]);
        $cancelled = Order::factory()->create(['status' => OrderStatus::Cancelled, 'placed_at' => now()->subDay()]);
        OrderItem::factory()->create(['order_id' => $cancelled->id, 'product_id' => $amber->product_id, 'product_variant_id' => $amber->id, 'quantity' => 40]);

        StockAlert::query()->delete();
        StockAlert::factory()->count(18)->create(['product_id' => $incense->product_id, 'product_variant_id' => $incense->id, 'notified_at' => null]);

        return new Collection([$amber->fresh(), $lavender->fresh(), $incense->fresh()]);
    }

    public function test_low_stock_alert_matches_the_design_system(): void
    {
        $variants = $this->lowStock();
        $mail = new LowStockAlert($variants, ['info@fevehan.com']);

        $mail->assertTo('info@fevehan.com');
        $this->assertTrue($mail->isForTeam());
        $this->assertMatchesDesign($mail);
        $this->assertMatchesDesign(new LowStockAlert($variants->fresh(), ['info@fevehan.com']), 'en');
    }

    public function test_low_stock_alert_goes_to_the_admins_without_recipients_and_has_no_kvkk_line(): void
    {
        $mail = new LowStockAlert($this->lowStock());

        $mail->assertTo('info@fevehan.com');
        $mail->assertDontSeeInHtml('KVKK');
        $mail->assertDontSeeInHtml('Abonelikten çıkın');
    }
}
