<?php

namespace Tests\Feature\Pages\Checkout;

use App\Domain\Cart\CartException;
use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Tickets\Tickets;
use App\Enums\ProductType;
use App\Events\EventTicketsIssued;
use App\Mail\EventTickets;
use App\Models\EventTicket;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

/**
 * Event tickets (decision 0151): bought like any product, nothing is
 * shipped, the seats are the stock, the tickets open when the order is
 * paid and close when it is cancelled; the door reads each code once.
 */
class EventTicketTest extends CheckoutTestCase
{
    private function seats(int $stock = 10): ProductVariant
    {
        $product = Product::factory()->ofType(ProductType::EventTicket)->create([
            'name' => 'Mum Yapım Atölyesi',
            'status' => 'active',
            'availability' => 'available',
            'published_at' => now()->subMonth(),
            'details' => ['tr' => ['event' => ['starts_at' => '2027-02-20 14:00', 'place' => 'Moda Cad. No.: 12, Kadıköy']], 'en' => []],
        ]);

        return ProductVariant::factory()->for($product)->create([
            'size_code' => 'standard', 'price' => 90000, 'compare_at_price' => null, 'stock' => $stock, 'is_default' => true, 'sort' => 0,
        ]);
    }

    /** Two seats bought by bank transfer: the order is placed, nothing is paid yet. */
    private function placeTransferOrder(ProductVariant $seats): Order
    {
        $this->addToCart($seats, 2);

        $form = $this->guestForm();
        unset($form['shipping_method']);
        $this->post(route('checkout.store'), $form)->assertStatus(303);

        return Order::query()->firstOrFail();
    }

    public function test_a_ticket_order_ships_nothing_and_takes_the_seats(): void
    {
        $seats = $this->seats();
        $order = $this->placeTransferOrder($seats);

        $this->assertNull($order->shipping_method);
        $this->assertSame(0, $order->shipping_total);
        $this->assertSame(8, $seats->fresh()->stock);
        $this->assertSame(2, EventTicket::query()->whereNull('issued_at')->count());
        $this->assertSame('Elif Demir', EventTicket::query()->first()->holder_name);
    }

    public function test_paying_the_order_opens_the_tickets_and_e_mails_the_codes_once(): void
    {
        Mail::fake();
        $order = $this->placeTransferOrder($this->seats());

        app(OrderStatusTransitions::class)->markPaid($order, User::factory()->create());
        app(Tickets::class)->issue($order->fresh());

        $this->assertSame(2, EventTicket::query()->valid()->count());
        Mail::assertQueued(EventTickets::class, 1);
    }

    public function test_the_ticket_page_shows_the_code_and_a_read_ticket_says_so(): void
    {
        Event::fake([EventTicketsIssued::class]);
        $order = $this->placeTransferOrder($this->seats());
        app(Tickets::class)->issue($order);

        $ticket = EventTicket::query()->firstOrFail();
        $this->get($ticket->viewUrl('tr'))
            ->assertOk()
            ->assertSee('Biletiniz Hazır')
            ->assertSee($ticket->code)
            ->assertSee('Moda Cad. No.: 12, Kadıköy')
            ->assertSee('20 Şubat 2027')
            ->assertSee('noindex', false);

        $this->get(route('event-ticket', ['t' => $ticket->getRawOriginal('token')]))->assertForbidden();

        EventTicket::query()->update(['checked_in_at' => now()]);
        $this->get($ticket->viewUrl('tr'))->assertOk()->assertSee('Giriş Yapıldı');
    }

    public function test_the_door_reads_a_code_once(): void
    {
        $order = $this->placeTransferOrder($this->seats());
        $tickets = app(Tickets::class);

        $ticket = EventTicket::query()->firstOrFail();
        $this->assertSame('unpaid', $tickets->checkIn($ticket->code)['result']);

        $tickets->issue($order);
        $this->assertSame('unknown', $tickets->checkIn('ZZZZ-ZZZZ')['result']);
        $this->assertSame('ok', $tickets->checkIn(strtolower(str_replace('-', ' ', $ticket->code)))['result']);
        $this->assertSame('used', $tickets->checkIn($ticket->code)['result']);
    }

    public function test_a_cancelled_order_closes_its_tickets(): void
    {
        $seats = $this->seats();
        $order = $this->placeTransferOrder($seats);
        app(Tickets::class)->issue($order);

        app(OrderStatusTransitions::class)->cancel($order->fresh(), 'customer', 'Gelemiyorum');

        $this->assertSame(0, EventTicket::query()->valid()->count());
        $this->assertSame('cancelled', app(Tickets::class)->checkIn(EventTicket::query()->firstOrFail()->code)['result']);
        $this->assertSame(10, $seats->fresh()->stock);
    }

    public function test_a_ticket_for_an_event_that_has_begun_is_not_sold(): void
    {
        $seats = $this->seats();
        $seats->product->update(['details' => ['tr' => ['event' => ['starts_at' => '2026-12-17 09:00']], 'en' => []]]);

        $this->expectException(CartException::class);
        $this->addToCart($seats);
    }

    public function test_the_ticket_product_page_opens(): void
    {
        $seats = $this->seats();

        $this->get($seats->product->url)->assertOk()->assertSee('Mum Yapım Atölyesi');
    }

    public function test_the_order_page_links_the_tickets(): void
    {
        $order = $this->placeTransferOrder($this->seats());
        $this->get(route('order-detail', $order))->assertDontSee('Biletleriniz');

        app(Tickets::class)->issue($order);

        $this->actingAs($order->user)->get(route('order-detail', $order))
            ->assertOk()
            ->assertSee('Biletleriniz')
            ->assertSee('Mum Yapım Atölyesi');
    }

    public function test_a_ticket_only_order_is_closed_without_a_parcel(): void
    {
        $order = $this->placeTransferOrder($this->seats());
        $flow = app(OrderStatusTransitions::class);
        $this->assertFalse($flow->canShip($order));

        $flow->markPaid($order, User::factory()->create());

        $order = $order->fresh();
        $this->assertSame('delivered', $order->status->value);
        $this->assertFalse($flow->canShip($order));
        $this->assertFalse($flow->canDeliver($order));
    }

    public function test_the_team_can_close_one_the_workshop_took_up_before_its_payment(): void
    {
        $order = $this->placeTransferOrder($this->seats());
        $flow = app(OrderStatusTransitions::class);
        $flow->process($order, User::factory()->create());

        $order = $order->fresh();
        $this->assertSame('processing', $order->status->value);
        $this->assertTrue($flow->canDeliver($order));

        $flow->deliver($order);
        $this->assertSame('delivered', $order->fresh()->status->value);
    }
}
