@php
    /*
     * Re-authentication (analytics.html › Yeniden Doğrulama): the password
     * again before an e-mail or phone change or a new passkey, when the last
     * sign-in is more than :minutes minutes old. Pasting is allowed.
     */
@endphp
<x-layouts.auth :title="__('Şifrenizi Yeniden Yazın')" :description="__('Güvenliğiniz için bu değişiklikten önce şifrenizi yeniden isteriz.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Hesabım'), route('account')], [__('Şifrenizi Yeniden Yazın'), null]]">
  <div class="auth-layout__head">
    <span class="icon-well"><x-icon name="shield" /></span>
    <h2 class="title-md">{{ __('Şifrenizi Yeniden Yazın') }}</h2>
    <p class="auth-layout__lead">{{ trans_choice('{1} Son :minutes dakikada giriş yapmadınız. Güvenliğiniz için bu değişiklikten önce şifrenizi yeniden isteriz.|[0,*] Son :minutes dakikada giriş yapmadınız. Güvenliğiniz için bu değişiklikten önce şifrenizi yeniden isteriz.', (int) $minutes, ['minutes' => $minutes]) }}</p>
  </div>
  <form class="form" action="{{ route('password.confirm.store') }}" method="post" data-submit-once>
    @csrf
    <x-field :label="__('Şifre')" name="password" id="cp-password" type="password" autocomplete="current-password" required />
    <x-button variant="primary" type="submit" block>{{ __('Devam Et') }}</x-button>
  </form>
  <p class="form-alt"><a class="text-link" href="{{ route('account-security') }}">{{ __('Vazgeç') }}</a></p>
</x-layouts.auth>
