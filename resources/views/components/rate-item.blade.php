{{--
    A product waiting for stars (pages_account.rate_item, decision 0104):
    picture, name, what the review earns, five stars beside it in a
    fieldset named by the product ("Yeşil İncir İçin Puanınız"). value:
    the chosen rating; null on an invitation (no star chosen). name and
    prefix: the radios' name and id prefix (one prefix per product on the
    page). link: the name links to the product. reward: the "+25 puan ·
    fotoğrafla 50" line (config('loyalty')). tag: li in a .rate-list,
    div inside a form. The end slot holds the button ("Yorumu Yaz").
    wire:model* and x-model go to the radios; class and data-* to the root.
--}}@props([
    'product',
    'meta' => null,
    'name' => 'rating',
    'prefix' => null,
    'value' => null,
    'reward' => true,
    'link' => false,
    'tag' => 'li',
])
@php
    $prefix ??= 'rv-'.$product->slug;
    $tag = in_array($tag, ['li', 'div'], true) ? $tag : 'li';
    $value = $value === null || $value === '' ? null : (int) $value;
    $model = $attributes->whereStartsWith(['wire:model', 'x-model', 'wire:change']);
    $images = data_get($product, 'images');
    $image = $images instanceof \Illuminate\Support\Collection ? $images->first() : null;
    $end = $end ?? $slot;
    $checked = new \Illuminate\Support\HtmlString(' checked');
    $control = $model->isEmpty() ? '' : new \Illuminate\Support\HtmlString(' '.$model->toHtml());
@endphp
<{{ $tag }} {{ $attributes->whereDoesntStartWith(['wire:model', 'x-model', 'wire:change'])->class(['rate-item']) }}><span class="rate-item__media"><x-media :image="$image" :shape="$product->shape" :tone="$product->tone" place="thumb-56" alt="" /></span><span class="rate-item__body"><span class="rate-item__title">@if ($link)<a href="{{ $product->url }}">{{ $product->name }}</a>@else{{ $product->name }}@endif</span><span class="rate-item__meta">{{ $meta }}</span>@if ($reward)<span class="rate-item__reward"><x-icon name="gift" size="sm" />{{ trans_choice('{1} +:points puan · fotoğrafla :photo|[0,*] +:points puan · fotoğrafla :photo', (int) (config('loyalty.review_points')), ['points' => config('loyalty.review_points'), 'photo' => config('loyalty.review_photo_points')]) }}</span>@endif</span><fieldset class="rate-item__stars"><legend class="visually-hidden">{{ __(':name İçin Puanınız', ['name' => $product->name]) }}</legend><div class="star-input">@for ($star = 1; $star <= 5; $star++)<input class="star-input__input" type="radio" name="{{ $name }}" id="{{ $prefix }}-{{ $star }}" value="{{ $star }}"{{ $value === $star ? $checked : '' }}{{ $control }}><label class="star-input__label" for="{{ $prefix }}-{{ $star }}"><x-icon name="star" /><span class="visually-hidden">{{ trans_choice(':count yıldız', $star, ['count' => $star]) }}</span></label>@endfor</div></fieldset>@if ($end->isNotEmpty())<div class="rate-item__end">{{ $end }}</div>@endif</{{ $tag }}>
