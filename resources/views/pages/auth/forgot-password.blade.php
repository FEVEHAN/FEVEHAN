@php
    /*
     * Forgotten password (pages_account.forgot_password): the address in,
     * a reset link out (60 minutes). The answer is the same whether the
     * address has an account or not (50-security.md); an account opened
     * with an order and never given a password sets one here too. The
     * aside: what to do when the e-mail does not come.
     */
    $minutes = \App\Domain\Auth\AuthLinks::resetMinutes();
    $help = [
        ['mail', __('E-posta Gelmediyse'), __('Gereksiz klasörüne bakın; 2 dakika sonra yeniden isteyebilirsiniz. Güvenliğiniz için adresin kayıtlı olup olmadığını söylemeyiz.')],
        ['key', __('Geçiş Anahtarınız Varsa'), __('Şifre yazmadan, telefonunuzun ya da bilgisayarınızın kilidiyle girin.')],
        ['lock', __('Giriş Koduyla Girin'), __('E-postanıza gelen 6 haneli kodla, şifresiz.')],
        ['headset', __('E-postanıza Erişemiyorsanız'), tagged(__('Kimliğinizi doğrulayıp adresinizi değiştirelim: <0>bize yazın</0>.'), ['<a href="'.e(route('contact')).'">'])],
    ];
@endphp
<x-layouts.auth :title="__('Şifre Yenileme')" :description="__('Şifrenizi unuttuysanız e-posta adresinize bir yenileme bağlantısı gönderelim.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Giriş Yap'), route('login')], [__('Şifre Yenileme'), null]]">
  <div class="auth-layout__head">
    <h2 class="title-md">{{ __('Şifrenizi mi Unuttunuz?') }}</h2>
    <p class="auth-layout__lead">{{ trans_choice('{1} E-posta adresinizi yazın; şifre yenileme bağlantısı gönderelim. Bağlantı :minutes dakika geçerlidir.|[0,*] E-posta adresinizi yazın; şifre yenileme bağlantısı gönderelim. Bağlantı :minutes dakika geçerlidir.', (int) $minutes, ['minutes' => $minutes]) }}</p>
  </div>
@if (session('status'))
  <x-alert kind="success" role="status" :title="__('E-postanızı Kontrol Edin')">{{ session('status') }}</x-alert>
@endif
  <form class="form" action="{{ route('forgot-password.store') }}" method="post" data-submit-once>
    @csrf
    <x-field :label="__('E-posta')" name="email" id="fp-email" type="email" autocomplete="username" inputmode="email" required spellcheck="false" />
    <x-button variant="primary" type="submit" block>{{ __('Yenileme Bağlantısı Gönder') }}</x-button>
  </form>
  <p class="form-alt">{{ tagged(__('Şifrenizi hatırladınız mı? <0>Giriş Yapın</0>'), ['<a href="'.e(route('login')).'">']) }}</p>
  <x-slot:aside>
    <h2 class="title-md">{{ __('Hâlâ Giremiyor musunuz?') }}</h2>
    <x-value-list stacked :items="$help" />
  </x-slot:aside>
</x-layouts.auth>
