<?php

namespace App\Http\Controllers\Public;

use App\Domain\Orders\OrderAccess;
use App\Models\EventTicket;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The ticket page (pages_promo.py › event_ticket), opened from the link of
 * the tickets e-mail: signed, no account needed, never indexed or cached.
 * It shows every ticket of the same order line, each with its code and QR
 * code; a ticket the door has read says so instead.
 */
class TicketController
{
    public function show(Request $request): View
    {
        abort_unless(filled($request->query('t')) && $request->hasValidSignature(), 403);

        $ticket = EventTicket::query()->with('product')->where('token', (string) $request->query('t'))->valid()->firstOrFail();

        OrderAccess::keepSignedAcrossLanguages($request, 'event-ticket', ['t' => $ticket->token]);

        $tickets = EventTicket::query()
            ->valid()
            ->where('order_item_id', $ticket->order_item_id)
            ->orderBy('id')
            ->get();

        return view('pages.public.event-ticket', [
            'product' => $ticket->product,
            'tickets' => $tickets,
            'order' => $ticket->orderItem?->order,
            'allUsed' => $tickets->every(fn (EventTicket $each): bool => $each->checked_in_at !== null),
        ]);
    }
}
