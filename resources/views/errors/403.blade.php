@php
    /*
     * 403 (pages_system.py › forbidden). Signed in: the account is shown,
     * because the usual cause is the wrong one (a link opened in a shared
     * browser, a second account); “Başka Hesapla Giriş Yap” logs out (a
     * POST, never a GET link) and opens the sign-in page with this address
     * to come back to. Signed out: “Giriş Yapmadınız” and “Giriş Yap”.
     */
    $user = auth()->user();
    $here = url()->current();
@endphp
<x-layouts.system :title="__('Erişim Yok')">
<div class="section">
  <div class="container container--narrow stack stack--xl">
@if ($user)
    <x-shell.system-panel icon="lock" :title="__('Bu Sayfayı Görüntüleme İzniniz Yok')" code="403">
      {{ tagged(__('Bu sayfa başka bir hesaba ait ya da size açık değil. Şu an <0>:email</0> hesabıyla giriştesiniz.', ['email' => $user->email]), ['<strong>']) }}
      <x-slot:facts><span><x-status tone="danger">{{ __('Erişim kısıtlı') }}</x-status></span></x-slot:facts>
      <x-slot:actions><form action="{{ route('logout') }}" method="post">@csrf<input type="hidden" name="redirect" value="{{ route('login', ['redirect' => $here]) }}"><x-button variant="primary" type="submit" icon-start="logout" block>{{ __('Başka Hesapla Giriş Yap') }}</x-button></form><x-button :href="route('account')" icon-start="user">{{ __('Hesabım') }}</x-button></x-slot:actions>
    </x-shell.system-panel>
@else
    <x-shell.system-panel icon="lock" :title="__('Giriş Yapmadınız')" code="403">
      {{ __('Bu sayfa yalnızca hesabıyla giriş yapan müşterilere açık. Giriş yaptığınızda bu sayfaya geri döneriz.') }}
      <x-slot:facts><span><x-status tone="danger">{{ __('Erişim kısıtlı') }}</x-status></span></x-slot:facts>
      <x-slot:actions><x-button variant="primary" :href="route('login', ['redirect' => $here])" icon-start="user">{{ __('Giriş Yap') }}</x-button><x-button :href="route('home')" icon-start="home">{{ __('Ana Sayfa') }}</x-button></x-slot:actions>
    </x-shell.system-panel>
@endif
    <x-shell.system-block id="er-link" :title="__('Bir Bağlantıdan mı Geldiniz?')" :text="__('Bağlantı kopyalanırken eksik kalmış olabilir. Size gönderilen e-postadan ya da mesajdan yeniden açın. Siparişinize buradan da ulaşabilirsiniz.')">
      <x-list :rows="[
          ['label' => __('Siparişimi Takip Et'), 'href' => route('order-tracking'), 'meta' => __('Sipariş numarası ve e-postayla, giriş yapmadan'), 'icon' => 'truck'],
          ['label' => __('Siparişlerim'), 'href' => route('orders'), 'meta' => __('Hesabınızdaki bütün siparişler'), 'icon' => 'box'],
      ]" />
    </x-shell.system-block>
    <x-shell.system-help :text="__('Bu sayfayı görmeniz gerektiğini düşünüyorsanız bize yazın; erişiminizi birlikte kontrol edelim.')" />
  </div>
</div>
</x-layouts.system>
