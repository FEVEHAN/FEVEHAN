@php
    /*
     * The second step of a sign-in (pages_account.two_factor): the six-digit
     * code of the authenticator app, or a recovery code (recovery: true).
     * The customer is not signed in yet; the password was right and the
     * session holds them for ten minutes (TwoFactor::hold).
     */
@endphp
<x-layouts.auth :title="__('İki Adımlı Doğrulama')" :description="__('Hesabınıza girmek için doğrulama uygulamanızdaki kodu yazın.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Giriş Yap'), route('login')], [__('İki Adımlı Doğrulama'), null]]" center>
  <div class="auth-layout__head">
    <span class="icon-well"><x-icon name="shield" /></span>
    <h2 class="title-md">{{ __('İkinci Adım') }}</h2>
    <p class="auth-layout__lead">{{ $recovery ? __('Kurtarma kodlarınızdan birini yazın. Her kod bir kez çalışır.') : __('Doğrulama uygulamanızdaki 6 haneli kodu yazın.') }}</p>
  </div>
@if ($recovery)
  <form class="form" action="{{ route('two-factor.store') }}" method="post" data-submit-once>
    @csrf
    <x-field :label="__('Kurtarma Kodu')" name="recovery_code" id="tf-recovery" autocomplete="off" spellcheck="false" required />
    <x-button variant="primary" type="submit" block>{{ __('Doğrula ve Giriş Yap') }}</x-button>
  </form>
  <p class="form-alt"><a class="text-link" href="{{ route('two-factor') }}">{{ __('Uygulamadaki Kodu Kullan') }}</a></p>
@else
  <form class="form" action="{{ route('two-factor.store') }}" method="post" data-submit-once>
    @csrf
    <x-field :label="__('Doğrulama Kodu')" name="code" id="otp" class="field--center"><x-code-input id="otp" :length="6" /></x-field>
    <x-button variant="primary" type="submit" block>{{ __('Doğrula ve Giriş Yap') }}</x-button>
  </form>
  <p class="form-alt">{{ __('Telefonunuza ulaşamıyor musunuz?') }} <a class="text-link" href="{{ route('two-factor', ['kurtarma' => 1]) }}">{{ __('Kurtarma Kodu Kullanın') }}</a></p>
@endif
  <p class="form-alt"><a class="text-link" href="{{ route('login') }}">{{ __('Girişe Dön') }}</a></p>
</x-layouts.auth>
