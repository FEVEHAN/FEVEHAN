<?php

namespace App\Domain\Returns;

use App\Domain\Orders\OrderStatusTransitions;
use App\Enums\OrderStatus;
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
 * decision 0102). Until it is handed to the carrier the whole order or
 * some of its lines can be cancelled, free:
 *
 * - awaiting payment (nothing paid, nothing prepared), the whole order:
 *   cancelled at once by the orders' own transition
 *   (OrderStatusTransitions::cancel): the stock, the coupon use, the gift
 *   card spend and the points come back (50-loyalty.md § 5) and
 *   OrderCancelled (reason customer) goes out (e-mail order-cancelled);
 * - being prepared, or a part of the order: the request goes to the
 *   workshop (OrderCancellationRequested, e-mail cancel-request-received),
 *   which stops the parcel and refunds the card the same day; the request
 *   and its lines are kept in the order's history for the team.
 *
 * A shipped order cannot be cancelled; it is returned after delivery.
 */
class OrderCancellation
{
    public const CANCELLED = 'cancelled';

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
     * @param  list<int|string>  $itemIds
     * @return self::CANCELLED|self::REQUESTED
     *
     * @throws ValidationException
     */
    public function cancel(Order $order, array $itemIds, ?string $reason = null): string
    {
        $order->loadMissing('items');

        if (! $order->status->isOpen()) {
            throw ValidationException::withMessages(['items' => __('Kargoya verilen siparişler iptal edilemez; teslimden sonra ücretsiz iade edilir.')]);
        }

        $ids = array_map('intval', $itemIds);
        $lines = $order->items->filter(fn (OrderItem $item): bool => in_array((int) $item->getKey(), $ids, true))->values();

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['items' => __('İptal etmek istediğiniz en az bir ürünü seçin.')]);
        }

        $whole = $lines->count() === $order->items->count();

        if ($whole && $order->status === OrderStatus::PendingPayment) {
            $this->cancelNow($order, $reason);

            return self::CANCELLED;
        }

        $this->request($order, $lines, $whole, $reason);

        return self::REQUESTED;
    }

    /** The last moment to cancel today (or tomorrow once the carrier has been): “bugün 16:00”. */
    public static function pickupTime(): CarbonImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', (string) config('shop.pickup_hour', self::DEFAULT_PICKUP_HOUR)) + [1 => 0]);
        $today = now()->toImmutable()->setTime($hour, $minute);

        return now()->lessThan($today) ? $today : $today->addDay();
    }

    /**
     * The whole order, at once, through the orders' own transition: the
     * stock, the coupon use, the gift card spend and the points come back
     * (OrderReservations::release, LoyaltyService::refund), a payment is
     * refunded, the history gets its line and OrderCancelled (customer)
     * goes out.
     */
    private function cancelNow(Order $order, ?string $reason): void
    {
        try {
            $this->transitions->cancel(
                $order,
                'customer',
                $this->reasonText($reason, 'tr', null) ?? __(OrderStatusTransitions::CANCEL_REASONS['customer'], [], 'tr'),
                $order->user,
            );
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['items' => $exception->getMessage()]);
        }
    }

    /** @param  Collection<int, OrderItem>  $lines */
    private function request(Order $order, Collection $lines, bool $whole, ?string $reason): void
    {
        $order->events()->create([
            'status' => 'cancellation_requested',
            'note' => $this->note($whole ? $order->items : $lines, $reason, $whole),
            'is_estimate' => false,
            'notify_customer' => false,
            'user_id' => $order->user_id,
            'happened_at' => now(),
        ]);

        OrderCancellationRequested::dispatch(
            $order,
            $this->reasonText($reason, 'tr', $whole ? null : $lines),
            $whole ? [] : $lines->map(fn (OrderItem $item): int => (int) $item->getKey())->values()->all(),
        );
    }

    /**
     * The history line for the team, in both languages: the lines and the reason.
     *
     * @param  Collection<int, OrderItem>  $lines
     * @return array<string, string>
     */
    private function note(Collection $lines, ?string $reason, bool $whole = true): array
    {
        $note = [];

        foreach (Locales::known() as $locale) {
            $note[$locale] = $this->reasonText($reason, $locale, $whole ? null : $lines) ?? __('Siparişin tamamı', [], $locale);
        }

        return $note;
    }

    /**
     * “Beyaz Ada Çayı × 1 · Vazgeçtim”: the part asked for (null: the whole order) and the reason.
     *
     * @param  Collection<int, OrderItem>|null  $lines
     */
    private function reasonText(?string $reason, string $locale, ?Collection $lines): ?string
    {
        $parts = [];

        if ($lines !== null) {
            $parts[] = $lines->map(fn (OrderItem $item): string => $item->translate('name', $locale).' × '.$item->quantity)->implode(', ');
        }

        if ($reason !== null && isset(self::REASONS[$reason])) {
            $parts[] = __(self::REASONS[$reason], [], $locale);
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }
}
