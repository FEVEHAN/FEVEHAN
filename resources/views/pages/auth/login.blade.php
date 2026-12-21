@php
    /*
     * Sign in (pages_account.login): e-mail and password, "remember me"
     * on by default, the way back to a forgotten password; or a passkey
     * (shown once the browser supports it) or a one-time code by e-mail.
     * A refused sign-in never says which field was wrong (50-security.md):
     * the message sits above the form. The aside says what the account
     * gives (MemberPerks) and how a guest order is followed.
     */
    $failed = $errors->first('credentials');
@endphp
<x-layouts.auth :title="__('Giriş Yap')" :description="__('Hesabınızla siparişlerinizi takip eder, puan kazanır ve ödemeyi bir dakikada tamamlarsınız.')">
  <div class="auth-layout__head">
    <h2 class="title-md">{{ __('Tekrar Hoş Geldiniz') }}</h2>
    <p class="auth-layout__lead">{{ __('E-posta adresiniz ve şifrenizle girin.') }}</p>
  </div>
@if (session('status'))
  <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
  <form class="form" action="{{ route('login.store') }}" method="post" data-submit-once>
    @csrf
    <x-error-summary :title="__('Giriş Yapılamadı')" :errors="filled($failed) ? [[$failed, '#login-email']] : []" />
    <x-field :label="__('E-posta')" name="email" id="login-email" type="email" autocomplete="username webauthn" inputmode="email" required spellcheck="false" />
    <x-password-field id="login-password" :label="__('Şifre')" autocomplete="current-password" />
    <div class="cluster cluster--between"><x-choice :label="__('Beni hatırla.')" name="remember" :checked="old('email') === null || old('remember') !== null" compact /><a class="text-link text-sm" href="{{ route('forgot-password') }}">{{ __('Şifremi Unuttum') }}</a></div>
    <x-button variant="primary" type="submit" block>{{ __('Giriş Yap') }}</x-button>
  </form>
  <p class="divider divider--text">{{ __('ya da') }}</p>
  <div class="stack stack--sm"><button class="button button--block js-only" type="button" data-passkey-login data-options-url="{{ route('passkey.login-options') }}" data-login-url="{{ route('passkey.login') }}"><x-icon name="key" />{{ __('Geçiş Anahtarıyla Giriş Yap') }}</button><x-button :href="route('verify-code')" block icon-start="mail">{{ __('E-postama Giriş Kodu Gönder') }}</x-button></div>
  <p class="form-alt">{{ tagged(__('Hesabınız yok mu? <0>Hesap Oluşturun</0>'), ['<a href="'.e(route('register')).'">']) }}</p>
  <x-slot:aside>
    <h2 class="title-md">{{ __('Hesabınızla Gelenler') }}</h2>
    <x-value-list stacked :items="\App\Domain\Auth\MemberPerks::items()" />
    <div class="card stack stack--sm">
      <h3 class="title-sm">{{ __('Giriş Yapmadan Sipariş Verdiyseniz') }}</h3>
      <p class="text-sm text-secondary">{{ __('Sipariş numaranız ve e-postanızla durumunu görün. Hesabınız siparişle açıldı; şifreniz yoksa “Şifremi Unuttum” ile belirleyin.') }}</p>
      <div><x-button size="sm" icon-start="truck" :href="route('order-tracking')">{{ __('Siparişimi Takip Et') }}</x-button></div>
    </div>
  </x-slot:aside>
</x-layouts.auth>
