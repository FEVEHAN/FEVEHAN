@php
    /*
     * An e-mail link that no longer works (pages_account.link_expired):
     * expired, used or altered (a signed route's InvalidSignatureException
     * lands here too, via App\Domain\Auth\ExpiredLink). The address in, a
     * fresh link out: the right one for the account's state (no password
     * yet: activation; unverified: verification; otherwise a password
     * reset), with the same answer whether the address has an account or
     * not. The table lists how long each link works.
     */
    $validity = [
        [__('Şifre Yenileme'), trans_choice(':count dakika', \App\Domain\Auth\AuthLinks::resetMinutes())],
        [__('E-posta Doğrulama'), trans_choice(':count saat', \App\Domain\Auth\AuthLinks::VERIFY_HOURS)],
        [__('Hesap Etkinleştirme'), trans_choice(':count gün', \App\Domain\Auth\AuthLinks::ACTIVATE_DAYS)],
    ];
@endphp
<x-layouts.auth :title="__('E-posta Bağlantısı')" :description="__('Şifre yenileme, e-posta doğrulama ve hesap etkinleştirme bağlantıları burada yenilenir.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Giriş Yap'), route('login')], [__('E-posta Bağlantısı'), null]]" center>
  <div class="auth-layout__head">
@if (session('link_sent'))
    <span class="icon-well icon-well--success"><x-icon name="mail" /></span>
    <h2 class="title-md">{{ __('E-postanızı Kontrol Edin') }}</h2>
    <p class="auth-layout__lead">{{ session('link_sent') }}</p>
@else
    <span class="icon-well icon-well--warning"><x-icon name="clock" /></span>
    <h2 class="title-md">{{ __('Bu Bağlantının Süresi Dolmuş') }}</h2>
    <p class="auth-layout__lead">{{ __('Güvenliğiniz için e-postadaki bağlantılar sınırlı süre açılır. Adresinizi yazın; yenisini hemen gönderelim.') }}</p>
@endif
  </div>
  <form class="form" action="{{ route('link-expired.store') }}" method="post" data-submit-once>
    @csrf
    <x-field :label="__('E-posta')" name="email" id="le-email" type="email" autocomplete="email" inputmode="email" required spellcheck="false" :value="old('email', $email ?? null)" />
    <x-button variant="primary" type="submit" block>{{ __('Yeni Bağlantı Gönder') }}</x-button>
  </form>
  <x-table :caption="__('Bağlantıların Geçerlilik Süresi')" id="le-validity" :columns="[__('Bağlantı'), __('Geçerlilik')]" :rows="$validity" :stack="false" />
  <p class="form-alt">{{ tagged(__('Şifrenizi biliyor musunuz? <0>Giriş Yapın</0>'), ['<a href="'.e(route('login')).'">']) }}</p>
</x-layouts.auth>
