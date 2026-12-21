@php
    /*
     * The verification link worked (pages_account.email_verified): the
     * address is the account's now, the customer is signed in. coupon:
     * the welcome code a new member gets (WelcomeCoupon), said once with
     * where to find it; then three things that make the account useful.
     */
@endphp
<x-layouts.auth :title="__('E-posta Doğrulama')" :description="__('Hesabınıza bağlı e-posta adresini doğruluyoruz; sipariş ve güvenlik bildirimleri bu adrese gelir.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Hesabım'), route('account')], [__('E-posta Doğrulama'), null]]" center>
  <div class="auth-layout__head">
    <span class="icon-well icon-well--success"><x-icon name="check" /></span>
    <h2 class="title-md">{{ __('Adresiniz Doğrulandı') }}</h2>
    <p class="auth-layout__lead">{{ tagged(__('<0>:email</0> artık hesabınıza bağlı. Sipariş, kargo ve güvenlik bildirimleri bu adrese gelecek.', ['email' => $email]), ['<strong>']) }}</p>
  </div>
  <div class="stack stack--sm"><x-button variant="primary" :href="route('home')" block>{{ __('Alışverişe Başla') }}</x-button><x-button :href="route('account')" block>{{ __('Hesabıma Git') }}</x-button></div>
@if ($coupon !== null)
  <x-alert kind="success" :title="__('İlk Siparişe %:percent', ['percent' => (int) $coupon->value])">{{ __('Hoş geldin kodunuz e-postanızda ve Kuponlarım’da; ödeme adımında kendiliğinden listelenir.') }}</x-alert>
@endif
  <section class="stack stack--sm" aria-labelledby="ev-next">
    <h3 class="title-sm" id="ev-next">{{ __('Hesabınızı Hazırlayın') }}</h3>
    <x-list boxed :label="__('Hesabınızı hazırlayın')" :rows="[
        ['icon' => 'sparkle', 'label' => __('Koku Profiliniz'), 'meta' => __('Sevdiğiniz aileleri seçin; öneriler size göre gelsin.'), 'href' => route('scent-profile')],
        ['icon' => 'map-pin', 'label' => __('Teslimat Adresi'), 'meta' => __('Ödemede tek dokunuşla seçilsin.'), 'href' => route('addresses')],
        ['icon' => 'calendar', 'label' => __('Önemli Günler'), 'meta' => __('Doğum günleri ve yıl dönümleri zamanında hatırlansın.'), 'href' => route('reminders')],
    ]" />
  </section>
</x-layouts.auth>
