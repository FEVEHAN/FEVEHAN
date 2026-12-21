{{--
    Personal label (design-system/src/pages_services.py › engraving; decision
    0097): the live preview beside the form in a card (js/fields.js writes
    the text field, data-engrave, into the preview), what to know, the steps
    side by side on a band, the products that take a label (hidden while there
    are none), questions. The form adds the label to the
    cart (route cart.add, data-add-to-cart). Price and days: config('shop.label').
--}}
@php
    $days = (int) config('shop.label.days');
    $price = money(config('shop.label.price'));
    $text = (string) old('label_text', $example);
    $style = (string) old('label_style', 'classic');
    $formErrors = collect(['product', 'quantity', 'label_style', 'label_confirm'])->flatMap(fn (string $key): array => $errors->get($key))->all();
    $words = \App\Domain\Content\ServicePages\ServicePage::of('engraving', $record ?? null, ['days' => number_text($days), 'price' => $price, 'tier' => $freeTier]);
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore" :back="route('services')">
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Hizmetlerimiz'), route('services')], [__('Kişiye Özel Etiket'), null]]" />
<div class="section"><div class="container">
<div class="grid grid--2"><x-label-preview :text="$text" :variant="$style" ratio="1x1" /><div class="stack stack--lg">
<form class="card stack stack--md" action="{{ route('cart.add') }}" method="post" data-add-to-cart aria-labelledby="en-form">@csrf
<h2 class="title-sm" id="en-form">{{ __('Etiketinizi Yazın') }}</h2>
<x-error-summary id="en-errors" :title="__('Ürün sepete eklenemedi. Yeniden deneyin.')" :errors="$formErrors" />
@if ($labelProduct)<input type="hidden" name="product" value="{{ $labelProduct->translate('slug', 'tr') }}">@endif
<x-field :label="__('Etikette Yazacak Metin')" name="label_text" id="en-text" :value="$text" required :maxlength="$maxChars" data-engrave aria-describedby="en-text-counter" :hint="__('En fazla :max karakter, 2 satır. Emoji ve özel işaretler basılamaz.', ['max' => number_text($maxChars)])" :counter="mb_strlen($text).' / '.$maxChars" />
<x-segmented name="label_style" :options="['classic' => __('Klasik'), 'modern' => __('Modern'), 'hand' => __('El Yazısı')]" :value="$style" :legend="__('Yazı Biçimi')" />
<x-choice :label="__('Metni onaylıyorum; kişiye özel ürünler iade edilemez.')" name="label_confirm" required />
<div class="form-actions"><x-button variant="primary" type="submit">{{ __('Etiketli Sepete Ekle') }}</x-button><span class="text-secondary">+{{ $price }}</span></div>
</form>
@if ($words->shows('facts'))
<x-value-list stacked :items="$words->rows('facts')" />
@endif
</div></div>
</div></div>
@if ($words->shows('steps'))
<section class="section section--band" aria-labelledby="en-steps"><div class="container stack stack--lg">@include('pages.content.programs.head', ['id' => 'en-steps', 'section' => 'steps'])
@include('pages.content.programs.steps', ['items' => $words->rows('steps'), 'row' => true])
</div></section>
@endif
<div class="section"><div class="container stack stack--xl">
@if ($words->shows('products') && $products->isNotEmpty())
<section class="stack stack--md" aria-labelledby="en-products">@include('pages.content.programs.head', ['id' => 'en-products', 'section' => 'products'])
<x-product-grid :products="$products" heading="h3" />
</section>
@endif
@include('pages.content.programs.body')
@if ($words->shows('faq'))
@include('pages.content.programs.faq', ['id' => 'en-faq', 'faqTitle' => $words->heading('faq'), 'items' => $words->rows('faq')])
@endif
</div></div>
</x-layouts.store>
