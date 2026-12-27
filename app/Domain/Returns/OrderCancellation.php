<?php

namespace App\Domain\Returns;

use App\Domain\Orders\DeliveryPlan;
use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Tickets\Tickets;
use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Events\OrderCancellationRequested;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Localization\Locales;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Cancelling an order from the account (pages_account.order_cancel,
 * decision 0102). Until it is handed to the carrier the whole order, some
 * of its lines or some units of a line can be cancelled, free:
 *
 * - awaiting payment (nothing paid, nothing prepared): done at once by the
 *   orders' own transition, the whole order (OrderStatusTransitions::cancel:
 *   the stock, the coupon use, the gift card spend and the points come
 *   back, e-mail order-cancelled) or a part of it (cancelLines: the order
 *   gets its new total, e-mail order-updated);
 * - being prepared: the request goes to the workshop
 *   (OrderCancellationRequested, e-mail cancel-request-received), which
 *   stops the parcel and refunds the same day; the request, its lines and
 *   its reason are kept in the order's history for the team. One request
 *   at a time (Order::cancellationRequest).
 *
 * A shipped product cannot be cancelled; it is returned after delivery. An
 * event ticket can be cancelled until Tickets::CANCEL_HOURS before the
 * event, also once the order is closed; a gift card while nobody has spent
 * from it, and after its delivery only through customer service (gift card
 * terms § 8).
 */
class OrderCancellation
{
    public const CANCELLED = 'cancelled';

    public const UPDATED = 'updated';

    public const REQUESTED = 'requested';

    /** Reason codes of the cancel form. */
    public const REASONS = [
        'changed_mind' => 'Vazgeçtim',
        'wrong_item' => 'Yanlış Ürün Seçtim',
        'delivery_time' => 'Teslim Süresi Uzun',
        'better_price' => 'Başka Yerde Daha Uygun',
        'other' => 'Diğer',
    ];

    /** Hour the carrier collects the day's parcels (the last moment to cancel), when the shop does not say. */
    public const DEFAULT_PICKUP_HOUR = '16:00';

    public function __construct(private readonly OrderStatusTransitions $transitions) {}

    /**
     * Units the customer can cancel here, order_item_id => units; empty
     * when nothing of the order can be cancelled.
     *
     * @return array<int, int>
     */
    public function quantities(Order $order): array
    {
        $closed = in_array($order->status, [OrderStatus::Delivered, OrderStatus::PartiallyReturned], true);

        if (! $order->status->isOpen() && ! $closed) {
            return [];
        }

        $order->loadMissing('items.product');
        $items = $order->items->keyBy('id');

        return array_filter(
            $this->transitions->cancellableQuantities($order),
            fn (int $units, int $id): bool => match ($items->get($id)?->product?->type) {
                ProductType::EventTicket => ! $order->isPaid() || $this->isBeforeTicketDeadline($items->get($id)),
                ProductType::GiftCard => ! $closed,
                default => true,
            },
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * Why a line, or some of its units, cannot be cancelled here; null when
     * all that is left of it can.
     *
     * @param  int  $open  the line's units that can be cancelled (quantities)
     */
    public function note(OrderItem $item, int $open): ?string
    {
        $left = $item->quantity - $item->returned_quantity;
        $type = $item->product?->type;

        return match (true) {
            $left <= 0 => __('Bu ürün siparişten çıkarıldı.'),
            $open >= $left => null,
            $type === ProductType::GiftCard => __('Harcama yapılan hediye kartı iptal edilemez.'),
            $type === ProductType::EventTicket && ! $this->isBeforeTicketDeadline($item) => trans_choice('{1} Etkinliğe :hours saatten az kaldığı için bilet iptal edilemez.|[0,*] Etkinliğe :hours saatten az kaldığı için bilet iptal edilemez.', Tickets::CANCEL_HOURS, ['hours' => Tickets::CANCEL_HOURS]),
            $type === ProductType::EventTicket => __('Girişte kullanılan bilet iptal edilemez.'),
            default => __('Kargoya verilen siparişler iptal edilemez; teslimden sonra ücretsiz iade edilir.'),
        };
    }

    /**
     * @param  array<int, int|null>  $asked  order_item_id => units (null: all of the line that can be cancelled)
     * @return self::CANCELLED|self::UPDATED|self::REQUESTED
     *
     * @throws ValidationException
     */
    public function cancel(Order $order, array $asked, ?string $reason = null): string
    {
        $open = $this->quantities($order);

        $this->ensure($open !== [], __('Kargoya verilen siparişler iptal edilemez; teslimden sonra ücretsiz iade edilir.'));
        $this->ensure($order->cancellationRequest() === null, __('Bu sipariş için iptal talebiniz atölyede; sonucu aynı gün e-postayla yazacağız.'));
        $this->ensure($asked !== [], __('İptal etmek istediğiniz en az bir ürünü seçin.'));

        $units = [];

        foreach ($asked as $id => $count) {
            $count ??= $open[$id] ?? 0;
            $this->ensure($count > 0 && $count <= ($open[$id] ?? 0), __('Seçtiğiniz ürünlerden biri iptal edilemiyor. Seçiminizi kontrol edin.'));
            $units[$id] = $count;
        }

        $whole = $order->status->isOpen()
            && array_sum($units) === (int) $order->items->sum(fn (OrderItem $item): int => $item->quantity - $item->returned_quantity);

        if ($order->status !== OrderStatus::PendingPayment) {
            $this->request($order, $units, $whole, $reason);

            return self::REQUESTED;
        }

        $this->cancelNow($order, $whole ? [] : $units, $reason);

        return $whole ? self::CANCELLED : self::UPDATED;
    }

    /**
     * The last moment to cancel, as the shop expects it: the courier's hour
     * on the day the order leaves (DeliveryPlan::dispatchOf); once that is
     * over and the parcel is still here, on the next working day.
     */
    public static function pickupTime(Order $order): CarbonImmutable
    {
        $hour = (string) config('shop.pickup_hour', self::DEFAULT_PICKUP_HOUR);
        $day = DeliveryPlan::dispatchOf($order)->max(CarbonImmutable::today());

        while ($day->isWeekend() || $day->setTimeFromTimeString($hour)->isPast()) {
            $day = $day->addDay();
        }

        return $day->setTimeFromTimeString($hour);
    }

    /** A paid ticket can be given back until some hours before the event (the ticket and its e-mail say so). */
    private function isBeforeTicketDeadline(OrderItem $item): bool
    {
        $starts = $item->product?->eventStartsAt();

        return $starts === null || now()->addHours(Tickets::CANCEL_HOURS)->lessThanOrEqualTo($starts);
    }

    /**
     * An order nothing was paid for yet, at once, through the orders' own
     * transitions.
     *
     * @param  array<int, int>  $units  order_item_id => units; empty for the whole order
     */
    private function cancelNow(Order $order, array $units, ?string $reason): void
    {
        $note = $this->reasonText($reason, 'tr') ?? __(OrderStatusTransitions::CANCEL_REASONS['customer'], [], 'tr');

        $this->ensure(
            $units === [] || $this->transitions->canCancelLines($order),
            __('Kart ödemesi süren siparişten ürün çıkarılamaz. Ödemeyi tamamlayın ya da siparişin tamamını iptal edin.'),
        );

        try {
            $units === []
                ? $this->transitions->cancel($order, 'customer', $note, $order->user)
                : $this->transitions->cancelLines($order, $units, $note, $order->user);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['items' => $exception->getMessage()]);
        }
    }

    /** @param  array<int, int>  $units  order_item_id => units */
    private function request(Order $order, array $units, bool $whole, ?string $reason): void
    {
        $asked = $whole ? [] : $units;
        $note = [];

        foreach (Locales::known() as $locale) {
            $note[$locale] = $this->requestText($order, $asked, $reason, $locale) ?? __('Siparişin tamamı', [], $locale);
        }

        $order->events()->create([
            'status' => 'cancellation_requested',
            'note' => $note,
            'request' => ['units' => $asked, 'reason' => $reason],
            'is_estimate' => false,
            'notify_customer' => true,
            'user_id' => $order->user_id,
            'happened_at' => now(),
        ]);

        OrderCancellationRequested::dispatch($order, $this->requestText($order, $asked, $reason, 'tr'), $asked);
    }

    /**
     * “Beyaz Ada Çayı × 1 · Vazgeçtim”: the part asked for (none: the whole order) and the reason.
     *
     * @param  array<int, int>  $units  order_item_id => units
     */
    private function requestText(Order $order, array $units, ?string $reason, string $locale): ?string
    {
        $lines = $order->items
            ->filter(fn (OrderItem $item): bool => isset($units[(int) $item->getKey()]))
            ->map(fn (OrderItem $item): string => $item->translate('name', $locale).' × '.$units[(int) $item->getKey()])
            ->implode(', ');

        $parts = Collection::make([$lines, $this->reasonText($reason, $locale)])->filter(fn (?string $part): bool => filled($part));

        return $parts->isEmpty() ? null : $parts->implode(' · ');
    }

    private function reasonText(?string $reason, string $locale): ?string
    {
        return isset(self::REASONS[(string) $reason]) ? __(self::REASONS[$reason], [], $locale) : null;
    }

    /** @throws ValidationException */
    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['items' => $message]);
        }
    }
}
