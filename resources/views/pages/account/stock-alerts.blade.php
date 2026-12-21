{{--
    Stok Bildirimlerim (pages_account.stock_alerts): each product the
    customer waits for, with its state and what it means; in stock: "Sepete
    Ekle" (the same form posted to cart.add, with the alerted size);
    waiting: a similar product in stock. "Bildirimi Kaldır" on every row.
--}}
@php
    $hidden = ['<span class="visually-hidden">'];
    $notes = [
        ['bell', __('Tek Bildirim'), __('Ürün stoka girince ya da satışa çıkınca bir e-posta; bildirim sonra kendiliğinden kalkar.')],
        ['clock', __('Önce Siz'), __('Bildirim, ürün sitede herkese açılmadan 1 saat önce gelir; sınırlı serilerde fark eder.')],
        ['heart', __('Favorilerden de'), tagged(__('Tükenen bir <0>favoriniz</0> için ayrıca bildirim açmanız gerekmez.'), ['<a href="'.e(route('wishlist')).'">'])],
        ['mail', __('Kampanya İletisi Değil'), __('Stok bildirimi sizin isteğinizle gönderilir; İYS izninize bağlı değildir.')],
    ];
@endphp
<x-layouts.account :title="__('Stok Bildirimlerim')" current="stock-alerts" :description="__('Stoka girince ya da satışa çıkınca haber vermemizi istediğiniz ürünler.')">
@if (session('status'))
              <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
              <section class="stack stack--md" aria-labelledby="sa-list">
                <h2 class="title-md" id="sa-list">{{ __('Takip Ettikleriniz') }}</h2>
@if ($alerts->isEmpty())
                <p class="text-secondary">{{ __('Takip ettiğiniz ürün yok. Tükenen ya da yakında çıkacak bir ürünün sayfasında “Gelince Haber Ver” ile ekleyebilirsiniz.') }}</p>
@else
                <ul class="line-items" role="list">
@foreach ($alerts as $row)
@php
    $product = $row['product'];
    $name = (string) $product->name;
    $meta = implode(' · ', array_filter([$product->kind_label, $row['size'], $row['price'] !== null ? money($row['price']) : null]));
@endphp
                  <li class="line-item">
                    <div class="line-item__media"><x-media :image="$product->images->first()" :shape="$product->shape" :tone="$product->tone" place="thumb-80" alt="" /></div>
                    <div class="line-item__body">
                      <div class="line-item__top">
                        <div class="stack stack--xs">
                          <h3 class="line-item__title"><a href="{{ $product->url }}">{{ $name }}</a></h3>
                          <span class="line-item__meta">{{ $meta }}</span><span class="line-item__meta">{{ $row['note'] }}</span>@if ($row['alternative'])<span class="line-item__meta">{{ tagged(__('Beklerken: <0>:product</0>, benzer notalarla stokta.', ['product' => $row['alternative']->name]), ['<a href="'.e($row['alternative']->url).'">']) }}</span>@endif
                        </div>
                        <x-badge :variant="$row['variant']">{{ $row['badge'] }}</x-badge>
                      </div>
                      <form class="line-item__actions" action="{{ route('stock-alerts.remove', $row['alert']) }}" method="post">@csrf
@if ($row['purchasable'] && filled($row['sku']))<input type="hidden" name="size" value="{{ $row['sku'] }}">@endif
@if ($row['purchasable'])<x-button variant="primary" size="sm" type="submit" :formaction="route('cart.add')" name="product" :value="$product->slug">{{ tagged(__('Sepete Ekle<0>: :name</0>', ['name' => $name]), $hidden) }}</x-button>@endif<x-button variant="tertiary" size="sm" type="submit" name="remove_alert" :value="$product->slug">{{ tagged(__('Bildirimi Kaldır<0>: :name</0>', ['name' => $name]), $hidden) }}</x-button></form>
                    </div>
                  </li>
@endforeach
                </ul>
@endif
              </section>
              <section class="stack stack--md" aria-labelledby="sa-how">
                <h2 class="title-md" id="sa-how">{{ __('Nasıl Çalışır?') }}</h2>
                <x-value-list pair :items="$notes" />
              </section>
</x-layouts.account>
