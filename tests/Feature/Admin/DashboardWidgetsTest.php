<?php

namespace Tests\Feature\Admin;

use App\Filament\Widgets\PendingWork;
use App\Filament\Widgets\RecentOrders;
use App\Models\KvkkRequest;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\PaymentRefund;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/** The dashboard's work cards and the recent orders table. */
class DashboardWidgetsTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Filament::setCurrentPanel('admin');
        $this->actingAsAdmin();
    }

    public function test_the_work_cards_count_what_waits_and_flag_a_missed_legal_deadline(): void
    {
        KvkkRequest::factory()->create(['status' => 'received', 'due_at' => now()->subDay()]);

        Livewire::test(PendingWork::class)
            ->assertSee('Açık KVKK Başvurusu')
            ->assertSee('1 tanesinin yasal süresi geçti')
            ->assertSee('Yanıt Bekleyen Teklif')
            ->assertSee('Onay Bekleyen Soru');
    }

    public function test_the_work_cards_name_the_cancellations_and_the_refunds_that_wait(): void
    {
        OrderEvent::factory()->for(Order::factory())->create(['status' => 'cancellation_requested']);
        PaymentRefund::factory()->create();
        PaymentRefund::factory()->done()->create();

        Livewire::test(PendingWork::class)
            ->assertSeeInOrder(['İptal Talebi', '1', 'Sonucu aynı gün bekliyor', 'Bekleyen Para İadesi', '1', 'Havalesi yapılacak']);

        PaymentRefund::factory()->failed()->create();

        Livewire::test(PendingWork::class)
            ->assertSeeInOrder(['Bekleyen Para İadesi', '2', '1 tanesi karta gönderilemedi']);
    }

    public function test_the_newest_orders_are_listed_with_their_numbers(): void
    {
        $order = Order::factory()->create();

        Livewire::test(RecentOrders::class)
            ->assertSee('Son Siparişler')
            ->assertSee($order->number);
    }
}
