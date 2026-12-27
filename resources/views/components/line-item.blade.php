{{-- ui.line_item: a cart line (picture, name, variant, price; quantity, “Favorilere Taşı” and “Kaldır”). It works without Livewire: the quantity is items[{line}][quantity] and the two buttons submit the cart form (name="move_to_wishlist" / "remove", value the line's key) to POST route('cart.update'). With controls the line carries its unit price and the code's share (data-cart-line, data-unit-price, data-discount-rate, TL) so the static cart recounts as the quantity changes (js/fields.js, form[data-cart]). compact: the summary kind (quantity badge, name without a link). notice slot: the line's own message; without it the line says when the stock is down to what it holds and when the price fell while it waited. removed: the product's name once the line is taken out (sg_commerce › Kaldırılan Satır): “… sepetten çıkarıldı.” and “Geri Al” (name="restore", value restore, the cart form) stay until the page is left; with no line and no name the <li> stays empty and hidden. livewire: "line" inside <livewire:cart.line-item> (wire:model on the quantity, wire:click on “Kaldır” and “Geri Al”), "drawer" inside <livewire:cart.drawer> (actions with the line's id). Other attributes (wire:key, wire:loading.attr="aria-busy") go to the <li>. The <li> is always the first tag (a Livewire component's root). --}}
@props([
    'line' => null,
    'controls' => true,
    'compact' => false,
    'gift' => null,
    'stock' => null,
    'discountRate' => 0,
    'heading' => 'h3',
    'livewire' => null,
    'removed' => null,
    'restore' => null,
])
@php
    $state = filled($removed) ? 'removed' : ($line === null ? 'gone' : 'line');
    $controls = $controls && ! $compact && $state === 'line';
    $hidden = '<span class="visually-hidden">';
    $lineData = '';
    if ($state === 'line') {
        $gift ??= $line->giftWrap;
        $stock ??= $line->stock;
        $key = $line->key();
        $max = $stock === null ? max(10, $line->quantity) : max(1, min(max(10, $line->quantity), (int) $stock));
        $atLimit = $controls && $stock !== null && $stock < 10 && $line->quantity >= $stock;
        $compare = $compact ? null : $line->compareTotal();
        $rate = (float) $discountRate;
        $wireQuantity = match ($livewire) {
            'line' => ['wire:model.live.debounce.400ms' => 'quantity'],
            'drawer' => ['wire:change' => "setQuantity({$line->id}, \$event.target.value)"],
            default => [],
        };
        $wireRemove = match ($livewire) {
            'line' => ['wire:click.prevent' => 'remove'],
            'drawer' => ['wire:click.prevent' => "remove({$line->id})"],
            default => [],
        };
        $titleTag = $compact ? 'p' : $heading;
        /* data-cart-line data-unit-price="1250.00" data-discount-rate="0.15": what js/fields.js recounts from. */
        if ($controls) {
            $lineData = new \Illuminate\Support\HtmlString(' data-cart-line data-unit-price="'.number_format($line->unitPrice / 100, 2, '.', '').'"'
                .($rate > 0 ? ' data-discount-rate="'.rtrim(rtrim(number_format($rate, 4, '.', ''), '0'), '.').'"' : '')
                .(config('shop.ga4') ? ' data-ga-item="'.e(json_encode(\App\Domain\Analytics\Ga4::line($line, false), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)).'"' : ''));
        }
    }
    $restore ??= $line?->key();
    $wireRestore = $livewire === 'line' ? ['wire:click.prevent' => 'restore'] : [];
    $rootClass = ['line-item', 'line-item--removed' => $state === 'removed'];
    $rest = $attributes->except('class');
@endphp
<li {{ $attributes->only('class')->class($rootClass) }}{{ $lineData }}{{ $state === 'gone' ? ' hidden' : '' }}{{ $rest->isNotEmpty() ? ' ' : '' }}{{ $rest }}>@if ($state === 'removed')<p>{{ __(':name sepetten çıkarıldı.', ['name' => $removed]) }}</p><x-button variant="tertiary" size="sm" type="submit" name="restore" :value="$restore" :id="'restore-'.$restore" formnovalidate {{ $attributes->only([])->merge($wireRestore) }}>{{ __('Geri Al') }}</x-button>@elseif ($state === 'line')<div class="line-item__media"><x-media :image="$line->image" :shape="$line->shape" :tone="$line->tone" place="thumb-80" alt="" />@if ($compact)<span class="badge badge--count line-item__qty-badge" aria-hidden="true">{{ $line->quantity }}</span>@endif</div><div class="line-item__body"><div class="line-item__top"><div class="stack stack--xs"><{{ $titleTag }} class="line-item__title">@if (! $compact && filled($line->url))<a href="{{ $line->url }}">{{ $line->name }}</a>@else{{ $line->name }}@endif</{{ $titleTag }}><span class="line-item__meta">{{ $line->variantLabel }}@if ($compact) · {{ __(':count adet', ['count' => $line->quantity]) }}@endif</span>@if ($gift)<span class="line-item__meta"><x-icon name="gift" class="icon--inline" /> {{ __('Hediye paketi') }}</span>@endif</div><div class="line-item__price"><span class="line-item__price-current"{{ $controls ? ' data-line-total' : '' }}>{{ money($line->total()) }}</span>@if ($compare !== null)<s class="price__compare">{{ tagged(__('<0>Önceki fiyat </0>:amount', ['amount' => money($compare)]), [$hidden]) }}</s>@endif
@if ($controls && money_approx($line->total()) !== null)<span class="line-item__price-unit" data-line-approx>{{ money_approx($line->total()) }}</span>@endif
@if ($controls)<span class="line-item__price-unit"{{ $line->quantity <= 1 ? ' data-line-unit hidden' : ' data-line-unit' }}>{{ $line->quantity }} × {{ money($line->unitPrice) }}</span>@elseif ($line->quantity > 1)<span class="line-item__price-unit">{{ $line->quantity }} × {{ money($line->unitPrice) }}</span>@endif</div></div></div>@if ($controls)<div class="line-item__actions"><x-quantity :name="'items['.$key.'][quantity]'" :value="$line->quantity" :min="1" :max="$max" size="sm" :label="__(':name adedi', ['name' => $line->name])" {{ $attributes->only([])->merge($wireQuantity) }} /><div class="line-item__links"><x-button variant="tertiary" size="sm" type="submit" name="move_to_wishlist" :value="$key" formnovalidate>{{ tagged(__('Favorilere Taşı<0>: :name</0>', ['name' => $line->name]), [$hidden]) }}</x-button><x-button variant="tertiary" size="sm" type="submit" name="remove" :value="$key" formnovalidate {{ $attributes->only([])->merge($wireRemove) }}>{{ tagged(__('Kaldır<0>: :name</0>', ['name' => $line->name]), [$hidden]) }}</x-button></div></div>@endif
@if (isset($notice) && $notice->isNotEmpty())<div class="line-item__notice">{{ $notice }}</div>@elseif ($atLimit || ($controls && $line->priceDropped()))<div class="line-item__notice">@if ($controls && $line->priceDropped())<x-alert kind="success">{{ __('Fiyatı siz sepetteyken :old’den :new’ye düştü; yeni fiyat geçerli.', ['old' => money($line->addedPrice), 'new' => money($line->unitPrice)]) }}</x-alert>@endif
@if ($atLimit)<x-alert kind="warning">{{ __('Stokta son :count adet kaldı; daha fazla eklenemiyor.', ['count' => $stock]) }}</x-alert>@endif</div>@endif
@endif</li>
