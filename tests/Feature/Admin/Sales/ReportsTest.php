<?php

namespace Tests\Feature\Admin\Sales;

use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Reports\Period;
use App\Domain\Reports\PointsLiabilityReport;
use App\Domain\Reports\SalesReport;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Reports\CouponPerformance;
use App\Filament\Pages\Reports\PointsLiability;
use App\Filament\Pages\Reports\ProductPerformance;
use App\Filament\Pages\Reports\SalesSummaryReport;
use App\Filament\Widgets\BestSellers;
use App\Filament\Widgets\LowStock;
use App\Filament\Widgets\OrderStatusChart;
use App\Filament\Widgets\PaymentMethodChart;
use App\Filament\Widgets\PendingWork;
use App\Filament\Widgets\RevenueChart;
use App\Filament\Widgets\SalesOverview;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PointEntry;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use ActsAsPanelUser;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_sales_counts_only_placed_and_live_orders(): void
    {
        Order::factory()->create(['grand_total' => 100000, 'placed_at' => now()]);
        Order::factory()->create(['grand_total' => 50000, 'placed_at' => now()]);
        Order::factory()->pendingPayment()->create(['grand_total' => 70000, 'placed_at' => now()]);
        Order::factory()->cancelled()->create(['grand_total' => 90000, 'placed_at' => now()]);
        Order::factory()->create(['grand_total' => 30000, 'placed_at' => now()->subDays(40)]);

        $summary = app(SalesReport::class)->summary(Period::fromPreset('7d'));

        $this->assertSame(2, $summary['orders']);
        $this->assertSame(150000, $summary['revenue']);
        $this->assertSame(75000, $summary['average']);
    }

    public function test_money_given_back_without_a_return_is_a_refund_while_its_order_counts(): void
    {
        $order = Order::factory()->create(['subtotal' => 150000, 'shipping_total' => 0, 'grand_total' => 150000, 'placed_at' => now(), 'status' => OrderStatus::Processing]);
        $item = OrderItem::factory()->for($order)->create(['quantity' => 3, 'unit_price' => 50000, 'line_total' => 150000]);
        Payment::factory()->for($order)->create(['provider' => 'fake', 'amount' => 150000]);
        $transitions = app(OrderStatusTransitions::class);
        $figures = fn (): array => array_intersect_key(app(SalesReport::class)->summary(Period::fromPreset('7d')), array_flip(['revenue', 'refunds', 'net']));

        /* A unit that left the order is no longer in its total, so it is not a refund as well. */
        $transitions->cancelLines($order, [$item->id => 1], 'Vazgeçti');
        $this->assertSame(['revenue' => 100000, 'refunds' => 0, 'net' => 100000], $figures());

        $transitions->refund($order->refresh(), 10000, 'Geciken teslimat');
        $this->assertSame(['revenue' => 100000, 'refunds' => 10000, 'net' => 90000], $figures());

        $transitions->cancel($order->refresh(), 'customer', 'Vazgeçti');
        $this->assertSame(['revenue' => 0, 'refunds' => 0, 'net' => 0], $figures());
    }

    public function test_comparison_measures_the_change_against_the_period_before(): void
    {
        Order::factory()->create(['grand_total' => 150000, 'placed_at' => now()]);
        Order::factory()->create(['grand_total' => 100000, 'placed_at' => now()->subDays(8)]);

        $comparison = app(SalesReport::class)->comparison(Period::fromPreset('7d'));

        $this->assertSame(150000, $comparison['revenue']['current']);
        $this->assertSame(100000, $comparison['revenue']['previous']);
        $this->assertSame(50.0, $comparison['revenue']['change']);
        $this->assertNull($comparison['refunds']['change']);
    }

    public function test_previous_period_has_the_same_length(): void
    {
        $period = Period::between('2026-12-01', '2026-12-10');
        $previous = $period->previous();

        $this->assertSame(10, $period->days());
        $this->assertSame('2026-11-21', $previous->from->toDateString());
        $this->assertSame('2026-11-30', $previous->until->toDateString());
    }

    public function test_points_liability_values_available_and_pending_points(): void
    {
        PointEntry::factory()->create(['points' => 200, 'remaining' => 200, 'expires_at' => now()->addDays(10)]);
        PointEntry::factory()->pending()->create(['points' => 80]);

        $totals = app(PointsLiabilityReport::class)->totals();
        $expiries = app(PointsLiabilityReport::class)->expiries();

        $this->assertSame(200, $totals['available']);
        $this->assertSame(200 * (int) config('loyalty.point_value'), $totals['available_value']);
        $this->assertSame(80, $totals['pending']);
        $this->assertSame(200, $expiries['30']['points']);
    }

    public function test_administrator_opens_every_report(): void
    {
        $this->actingAsAdmin();
        $variant = ProductVariant::factory()->create();
        $order = Order::factory()->create(['placed_at' => now()]);
        OrderItem::factory()->for($order)->create(['product_variant_id' => $variant->getKey(), 'quantity' => 3, 'unit_price' => 50000, 'line_total' => 150000]);
        $coupon = Coupon::factory()->create(['code' => 'KIS15']);
        CouponRedemption::query()->create(['coupon_id' => $coupon->getKey(), 'order_id' => $order->getKey(), 'user_id' => $order->user_id, 'amount' => 12000]);

        $this->get(SalesSummaryReport::getUrl())->assertOk()->assertSee(__('Ödeme Yöntemine Göre Ciro'));
        $this->get(ProductPerformance::getUrl())->assertOk()->assertSee($variant->product->name);
        $this->get(CouponPerformance::getUrl())->assertOk()->assertSee('KIS15');
        $this->get(PointsLiability::getUrl())->assertOk()->assertSee(__('Sona Erme Takvimi'));
    }

    public function test_period_is_read_from_the_address(): void
    {
        $this->actingAsAdmin();

        Livewire::withQueryParams(['preset' => 'custom', 'from' => '2026-11-01', 'until' => '2026-11-30'])
            ->test(SalesSummaryReport::class)
            ->assertSet('preset', 'custom')
            ->assertSee(date_text('2026-11-01', 'long'));
    }

    public function test_reports_are_for_the_administrator_only(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $this->get(SalesSummaryReport::getUrl())->assertForbidden();

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(PointsLiability::getUrl())->assertForbidden();
    }

    public function test_customer_cannot_open_reports(): void
    {
        $this->actingAsCustomer();

        $this->get(SalesSummaryReport::getUrl())->assertForbidden();
    }

    public function test_dashboard_widgets_follow_the_role(): void
    {
        $this->actingAsAdmin();
        $this->assertTrue(SalesOverview::canView());
        $this->assertTrue(BestSellers::canView());
        $this->assertTrue(PendingWork::canView());
        $this->assertTrue(LowStock::canView());

        $this->actingAsAdmin(UserRole::Support);
        $this->assertFalse(SalesOverview::canView());
        $this->assertFalse(BestSellers::canView());
        $this->assertTrue(PendingWork::canView());

        $this->actingAsAdmin(UserRole::Editor);
        $this->assertFalse(PendingWork::canView());
    }

    public function test_dashboard_shows_sales_and_low_stock(): void
    {
        $this->actingAsAdmin();
        Order::factory()->create(['grand_total' => 125000, 'placed_at' => now()]);
        $product = Product::factory()->create();
        $low = ProductVariant::factory()->for($product)->lowStock(2)->create(['low_stock_threshold' => null]);
        ProductVariant::factory()->for($product)->create(['stock' => 50]);

        Livewire::test(SalesOverview::class)->assertSee(money(125000));
        Livewire::test(LowStock::class)->assertCanSeeTableRecords([$low]);
        Livewire::test(PendingWork::class)->assertSee(__('Hazırlanacak Sipariş'));
        Livewire::test(BestSellers::class)->assertSee(__('Çok Satanlar'));

        $this->get('/admin')->assertOk();
    }

    public function test_the_sales_cards_open_when_sales_rose_and_when_they_fell(): void
    {
        $this->actingAsAdmin();
        $before = Order::factory()->create(['grand_total' => 100000, 'placed_at' => now()->subDays(8)]);
        Order::factory()->create(['grand_total' => 150000, 'placed_at' => now()]);

        Livewire::test(SalesOverview::class)->assertSee(__(':percent artış (:against)', [
            'percent' => percent(50.0),
            'against' => trans_choice('önceki :days günle', 7, ['days' => number_text(7)]),
        ]));

        $before->update(['grand_total' => 300000]);

        Livewire::test(SalesOverview::class)->assertSee(__(':percent düşüş (:against)', [
            'percent' => percent(50.0),
            'against' => trans_choice('önceki :days günle', 7, ['days' => number_text(7)]),
        ]));
    }

    public function test_the_dashboard_follows_the_period_chosen_at_the_top(): void
    {
        $this->actingAsAdmin();
        Order::factory()->create(['grand_total' => 125000, 'placed_at' => now()->subDays(20), 'status' => OrderStatus::Delivered]);

        Livewire::test(SalesOverview::class, ['pageFilters' => ['period' => '7d']])->assertDontSee(money(125000));
        Livewire::test(SalesOverview::class, ['pageFilters' => ['period' => '30d']])->assertSee(money(125000));
        Livewire::test(RevenueChart::class, ['pageFilters' => ['period' => '30d']])->assertSee(__('Ciro ve Sipariş'));
        Livewire::test(OrderStatusChart::class, ['pageFilters' => ['period' => '30d']])->assertOk();
        Livewire::test(PaymentMethodChart::class, ['pageFilters' => ['period' => '30d']])->assertOk();
        Livewire::test(Dashboard::class)->assertOk();
    }
}
