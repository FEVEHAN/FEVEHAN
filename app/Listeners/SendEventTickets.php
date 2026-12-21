<?php

namespace App\Listeners;

use App\Domain\Notifications\Notifier;
use App\Events\EventTicketsIssued;
use App\Mail\EventTickets;
use App\Models\EventTicket;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * A paid event ticket order: the codes and the ticket page go to the
 * buyer once (the event key keeps a repeated payment answer single).
 */
#[DeleteWhenMissingModels]
class SendEventTickets implements ShouldQueueAfterCommit
{
    public function __construct(private Notifier $notifier) {}

    public function handle(EventTicketsIssued $event): void
    {
        $order = $event->order;
        $tickets = EventTicket::query()->with('product')->whereKey($event->ticketIds)->orderBy('id')->get();

        if ($tickets->isEmpty() || blank($order->email)) {
            return;
        }

        $this->notifier->send('event-tickets', $order->email, new EventTickets($order, $tickets), $order->user, 'event-tickets:'.$tickets->first()->getKey().($event->resent ? ':'.now()->timestamp : ''));
    }
}
