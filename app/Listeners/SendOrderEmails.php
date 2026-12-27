<?php

namespace App\Listeners;

use App\Domain\Notifications\Automations\AbandonedCarts;
use App\Domain\Notifications\Automations\GiftCardDelivery;
use App\Domain\Notifications\Notifier;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Events\InvoiceIssued;
use App\Events\OrderCancellationRequested;
use App\Events\OrderCancelled;
use App\Events\OrderPaid;
use App\Events\OrderPlaced;
use App\Events\OrderUpdated;
use App\Events\PaymentFailed;
use App\Events\PaymentLinkSent;
use App\Mail\CancelRequestReceived;
use App\Mail\InvoiceReady;
use App\Mail\OrderCancelled as OrderCancelledMail;
use App\Mail\OrderConfirmation;
use App\Mail\OrderUpdated as OrderUpdatedMail;
use App\Mail\PaymentIncomplete;
use App\Mail\PaymentLink;
use App\Mail\PaymentReceived;
use App\Mail\PreOrder;
use App\Mail\TransferCancelled;
use App\Mail\TransferInstructions;
use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * The order's e-mails (75-emails.md › Sipariş): confirmation or transfer
 * details, payment, changes, cancellation, invoice. A placed order also
 * ends the abandoned-cart reminders; a paid one sends its gift cards
 * that are due.
 */
#[DeleteWhenMissingModels]
class SendOrderEmails implements ShouldQueueAfterCommit
{
    public function __construct(
        private Notifier $notifier,
        private AbandonedCarts $carts,
        private GiftCardDelivery $giftCards,
    ) {}

    public function handleOrderPlaced(OrderPlaced $event): void
    {
        $order = $event->order;
        $awaitingTransfer = $order->payment_method === PaymentMethod::BankTransfer
            && $order->status === OrderStatus::PendingPayment;

        $template = $awaitingTransfer ? 'transfer-instructions' : 'order-confirmation';
        $mail = $awaitingTransfer ? new TransferInstructions($order) : new OrderConfirmation($order);

        $this->notifier->send($template, (string) $order->email, $mail, $order->user, $template.':'.$order->number);

        if (! $awaitingTransfer) {
            $this->preOrder($order);
        }

        $this->carts->stopFor($order);

        if ($order->paid_at !== null) {
            $this->giftCards->forOrder($order);
        }
    }

    public function handleOrderPaid(OrderPaid $event): void
    {
        $order = $event->order;

        if ($order->payment_method === PaymentMethod::BankTransfer) {
            $this->notifier->send('payment-received', (string) $order->email, new PaymentReceived($order), $order->user, 'payment-received:'.$order->number);
            $this->preOrder($order);
        }

        $this->giftCards->forOrder($order);
    }

    /** The order holds products not out yet: when each leaves (pre-order). */
    private function preOrder(Order $order): void
    {
        if (PreOrder::lines($order) !== []) {
            $this->notifier->send('pre-order', (string) $order->email, new PreOrder($order), $order->user, 'pre-order:'.$order->number);
        }
    }

    public function handlePaymentFailed(PaymentFailed $event): void
    {
        $order = $event->order;

        $this->notifier->send('payment-incomplete', (string) $order->email, new PaymentIncomplete($order), $order->user, 'payment-incomplete:'.$order->number);
    }

    public function handlePaymentLinkSent(PaymentLinkSent $event): void
    {
        $order = $event->order;

        $this->notifier->send(
            'payment-link',
            (string) $order->email,
            new PaymentLink($order, $event->url),
            $order->user,
            'payment-link:'.$order->number.':'.substr(sha1($event->url), 0, 16),
        );
    }

    public function handleOrderUpdated(OrderUpdated $event): void
    {
        $order = $event->order;

        $this->notifier->send(
            'order-updated',
            (string) $order->email,
            new OrderUpdatedMail($order, $event->changes),
            $order->user,
            'order-updated:'.$order->number.':'.substr(sha1((string) json_encode($event->changes)), 0, 12).':'.now()->format('YmdHi'),
        );
    }

    public function handleOrderCancellationRequested(OrderCancellationRequested $event): void
    {
        $order = $event->order;

        $this->notifier->send(
            'cancel-request-received',
            (string) $order->email,
            new CancelRequestReceived($order, $event->units),
            $order->user,
            'cancel-request-received:'.$order->number.':'.now()->format('YmdHi'),
        );
    }

    /** reason transfer_expired: the transfer never came (transfer-cancelled); otherwise order-cancelled. */
    public function handleOrderCancelled(OrderCancelled $event): void
    {
        $order = $event->order;
        $transfer = $event->reason === 'transfer_expired';
        $template = $transfer ? 'transfer-cancelled' : 'order-cancelled';
        $mail = $transfer ? new TransferCancelled($order, $event->refund) : new OrderCancelledMail($order, $event->reason, $event->refund);

        $this->notifier->send($template, (string) $order->email, $mail, $order->user, $template.':'.$order->number);
    }

    public function handleInvoiceIssued(InvoiceIssued $event): void
    {
        $order = $event->order;

        $this->notifier->send('invoice-ready', (string) $order->email, new InvoiceReady($order, null, $event->pdfPath), $order->user, 'invoice-ready:'.$order->number);
    }
}
