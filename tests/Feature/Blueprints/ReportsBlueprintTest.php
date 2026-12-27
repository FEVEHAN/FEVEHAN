<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Reports\CouponPerformanceReport;
use App\Domain\Reports\Period;
use App\Domain\Reports\ProductPerformanceReport;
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
use App\Filament\Widgets\PendingWork;
use App\Filament\Widgets\SalesOverview;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The clauses of docs/40-blueprints/reports.md that ReportsTest does not name.
 */
class ReportsBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(12, 0));
    }

    public function test_the_average_basket_is_revenue_over_orders_and_no_conversion_rate_is_shown_anywhere(): void
    {
        Order::factory()->count(2)->create(['status' => OrderStatus::Processing, 'placed_at' => now(), 'grand_total' => 100000]);
        $summary = app(SalesReport::class)->summary(Period::fromPreset('30d'));

        $this->assertSame(intdiv($summary['revenue'], $summary['orders']), $summary['average']);
        $this->assertArrayNotHasKey('conversion', $summary);
        foreach ([SalesSummaryReport::class, ProductPerformance::class, CouponPerformance::class, PointsLiability::class] as $page) {
            $this->get($page::getUrl())->assertOk()->assertDontSeeText('Dönüşüm');
        }
    }

    public function test_the_period_presets_are_the_eight_named_ones_both_ends_are_included_and_the_default_is_thirty_days(): void
    {
        $this->assertSame(['Bugün', 'Son 7 Gün', 'Son 30 Gün', 'Bu Ay', 'Geçen Ay', 'Son 90 Gün', 'Bu Yıl', 'Tarih Aralığı'], array_values(Period::PRESETS));
        $this->assertSame(1, Period::fromPreset('today')->days());
        $this->assertSame(7, Period::fromPreset('7d')->days());
        $this->assertSame(30, Period::fromPreset(null)->days());
        $this->assertSame(30, Period::fromPreset('garbage')->days());
        $this->assertSame('2026-11-01', Period::fromPreset('last_month')->from->toDateString());
        $this->assertSame('2026-11-30', Period::fromPreset('last_month')->until->toDateString());
        $this->assertSame('2026-01-01', Period::fromPreset('this_year')->from->toDateString());
        $this->assertSame(config('app.timezone'), Period::fromPreset('today')->from->timezone->getName());
    }

    public function test_the_period_stays_in_the_address_and_a_broken_address_falls_back_to_the_last_thirty_days(): void
    {
        $this->get(SalesSummaryReport::getUrl().'?preset=7d')->assertOk();
        Livewire::withQueryParams(['preset' => 'custom', 'from' => '2026-11-01', 'until' => '2026-11-10'])->test(SalesSummaryReport::class)->assertSet('preset', 'custom');
        $this->get(SalesSummaryReport::getUrl().'?preset=nope&from=zzz&until=yyy')->assertOk();
        $this->assertSame(30, Period::fromPreset('custom', 'x', null)->days());
    }

    public function test_the_grain_grows_from_day_to_week_to_month_with_the_length_of_the_period(): void
    {
        $this->assertSame('day', Period::fromPreset('30d')->grain());
        $this->assertSame('week', Period::fromPreset('90d')->grain());
        $this->assertSame('month', Period::between('2026-01-01', '2026-12-01')->grain());
    }

    public function test_the_calculations_live_in_the_domain_and_the_counted_order_definition_has_one_home(): void
    {
        foreach (['Period', 'SalesReport', 'ProductPerformanceReport', 'CouponPerformanceReport', 'PointsLiabilityReport'] as $class) {
            $this->assertTrue(class_exists("App\\Domain\\Reports\\{$class}"), $class);
        }
        foreach ([ProductPerformanceReport::class, CouponPerformanceReport::class] as $report) {
            $this->assertStringContainsString('SalesReport::countedOrders', file_get_contents((new \ReflectionClass($report))->getFileName()));
        }
        $this->assertTrue((new \ReflectionMethod(SalesReport::class, 'countedOrders'))->isStatic());
    }

    public function test_the_comparison_is_the_equal_length_period_before_and_a_zero_before_reads_as_no_comparison(): void
    {
        $current = Period::fromPreset('7d');

        $this->assertSame($current->days(), $current->previous()->days());
        $this->assertSame($current->from->subDay()->toDateString(), $current->previous()->until->toDateString());

        $report = app(SalesReport::class)->comparison($current);
        $this->assertNull($report['revenue']['change']);
        Livewire::test(SalesOverview::class, ['pageFilters' => ['period' => '7d']])->assertSee(__('Karşılaştırma yok', ['against' => '']));
    }

    public function test_the_sales_cards_say_the_change_in_words_and_the_costs_turn_red_when_they_rise(): void
    {
        $source = file_get_contents(app_path('Filament/Widgets/SalesOverview.php'));
        $this->assertStringContainsString(':percent artış', $source);
        $this->assertStringContainsString(':percent düşüş', $source);

        $page = file_get_contents(app_path('Filament/Pages/Reports/SalesSummaryReport.php'));
        $this->assertStringContainsString('higherIsBetter: false', $page);
        $this->assertStringContainsString("__('Verilen İndirim')", $page);
        $this->assertStringContainsString("__('İadeler')", $page);
    }

    public function test_the_dashboard_period_defaults_to_seven_days_and_the_sales_cards_are_the_four_named(): void
    {
        $dashboard = Livewire::test(Dashboard::class);
        $dashboard->assertSet('filters.period', '7d');

        $sales = Livewire::test(SalesOverview::class);
        foreach (['Ciro', 'Sipariş', 'Ortalama Sepet', 'Yeni Müşteri'] as $card) {
            $sales->assertSee(__($card));
        }
    }

    public function test_the_pending_work_cards_are_the_ten_named_and_refresh_every_two_minutes(): void
    {
        $this->assertSame('120s', (new \ReflectionProperty(PendingWork::class, 'pollingInterval'))->getDefaultValue());
        $widget = Livewire::test(PendingWork::class);

        foreach (['Hazırlanacak Sipariş', 'Bekleyen Havale', 'İptal Talebi', 'Bekleyen Para İadesi', 'Onay Bekleyen Değerlendirme'] as $card) {
            $widget->assertSee(__($card));
        }
        $source = file_get_contents(app_path('Filament/Widgets/PendingWork.php'));
        foreach (['Açık İade', 'Yanıt Bekleyen Mesaj', 'Açık KVKK Başvurusu', 'Yanıt Bekleyen Teklif', 'Onay Bekleyen Soru'] as $card) {
            $this->assertStringContainsString($card, $source, $card);
        }
    }

    public function test_the_sales_summary_has_the_eight_cards_the_payment_chart_and_a_full_table_with_right_aligned_numbers(): void
    {
        Order::factory()->create(['status' => OrderStatus::Processing, 'placed_at' => now(), 'grand_total' => 50000]);
        $html = $this->get(SalesSummaryReport::getUrl())->assertOk()->getContent();

        foreach (['Ciro', 'Sipariş', 'Ortalama Sepet', 'Satılan Ürün', 'Verilen İndirim', 'İadeler', 'Net Ciro', 'Yeni Müşteri', 'Ödeme Yöntemine Göre Ciro', 'Dönem Dökümü'] as $label) {
            $this->assertStringContainsString(__($label), $html, $label);
        }
        $this->assertStringContainsString('text-end', $html);
        $this->assertStringContainsString('tabular-nums', $html);
        $this->assertSame(1, SalesSummaryReport::getNavigationSort());
        $this->assertStringEndsWith('/admin/reports/sales', SalesSummaryReport::getUrl());
    }

    public function test_the_charts_have_no_pie_and_the_report_stylesheet_loads_only_in_the_report_views(): void
    {
        $views = File::allFiles(resource_path('views/filament/pages/reports'));
        foreach ($views as $view) {
            if (str_contains($view->getFilename(), 'cards')) {
                continue;
            }
            $this->assertStringContainsString("@vite('resources/css/filament/admin/reports.css')", $view->getContents(), $view->getFilename());
            $this->assertStringNotContainsStringIgnoringCase('pie', $view->getContents());
        }
        $this->assertStringContainsString('--chart-', file_get_contents(resource_path('css/reports.css')));
        $this->assertDirectoryExists(resource_path('views/components/chart'));
        $this->assertFileDoesNotExist(resource_path('views/components/chart/pie.blade.php'));
        $others = collect(File::allFiles(resource_path('views')))->filter(fn ($file): bool => str_contains($file->getContents(), 'admin/reports.css') && ! str_contains($file->getPathname(), 'pages/reports'));
        $this->assertCount(0, $others);
    }

    public function test_the_report_pages_the_cards_and_best_sellers_are_for_the_administrator_and_stock_and_work_for_support(): void
    {
        foreach ([SalesSummaryReport::class, ProductPerformance::class, CouponPerformance::class, PointsLiability::class] as $page) {
            $this->assertTrue($page::canAccess(), $page);
        }
        $this->actingAsAdmin(UserRole::Support);
        foreach ([SalesSummaryReport::class, ProductPerformance::class, CouponPerformance::class, PointsLiability::class] as $page) {
            $this->assertFalse($page::canAccess(), $page);
        }
        $this->assertFalse(SalesOverview::canView());
        $this->assertFalse(BestSellers::canView());
        $this->assertTrue(PendingWork::canView());
        $this->assertTrue(LowStock::canView());

        $this->actingAsAdmin(UserRole::Editor);
        foreach ([SalesOverview::class, BestSellers::class, PendingWork::class, LowStock::class] as $widget) {
            $this->assertFalse($widget::canView(), $widget);
        }
    }

    public function test_the_points_liability_period_is_inside_the_movement_section_and_not_at_the_top(): void
    {
        $view = file_get_contents(resource_path('views/filament/pages/reports/points-liability.blade.php'));
        $position = strpos($view, '$this->form');

        $this->assertNotFalse($position);
        $this->assertGreaterThan(strpos($view, '<x-filament::section'), $position);
    }
}
