{{--
    An order in the list (pages_account.order_card): number (link to the
    order), date, units and total, the state as a tag; while on its way the
    four-step bar with the delivery estimate; the product pictures; the
    return line (open: the last day; closed: when and why, with a link to
    write to us); the one thing to do next: cancel (being prepared), track
    (shipped), pay (awaiting payment), start a return (delivered, window
    open) or buy again (POST order-reorder).
    An order with nothing to ship (gift cards, tickets) has no step bar.
    order: Order (number, status, placed_at, grand_total, payment_method,
    transfer_due_at, delivered_at, items with quantity and product; an
    optional eta: a date or a ready range such as "17–18 Aralık").
    Eager load items.product.images and returns.items. heading: h2 | h3.
--}}@props([
    'order',
    'heading' => 'h2',
])
@php
    $heading = in_array($heading, ['h2', 'h3'], true) ? $heading : 'h2';
    $status = $order->status instanceof \App\Enums\OrderStatus ? $order->status : \App\Enums\OrderStatus::from((string) ($order->status instanceof \BackedEnum ? $order->status->value : $order->status));
    $items = collect($order->items);
    $units = (int) $items->sum('quantity');
    $href = route('order-detail', $order);
    $stage = $order instanceof \App\Models\Order && $order->isDigitalOnly() ? null : match ($status) {
        \App\Enums\OrderStatus::PendingPayment => 0,
        \App\Enums\OrderStatus::Processing => 1,
        \App\Enums\OrderStatus::Shipped => 2,
        default => null,
    };
    $eta = $order instanceof \App\Models\Order && $order->estimatePassed() ? null : data_get($order, 'eta');
    $collect = $order instanceof \App\Models\Order && $order->isStorePickup();
    $progressLine = match (true) {
        $collect && $status === \App\Enums\OrderStatus::Shipped => __('Teslim kodunuz: :code', ['code' => $order->tracking_number]),
        $collect && $status === \App\Enums\OrderStatus::Processing => __('Hazır olunca haber vereceğiz'),
        $status === \App\Enums\OrderStatus::PendingPayment => __('Ödeme bekleniyor'),
        $eta instanceof \DateTimeInterface => __('Tahmini teslim :date', ['date' => date_text($eta, 'day')]),
        filled($eta) => __('Tahmini teslim :date', ['date' => $eta]),
        default => null,
    };
    $turkish = app()->getLocale() === 'tr';
    $locative = ['’ta', '’ta', '’ta', '’da', '’ta', '’da', '’da', '’ta', '’de', '’de', '’da', '’ta'];
    $returnDays = (int) config('shop.return_days');
    $deadline = $status === \App\Enums\OrderStatus::Delivered && $order->delivered_at
        ? \Carbon\CarbonImmutable::parse($order->delivered_at)->addDays($returnDays)->endOfDay()
        : null;
    $returnOpen = $deadline !== null && now()->lessThanOrEqualTo($deadline);

    /* Only while something of the order can still come back: not a gift card or a ticket, not what is in a return already. */
    if ($order instanceof \App\Models\Order) {
        $window = new \App\Domain\Returns\ReturnWindow($order);
        $deadline = $window->returnableLines() === [] ? null : $window->deadline();
        $returnOpen = $window->isOpen();
    }

    $total = $order instanceof \App\Models\Order ? \App\Domain\Orders\OrderSummary::total($order) : money((int) $order->grand_total);
    $note = null;

    if ($status === \App\Enums\OrderStatus::PendingPayment && $order->transfer_due_at) {
        $due = \Carbon\CarbonImmutable::parse($order->transfer_due_at);
        $note = ['icon' => 'clock', 'text' => $due->isToday()
            ? __('Son ödeme bugün :time.', ['time' => time_text($due)])
            : __('Son ödeme :date, :time.', ['date' => date_text($due, 'day'), 'time' => time_text($due)])];
    } elseif ($returnOpen) {
        $note = ['icon' => 'return', 'text' => __('İade için son gün :date.', ['date' => date_text($deadline, 'day')])];
    } elseif ($deadline !== null) {
        $contact = route('contact', ['topic' => 'order', 'order_number' => strtolower((string) $order->number)]);
        $note = ['icon' => 'info', 'text' => tagged(trans_choice('{1} İade süresi :date doldu (teslimden sonra :days gün). Üründe bir sorun varsa <0>bize yazın</0>.|[0,*] İade süresi :date doldu (teslimden sonra :days gün). Üründe bir sorun varsa <0>bize yazın</0>.', (int) $returnDays, [
            'date' => date_text($deadline, 'day').($turkish ? $locative[$deadline->month - 1] : ''),
            'days' => $returnDays,
        ]), ['<a href="'.e($contact).'">'])];
    }
@endphp
<article {{ $attributes->class(['order-card']) }}><div class="order-card__header"><div><{{ $heading }} class="order-card__number title-sm"><a href="{{ $href }}">{{ $order->number }}</a></{{ $heading }}><p class="order-card__meta">{{ trans_choice('{1} :date · :count ürün · :total|[0,*] :date · :count ürün · :total', $units, ['date' => date_text($order->placed_at), 'count' => $units, 'total' => $total]) }}</p></div><x-badge :variant="$status->badgeVariant()">{{ $order->status_label ?? $status->label() }}</x-badge></div>@if ($stage !== null)<div class="order-card__progress"><x-order-track :stage="$stage" />@if ($progressLine)<p class="order-card__status">{{ $progressLine }}</p>@endif</div>@endif<ul class="thumb-row" role="list">@foreach ($items as $item)@php
    $product = data_get($item, 'product');
    $images = data_get($product, 'images');
@endphp<li><x-media :image="$images instanceof \Illuminate\Support\Collection ? $images->first() : null" :shape="data_get($product, 'shape')" :tone="data_get($product, 'tone')" ratio="1x1" place="thumb-56" alt="" /></li>@endforeach</ul>@if ($note)<p class="order-card__note"><x-icon :name="$note['icon']" size="sm" /><span>{{ $note['text'] }}</span></p>@endif<div class="order-card__footer"><a class="text-link text-sm" href="{{ $href }}">{{ __('Sipariş Detayı') }}</a>@if ($status === \App\Enums\OrderStatus::Processing)<x-button size="sm" :href="route('order-cancel', $order)">{{ __('Siparişi İptal Et') }}</x-button>@elseif ($status === \App\Enums\OrderStatus::Shipped)@if ($collect)<x-button size="sm" icon-start="bag" :href="$href">{{ __('Teslim Bilgileri') }}</x-button>@else<x-button size="sm" icon-start="truck" :href="$href">{{ __('Kargoyu Takip Et') }}</x-button>@endif@elseif ($status === \App\Enums\OrderStatus::PendingPayment)<x-button variant="primary" size="sm" :href="route('order-pay', $order)">{{ __('Ödemeyi Tamamla') }}</x-button>@elseif ($returnOpen)<x-button size="sm" icon-start="return" :href="route('return-request', $order)">{{ __('İade Başlat') }}</x-button>@else<form action="{{ route('order-reorder', $order) }}" method="post">@csrf
<x-button size="sm" type="submit" icon-start="refresh">{{ __('Tekrar Satın Al') }}</x-button></form>@endif</div></article>
