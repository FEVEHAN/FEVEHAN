{{--
    The bank said no (pages_checkout.py › payment_failed): nothing was
    charged, the products stay held and the details are kept. The likely
    reasons, the other ways to pay and help; the order and its hold beside.
--}}
@inject('storefront', 'App\View\Storefront')
@php
    $crumbs = [[__('Ana Sayfa'), route('home')], [__('Sepet'), route('cart')], [__('Ödeme'), route('checkout')], [__('Ödeme Alınamadı'), null]];
    $causes = [
        ['wallet', __('Kart Limiti'), __('Limit ya da bakiye bu tutara yetmiyor olabilir.')],
        ['globe', __('İnternet Alışverişi Kapalı'), __('Bazı kartlarda internet alışverişi bankanın uygulamasından açılır.')],
        ['lock', __('3D Secure Kodu'), __('Kod yanlış girildi ya da süresi doldu; yeniden denediğinizde yeni kod gelir.')],
    ];
    /* The bank's answer code, said in the words of Content › Hata Mesajları. */
    $reason = match ($code) {
        '51' => __('kartınızın limiti bu ödeme için yetmiyor. Daha az taksit ya da başka bir kart seçin.'),
        '54', '57' => __('bu kart internet alışverişine kapalı ya da süresi dolmuş. Bankanızın uygulamasından internet alışverişini açın ya da başka kart deneyin.'),
        default => __('işlem onaylanmadı. Bu, kartı veren bankanın kararıdır.'),
    };
    $channels = [
        $storefront->channel('whatsapp', __('Genellikle 1 saat içinde yanıt')),
        $storefront->channel('phone'),
    ];
@endphp
<x-layouts.checkout :title="__('Hata: Ödeme Alınamadı')">
<x-page-header :title="__('Ödeme Alınamadı')" :description="__('Kartınızdan para çekilmedi. Sepetiniz ve bilgileriniz korunuyor; başka bir kartla ya da havaleyle tekrar deneyin.')" :crumbs="$crumbs" />
@include('pages.checkout.partials.summary-toggle', ['held' => $held])
<div class="container">
  <div class="checkout">
    <div class="checkout__main">
      <x-alert kind="danger" :title="__('Bankanız İşlemi Onaylamadı')" role="alert">{{ filled($code) ? __('Banka yanıtı :code: :reason', ['code' => $code, 'reason' => $reason]) : __('İşlem onaylanmadı. Bu, kartı veren bankanın kararıdır.') }}</x-alert>
      <div class="cluster cluster--halves no-print"><x-button variant="primary" :href="route('order-pay', $order)">{{ __('Başka Kartla Dene') }}</x-button><x-button :href="route('checkout', ['payment_method' => 'bank_transfer']).'#co-payment'" icon-start="bank">{{ __('Havale ile Öde · :rate İndirim', ['rate' => percent((int) config('shop.transfer_rate'))]) }}</x-button></div>
      <section class="stack stack--md" aria-labelledby="pf-why">
        <h2 class="title-md" id="pf-why">{{ __('Neden Olabilir?') }}</h2>
        <ul class="earn-list earn-list--stacked" role="list">@foreach ($causes as [$icon, $title, $meta])<li class="earn-item"><x-icon :name="$icon" /><span><strong>{{ $title }}</strong><span class="earn-item__meta">{{ $meta }}</span></span></li>@endforeach</ul>
      </section>
      <section class="stack stack--md" aria-labelledby="pf-help">
        <div class="cluster cluster--between"><h2 class="title-md" id="pf-help">{{ __('Yardım mı Lazım?') }}</h2>@if ($open)<x-status tone="success">{{ __('Şu an açığız') }}</x-status>@endif</div>
        <p class="text-secondary">{{ filled($code) ? __('Ödeme sorunlarına öncelikle bakıyoruz. Yazarken ya da ararken bankanın yanıt kodunu (:code) söylemeniz yeterli.', ['code' => $code]) : __('Ödeme sorunlarına öncelikle bakıyoruz. Yazarken ya da ararken sipariş numaranızı söylemeniz yeterli.') }}</p>
        <x-shell.contact-channels :channels="$channels" variant="row" />
      </section>
    </div>
    <aside class="checkout__aside" aria-label="{{ __('Sipariş Özeti') }}">
      <section class="order-summary" aria-labelledby="pf-summary">
        <h2 class="order-summary__title" id="pf-summary">{{ __('Sipariş Özeti') }}</h2>
        @include('pages.checkout.partials.order-lines')
        <x-totals :rows="\App\Domain\Orders\OrderSummary::rows($order)" :note="__('KDV dâhil.')" />
@if ($held > 0)
        <p class="order-summary__earn"><x-icon name="clock" size="sm" />{{ trans_choice('{1} Ürünleriniz :minutes dakika boyunca sizin için ayrıldı.|[0,*] Ürünleriniz :minutes dakika boyunca sizin için ayrıldı.', (int) $held, ['minutes' => $held]) }}</p>
@endif
      </section>
    </aside>
  </div>
</div>
</x-layouts.checkout>
