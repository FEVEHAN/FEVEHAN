<?php

namespace Tests\Feature\Admin;

use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Events\ContactSubmitted;
use App\Events\OrderPaid;
use App\Events\OrderPlaced;
use App\Events\OrderUpdated;
use App\Events\PaymentRefundWaiting;
use App\Events\StockDepleted;
use App\Models\ContactRequest;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentRefund;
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

    public function test_a_new_order_rings_for_those_who_may_open_the_orders_and_for_nobody_else(): void
    {
        $admin = User::factory()->admin()->create(['role' => UserRole::Admin]);
        $editor = User::factory()->admin()->create(['role' => UserRole::Editor]);
        $customer = User::factory()->create();
        $order = Order::factory()->create();

        OrderPlaced::dispatch($order);

        $this->assertCount(1, $admin->notifications);
        $this->assertSame('Yeni Sipariş', $admin->notifications->first()->data['title']);
        $this->assertSame($order->number.', '.money($order->grand_total).'.', $admin->notifications->first()->data['body']);
        $this->assertCount(0, $editor->notifications);
        $this->assertCount(0, $customer->notifications);
    }

    public function test_a_transfer_order_rings_when_it_is_placed_and_when_its_money_is_in(): void
    {
        $admin = User::factory()->admin()->create(['role' => UserRole::Admin]);
        $order = Order::factory()->pendingPayment()->create(['payment_method' => PaymentMethod::BankTransfer]);

        OrderPlaced::dispatch($order);
        OrderPaid::dispatch($order);

        $this->assertEqualsCanonicalizing([
            $order->number.', '.money($order->grand_total).'. Havalesi bekleniyor.',
            $order->number.', '.money($order->grand_total).'. Sipariş hazırlanabilir.',
        ], $admin->notifications->pluck('data.body')->all());
    }

    public function test_a_product_added_to_an_order_rings_and_another_change_does_not(): void
    {
        $admin = User::factory()->admin()->create(['role' => UserRole::Admin]);
        $order = Order::factory()->create();

        OrderUpdated::dispatch($order, ['phone' => ['from' => '1', 'to' => '2']]);
        OrderUpdated::dispatch($order, ['added' => ['from' => null, 'to' => [['name' => ['tr' => 'Fitil Makası', 'en' => 'Wick Trimmer'], 'quantity' => 1]], 'amount' => 19000]]);

        $this->assertSame([$order->number.': Fitil Makası aynı kutuya girecek.'], $admin->notifications->pluck('data.body')->all());
    }

    public function test_the_support_team_hears_the_inbox_but_not_the_stock(): void
    {
        $support = User::factory()->admin()->create(['role' => UserRole::Support]);
        $editor = User::factory()->admin()->create(['role' => UserRole::Editor]);

        ContactSubmitted::dispatch(ContactRequest::factory()->create());
        StockDepleted::dispatch(ProductVariant::factory()->create());

        $this->assertSame([__('Yeni İletişim Mesajı')], $support->notifications->pluck('data.title')->all());
        $this->assertSame([__('Stok Bitti')], $editor->notifications->pluck('data.title')->all());
    }

    public function test_a_refund_that_waits_rings_only_for_those_who_may_refund(): void
    {
        $admin = User::factory()->admin()->create(['role' => UserRole::Admin]);
        $support = User::factory()->admin()->create(['role' => UserRole::Support]);
        $order = Order::factory()->create();
        $transfer = PaymentRefund::factory()->for(Payment::factory()->for($order)->state(['provider' => 'transfer']))->create(['amount' => 45000]);
        $card = PaymentRefund::factory()->for(Payment::factory()->for($order)->state(['provider' => 'fake']))->failed()->create(['amount' => 60000]);

        PaymentRefundWaiting::dispatch($transfer);
        PaymentRefundWaiting::dispatch($card);

        $this->assertEqualsCanonicalizing(['Havale İadesi Bekliyor', 'Para İadesi Gönderilemedi'], $admin->notifications->pluck('data.title')->all());
        $this->assertEqualsCanonicalizing([
            $order->number.': '.money(45000).' tutarı müşterinin hesabına gönderin.',
            $order->number.': '.money(60000).' karta iade edilemedi. Siparişin sayfasından yeniden deneyin.',
        ], $admin->notifications->pluck('data.body')->all());
        $this->assertCount(0, $support->notifications);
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
