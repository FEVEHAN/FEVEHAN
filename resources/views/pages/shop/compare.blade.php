@php
    /*
     * Product comparison (pages_shop.py › compare): the visitor's products
     * side by side, the table the design has: a first row with each
     * product's picture, name and remove button, then price, score, kind,
     * scent family, notes, burn time, size and number of sizes, and a last
     * row to the product. On phones each row is a card (x-table stacks).
     * Personal: noindex, Cache-Control private.
     *
     * $crumbs; $products: the Product models (variants, images, scentFamily,
     * notes loaded); $max: the most products compared.
     */
    use Illuminate\Support\Facades\Blade;
    use Illuminate\Support\HtmlString;

    $cell = fn (string $template, array $data = []): HtmlString => new HtmlString(Blade::render($template, $data));
    $variantOf = fn ($product) => $product->defaultVariant();
    $featureHead = new HtmlString('<span class="visually-hidden">'.e(__('Özellik')).'</span>');

    $head = $products->map(fn ($product): HtmlString => $cell(
        '<div class="compare-head"><a class="compare-head__link" href="{{ $product->url }}"><x-media :image="collect($product->images)->first()" :shape="$product->shape" :tone="$product->tone" ratio="1x1" place="card" alt="" /><span class="compare-head__name">{{ $product->name }}</span></a>'
        .'<form action="{{ route(\'compare.store\') }}" method="post">@csrf<x-button variant="tertiary" size="sm" icon-start="close" type="submit" name="remove" :value="$product->slug">{{ __(\'Kaldır\') }}<span class="visually-hidden">: {{ $product->name }}</span></x-button></form></div>',
        ['product' => $product],
    ))->all();

    $rows = [
        [__('Ürün'), ...$head],
        [__('Fiyat'), ...$products->map(fn ($product): string => price_text((int) ($variantOf($product)?->price ?? 0)))->all()],
        [__('Değerlendirme Puanı'), ...$products->map(fn ($product): HtmlString => $cell('<x-rating :value="$product->rating_avg" :count="$product->rating_count" compact />', ['product' => $product]))->all()],
        [__('Tür'), ...$products->map(fn ($product): string => $product->kind_label)->all()],
        [__('Koku'), ...$products->map(fn ($product): string => (string) ($product->scentFamily?->name ?? '–'))->all()],
        [__('Notalar'), ...$products->map(fn ($product): string => filled($product->notes_summary) ? (string) $product->notes_summary : '–')->all()],
        [__('Yanma Süresi'), ...$products->map(fn ($product): string => filled($product->burn_time) ? (string) $product->burn_time : (filled($variantOf($product)?->burn_time) ? (string) $variantOf($product)->burn_time : '–'))->all()],
        [__('Boyut'), ...$products->map(fn ($product): string => filled($variantOf($product)?->name) ? (string) $variantOf($product)->name : '–')->all()],
        [__('Boyut Seçenekleri'), ...$products->map(fn ($product): string => (string) $product->variants->count())->all()],
        [__('Ürüne Git'), ...$products->map(fn ($product): HtmlString => $cell('<x-button size="sm" :href="$product->url">{{ __(\'Ürünü Gör\') }}</x-button>', ['product' => $product]))->all()],
    ];
@endphp
<x-layouts.store :title="__('Ürün Karşılaştırma')" :description="__('Seçtiğiniz ürünleri yan yana karşılaştırın.')" current="explore" :back="route('home')" robots="noindex, follow">
<x-page-header :title="__('Ürün Karşılaştırma')" :description="__('Seçtiğiniz ürünleri yan yana görün: fiyat, koku ailesi, notalar ve yanma süresi aynı satırda.')" :crumbs="$crumbs" />
<div class="container stack stack--lg">
@if (session('status'))
  <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
@if (session('warning'))
  <x-alert kind="warning" role="status">{{ session('warning') }}</x-alert>
@endif
  <div class="cluster cluster--between"><p class="text-sm text-secondary">{{ trans_choice('{1} :count ürün, en çok :max.|[0,*] :count ürün, en çok :max.', $products->count(), ['count' => number_text($products->count()), 'max' => $max]) }}</p><form action="{{ route('compare.store') }}" method="post">@csrf<x-button size="sm" type="submit" name="clear" value="1">{{ __('Listeyi Temizle') }}</x-button></form></div>
  <x-table :caption="__('Ürün Karşılaştırma')" id="compare-table" :columns="[$featureHead, ...$products->map(fn ($product): string => (string) $product->name)->all()]" :rows="$rows" />
</div>
</x-layouts.store>
