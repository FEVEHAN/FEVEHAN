@php
    /*
     * A gift set's page (pages_shop.py › product_set; decisions 0141,
     * 0142): the same page as a product, with its own pitch under the name,
     * the code that comes after buying it, what is in the box and the full
     * sizes of its scents.
     *
     * $product, $state, $title, $description, $crumbs, $schema, $openGraph,
     * $inWishlist, $reviews, $questions, $safety, $notices, $installments, $setItems
     * (the products in the box, the set's order): App\Domain\Product\
     * ProductPage; $setTerms: the code's amount and days
     * (DiscoveryProgramPage::terms()).
     */
    $sku = $product->defaultVariant()?->sku;
    $firstSpec = (string) data_get(collect((array) $product->detail('specs', []))->first(), 'value', '');
    $itemSize = preg_match('/(\d+)\s*g\b/u', $firstSpec, $match) === 1 ? $match[1]."\u{00A0}g" : null;
    $cutoff = \App\Support\Format::time(\Illuminate\Support\Carbon::createFromFormat('H:i', (string) config('shop.cutoff_hour', '14:00')));
    $shippingLine = __(':free üzeri siparişlerde kargo ücretsizdir, altındaki siparişlerde :fee.', [
        'free' => money((int) config('shop.free_shipping'), false),
        'fee' => money((int) config('shop.shipping_fee')),
    ]);
@endphp
<x-layouts.store :title="$title" :description="$description" current="explore/gifts/set" :back="route('gift-guide')" drawer og-type="product" :og-image="$openGraph['og:image'] ?? null">
<x-slot:head>
@foreach (\Illuminate\Support\Arr::except($openGraph, 'og:image') as $property => $content)
  <meta property="{{ $property }}" content="{{ $content }}">
@endforeach
<x-json-ld :data="$schema" />
</x-slot:head>
<x-page-header :crumbs="$crumbs" />
<div @class(['container', 'stack stack--md' => session()->has('status') || $notices !== []])>
<x-product.safety-notice :notices="$notices" />
@if (session('status'))
  <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
  <div class="product-layout">
    <div class="product-layout__gallery"><x-gallery :product="$product" :layout="$state->galleryLayout()" /></div>
    <x-buy-box class="product-layout__buy" :product="$product" :in-wishlist="$inWishlist" :summary="$product->summary_html" in-stock>
      <x-slot:offer><x-alert kind="success" :title="__('Setten Sonra :amount İndirim', ['amount' => money($setTerms['off'], false)])">{{ trans_choice("{1} Seti aldıktan sonra e-postanıza :amount indirim kodu gelir; :days gün içinde 220\u{00A0}g bir mumda kullanabilirsiniz.|[0,*] Seti aldıktan sonra e-postanıza :amount indirim kodu gelir; :days gün içinde 220\u{00A0}g bir mumda kullanabilirsiniz.", (int) ($setTerms['days']), ['amount' => money($setTerms['off'], false), 'days' => $setTerms['days']]) }}</x-alert></x-slot:offer>
      <x-slot:extras><x-choice :label="__('Hediye paketi ekleyin.')" name="gift_wrap" value="1" :hint="__('Ücretsiz · Not kartıyla')" :tip="__('Notu sepette yazabilirsiniz.')" /></x-slot:extras>
@if ($setItems->isNotEmpty())
      <x-slot:after><section class="stack stack--sm" aria-labelledby="set-contents"><h2 class="title-sm" id="set-contents">{{ __('Kutunun İçinde') }}</h2><ul class="line-items line-items--compact" role="list">@foreach ($setItems as $item)<li class="line-item"><div class="line-item__media"><x-media :image="$item->images->first()" :shape="$item->shape" :tone="$item->tone" place="thumb-80" alt="" /></div><div class="line-item__body"><div class="stack stack--xs"><p class="line-item__title">{{ $item->name }}</p><p class="line-item__meta">{{ $itemSize ? __(':size mum · :notes', ['size' => $itemSize, 'notes' => $item->notes_summary]) : $item->notes_summary }}</p></div></div></li>@endforeach</ul></section></x-slot:after>
@endif
    </x-buy-box>
    <div class="product-layout__details stack stack--xl">
      <div class="accordion" id="details">
        <x-accordion-item :title="__('Nasıl Kullanılır?')" open><div class="prose"><p>{{ __("Her mumu ilk seferde en az 1 saat, yüzeyin tamamı eriyene kadar yakın. Kokuyu tanımak için her akşam bir mum deneyin; beğendiğinizin 220\u{00A0}g ya da 450\u{00A0}g boyunu indirim koduyla alın.") }}</p></div></x-accordion-item>
@if (filled($product->detail('specs')))
        <x-accordion-item :title="__('Ürün Bilgileri')"><x-spec-grid :specs="$product->detail('specs')" /></x-accordion-item>
@endif
        <x-accordion-item :title="__('Güvenlik ve Alerjenler')" id="guvenlik"><x-product.hazard :signal="$safety['signal']" :pictograms="$safety['pictograms']" :allergens="$product->detail('allergens', [])" :allergens-note="$product->detail('allergens_note')" :warning="$product->detail('warning')" :statements="$safety['statements']" :sku="$sku" /></x-accordion-item>
@if ($installments !== [])
        @include('pages.shop.product-installments')
@endif
        <x-accordion-item :title="__('Kargo ve İade')"><div class="prose"><p>{{ $shippingLine }} {{ tagged(trans_choice('{1} Seti teslimden itibaren :days gün içinde ücretsiz iade edebilirsiniz. <0>Tüm Koşullar</0>|[0,*] Seti teslimden itibaren :days gün içinde ücretsiz iade edebilirsiniz. <0>Tüm Koşullar</0>', (int) config('shop.return_days', 14), ['days' => (int) config('shop.return_days', 14)]), ['<a href="'.e(route('shipping-returns')).'">']) }}</p></div></x-accordion-item>
      </div>
      <x-reviews :product="$product" :reviews="$reviews['items']" :distribution="$reviews['distribution']" :aspects="$reviews['aspects']" :more="$reviews['more'] ?? false" :helpful-action="route('review.helpful')" />
      <x-product.questions :questions="$questions" :product="$product" />
    </div>
  </div>
</div>
@if ($setItems->isNotEmpty())
@include('pages.shop.product-rail', ['id' => 's-settekikokularınbüyükboy', 'title' => __('Setteki Kokuların Büyük Boyları'), 'label' => __('Setteki kokular'), 'description' => __("Beğendiğiniz kokunun büyük boyunu seçin; set kodu, indirimde olmayan 220\u{00A0}g ve 450\u{00A0}g mumlarda geçerli."), 'products' => $setItems])
@endif
<x-slot:after><x-lightbox :product="$product" /></x-slot:after>
</x-layouts.store>
