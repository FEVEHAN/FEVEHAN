<?php

namespace App\Mail;

use App\Domain\Tickets\Tickets;
use App\Mail\Support\MailText;
use App\Models\EventTicket;
use App\Models\Order;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Etkinlik biletleri ödendi; kodlar ve bilet sayfası (alıcıya). Olay: EventTicketsIssued.
 *
 * Design system: design-system/emails/event-tickets.html (75-emails.md).
 */
class EventTickets extends ShopMailable
{
    /** @param  Collection<int, EventTicket>  $tickets */
    public function __construct(public Order $order, public Collection $tickets)
    {
        $this->locale($order->locale ?? app()->getLocale());
    }

    public function subjectLine(): string
    {
        return __('Biletleriniz Hazır');
    }

    public function preheader(): string
    {
        $product = $this->tickets->first()?->product;
        $when = $product?->eventStartsAt();

        return $product === null ? '' : $product->name.($when !== null ? ', '.date_text($when).'.' : '.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        $product = $this->tickets->first()?->product;
        $when = $product?->eventStartsAt();
        $rows = array_values(array_filter([
            [__('Etkinlik'), (string) $product?->name],
            $when !== null ? [__('Tarih'), MailText::dateTime($when)] : null,
            filled($product?->eventPlace()) ? [__('Yer'), (string) $product->eventPlace()] : null,
        ]));

        foreach ($this->tickets->values() as $index => $ticket) {
            $rows[] = [__('Bilet :number', ['number' => $index + 1]), $ticket->code];
        }

        return [
            'firstName' => Str::before(trim((string) $this->order->customer_name), ' '),
            'event' => (string) $product?->name,
            'count' => $this->tickets->count(),
            'rows' => $rows,
            'url' => $this->tickets->first()?->viewUrl($this->order->locale),
            'hours' => Tickets::CANCEL_HOURS,
        ];
    }
}
