@use('App\Domain\Product\ProductState')
@php
    /*
     * The product page in each of its states (pages_shop.py › product;
     * decisions 0055, 0058, 0115, 0129, 0142): the compact band with the
     * breadcrumb, the gallery, the buy box, the details (description, scent
     * profile, product facts, care, safety, instalments, corporate terms,
     * shipping), what goes with it, the reviews and questions, then the
     * rails: care accessories, the same family, recently viewed.
     *
     * $product, $state (ProductState), $title, $description, $crumbs,
     * $schema (Product JSON-LD), $openGraph, $meters, $inWishlist, $sizes,
     * $scents (x-variant-links), $corporate (?view=b2b), $alternatives,
     * $reviews (items, distribution, aspects, more), $questions, $safety, $notices,
     * $installments, $bundle, $layering, $accessories, $family, $refills,
     * $recent: App\Domain\Product\ProductPage.
     */
    $available = $state === ProductState::Available;
    $waiting = $state->isWaiting();
    $sku = $product->defaultVariant()?->sku;
    $intensityNames = [1 => __('Çok hafif'), 2 => __('Hafif'), 3 => __('Orta'), 4 => __('Yoğun'), 5 => __('Çok yoğun')];
    $profileMeta = collect([$product->scentFamily?->name, $product->intensity ? ($intensityNames[(int) $product->intensity] ?? null) : null])->filter()->implode(' · ');
    $notes = $product->notes->isNotEmpty()
        ? $product->notes
        : collect((array) $product->detail('notes', []))->map(fn ($tier): array => [data_get($tier, 'label'), data_get($tier, 'value')])->all();
    $hasNotes = collect($notes)->isNotEmpty();
    $roomsText = $product->detail('rooms_text');
    $paragraphs = $product->description_paragraphs;
    $cutoff = \App\Support\Format::time(\Illuminate\Support\Carbon::createFromFormat('H:i', (string) config('shop.cutoff_hour', '14:00')));
    $shippingLine = __(':free üzeri siparişlerde kargo ücretsizdir, altındaki siparişlerde :fee. Hafta içi :time:suffix kadar verilen siparişler aynı gün kargoya verilir.', [
        'free' => money((int) config('shop.free_shipping'), false),
        'fee' => money((int) config('shop.shipping_fee')),
        'time' => $cutoff,
        'suffix' => tr_suffix($cutoff, 'dative'),
    ]);
@endphp
<x-layouts.store :title="$title" :description="$description" current="explore" :back="$product->category?->url" drawer :robots="$state->robots()" og-type="product" :og-image="$openGraph['og:image'] ?? null">
<x-slot:head>
@foreach (\Illuminate\Support\Arr::except($openGraph, 'og:image') as $property => $content)
  <meta property="{{ $property }}" content="{{ $content }}">
@endforeach
<x-json-ld :data="$schema" />
<x-shell.analytics-events :events="[['name' => 'view_item', 'params' => ['currency' => 'TRY', 'value' => ($price = (int) ($product->defaultVariant()?->price ?? 0)) / 100, 'items' => [\App\Domain\Analytics\Ga4::item($product)]]]]" />
</x-slot:head>
<x-page-header :crumbs="$crumbs" />
<div @class(['container', 'stack stack--md' => session()->has('status') || $notices !== []])>
<x-product.safety-notice :notices="$notices" />
@if (session('status'))
  <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
  <div class="product-layout">
    <div class="product-layout__gallery"><x-gallery :product="$product" :layout="$state->galleryLayout()" /></div>
    <x-buy-box class="product-layout__buy" :product="$product" :sizes="$sizes ?: null" :alternatives="$alternatives" :in-wishlist="$inWishlist" :corporate="$corporate" :summary="$product->summary_html">
@if ($scents !== [])
      <x-slot:scents><x-variant-links :label="__('Koku')" :products="$scents" id="scent-label" /></x-slot:scents>
@endif
@if ($available)
      <x-slot:extras>
@if ($product->is_personalizable)
        <div class="personalize"><x-choice :label="__('Etikete isim yazdırın.')" name="personalize" value="1" input-class="personalize__toggle" :hint="__('+:price · İade edilemez.', ['price' => money((int) config('shop.label.price'))])" /><div class="personalize__fields"><x-field :label="__('Etiket Metni')" name="personalization_text" id="label-text" maxlength="24" data-required-if="personalize" data-engrave :hint="__('En fazla :count karakter', ['count' => 24])" counter="0 / 24" /><div class="engrave-preview" aria-hidden="true"><span class="engrave-preview__label">{{ __('Ön İzleme') }}</span><span class="engrave-preview__text" data-engrave-preview data-placeholder="{{ __('Etiket metniniz') }}">{{ __('Etiket metniniz') }}</span></div></div></div>
@endif
        <x-choice :label="__('Hediye paketi ekleyin.')" name="gift_wrap" value="1" :hint="__('Ücretsiz · Not kartıyla')" :tip="__('Notu sepette yazabilirsiniz.')" />
      </x-slot:extras>
@endif
    </x-buy-box>
    <div class="product-layout__details stack stack--xl">
      <div class="accordion" id="details">
@if ($paragraphs !== [])
        <x-accordion-item :title="__('Açıklama')" open><div class="prose">{{ $product->description_html }}</div></x-accordion-item>
@endif
@if ($hasNotes || $meters !== [])
        <x-accordion-item :title="__('Koku Profili')" :meta="$profileMeta ?: null"><div class="stack stack--lg">@if ($hasNotes)<x-scent-notes :notes="$notes" />@endif @foreach ($meters as $meter)<x-meter :label="$meter['label']" :level="$meter['level']" :scale="$meter['scale']" :names="$meter['names']" />@endforeach @if (filled($roomsText))<p class="text-sm text-secondary">{{ __('Önerilen odalar: :rooms.', ['rooms' => $roomsText]) }}</p>@endif</div></x-accordion-item>
@endif
@if (filled($product->detail('specs')))
        <x-accordion-item :title="__('Ürün Bilgileri')"><x-spec-grid :specs="$product->detail('specs')" /></x-accordion-item>
@endif
@if (filled($product->detail('care')))
        <x-accordion-item :title="__('Kullanım ve Bakım')"><x-product.care-list :steps="$product->detail('care')" /></x-accordion-item>
@endif
        <x-accordion-item :title="__('Güvenlik ve Alerjenler')" id="guvenlik"><x-product.hazard :signal="$safety['signal']" :pictograms="$safety['pictograms']" :allergens="$product->detail('allergens', [])" :allergens-note="$product->detail('allergens_note')" :warning="$product->detail('warning')" :statements="$safety['statements']" :sku="$sku" /></x-accordion-item>
@if ($refills !== [])
        <x-accordion-item :title="__('Dolum Uyumluluğu')" id="uyumluluk"><x-table :caption="__('Dolum Uyumluluğu')" :columns="[__('Şişe'), __('Bu Dolum')]" :rows="$refills" id="refill-table" /><p class="text-sm text-secondary">{{ __('Çubukları her dolumda yenileyin; eski çubuk kokuyu taşımaz.') }}</p></x-accordion-item>
@endif
@if ($installments !== [])
        @include('pages.shop.product-installments')
@endif
@if ($state === ProductState::Corporate)
        <x-accordion-item :title="__('Kurumsal Koşullar')" id="kurumsal"><div class="prose"><p>{{ __('Fiyatlar KDV hariçtir; faturanız firmanız adına e-Fatura ya da e-Arşiv Fatura olarak kesilir. Ödeme 30 gün vadeli ya da havaleyle.') }}</p><p>{{ trans_choice('{1} :min adetten itibaren kurumsal fiyat geçerlidir; logolu etiket ve not kartı 50 adetten itibaren ücretsizdir. Kurumsal siparişlerde kargo ücretsizdir; listenizdeki adreslere tek tek gönderebiliriz.|[0,*] :min adetten itibaren kurumsal fiyat geçerlidir; logolu etiket ve not kartı 50 adetten itibaren ücretsizdir. Kurumsal siparişlerde kargo ücretsizdir; listenizdeki adreslere tek tek gönderebiliriz.', (int) ($corporate['min']), ['min' => $corporate['min']]) }}</p><p>{{ tagged(__('Logolu ve kişiye özel ürünler iade edilmez; kusurlu ürünleri değiştiririz. <0>Kurumsal Hediye</0>'), ['<a href="'.e(route('corporate-gifts')).'">']) }}</p></div></x-accordion-item>
@else
        <x-accordion-item :title="__('Kargo ve İade')"><div class="prose"><p>{{ $shippingLine }}</p><p>{{ tagged(trans_choice('{1} Teslimden itibaren :days gün içinde ücretsiz iade edebilirsiniz. Hijyen nedeniyle ambalajı açılmış oda spreyleri iade alınmaz. <0>Tüm Koşullar</0>|[0,*] Teslimden itibaren :days gün içinde ücretsiz iade edebilirsiniz. Hijyen nedeniyle ambalajı açılmış oda spreyleri iade alınmaz. <0>Tüm Koşullar</0>', (int) config('shop.return_days', 14), ['days' => (int) config('shop.return_days', 14)]), ['<a href="'.e(route('shipping-returns')).'">']) }}</p>@if (in_array($product->type, [\App\Enums\ProductType::RoomSpray, \App\Enums\ProductType::ReedDiffuser, \App\Enums\ProductType::Refill], true))<p>{{ __('Oda spreyleri ve difüzörler alevlenir sıvı olduğu için yurt dışına ve hava yoluyla gönderilmez.') }}</p>@endif</div></x-accordion-item>
@endif
      </div>
@if ($bundle)
      <x-bundle :products="$bundle['products']" :lead="$bundle['lead']" />
@endif
@if ($layering !== [])
      <x-product.layering :pairs="$layering" />
@endif
      <x-reviews :product="$product" :reviews="$reviews['items']" :distribution="$reviews['distribution']" :aspects="$reviews['aspects']" :more="$reviews['more'] ?? false" :not-yet="in_array($state, [ProductState::Preorder, ProductState::Upcoming], true)" :helpful-action="route('review.helpful')" />
      <x-product.questions :questions="$questions" :product="$product" />
    </div>
  </div>
</div>
@if ($accessories->isNotEmpty())
@include('pages.shop.product-rail', ['id' => 's-bakımaksesuarları', 'title' => __('Bakım Aksesuarları'), 'label' => __('Bakım Aksesuarları'), 'description' => __('Fitili kesmek, alevi dumansız söndürmek ve yüzeyi korumak için.'), 'products' => $accessories])
@endif
@if ($family->isNotEmpty())
@include('pages.shop.product-rail', ['id' => 's-aynıkokuailesinden', 'title' => __('Aynı Koku Ailesinden'), 'label' => __('Aynı koku ailesinden'), 'description' => __(':family ailesinden seçildi; kişisel verilerinize göre değil.', ['family' => $product->scentFamily?->name]), 'products' => $family])
@endif
@if ($recent->isNotEmpty())
@include('pages.shop.product-rail', ['id' => 's-sonbaktıklarınız', 'title' => __('Son Baktıklarınız'), 'label' => __('Son Baktıklarınız'), 'why' => tagged(__('Bu oturumda baktığınız ürünler. Listeyi yalnızca siz görürsünüz; ayrıntılar <0>çerez politikasında</0>.'), ['<a href="'.e(route('cookie-policy')).'">']), 'products' => $recent])
@endif
<x-slot:after><x-lightbox :product="$product" /></x-slot:after>
</x-layouts.store>
