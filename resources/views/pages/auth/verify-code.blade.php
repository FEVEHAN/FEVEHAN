@php
    /*
     * Sign in with a one-time code (pages_account.verify_code; 50-security.md):
     * six digits, ten minutes, five tries. email: the address the code was
     * sent to (the page says the same whether it has an account or not);
     * without one the page first asks for the address. resendIn: seconds
     * before another code may be asked for; the button counts down
     * (fields.js) and opens itself.
     */
@endphp
<x-layouts.auth :title="__('Giriş Kodu')" :description="__('Şifresiz giriş: e-postanıza gelen tek kullanımlık kodla hesabınıza girin.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Giriş Yap'), route('login')], [__('Giriş Kodu'), null]]" center>
@if ($email !== null)
  <div class="auth-layout__head">
    <span class="icon-well"><x-icon name="mail" /></span>
    <h2 class="title-md">{{ __('E-postanızı Kontrol Edin') }}</h2>
    <p class="auth-layout__lead">{{ tagged(trans_choice('{1} <0>:email</0> adresine :length haneli bir kod gönderdik. Kod :minutes dakika geçerlidir.|[0,*] <0>:email</0> adresine :length haneli bir kod gönderdik. Kod :minutes dakika geçerlidir.', (int) (\App\Domain\Auth\LoginCodes::LIFETIME_MINUTES), ['email' => $email, 'length' => \App\Domain\Auth\LoginCodes::LENGTH, 'minutes' => \App\Domain\Auth\LoginCodes::LIFETIME_MINUTES]), ['<strong>']) }}</p>
  </div>
@if (session('status'))
  <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
  <form class="form" action="{{ route('verify-code.store') }}" method="post" data-submit-once>
    @csrf
    <x-field :label="__('Doğrulama Kodu')" name="code" id="otp" class="field--center"><x-code-input id="otp" :length="\App\Domain\Auth\LoginCodes::LENGTH" /></x-field>
    <x-button variant="primary" type="submit" block>{{ __('Doğrula ve Giriş Yap') }}</x-button>
  </form>
  <form class="form-alt" action="{{ route('verify-code.resend') }}" method="post">
    @csrf
@if ($resendIn > 0)
    <p>{{ __('Kod gelmedi mi?') }} <button class="button button--tertiary button--sm" type="submit" name="resend" value="1" disabled data-countdown="{{ $resendIn }}" data-countdown-label="{{ __('Yeniden Gönder') }}">{{ __('Yeniden Gönder (:seconds sn.)', ['seconds' => $resendIn]) }}</button></p>
@else
    <p>{{ __('Kod gelmedi mi?') }} <button class="button button--tertiary button--sm" type="submit" name="resend" value="1">{{ __('Yeniden Gönder') }}</button></p>
@endif
  </form>
  <p class="form-alt">{{ tagged(__('Yanlış adres mi? <0>Farklı Bir E-posta Kullanın</0>'), ['<a href="'.e(route('login')).'">']) }}</p>
@else
  <div class="auth-layout__head">
    <span class="icon-well"><x-icon name="mail" /></span>
    <h2 class="title-md">{{ __('E-postanıza Kod Gönderelim') }}</h2>
    <p class="auth-layout__lead">{{ trans_choice('{1} Hesabınızın e-posta adresini yazın; :length haneli bir giriş kodu gönderelim. Kod :minutes dakika geçerlidir.|[0,*] Hesabınızın e-posta adresini yazın; :length haneli bir giriş kodu gönderelim. Kod :minutes dakika geçerlidir.', (int) (\App\Domain\Auth\LoginCodes::LIFETIME_MINUTES), ['length' => \App\Domain\Auth\LoginCodes::LENGTH, 'minutes' => \App\Domain\Auth\LoginCodes::LIFETIME_MINUTES]) }}</p>
  </div>
  <form class="form" action="{{ route('verify-code.resend') }}" method="post" data-submit-once>
    @csrf
    <x-field :label="__('E-posta')" name="email" id="vc-email" type="email" autocomplete="username" inputmode="email" required spellcheck="false" />
    <x-button variant="primary" type="submit" block>{{ __('Giriş Kodu Gönder') }}</x-button>
  </form>
  <p class="form-alt">{{ tagged(__('Şifrenizi biliyor musunuz? <0>Giriş Yapın</0>'), ['<a href="'.e(route('login')).'">']) }}</p>
@endif
</x-layouts.auth>
