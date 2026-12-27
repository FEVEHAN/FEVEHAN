@props([
    'product',
    'variant' => null,
    'sizes' => null,
    'season' => null,
    'notice' => null,
    'alternatives' => [],
    'maxQuantity' => 10,
    'sticky' => true,
    'now' => null,
    'inWishlist' => false,
    'summary' => null,
    'inStock' => false,
    'corporate' => null,
])
@php
    /*
     * Buy box (35-component-api.md › Buy Box; pages_shop.py › product):
     * the product's name (h1) and score, the price, then, for a product on
     * sale, the form (#buy-form, data-add-to-cart): the size (x-options,
     * #size-choice: the card's "Boyut Seç" lands here; sizes: the size
     * guide under it), subscribe or buy once (is_subscribable), the stock
     * line, the extras (`extras` slot: label and gift wrap), quantity,
     * favourite (formaction), add to cart, "Gelince Haber Ver" for a sold
     * out size (shown by [data-variant-out]) and the delivery promise;
     * then the links. The `scents` slot (the scents, x-variant-links)
     * comes before the form. On a phone the sticky bar (dock) repeats the
     * button once it leaves the view (data-buy-box, data-sticky-buy).
     * A product that cannot be bought (sold out, upcoming, discontinued)
     * shows why, the stock alert form (#stok-bildirimi; the size radios
     * belong to it) or, discontinued, the closest products (alternatives).
     * A sold-out size of a product on sale (only a product in sizes has
     * the link): "Gelince Haber Ver" opens the shell's dialog, which takes
     * the size from this form; a page drawn
     * with such a size also carries the form for visitors without
     * JavaScript (noscript#stok-bildirimi).
     * variant: the chosen size (default ?size=, then the default one).
     * notice: the alert's sentence for a sold-out or discontinued product.
     * season and now: the delivery promise's (product/delivery-promise).
     * in-wishlist: the heart is pressed (the visitor's favourite).
     * summary: the short text under the name (product-header__summary),
     * the record's sanitised HtmlString or a plain string;
     * in-stock: say "Stokta" when the stock is not low (a gift set).
     * corporate: the price list by quantity (?view=b2b, decision 0115;
     * App\Domain\Product\CorporatePricing): ['company', 'min', 'max',
     * 'retail', 'tiers' => [['min', 'max', 'discount', 'unit'], …]], unit
     * prices kuruş VAT excluded; the form posts the quantity, the page
     * rewrites the unit and the total as it changes (data-price-tiers,
     * data-tier-unit, data-tier-total).
     * Slots: offer (an alert between the price and the form: the set's
     * code), scents, extras, after (under the links: the set's contents).
     */
    $availability = $product->availability instanceof \BackedEnum ? $product->availability->value : (string) ($product->availability ?? 'available');
    $variants = collect($product->variants ?? [])->sortBy(fn ($item) => $item->sort ?? 0)->values();
    $variant ??= $variants->first(fn ($item) => filled(request('size')) && ($item->size_code ?? $item->sku ?? null) === request('size'))
        ?? $variants->first(fn ($item) => (bool) ($item->is_default ?? false))
        ?? $variants->first(fn ($item) => ! ($item->is_sold_out ?? false))
        ?? $variants->first();
    $soldOut = (bool) $product->is_sold_out;
    $state = match (true) {
        $availability === 'discontinued' => 'discontinued',
        $availability === 'upcoming' => 'upcoming',
        $soldOut => 'sold_out',
        $availability === 'preorder' => 'preorder',
        (bool) ($product->is_subscribable ?? false) => 'subscription',
        default => 'available',
    };
    $waiting = in_array($state, ['sold_out', 'upcoming', 'discontinued'], true);
    $corporate = ! $waiting && is_array($corporate) && ! empty($corporate['tiers']) ? $corporate : null;
    $state = $corporate ? 'b2b' : $state;
    $single = $variants->count() <= 1 || $corporate !== null;
    $price = (int) ($variant->price ?? $product->price);
    $compare = $variant ? ($variant->compare_at_price ?? null) : $product->compare_at_price;
    $variantOut = ! $waiting && (bool) ($variant->is_sold_out ?? false);
    $availableAt = $product->available_at ? \Illuminate\Support\Carbon::parse($product->available_at) : null;
    $subscriptionPrice = (int) round($price * (100 - (int) config('shop.subscription.discount', 10)) / 100);
    $sizeNames = ['small' => __('Küçük'), 'medium' => __('Orta'), 'large' => __('Büyük')];
    $sizeName = fn ($item) => $sizeNames[$item->size_code ?? ''] ?? $item->name;
    $freeShipping = (int) config('shop.free_shipping');
    $sizeItems = $variants->map(fn ($item) => [
        'label' => $sizeName($item),
        'meta' => isset($sizeNames[$item->size_code ?? '']) ? $item->name : null,
        'state' => ($item->is_sold_out ?? false) ? 'unavailable' : null,
        'variant' => $waiting ? null : array_filter(['price' => money((int) $item->price), 'left' => money(max(0, $freeShipping - (int) $item->price)), 'approx' => money_approx((int) $item->price)], fn (?string $text): bool => $text !== null),
    ])->all();
    $sizeValues = $variants->map(fn ($item) => $item->size_code ?? $item->sku)->all();
    $checked = max(0, (int) $variants->search(fn ($item) => $item === $variant));
    $stock = $variant->stock ?? null;
    $lowStock = $variant->low_stock_threshold ?? config('shop.low_stock_threshold', 5);
    $submitLabel = match ($state) {
        'preorder' => __('Ön Sipariş Ver'),
        'subscription' => __('Abone Ol'),
        default => __('Sepete Ekle'),
    };
    $eyebrow = collect([$product->kind_label ?? null, $single ? ($product->size_label ?? null) : null])->filter()->implode(' · ');
    $alternatives = collect($alternatives);
    if ($corporate) {
        $tiers = collect($corporate['tiers'])->values();
        $firstTier = $tiers->first();
        $tierRows = $tiers->map(fn (array $tier, int $index): array => [
            'cells' => [
                $tier['max'] === null ? trans_choice('{1} :min Adet ve Üzeri|[0,*] :min Adet ve Üzeri', (int) ($tier['min']), ['min' => $tier['min']]) : __(':min–:max Adet', ['min' => $tier['min'], 'max' => $tier['max']]),
                percent($tier['discount']),
                money($tier['unit']),
            ],
            'selected' => $index === 0,
        ])->all();
        $tierData = json_encode($tiers->map(fn (array $tier): array => [(int) $tier['min'], round($tier['unit'] / 100, 2)])->all());
        $corporateMin = (int) ($corporate['min'] ?? $firstTier['min']);
    }

    /* One paragraph is the line itself; more of them stand under each other. */
    $summaryLine = match (true) {
        blank($summary) => null,
        ! $summary instanceof \Illuminate\Support\HtmlString => (string) $summary,
        preg_match('~^<p>((?:(?!</?p\b).)*)</p>$~s', trim((string) $summary), $found) === 1 => new \Illuminate\Support\HtmlString($found[1]),
        default => null,
    };
@endphp
<div {{ $attributes->class(['stack', 'stack--md']) }} data-buy-box{{ $variantOut ? ' data-variant-out' : '' }}>
    <div class="product-header"><p class="product-header__eyebrow">{{ $eyebrow }}</p><div class="product-header__title-row"><h1 class="product-header__title">{{ $product->name }}</h1>@if ($product->rating_count)<x-rating :value="$product->rating_avg" :count="$product->rating_count" href="#reviews-title" />@endif
</div>@if ($summaryLine !== null)<p class="product-header__summary">{{ $summaryLine }}</p>@elseif (filled($summary))<div class="product-header__summary stack stack--xs">{{ $summary }}</div>@endif
</div>
    <div class="stack stack--xs">
        @if ($state === 'discontinued')
            <p class="text-secondary">{{ __('Son satış fiyatı :price · Artık satılmıyor', ['price' => money($price)]) }}</p>
        @elseif ($state === 'b2b')
            <x-price :amount="$firstTier['unit']" size="lg" :prefix="__('Birim')" :current="['data-tier-unit' => true]" :approx="false" />
            <p class="text-sm text-secondary">{{ trans_choice('{1} KDV hariç · :min adetten itibaren · Perakende fiyat :price (KDV dâhil)|[0,*] KDV hariç · :min adetten itibaren · Perakende fiyat :price (KDV dâhil)', (int) $corporateMin, ['min' => $corporateMin, 'price' => money((int) ($corporate['retail'] ?? $price))]) }}</p>
        @elseif ($state === 'subscription')
            <x-price :amount="$subscriptionPrice" size="lg" :current="['data-variant-target' => 'price']" />
        @else
            <x-price :amount="$price" :compare="$compare" size="lg" :current="['data-variant-target' => 'price']" />
        @endif
    </div>
    @if ($waiting)
        <div class="buy-box">
            @if (! $single && $state !== 'discontinued')
                <x-options id="size-choice" name="size" :legend="__('Boyut')" :legend-value="$sizeName($variant)" :items="$sizeItems" :values="$sizeValues" :checked="$checked" form="stok-bildirimi" />
            @endif
            @if ($state === 'discontinued')
                <div class="alert alert--neutral"><x-icon name="info" class="alert__icon" /><div class="alert__body"><strong class="alert__title">{{ __('Üretimi Durduruldu') }}</strong><span>{{ $notice ?? __('Bu ürünün üretimini durdurduk. Değerlendirmeleri ve bakım bilgileri bu sayfada kalıyor; kokusuna en yakın ürünleri aşağıda seçtik.') }}</span></div></div>
                @if ($alternatives->isNotEmpty())
                    <section class="stack stack--sm" aria-labelledby="alt-title"><h2 class="title-sm" id="alt-title">{{ __('Kokusuna En Yakın Ürünler') }}</h2><ul class="stack stack--sm" role="list">@foreach ($alternatives as $alternative)<li><x-product-card :product="$alternative" row /></li>@endforeach
</ul></section>
                @endif
                <a class="link-arrow" href="{{ route('scent-finder') }}">{{ __('Koku Bulucuyu Dene') }}<x-icon name="arrow-right" size="sm" /></a>
            @else
                @if ($state === 'upcoming')
                    <div class="alert alert--info"><x-icon name="info" class="alert__icon" /><div class="alert__body"><strong class="alert__title">{{ $availableAt ? __('Satışa :date:suffix Çıkıyor', ['date' => date_text($availableAt), 'suffix' => tr_suffix(date_text($availableAt))]) : __('Yakında Satışta') }}</strong><span>{{ __('Satışa çıktığı sabah size e-posta gönderelim; ilk üretim sınırlı sayıdadır.') }}</span></div></div>
                @else
                    <div class="alert alert--neutral"><x-icon name="info" class="alert__icon" /><div class="alert__body"><strong class="alert__title">{{ __('Tükendi') }}</strong><span>{{ $notice ?? __('Stoka girince size e-posta gönderelim.') }}</span></div></div>
                @endif
                <form class="stack stack--sm" id="stok-bildirimi" action="{{ route('stock-alert.store') }}" method="post" data-submit-once>@csrf<input type="hidden" name="product" value="{{ $product->slug }}"><x-field :label="__('E-posta Adresiniz')" name="email" id="notify-email" type="email" autocomplete="email" required /><x-button variant="primary" type="submit" block icon-start="bell">{{ $state === 'upcoming' ? __('Satışa Çıkınca Haber Ver') : __('Gelince Haber Ver') }}</x-button><p class="text-xs text-secondary">{{ tagged(__('Tek bir e-posta gönderilir; kampanya iletisi değildir. <0>Stok Bildirimlerim</0>'), ['<a href="'.e(route('stock-alerts')).'">']) }}</p></form>
                @if ($state === 'upcoming')
                    <div class="cluster cluster--nowrap"><x-wishlist-button :product="$product" :pressed="$inWishlist" :label="__('Favorilere Ekle')" /><span class="text-sm text-secondary">{{ __('Favorilerinize ekleyin; satışa çıkınca listenizde görünür.') }}</span></div>
                @else
                    <div class="cluster cluster--between"><x-wishlist-button :product="$product" :pressed="$inWishlist" :label="__('Favorilere Ekle')" /><a class="link-arrow" href="{{ $product->category->url ?? route('home') }}">{{ __('Benzer Kokulara Göz At') }}<x-icon name="arrow-right" size="sm" /></a></div>
                @endif
            @endif
        </div>
    @elseif ($state === 'b2b')
        <form class="buy-box" id="buy-form" action="{{ route('cart.add') }}" method="post" data-add-to-cart data-price-tiers="{{ $tierData }}">@csrf<input type="hidden" name="product" value="{{ $product->slug }}">
            <x-alert kind="info" :title="filled($corporate['company'] ?? null) ? __('Kurumsal Hesap: :company', ['company' => $corporate['company']]) : __('Kurumsal Hesap')">{{ __('Fiyatlar KDV hariçtir; faturanız firmanız adına kesilir. Ödeme 30 gün vadeli ya da havaleyle.') }}</x-alert>
            <x-table :caption="__('Adede Göre Kurumsal Fiyat')" :columns="[__('Adet'), __('İndirim'), __('Birim Fiyat')]" :rows="$tierRows" :numeric="[1, 2]" id="b2b-table" />
            <div class="buy-box__actions"><x-quantity :value="$corporateMin" :min="$corporateMin" :max="(int) ($corporate['max'] ?? 500)" :label="__('Adet')" id="qty" /><x-button variant="primary" type="submit">{{ __('Sepete Ekle') }}</x-button></div>
            <p class="b2b-total" data-tier-total>{{ tagged(__(':count × :unit = <0>:total</0> + KDV', ['count' => $corporateMin, 'unit' => money($firstTier['unit']), 'total' => money($corporateMin * $firstTier['unit'])]), ['<strong>']) }}</p>
            <a class="link-arrow" href="{{ route('corporate-gifts') }}#teklif">{{ __('Logolu ya da Toplu Gönderim İçin Teklif İste') }}<x-icon name="arrow-right" size="sm" /></a>
            <div class="delivery-promise"><p class="delivery-promise__row"><x-icon name="truck" size="sm" /><span>{{ __('100 adede kadar stoktan, 5 iş gününde kargoda; kargo ücretsiz.') }}</span></p><p class="delivery-promise__row"><x-icon name="edit" size="sm" /><span>{{ __('Logolu etiket ve not kartı 50 adetten itibaren ücretsiz.') }}</span></p></div>
        </form>
    @else
        {{ $offer ?? '' }}
        {{ $scents ?? '' }}
        <form class="buy-box" id="buy-form" action="{{ route('cart.add') }}" method="post" data-add-to-cart{{ $variantOut ? ' data-variant-out' : '' }}>@csrf<input type="hidden" name="product" value="{{ $product->slug }}">
            @unless ($single)
                <x-options id="size-choice" name="size" :legend="__('Boyut')" :legend-value="$sizeName($variant)" :items="$sizeItems" :values="$sizeValues" :checked="$checked" />
                @if ($sizes)
                    <x-product.size-guide :sizes="$sizes" />
                @endif
            @endunless
            @if ($state === 'preorder')
                <div class="alert alert--info"><x-icon name="info" class="alert__icon" /><div class="alert__body"><strong class="alert__title">{{ __('Ön Sipariş') }}</strong><span>{{ tagged(__('Ödeme bugün alınır; ürün <0>:date</0>:suffix kargoya verilir. Kargoya verilene kadar siparişi hesabınızdan ücretsiz iptal edebilirsiniz.', ['date' => date_text($availableAt), 'suffix' => tr_suffix(date_text($availableAt))]), ['<strong>']) }}</span></div></div>
            @elseif ($state === 'subscription')
                <x-purchase-options :product="$product" />
            @endif
            @if ($state !== 'preorder' && $stock !== null && $stock > 0 && $stock <= $lowStock)
                <p class="status status--warning buy-box__stock">{{ __('Stokta son :count ürün', ['count' => $stock]) }}</p>
            @elseif ($inStock && ! $variantOut)
                <p class="status status--success buy-box__stock">{{ __('Stokta') }}</p>
            @endif
            @if (isset($extras) && $extras->isNotEmpty())
                <div class="buy-box__extras">{{ $extras }}</div>
            @endif
            <div class="buy-box__actions"><x-quantity :value="1" :min="1" :max="max(1, min((int) $maxQuantity, $stock ?? (int) $maxQuantity))" :label="__('Adet')" id="qty" /><x-wishlist-button :product="$product" :pressed="$inWishlist" :label="__('Favorilere Ekle')" form-action /><x-button variant="primary" type="submit" data-variant-target="submit">{{ $submitLabel }}</x-button>@unless ($single)<x-stock-alert-link :product="$product" :size="false" :href="$variantOut ? '#stok-bildirimi' : '#stock-alert'" class="button--primary buy-box__notify" />@endunless</div>
            <x-product.delivery-promise :product="$product" :price="$price" :kind="in_array($state, ['preorder', 'subscription'], true) ? $state : 'default'" :ships-at="$availableAt" :season="$season" :now="$now" />
        </form>
        @if ($variantOut)
            <noscript id="stok-bildirimi"><form class="stack stack--sm" action="{{ route('stock-alert.store') }}" method="post">@csrf<input type="hidden" name="product" value="{{ $product->slug }}"><input type="hidden" name="size" value="{{ $sizeValues[$checked] ?? '' }}"><x-field :label="__('E-posta Adresiniz')" name="email" id="notify-email" type="email" autocomplete="email" required /><x-button variant="primary" type="submit" block icon-start="bell">{{ __('Gelince Haber Ver') }}</x-button><p class="text-xs text-secondary">{{ tagged(__('Tek bir e-posta gönderilir; kampanya iletisi değildir. <0>Stok Bildirimlerim</0>'), ['<a href="'.e(route('stock-alerts')).'">']) }}</p></form></noscript>
        @endif
    @endif
    <div class="buy-box__links"><a href="#details">{{ __('Ürün Bilgileri') }}</a><a href="{{ route('shipping-returns') }}">{{ __('Kargo ve İade') }}</a><form action="{{ route('compare.store') }}" method="post">@csrf<input type="hidden" name="product" value="{{ $product->slug }}"><x-button variant="tertiary" size="sm" icon-start="layers" type="submit">{{ __('Karşılaştır') }}</x-button></form><x-button variant="tertiary" size="sm" icon-start="share" class="js-only" data-share>{{ __('Paylaş') }}</x-button></div>
    {{ $after ?? '' }}
</div>
@if ($sticky && ! $waiting)
    @push('dock')
        @if ($state === 'b2b')
            <x-product.sticky-buy :product="$product" :price="$firstTier['unit']" :label="__('Sepete Ekle')" unit />
        @else
            <x-product.sticky-buy :product="$product" :price="$state === 'subscription' ? $subscriptionPrice : $price" :label="$submitLabel" :out="$variantOut" />
        @endif
    @endpush
@endif