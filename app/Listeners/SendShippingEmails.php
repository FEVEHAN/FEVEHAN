<?php

namespace App\Listeners;

use App\Domain\Notifications\Automations\RefillReminders;
use App\Domain\Notifications\Notifier;
use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Orders\OrderStatusTransitions;
use App\Events\DeliveryFailed;
use App\Events\OrderDelivered;
use App\Events\OrderReadyForPickup;
use App\Events\OrderShipped;
use App\Events\OutForDelivery;
use App\Events\ShipmentDelayed;
use App\Mail\DeliveryFailed as DeliveryFailedMail;
use App\Mail\GiftOrderShipped;
use App\Mail\OutForDelivery as OutForDeliveryMail;
use App\Mail\PartialShipment;
use App\Mail\Shipped;
use App\Mail\ShippingDelayed;
use App\Mail\StorePickupReady;
use App\Models\Order;
use App\Support\Localization\Locales;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * The parcel's e-mails (75-emails.md › Kargo): shipped (all, or a part),
 * the gift recipient's priceless notice, delays, the delivery day, a
 * failed delivery. Delivery itself starts the timed automations: the
 * review request and the first-burn tip come from their scans
 * (automations:review-requests, automations:first-burn-care), the
 * refill reminders are set here.
 */
#[DeleteWhenMissingModels]
class SendShippingEmails implements ShouldQueueAfterCommit
{
    public function __construct(
        private Notifier $notifier,
        private RefillReminders $refills,
        private OrderStatusTransitions $transitions,
    ) {}

    /**
     * A parcel with lines still to come is a partial shipment; the parcel
     * that completes the order (or carries all of it) is "shipped".
     */
    public function handleOrderShipped(OrderShipped $event): void
    {
        $order = $event->order;
        $shipment = $event->shipment;
        $parcel = $shipment?->id ?? 'all';
        $itemsLeft = $event->partial && $shipment !== null && $this->transitions->unshippedQuantities($order) !== [];

        if ($itemsLeft) {
            $shippedItemIds = array_values(array_map(fn (array $line): int => (int) $line['order_item_id'], $shipment->parcel_items));

            $this->notifier->send('partial-shipment', (string) $order->email, new PartialShipment($order, $shipment, $shippedItemIds), $order->user, 'partial-shipment:'.$order->number.':'.$parcel);
        } else {
            $this->notifier->send('shipped', (string) $order->email, new Shipped($order, $shipment), $order->user, 'shipped:'.$order->number.':'.$parcel);
        }

        $this->push($order, 'shipped', fn (): array => [__('Siparişiniz yolda'), collect([
            $shipment?->carrier_name,
            $order->eta instanceof CarbonInterface ? __('tahmini teslim :date', ['date' => date_text($order->eta, 'day')]) : $order->number,
        ])->filter()->implode(', ').'.'], 'shipped-push:'.$order->number.':'.$parcel);

        if (filled($order->gift_receipt_email)) {
            $this->notifier->send('gift-order-shipped', (string) $order->gift_receipt_email, new GiftOrderShipped($order, (string) $order->gift_receipt_email, $shipment), null, 'gift-order-shipped:'.$order->number);
        }
    }

    /** Mağazadan Teslim: the shop, its hours and the code to show there. */
    public function handleOrderReadyForPickup(OrderReadyForPickup $event): void
    {
        $order = $event->order;

        $this->notifier->send('store-pickup-ready', (string) $order->email, new StorePickupReady($order, $event->shipment), $order->user, 'store-pickup-ready:'.$order->number);

        $this->push($order, 'shipped', fn (): array => [__('Siparişiniz mağazada hazır'), __(':shop sizi bekliyor; teslim kodunuz :code.', [
            'shop' => $order->pickupShop()['name'] ?? __('Mağaza'),
            'code' => $event->shipment->tracking_number,
        ])], 'store-pickup-ready-push:'.$order->number);
    }

    public function handleShipmentDelayed(ShipmentDelayed $event): void
    {
        $order = $event->order;

        $this->notifier->send(
            'shipping-delayed',
            (string) $order->email,
            new ShippingDelayed($order, $event->expectedAt, $event->expectedUntil),
            $order->user,
            'shipping-delayed:'.$order->number.':'.($event->expectedAt?->format('Y-m-d') ?? now()->format('Y-m-d')),
        );
    }

    public function handleOutForDelivery(OutForDelivery $event): void
    {
        $order = $event->order;

        $this->notifier->send('out-for-delivery', (string) $order->email, new OutForDeliveryMail($order, $event->windowFrom, $event->windowTo), $order->user, 'out-for-delivery:'.$order->number.':'.now()->format('Y-m-d'));

        $this->push($order, 'out-for-delivery', fn (): array => [__('Siparişiniz bugün kapınızda'), $event->windowFrom !== null && $event->windowTo !== null
            ? __(':from–:to arası teslim edilecek.', ['from' => time_text($event->windowFrom), 'to' => time_text($event->windowTo)])
            : __(':number dağıtıma çıktı.', ['number' => $order->number])], 'out-for-delivery-push:'.$order->number.':'.now()->format('Y-m-d'));
    }

    public function handleDeliveryFailed(DeliveryFailed $event): void
    {
        $order = $event->order;

        $this->notifier->send('delivery-failed', (string) $order->email, new DeliveryFailedMail($order, $event->branch, $event->branchAddress, $event->pickupBy), $order->user, 'delivery-failed:'.$order->number.':'.now()->format('Y-m-d'));

        $this->push($order, 'delivery-failed', fn (): array => [__('Paketiniz teslim edilemedi'), filled($event->branch)
            ? __(':branch şubesinden alabilirsiniz.', ['branch' => preg_replace('/\s+[Şş]ubesi$/u', '', (string) $event->branch)])
            : __('Ne yapabileceğinizi sipariş sayfasında görün.')], 'delivery-failed-push:'.$order->number.':'.now()->format('Y-m-d'));
    }

    public function handleOrderDelivered(OrderDelivered $event): void
    {
        $this->refills->scheduleFor($event->order);
    }

    /**
     * The same news on the customer's browsers, beside the e-mail (the
     * e-mail is the order's record).
     *
     * @param  Closure(): array{0: string, 1: string}  $text  title and body
     */
    private function push(Order $order, string $template, Closure $text, string $eventKey): void
    {
        if ($order->user === null) {
            return;
        }

        $locale = $order->locale ?: ($order->user->locale ?? (string) config('app.locale'));

        $this->notifier->push($template, $order->user, Locales::in($locale, function () use ($text, $order, $locale): PushMessage {
            [$title, $body] = $text();

            return new PushMessage($title, $body, route('order-detail', $order), 'order-'.$order->number, $locale);
        }), $eventKey);
    }
}
