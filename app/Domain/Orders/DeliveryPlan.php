<?php

namespace App\Domain\Orders;

use App\Models\Order;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * When a parcel leaves and arrives (docs/30-operations/30-payments-shipping.md):
 * orders placed on a weekday before shop.cutoff_hour leave the same day,
 * the rest the next weekday; each carrier then takes its transit days
 * (config payments.carriers; Sunday never, Saturday only where the carrier
 * delivers). The shipping step's choices, the gift's delivery day, the day
 * an order leaves (its confirmation, how long it can be cancelled or take
 * one more product, the panel) read from here.
 */
class DeliveryPlan
{
    public const PICKUP = 'pickup';

    private CarbonImmutable $now;

    /** @param  int|null  $cityId  the delivery province (plate code): its extra transit days are added */
    public function __construct(?CarbonInterface $now = null, private readonly ?int $cityId = null)
    {
        $this->now = CarbonImmutable::instance($now ?? now());
    }

    /** The extra transit days of a province (config payments.regions). */
    public static function extraDays(?int $cityId): int
    {
        if ($cityId === null) {
            return 0;
        }

        foreach ((array) config('payments.regions.extra_days', []) as $days => $cities) {
            if (in_array($cityId, (array) $cities, true)) {
                return (int) $days;
            }
        }

        return 0;
    }

    /** No carrier goes to the province now (Ayarlar › Kargo ve Ödeme › Teslimat Yapılmayan İller). */
    public static function isClosed(int|string|null $cityId): bool
    {
        return filled($cityId) && in_array((int) $cityId, array_map(intval(...), (array) config('shop.closed_cities', [])), true);
    }

    /** The day the parcel leaves the workshop. */
    public function dispatchDate(): CarbonImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', (string) config('shop.cutoff_hour', '14:00')) + [1 => 0]);
        $today = $this->now->startOfDay();

        if (! $today->isWeekend() && $this->now->lessThan($today->setTime($hour, $minute))) {
            return $today;
        }

        $day = $today->addDay();

        while ($day->isWeekend()) {
            $day = $day->addDay();
        }

        return $day;
    }

    /**
     * The day an order's parcel leaves the workshop: in time for the
     * delivery day the customer chose, else the first day it can.
     */
    public static function dispatchOf(Order $order): CarbonImmutable
    {
        $city = data_get($order->shipping_address, 'city_id');
        $plan = new self($order->paid_at ?? $order->placed_at ?? $order->created_at, filled($city) ? (int) $city : null);
        $chosen = $order->getAttribute('delivery_date');

        return $chosen === null
            ? $plan->dispatchDate()
            : $plan->dispatchFor(CarbonImmutable::parse($chosen), (string) ($order->getAttribute('shipping_method') ?? $order->carrier));
    }

    /**
     * When an order's parcel sent today arrives: on the day the customer
     * chose when that is still ahead, else in its carrier's window.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function arrivalOf(Order $order, string $carrier): array
    {
        $chosen = $order->getAttribute('delivery_date');
        $city = data_get($order->shipping_address, 'city_id');

        if ($chosen !== null && CarbonImmutable::parse($chosen)->isFuture()) {
            return [CarbonImmutable::parse($chosen), CarbonImmutable::parse($chosen)];
        }

        return (new self(cityId: filled($city) ? (int) $city : null))->window($carrier, CarbonImmutable::today());
    }

    /** The last working day a parcel can leave and still arrive by a day when the carrier takes its longest; never before it is ready. */
    public function dispatchFor(CarbonImmutable $delivery, string $carrier): CarbonImmutable
    {
        $first = $this->dispatchDate();

        for ($day = $delivery->startOfDay()->subDay(); $day->greaterThan($first); $day = $day->subDay()) {
            if (! $day->isWeekend() && $this->window($carrier, $day)[1]->lessThanOrEqualTo($delivery)) {
                return $day;
            }
        }

        return $first;
    }

    /**
     * The delivery window of a carrier (a pick-up point uses its carrier);
     * at a shop, the working day after the order leaves the workshop.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function window(string $carrier, ?CarbonImmutable $dispatch = null): array
    {
        if ($carrier === StorePickup::METHOD) {
            $ready = self::addDeliveryDays($dispatch ?? $this->dispatchDate(), 1, false);

            return [$ready, $ready];
        }

        $carrier = $carrier === self::PICKUP ? (string) config('payments.pickup.carrier', 'yurtici') : $carrier;
        $settings = (array) config('payments.carriers.'.$carrier, ['days' => [1, 2], 'saturday' => false]);
        [$from, $to] = array_map('intval', array_values((array) ($settings['days'] ?? [1, 2])) + [1 => 2]);
        $dispatch ??= $this->dispatchDate();
        $saturday = (bool) ($settings['saturday'] ?? false);

        $extra = self::extraDays($this->cityId);

        return [self::addDeliveryDays($dispatch, max(1, $from) + $extra, $saturday), self::addDeliveryDays($dispatch, max($from, $to, 1) + $extra, $saturday)];
    }

    /** The surcharge of a carrier's next-day service (kuruş, even when shipping is free). */
    public static function surcharge(?string $method): int
    {
        return $method === null ? 0 : (int) config('payments.carriers.'.$method.'.surcharge', 0);
    }

    /** @return array<string, string> code => label */
    public static function pickupPoints(): array
    {
        return array_map('strval', (array) config('payments.pickup.points', []));
    }

    /**
     * The carriers as <x-checkout.shipping :methods> lists them: the title,
     * the delivery window, the fee shown (data-fee).
     *
     * @return list<array{value: string, title: string, meta: string, fee: int}>
     */
    public function methods(int $shippingFee): array
    {
        $methods = [];
        $tomorrow = $this->now->startOfDay()->addDay();

        foreach (array_keys((array) config('payments.carriers')) as $code) {
            $name = config('shop.carriers.'.$code);

            if ($name === null) {
                continue;
            }

            [$from, $to] = $this->window($code);
            $meta = $from->isSameDay($to)
                ? ($from->isSameDay($tomorrow)
                    ? __('Yarın, :date:suffix teslim', ['date' => Format::date($from, 'day'), 'suffix' => Format::suffix(Format::date($from, 'day'))])
                    : __(':date:suffix teslim', ['date' => Format::date($from, 'day'), 'suffix' => Format::suffix(Format::date($from, 'day'))]))
                : __(':window arası teslim', ['window' => self::range($from, $to)]);

            $methods[] = ['value' => (string) $code, 'title' => __((string) $name), 'meta' => $meta, 'fee' => $shippingFee + self::surcharge($code)];
        }

        if (self::pickupPoints() !== []) {
            $methods[] = [
                'value' => self::PICKUP,
                'title' => __('Teslimat Noktası'),
                'meta' => trans_choice('Kargomat veya şube, :days gün bekler', (int) config('payments.pickup.hold_days', 7), ['days' => (int) config('payments.pickup.hold_days', 7)]),
                'fee' => $shippingFee,
            ];
        }

        if (StorePickup::options() !== []) {
            [$ready] = $this->window(StorePickup::METHOD);
            $date = Format::date($ready, 'day');

            $methods[] = [
                'value' => StorePickup::METHOD,
                'title' => __('Mağazadan Teslim'),
                'meta' => $ready->isSameDay($tomorrow)
                    ? __('Yarın, :date:suffix hazır', ['date' => $date, 'suffix' => Format::suffix($date)])
                    : __(':date:suffix hazır', ['date' => $date, 'suffix' => Format::suffix($date)]),
                'fee' => 0,
            ];
        }

        return $methods;
    }

    /**
     * The gift's delivery day (x-day-picker): the earliest, the next days
     * from the first possible delivery (Sunday shown, closed) and another
     * day up to the end of next month.
     *
     * @return list<array<string, mixed>>
     */
    public function days(?string $carrier = null): array
    {
        $carrier ??= (string) array_key_first((array) config('payments.carriers'));
        [$from, $to] = $this->window($carrier);
        $dispatch = $this->dispatchDate();
        $leaves = $dispatch->isSameDay($this->now) ? __('Bugün kargoda') : __(':date kargoda', ['date' => Format::date($dispatch, 'day')]);
        $window = $from->isSameDay($to) ? Format::date($from, 'day') : self::range($from, $to);

        $days = [[
            'value' => '',
            'label' => __('En Erken'),
            'icon' => 'truck',
            'tip' => __(':leaves; :window:suffix teslim.', ['leaves' => $leaves, 'window' => $window, 'suffix' => Format::suffix($window)]),
        ]];

        $day = $from;

        for ($i = 0; $i < (int) config('payments.delivery_days', 5); $i++) {
            $days[] = $day->isSunday()
                ? ['value' => $day->toDateString(), 'tip' => __('Pazar günü teslimat yok.'), 'closed' => true]
                : ['value' => $day->toDateString()];
            $day = $day->addDay();
        }

        $max = $this->dateMax();
        $days[] = [
            'value' => 'other',
            'label' => __('Başka Gün'),
            'icon' => 'calendar',
            'tip' => __(':date:suffix kadar istediğiniz gün.', ['date' => Format::date($max, 'day'), 'suffix' => Format::suffix(Format::date($max, 'day'), 'dative')]),
        ];

        return $days;
    }

    /** The first day "Başka Gün" offers: after the listed days. */
    public function dateMin(?string $carrier = null): CarbonImmutable
    {
        $carrier ??= (string) array_key_first((array) config('payments.carriers'));

        return $this->window($carrier)[0]->addDays((int) config('payments.delivery_days', 5));
    }

    /** The last day a gift can be timed: the end of next month. */
    public function dateMax(): CarbonImmutable
    {
        return $this->now->startOfDay()->addMonthNoOverflow()->endOfMonth()->startOfDay();
    }

    /**
     * The delivery day asked for, checked: "" (earliest) gives null; a
     * listed day or "other" with a date in range, never a Sunday.
     */
    public function chosenDate(?string $day, ?string $date, ?string $carrier = null): ?CarbonImmutable
    {
        if ($day === null || $day === '') {
            return null;
        }

        $value = $day === 'other' ? $date : $day;

        if ($value === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $chosen = CarbonImmutable::parse($value)->startOfDay();
        $carrier ??= (string) array_key_first((array) config('payments.carriers'));
        [$earliest] = $this->window($carrier);

        if ($chosen->isSunday() || $chosen->lessThan($earliest->startOfDay()) || $chosen->greaterThan($this->dateMax())) {
            return null;
        }

        return $chosen;
    }

    /** "18–19 Aralık", "31 Aralık–4 Ocak"; each language in its own form (Format::dayRange). */
    public static function range(CarbonInterface $from, CarbonInterface $to): string
    {
        return Format::dayRange($from, $to);
    }

    private static function addDeliveryDays(CarbonImmutable $from, int $days, bool $saturday): CarbonImmutable
    {
        $date = $from;

        while ($days > 0) {
            $date = $date->addDay();

            if ($date->isSunday() || ($date->isSaturday() && ! $saturday)) {
                continue;
            }

            $days--;
        }

        return $date;
    }
}
