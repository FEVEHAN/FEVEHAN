@php
    /*
     * Favourites (pages_shop.py › wishlist; decision 0116). Why people come
     * back: did a price drop, is it back, buy it now, show it to someone.
     * So: everything that can be bought goes to the cart in one go (the
     * favourites' slugs, items[]), the price drops lead (an alert that
     * sorts them first), each card says what changed for this customer,
     * the list can be shared and its link revoked, the alerts are switched
     * here, and similar products follow. A guest's list lives on this
     * device; signing in adds it to the account (sharing and alerts need
     * one; the alerts also the e-mail consent). storefront.js keeps the count, the items and the button in step
     * when a heart is pressed on the page (data-wishlist-*).
     *
     * $crumbs, $entries (WishlistEntry), $products, $notes (slug → [text,
     * tone]), $buyable, $dropped, $sort, $user, $shared (the member's shared
     * Wishlist or null), $emailConsent, $preferences (MessagePreferences),
     * $similar, $families.
     */
    $sorts = [
        'added' => __('Son Eklenen'),
        'price_drop' => __('Fiyatı Düşenler Önce'),
        'price_asc' => __('Fiyat: Düşükten Yükseğe'),
        'price_desc' => __('Fiyat: Yüksekten Düşüğe'),
    ];
    $joined = function (array $parts): string {
        $last = array_pop($parts);

        return $parts === [] ? (string) $last : __(':first ve :last', ['first' => implode(', ', $parts), 'last' => $last]);
    };
    $dropText = $joined($dropped->map(fn ($entry): string => $entry->product->name.' '.money((int) $entry->currentPrice()))->all());
    $sharedUrl = $shared ? route('shared-wishlist', ['t' => $shared->share_token]) : null;
    $familyNames = $families->map(fn ($family): string => in_sentence((string) $family->name))->all();
@endphp
<x-layouts.store :title="__('Favorilerim')" :description="__('Favori ürünleriniz: fiyatı düşenler, stoka girenler ve paylaşılabilir liste.')" current="account/wishlist" :back="route('home')">
<x-page-header :title="__('Favorilerim')" :description="__('Beğendiklerinizi burada toplayın; fiyatı düşünce ya da stoka girince size haber verelim.')" :crumbs="$crumbs">
  <x-slot:actions>@if ($buyable->isNotEmpty())<form action="{{ route('cart.add') }}" method="post" data-add-to-cart>@csrf @foreach ($buyable as $entry)<input type="hidden" name="items[]" value="{{ $entry->product->slug }}" data-wishlist-item>@endforeach<x-button variant="primary" type="submit" icon-start="bag" data-wishlist-add>{{ __('Tümünü Sepete Ekle (:count)', ['count' => $buyable->count()]) }}</x-button></form>@endif<x-button href="#paylas" icon-start="share">{{ __('Listeyi Paylaş') }}</x-button></x-slot:actions>
</x-page-header>
<div class="container stack stack--lg">
@if (session('status'))
  <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
@if ($dropped->isNotEmpty())
  <x-alert kind="success" :title="__(':count Favorinizin Fiyatı Düştü', ['count' => $dropped->count()])">{{ __(':products indirimde; indirim stoklarla sınırlı.', ['products' => $dropText]) }}<x-slot:actions><x-button size="sm" :href="route('wishlist', ['sort' => 'price_drop'])">{{ __('Önce Bunları Göster') }}</x-button></x-slot:actions></x-alert>
@endif
  <div>
    <div class="toolbar">
      <p class="toolbar__count" role="status" data-wishlist-count>{{ trans_choice('{1} :count ürün|[0,*] :count ürün', $entries->count(), ['count' => number_text($entries->count())]) }}</p>
      <div class="toolbar__actions">
        <form action="{{ route('wishlist') }}" method="get" data-submit-on-change><label class="visually-hidden" for="wl-sort">{{ __('Sırala') }}</label><span class="sort-select"><x-icon name="sort" size="sm" class="sort-select__icon" /><x-select id="wl-sort" name="sort" :options="$sorts" :value="$sort" /></span><noscript><x-button type="submit">{{ __('Sırala') }}</x-button></noscript></form>
      </div>
    </div>
    <x-product-grid class="product-grid--3" id="favori-urunler" :aria-label="__('Favori ürünler')" data-wishlist-list :products="$products" heading="h2" :notes="$notes" in-wishlist />
  </div>
  <div class="grid grid--2">
    <section class="card stack stack--md" id="paylas" aria-labelledby="wl-share">
      <div class="stack stack--xs">
        <h2 class="title-sm cluster cluster--xs" id="wl-share"><span class="icon-well"><x-icon name="share" /></span>{{ __('Listenizi Paylaşın') }}</h2>
        <p class="text-sm text-secondary">{{ __('Doğum günü ya da yılbaşı öncesi ne istediğinizi bilsinler. Bağlantıyı açan listeyi ve fiyatları görür; adresiniz ve fiyat geçmişiniz görünmez, hediyeyi size adresinizi görmeden gönderebilir.') }}</p>
      </div>
@if ($shared)
      <x-copy-field :value="$sharedUrl" :label="__('Liste bağlantısını')" url />
      <p class="text-xs text-secondary">{{ trans_choice('{1} :date:suffix beri paylaşılıyor · :count kez açıldı|[0,*] :date:suffix beri paylaşılıyor · :count kez açıldı', (int) $shared->share_opened, ['date' => date_text($shared->shared_at, 'day'), 'suffix' => tr_suffix(date_text($shared->shared_at, 'day'), 'ablative'), 'count' => number_text((int) $shared->share_opened)]) }}</p>
      <div class="cluster cluster--between"><x-button size="sm" icon-start="share" class="js-only" data-share :data-share-url="$sharedUrl">{{ __('Paylaş') }}</x-button><a class="link-arrow text-sm" href="{{ $sharedUrl }}">{{ __('Paylaşılan Listeyi Gör') }}<x-icon name="arrow-right" size="sm" /></a></div>
      <form action="{{ route('wishlist.unshare') }}" method="post" class="text-sm">@csrf @method('DELETE')<x-button variant="tertiary" size="sm" type="submit" name="revoke_share" value="1">{{ __('Paylaşımı Kapat') }}</x-button><span class="text-secondary"> {{ __('Bağlantı hemen çalışmaz olur; yeniden paylaşırsanız yeni bir bağlantı oluşur.') }}</span></form>
@elseif ($user)
      <form action="{{ route('wishlist.share') }}" method="post">@csrf<x-button size="sm" type="submit" icon-start="share">{{ __('Paylaşım Bağlantısı Oluştur') }}</x-button></form>
@else
      <p class="text-sm">{{ __('Listeniz şimdilik bu cihazda. Paylaşmak için giriş yapın; bu cihazdaki favoriler hesabınıza eklenir.') }}</p>
      <div class="cluster"><x-button size="sm" :href="route('login')">{{ __('Giriş Yap') }}</x-button></div>
@endif
    </section>
@if ($user)
    <form class="card stack stack--md" id="bildirimler" action="{{ route('wishlist.notifications') }}" method="post" aria-labelledby="wl-alerts">@csrf @method('PUT')
      <div class="stack stack--xs">
        <h2 class="title-sm cluster cluster--xs" id="wl-alerts"><span class="icon-well"><x-icon name="bell" /></span>{{ __('Size Haber Verelim') }}</h2>
        <p class="text-sm text-secondary">{{ __('Favorilerinizi biz izleriz; bir şey değişince e-postayla, günde en fazla bir kez yazarız.') }}</p>
      </div>
@if (! $emailConsent)
      <x-alert kind="warning" :title="__('E-posta İzniniz Kapalı')">{{ __('Bu bildirimler yalnız e-posta izniniz açıkken gider.') }}<x-slot:actions><x-button size="sm" :href="route('communication').'#cm-promo'">{{ __('İzni Aç') }}</x-button></x-slot:actions></x-alert>
@endif
      <div class="choice-list"><x-switch :label="__('Fiyatı düşen favoriler')" name="notify[price_drop]" :hint="__('İndirim, kampanya ya da fiyat değişikliği')" :checked="$preferences['price_drop']" /><x-switch :label="__('Stoka giren favoriler')" name="notify[back_in_stock]" :hint="__('Tükenen ürün ya da boyut geri gelince')" :checked="$preferences['back_in_stock']" /></div>
      <div class="cluster cluster--between"><x-button size="sm" type="submit">{{ __('Kaydet') }}</x-button><a class="text-sm" href="{{ route('communication') }}">{{ __('Tüm İletişim Tercihleri') }}</a></div>
    </form>
@else
    <section class="card stack stack--md" aria-labelledby="wl-alerts">
      <div class="stack stack--xs">
        <h2 class="title-sm cluster cluster--xs" id="wl-alerts"><span class="icon-well"><x-icon name="bell" /></span>{{ __('Size Haber Verelim') }}</h2>
        <p class="text-sm text-secondary">{{ __('Giriş yapın, e-posta iznini açın; favorilerinizi biz izleyelim. Fiyatı düşünce ya da stoka girince günde en fazla bir kez yazarız.') }}</p>
      </div>
      <div class="cluster"><x-button size="sm" :href="route('login')">{{ __('Giriş Yap') }}</x-button></div>
    </section>
@endif
  </div>
</div>
@if ($similar->isNotEmpty())
@include('pages.shop.product-rail', ['id' => 's-favorilerinizebenzer', 'title' => __('Favorilerinize Benzer'), 'label' => __('Favorilerinize benzer ürünler'), 'why' => __('Favori listenizdeki koku ailelerinden (:families) ve onlara yakın ailelerden seçildi. Yalnız bu listeye bakılır; başka kişisel veriniz kullanılmaz.', ['families' => implode(', ', $familyNames)]), 'products' => $similar])
@endif
</x-layouts.store>
