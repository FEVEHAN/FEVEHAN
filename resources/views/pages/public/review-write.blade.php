{{--
    Siparişinizi Değerlendirin (pages_account.review_write): opened from
    the delivered e-mail with a signed link and no sign-in, or from the
    account. Per product the stars (the one chosen before preselected, the
    others at 5), a comment and photos; then delivery and packaging, which
    never show in the review; initials only on request.
--}}
@php
    $loyaltyConfig = config('loyalty');
    $crumbs = [[__('Ana Sayfa'), route('home')], [__('Değerlendirme'), null]];
    $bodyMax = \App\Http\Requests\Account\ReviewStoreRequest::BODY_MAX;
    $fieldErrors = collect($errors->getMessages())->filter(fn ($messages, string $key): bool => str_starts_with($key, 'reviews') || $key === 'photos')->flatten()->unique()->values()->all();
@endphp
<x-layouts.store :title="__('Siparişinizi Değerlendirin')" :current="null">
<x-page-header :title="__('Siparişinizi Değerlendirin')" :description="__('Aldığınız ürünleri puanlayın ve yorumlayın. Giriş yapmanız gerekmez; ödülünüz sipariş e-postanızın hesabına eklenir.')" :crumbs="$crumbs" />
<div class="container container--narrow stack stack--lg">
  <p class="byline"><span>{{ $order->number }}</span>@if ($order->delivered_at)<span>{{ __('Teslim :date', ['date' => date_text($order->delivered_at)]) }}</span>@endif</p>
@if (session('status'))
  <x-alert kind="success" role="status" :title="__('Değerlendirmeniz Alındı')">{{ session('status') }}</x-alert>
@endif
  <x-error-summary :title="__('Değerlendirme gönderilemedi')" :errors="$fieldErrors" />
@if ($closed)
  <x-alert kind="warning" :title="__('Değerlendirme Süresi Doldu')">{{ \App\Http\Controllers\Public\ReviewWriteController::closedMessage() }}@if ($lines->isNotEmpty()) {{ __('Daha önce yazdığınız değerlendirmeyi düzenleyebilirsiniz.') }}@endif</x-alert>
@endif
@if ($lines->isNotEmpty())
  <x-review-reward />
  <form class="stack stack--lg" action="{{ $action }}" method="post" enctype="multipart/form-data" data-submit-once>
    @csrf
@foreach ($lines as $item)
@php
    $product = $item->product;
    $slug = $product->slug;
    $existing = $reviews->get($item->product_id);
@endphp
    <fieldset class="card stack stack--md">
      <legend class="visually-hidden">{{ $product->name }}</legend>
      <x-rate-item :product="$product" :meta="\App\Domain\Returns\OrderLines::variantLabel($item)" :name="'reviews['.$slug.'][rating]'" :prefix="$slug.'-star'" :value="old('reviews.'.$slug.'.rating', $ratings[$slug] ?? 5)" tag="div" />
      <x-field :label="__('Yorumunuz')" :name="'reviews['.$slug.'][body]'" :id="'rw-'.$slug" optional :counter="mb_strlen((string) old('reviews.'.$slug.'.body', $existing?->body ?? '')).' / '.$bodyMax"><x-textarea :name="'reviews['.$slug.'][body]'" :id="'rw-'.$slug" :rows="4" :maxlength="$bodyMax" :value="old('reviews.'.$slug.'.body', $existing?->body ?? '')" :placeholder="__('Koku yoğunluğu, yanma süresi, hangi odada kullandığınız…')" /></x-field>
      <x-field :label="__('Fotoğraf')" :name="'reviews['.$slug.'][photos]'" :id="'rw-photo-'.$slug" optional :hint="trans_choice('{1} Fotoğraflı değerlendirme :points puan. En fazla 3 fotoğraf, her biri en çok 10 MB.|[0,*] Fotoğraflı değerlendirme :points puan. En fazla 3 fotoğraf, her biri en çok 10 MB.', (int) $loyaltyConfig['review_photo_points'], ['points' => number_text((int) $loyaltyConfig['review_photo_points'])])"><x-file-input :name="'reviews['.$slug.'][photos][]'" :id="'rw-photo-'.$slug" hint /></x-field>
      <x-field :label="__('Video')" :name="'reviews['.$slug.'][video]'" :id="'rw-video-'.$slug" optional :hint="__('En çok 30 saniye önerilir; MP4 ya da MOV, 50 MB’a kadar. Konum bilgisi silinir.')"><x-file-input :name="'reviews['.$slug.'][video]'" :id="'rw-video-'.$slug" accept="video/mp4,video/quicktime" :multiple="false" :text="__('Video seçin')" hint /></x-field>
    </fieldset>
@endforeach
    <fieldset class="card stack stack--md">
      <legend class="visually-hidden">{{ __('Teslimat') }}</legend>
      <div class="stack stack--xs">
        <h2 class="title-sm">{{ __('Teslimat ve Paketleme') }}</h2>
        <p class="text-sm text-secondary">{{ __('Yorumunuzda görünmez; yalnızca ortalaması yayınlanır, kargo firması ve paketleme ekibimizle çalışırken kullanılır.') }}</p>
      </div>
      <div class="cluster cluster--lg cluster--start">
        <x-star-input name="delivery_rating" prefix="dl-star" :value="(int) ($reviews->first()?->delivery_rating ?? 5)" :legend="__('Kargo ve Teslimat')" />
        <x-star-input name="packaging_rating" prefix="pk-star" :value="(int) ($reviews->first()?->packaging_rating ?? 5)" :legend="__('Paketleme')" />
      </div>
    </fieldset>
    <x-choice :label="__('Yalnızca baş harflerimi göster (:initials).', ['initials' => $initials])" name="show_initials_only" />
    <p class="text-xs text-secondary">{{ __('Değerlendirmenizde kişisel veri paylaşmayın.') }} <a href="{{ route('review-rules') }}">{{ __('Yayın kuralları') }}</a></p>
    <div class="form-actions"><x-button variant="primary" type="submit">{{ __('Değerlendirmeleri Gönder') }}</x-button></div>
  </form>
@endif
</div>
</x-layouts.store>
