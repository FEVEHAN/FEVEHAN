<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Filament\Exports\OrderExporter;
use App\Filament\Resources\BlogPosts\Pages\EditBlogPost;
use App\Filament\Resources\Campaigns\Pages\EditCampaign;
use App\Filament\Resources\Coupons\Pages\EditCoupon;
use App\Filament\Resources\Coupons\Pages\ListCoupons;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\ReturnRequests\Pages\ListReturnRequests;
use App\Models\BlogPost;
use App\Models\Campaign;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\ReturnRequest;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Models\Export;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * The list views: status tabs with counts, grouping, and the lists still
 * answering with the groups switched on.
 */
class ListViewsTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    public function test_the_order_tabs_filter_by_status_and_count(): void
    {
        $shipped = Order::factory()->create(['status' => OrderStatus::Shipped]);
        $cancelled = Order::factory()->create(['status' => OrderStatus::Cancelled]);

        Livewire::test(ListOrders::class)
            ->assertCanSeeTableRecords([$shipped, $cancelled])
            ->set('activeTab', OrderStatus::Shipped->value)
            ->assertCanSeeTableRecords([$shipped])
            ->assertCanNotSeeTableRecords([$cancelled]);
    }

    public function test_the_lists_answer_when_grouped(): void
    {
        Order::factory()->count(2)->create();
        Coupon::factory()->count(2)->create();
        Product::factory()->count(2)->create();
        ReturnRequest::factory()->count(2)->create();

        foreach ([
            [ListOrders::class, ['status', 'placed_at']],
            [ListCoupons::class, ['type', 'source']],
            [ListProducts::class, ['status', 'category_id']],
            [ListReturnRequests::class, ['status']],
        ] as [$page, $groups]) {
            foreach ($groups as $group) {
                Livewire::test($page)->set('tableGrouping', $group)->assertOk();
            }
        }
    }

    public function test_saving_an_untouched_campaign_or_coupon_keeps_the_last_second_of_its_last_day(): void
    {
        $end = now()->addWeek()->setTime(23, 59, 59);
        $campaign = Campaign::factory()->create(['ends_at' => $end]);
        $coupon = Coupon::factory()->create(['expires_at' => $end]);

        Livewire::test(EditCampaign::class, ['record' => $campaign->getRouteKey()])->call('save')->assertHasNoFormErrors();
        Livewire::test(EditCoupon::class, ['record' => $coupon->getKey()])->call('save')->assertHasNoFormErrors();

        $this->assertSame('23:59:59', $campaign->refresh()->ends_at->format('H:i:s'));
        $this->assertSame('23:59:59', $coupon->refresh()->expires_at->format('H:i:s'));
    }

    public function test_saving_untouched_keeps_stored_seconds_and_a_newly_picked_time_is_saved_as_picked(): void
    {
        $coupon = Coupon::factory()->create(['starts_at' => now()->subDay()->setTime(10, 30, 25), 'expires_at' => now()->addWeek()->setTime(18, 15, 40)]);

        Livewire::test(EditCoupon::class, ['record' => $coupon->getKey()])->call('save')->assertHasNoFormErrors();

        $this->assertSame('10:30:25', $coupon->refresh()->starts_at->format('H:i:s'));
        $this->assertSame('18:15:40', $coupon->expires_at->format('H:i:s'));

        $day = now()->addWeeks(2)->format('Y-m-d');

        Livewire::test(EditCoupon::class, ['record' => $coupon->getKey()])
            ->fillForm(['starts_at' => now()->subDay()->format('Y-m-d').' 11:00', 'expires_at' => "{$day} 23:59"])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('11:00:00', $coupon->refresh()->starts_at->format('H:i:s'));
        $this->assertSame("{$day} 23:59:59", $coupon->expires_at->format('Y-m-d H:i:s'));
    }

    public function test_a_coupon_a_campaign_and_an_article_can_be_duplicated_switched_off(): void
    {
        $coupon = Coupon::factory()->create(['code' => 'YAZ10', 'is_active' => true, 'used_count' => 3]);
        $campaign = Campaign::factory()->create(['is_active' => true]);
        $post = BlogPost::factory()->create(['published_at' => now()->subDay()]);

        Livewire::test(EditCoupon::class, ['record' => $coupon->getKey()])->callAction('duplicate');
        Livewire::test(EditCampaign::class, ['record' => $campaign->getRouteKey()])->callAction('duplicate');
        Livewire::test(EditBlogPost::class, ['record' => $post->getRouteKey()])->callAction('duplicate');

        $copy = Coupon::query()->where('code', 'YAZ10-2')->firstOrFail();
        $this->assertFalse($copy->is_active);
        $this->assertSame(0, $copy->used_count);

        $this->assertSame(2, Campaign::query()->count());
        $this->assertSame(0, Campaign::query()->where('is_active', true)->where('id', '!=', $campaign->id)->count());

        $this->assertSame(2, BlogPost::query()->count());
        $this->assertNull(BlogPost::query()->where('id', '!=', $post->id)->firstOrFail()->published_at);
    }

    public function test_the_lists_export_to_a_file_and_only_the_administrator_may(): void
    {
        Order::factory()->count(2)->create();

        Livewire::test(ListOrders::class)
            ->assertActionVisible(TestAction::make('export')->table())
            ->callAction(TestAction::make('export')->table(), ['columnMap' => collect(OrderExporter::getColumns())->mapWithKeys(fn (ExportColumn $column): array => [$column->getName() => ['isEnabled' => true, 'label' => $column->getLabel()]])->all()])
            ->assertNotified();

        $this->assertSame(1, Export::query()->count());
        $this->assertSame(2, Export::query()->first()->total_rows);

        $this->actingAsAdmin(UserRole::Support);

        Livewire::test(ListOrders::class)->assertActionHidden(TestAction::make('export')->table());
    }
}
