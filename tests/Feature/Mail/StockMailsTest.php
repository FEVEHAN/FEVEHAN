<?php

namespace Tests\Feature\Mail;

use App\Mail\BackInStock;
use App\Mail\StockAlertRegistered;
use App\Models\StockAlert;
use Carbon\CarbonImmutable;

/**
 * Stock alerts (75-emails.md › Stok bildirimi) against the design system,
 * Turkish and English: Elif's alert for Sabun Çiçeği, 100 ml, the next
 * batch due in the first week of January.
 */
class StockMailsTest extends MailTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->travelTo(CarbonImmutable::parse('2026-12-16 14:00'));
        $this->product('sabun-cicegi')->update(['available_at' => '2027-01-04']);
    }

    private function alert(): StockAlert
    {
        return StockAlert::query()->where('product_id', $this->product('sabun-cicegi')->id)->firstOrFail();
    }

    public function test_stock_alert_registered_matches_the_design_system(): void
    {
        $this->assertMatchesDesign(new StockAlertRegistered($this->alert()));
        $this->assertMatchesDesign(new StockAlertRegistered($this->alert()), 'en');
    }

    public function test_stock_alert_registered_leaves_out_an_unknown_restock_date(): void
    {
        $this->product('sabun-cicegi')->update(['available_at' => null]);

        $html = (new StockAlertRegistered($this->alert()))->render();

        $this->assertStringNotContainsString('Yeni üretim', $html);
        $this->assertStringContainsString('Sabun Çiçeği (oda spreyi, 100 ml)', $html);
    }

    public function test_back_in_stock_matches_the_design_system(): void
    {
        $this->assertMatchesDesign(new BackInStock($this->alert()));
        $this->assertMatchesDesign(new BackInStock($this->alert()), 'en');
    }
}
