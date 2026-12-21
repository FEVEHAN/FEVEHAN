<?php

namespace Tests\Feature\Domain;

use App\Domain\Orders\RecordNumber;
use App\Enums\LoyaltyTier;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\City;
use App\Models\Order;
use App\Models\Product;
use App\Models\Slug;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * One seed run (it loads 50 000 address places, so it runs once) checked
 * against the design system's demo account and catalogue.
 */
#[Group('seed')]
class DatabaseSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_seeds_the_demo_store_and_account(): void
    {
        $this->travelTo('2026-12-18 10:00:00');
        app()->setLocale('tr');

        $this->seed(DatabaseSeeder::class);

        $elif = User::query()->where('email', 'elif.demir@fevehan.com')->firstOrFail();
        $this->assertSame('MUS-000123', $elif->customer_number);
        $this->assertSame('Elif Demir', $elif->full_name);
        $this->assertSame(LoyaltyTier::Silver, $elif->tier());
        $this->assertSame(1240, $elif->loyaltyAccount->balance_available);
        $this->assertSame(196, $elif->loyaltyAccount->balance_pending);
        $this->assertSame(2, $elif->addresses()->count());

        $admin = User::query()->where('email', 'info@fevehan.com')->firstOrFail();
        $this->assertTrue($admin->is_admin);

        $shipped = Order::query()->whereNumber('ORD-2026-000318')->firstOrFail();
        $this->assertSame(OrderStatus::Shipped, $shipped->status);
        $this->assertSame(301500, $shipped->grand_total);
        $this->assertSame(452, $shipped->pointsToEarn());

        $this->assertSame(35, Product::query()->count());
        $this->assertSame(81, City::query()->count());
        $this->assertSame('mum', Category::query()->whereSlug('mum', 'tr')->firstOrFail()->rootPath('tr'));
        $this->assertInstanceOf(Product::class, Slug::resolve('amber-ve-sedir', 'tr'));

        $this->assertSame('ORD-2026-000324', RecordNumber::next('ORD'));
        $this->assertSame('MUS-000124', RecordNumber::next('MUS'));
    }
}
