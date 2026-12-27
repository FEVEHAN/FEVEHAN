<?php

namespace Tests\Feature\Domain;

use App\Domain\Orders\OrderReservations;
use App\Domain\Orders\OrderStatusTransitions;
use App\Enums\OrderStatus;
use App\Events\OrderCancelled;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Gift card terms § 6: an order paid with a gift card and cancelled before
 * it is shipped loads the amount back onto the same card, with an
 * “iptal edildi” line in the card's movements.
 */
class GiftCardSpendCancelTest extends TestCase
{
    use RefreshDatabase;

    /**
     * An order being prepared that took 400 TL from a 500 TL card.
     *
     * @return array{Order, GiftCard}
     */
    private function orderPaidPartlyByGiftCard(): array
    {
        $order = Order::factory()->create(['grand_total' => 100000, 'gift_card_total' => 40000]);
        $card = GiftCard::factory()->partlySpent(10000)->create();
        GiftCardTransaction::factory()->for($card)->create(['order_id' => $order->getKey(), 'amount' => -40000, 'balance_after' => 10000]);

        return [$order, $card];
    }

    public function test_cancelling_before_shipping_loads_the_spend_back_onto_the_same_card(): void
    {
        Event::fake([OrderCancelled::class]);
        [$order, $card] = $this->orderPaidPartlyByGiftCard();

        app(OrderStatusTransitions::class)->cancel($order, 'customer', 'Vazgeçtim');

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(50000, $card->fresh()->balance);

        $movement = $card->transactions()->reorder()->latest('id')->firstOrFail();
        $this->assertSame(40000, $movement->amount);
        $this->assertSame(50000, $movement->balance_after);
        $this->assertSame($order->getKey(), $movement->order_id);
        $this->assertSame($order->number.' iptal edildi', $movement->translate('note', 'tr'));
    }

    public function test_releasing_the_same_order_twice_loads_the_card_once(): void
    {
        Event::fake([OrderCancelled::class]);
        [$order, $card] = $this->orderPaidPartlyByGiftCard();

        app(OrderStatusTransitions::class)->cancel($order, 'customer', 'Vazgeçtim');
        app(OrderReservations::class)->release($order->fresh());

        $this->assertSame(50000, $card->fresh()->balance);
        $this->assertSame(2, $card->transactions()->count());
    }
}
