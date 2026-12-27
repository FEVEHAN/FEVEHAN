<?php

namespace App\Domain\Tickets;

use App\Enums\ProductType;
use App\Events\EventTicketsIssued;
use App\Models\EventTicket;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Event and workshop tickets (decision 0151): the life of the seats a
 * customer bought.
 *
 *  - prepare(): the order is placed; one closed ticket per seat.
 *  - issue(): the order is paid (card, bank transfer marked paid, cash
 *    collected); the tickets open and the customer is e-mailed once.
 *  - cancel(): the order is cancelled or refunded; its tickets close.
 *  - checkIn(): the door; a code works once.
 *
 * Seats are the variant's stock (the order takes it, a cancellation gives
 * it back), so a sold-out event stops selling by itself.
 */
final class Tickets
{
    /** Hours before the event until which a customer may cancel the order (the e-mail and the ticket page say so). */
    public const CANCEL_HOURS = 48;

    /** The tickets of a placed order line: one per seat, closed until the payment. */
    public function prepare(OrderItem $item): void
    {
        if ($item->product?->type !== ProductType::EventTicket) {
            return;
        }

        $holder = trim((string) ($item->order?->shipping_address['first_name'] ?? '').' '.(string) ($item->order?->shipping_address['last_name'] ?? ''));

        for ($seat = 0; $seat < (int) $item->quantity; $seat++) {
            EventTicket::query()->create([
                'order_item_id' => $item->getKey(),
                'product_id' => $item->product_id,
                'holder_name' => $holder !== '' ? $holder : null,
            ]);
        }
    }

    /** Opens the order's tickets and tells the customer; safe to call again (it opens only what is closed). */
    public function issue(Order $order): int
    {
        $closed = EventTicket::query()
            ->whereNull('issued_at')
            ->whereNull('cancelled_at')
            ->whereIn('order_item_id', $order->items()->select('id'))
            ->get();

        if ($closed->isEmpty()) {
            return 0;
        }

        EventTicket::query()->whereKey($closed->modelKeys())->update(['issued_at' => now()]);
        EventTicketsIssued::dispatch($order, $closed->modelKeys());

        return $closed->count();
    }

    /** Closes the tickets of an order that will not be: a cancellation, a full refund. */
    public function cancel(Order $order): int
    {
        return EventTicket::query()
            ->whereNull('cancelled_at')
            ->whereIn('order_item_id', $order->items()->select('id'))
            ->update(['cancelled_at' => now()]);
    }

    /** Seats of the line nobody has come in with yet: what can still be cancelled. */
    public function openSeats(OrderItem $item): int
    {
        return EventTicket::query()->where('order_item_id', $item->getKey())->whereNull('cancelled_at')->whereNull('checked_in_at')->count();
    }

    /** Closes some of a line's tickets (the last ones first): seats taken out of an order that stays. */
    public function cancelSeats(OrderItem $item, int $seats): int
    {
        $ids = EventTicket::query()
            ->where('order_item_id', $item->getKey())
            ->whereNull('cancelled_at')
            ->whereNull('checked_in_at')
            ->latest('id')
            ->limit($seats)
            ->pluck('id');

        return EventTicket::query()->whereKey($ids)->update(['cancelled_at' => now()]);
    }

    /** @return array{result: 'ok'|'used'|'cancelled'|'unpaid'|'unknown', ticket: ?EventTicket} */
    public function checkIn(string $typed, ?User $by = null): array
    {
        return DB::transaction(function () use ($typed, $by): array {
            $ticket = EventTicket::query()->where('code', EventTicket::normalizeCode($typed))->lockForUpdate()->first();

            return match (true) {
                $ticket === null => ['result' => 'unknown', 'ticket' => null],
                $ticket->cancelled_at !== null => ['result' => 'cancelled', 'ticket' => $ticket],
                $ticket->issued_at === null => ['result' => 'unpaid', 'ticket' => $ticket],
                $ticket->checked_in_at !== null => ['result' => 'used', 'ticket' => $ticket],
                default => $this->admit($ticket, $by),
            };
        });
    }

    /** @return array{result: 'ok', ticket: EventTicket} */
    private function admit(EventTicket $ticket, ?User $by): array
    {
        $ticket->forceFill(['checked_in_at' => now(), 'checked_in_by' => $by?->getKey()])->save();

        return ['result' => 'ok', 'ticket' => $ticket];
    }
}
