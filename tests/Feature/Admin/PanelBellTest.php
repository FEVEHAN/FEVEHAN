<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Events\ContactSubmitted;
use App\Events\OrderPaid;
use App\Events\StockDepleted;
use App\Models\ContactRequest;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The panel's bell: what needs the team arrives as a database notification
 * for the people whose role may open that list, and only for them.
 */
class PanelBellTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Filament::setCurrentPanel('admin');
    }

    public function test_a_paid_order_rings_for_those_who_may_open_the_orders_and_for_nobody_else(): void
    {
        $admin = User::factory()->admin()->create(['role' => UserRole::Admin]);
        $editor = User::factory()->admin()->create(['role' => UserRole::Editor]);
        $customer = User::factory()->create();
        $order = Order::factory()->create();

        OrderPaid::dispatch($order);

        $this->assertCount(1, $admin->notifications);
        $this->assertSame(__('Yeni sipariş'), $admin->notifications->first()->data['title']);
        $this->assertStringContainsString($order->number, $admin->notifications->first()->data['body']);
        $this->assertCount(0, $editor->notifications);
        $this->assertCount(0, $customer->notifications);
    }

    public function test_the_support_team_hears_the_inbox_but_not_the_stock(): void
    {
        $support = User::factory()->admin()->create(['role' => UserRole::Support]);
        $editor = User::factory()->admin()->create(['role' => UserRole::Editor]);

        ContactSubmitted::dispatch(ContactRequest::factory()->create());
        StockDepleted::dispatch(ProductVariant::factory()->create());

        $this->assertSame([__('Yeni iletişim mesajı')], $support->notifications->pluck('data.title')->all());
        $this->assertSame([__('Stok bitti')], $editor->notifications->pluck('data.title')->all());
    }

    public function test_the_panel_shows_the_bell_and_draws_the_avatar_itself(): void
    {
        $admin = User::factory()->admin()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertDontSee('ui-avatars.com');

        $this->assertTrue(Filament::getCurrentPanel()->hasDatabaseNotifications());
    }
}
