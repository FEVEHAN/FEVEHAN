{{--
    Build your own set (App\Livewire\BoxBuilder; pages_services.py ›
    box_builder): three numbered steps in one plain form (pick by type, the
    box, the note) beside the summary that shows the set as places
    (x-box-slots), the ring, the sentence (aria-live), the price and the
    button (form="box-form"). The form posts to route box-builder.store with
    or without JavaScript (data-add-to-cart sends it in the background).
--}}
<div class="split split--wide-aside">
<form class="stack stack--lg" id="box-form" action="{{ route('box-builder.store') }}" method="post" data-add-to-cart>@csrf
@if ($errors->has('items'))
<x-error-summary :title="__('Setiniz Tamamlanmadı')" :errors="[[$errors->first('items'), '#box-form']]" />
@endif
<div class="card"><fieldset class="fieldset"><legend class="fieldset__legend fieldset__legend--title">{{ __('1. Üç Ürün Seçin') }}</legend><div class="stack stack--md">
@foreach ($groups as $group)
<div class="stack stack--sm"><h2 class="title-sm">{{ $group['title'] }}</h2><ul class="pick-grid" role="list">@foreach ($group['products'] as $product)@php($slug = (string) $product->translate('slug', 'tr'))<li wire:key="pick-{{ $slug }}"><label class="pick__label"><input class="choice__input pick__input" type="checkbox" name="items[]" value="{{ $slug }}" @checked(in_array($slug, $picked, true)) wire:model.live="items"><x-media :image="$product->images->first()" :shape="$product->shape" :tone="$product->tone" ratio="1x1" place="thumb-80" alt="" /><span class="pick__name">{{ $product->name }}</span><span class="pick__meta">{{ $product->kind_label }} · {{ $product->size_label }}</span><span class="pick__price">{{ money($product->price) }}</span></label></li>@endforeach</ul></div>
@endforeach
</div></fieldset></div>
<div class="card"><fieldset class="fieldset"><legend class="fieldset__legend fieldset__legend--title">{{ __('2. Kutuyu Seçin') }}</legend><div class="stack stack--md"><div class="option-card-list"><x-option-card name="box_type" value="kraft" :title="__('Kraft Hediye Kutusu')" :meta="__('Pamuk kurdele ve not kartıyla.')" :price="__('Ücretsiz')" icon="gift" :checked="$boxType === 'kraft'" wire:model.live="boxType" /><x-option-card name="box_type" value="wooden" :title="__('Ahşap Kutu')" :meta="__('Sürgülü kapaklı; sonra saklama kutusu olur.')" :price="money(config('shop.gift_wrap.box_price'))" icon="box" :checked="$boxType === 'wooden'" wire:model.live="boxType" /></div></div></fieldset></div>
<div class="card"><fieldset class="fieldset"><legend class="fieldset__legend fieldset__legend--title">{{ __('3. Not Kartı') }}</legend><div class="stack stack--md"><x-gift-note id="bb-note" name="gift_message" :label="__('Notunuz')" :tip="__('İsteğe bağlı; en fazla :count karakter, basılı yazı.', ['count' => number_text(config('shop.gift_wrap.note_chars'))])" :value="$giftMessage" wire:model="giftMessage" /></div></fieldset></div>
</form>
<aside class="card stack stack--md box-summary" aria-labelledby="bb-sum">
<div class="cluster cluster--between"><h2 class="title-sm" id="bb-sum">{{ __('Setiniz') }}</h2><x-progress-ring :value="$chosen->count()" :max="$size" :label="trans_choice('{1} :max üründen :count tanesi seçildi|[0,*] :max üründen :count tanesi seçildi', (int) $size, ['max' => number_text($size), 'count' => number_text($chosen->count())])" :center="$chosen->count().'/'.$size" size="sm" /></div>
<x-box-slots :items="$chosen" :size="$size" />
<p class="text-sm" aria-live="polite">@if ($full){{ __('Setiniz dolu; başka bir ürün seçmek için önce birini çıkarın.') }}@elseif ($left === 0){{ __('Setiniz hazır: :percent indirim sepette uygulanır.', ['percent' => $discount]) }}@elseif ($left === $size){{ trans_choice('{1} :count ürün seçin, :percent indirim açılsın.|[0,*] :count ürün seçin, :percent indirim açılsın.', (int) $size, ['count' => number_text($size), 'percent' => $discount]) }}@elseif ($left === 1){{ __('Bir ürün daha seçin, :percent indirim açılsın.', ['percent' => $discount]) }}@else{{ trans_choice('{1} :count ürün daha seçin, :percent indirim açılsın.|[0,*] :count ürün daha seçin, :percent indirim açılsın.', (int) $left, ['count' => number_text($left), 'percent' => $discount]) }}@endif</p>
<x-kv :items="[
    ['label' => __('Ürünler'), 'value' => money($subtotal), 'numeric' => true],
    [__('Set İndirimi'), trans_choice('{1} :count üründe :percent|[0,*] :count üründe :percent', (int) $size, ['count' => number_text($size), 'percent' => $discount])],
    [__('Hediye Kutusu'), $boxPrice],
    [__('Not Kartı'), __('Ücretsiz')],
]" />
<x-button variant="primary" type="submit" block form="box-form">{{ __('Seti Sepete Ekle') }}</x-button>
<p class="text-xs text-secondary">{{ __('İndirim sepette görünür; setteki ürünler tek tek iade edilebilir.') }}</p>
</aside>
</div>
