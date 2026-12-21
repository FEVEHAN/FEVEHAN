@php
    /*
     * Register (pages_account.register): Ad Soyad in one field (split into
     * first and last name on save), e-mail, an optional mobile number with
     * its country, a password with its strength; the marketing consent is
     * its own unticked box (İYS), the membership agreement is accepted with
     * a link to it and to the KVKK notice. After it the member is signed in
     * and the verification e-mail is on its way. The aside: what the
     * account gives and the tiers.
     */
    $welcome = \App\Domain\Auth\WelcomeCoupon::percent();
    $perks = \App\Domain\Auth\MemberPerks::items();

    if ($welcome !== null) {
        array_unshift($perks, ['percent', __('İlk Siparişe %:percent', ['percent' => $welcome]), __('Kod, hesabınızı doğruladığınız anda e-postanızda.')]);
    }

    $description = $welcome !== null
        ? __('Bir dakikada üye olun: ilk siparişinizde %:percent indirim, her alışverişte puan.', ['percent' => $welcome])
        : __('Bir dakikada üye olun: her alışverişte puan, siparişleriniz tek yerde.');
@endphp
<x-layouts.auth :title="__('Hesap Oluştur')" :description="$description">
  <div class="auth-layout__head">
    <h2 class="title-md">{{ __('Üye Olun') }}</h2>
    <p class="auth-layout__lead">{{ __('Adınız, e-postanız ve bir şifre; bir dakika sürer.') }}</p>
  </div>
  <form class="form" action="{{ route('register.store') }}" method="post" data-submit-once>
    @csrf
    <x-field :label="__('Ad Soyad')" name="name" id="reg-name" autocomplete="name" required autocapitalize="words" spellcheck="false" :hint="__('Faturada ve kargoda bu ad yazar.')" />
    <x-field :label="__('E-posta')" name="email" id="reg-email" type="email" autocomplete="email" inputmode="email" required spellcheck="false" :hint="__('Doğrulama kodu bu adrese gelir.')" />
    <x-field :label="__('Cep Telefonu')" id="reg-phone" optional :hint="__('Yalnız sipariş ve kargo bildirimleri için.')"><x-phone-input id="reg-phone" :error="$errors->first('phone')" /></x-field>
    <x-password-field id="reg-password" :label="__('Şifre')" autocomplete="new-password" :hint="__('En az 8 karakter. Uzun bir cümle en güvenlisi.')" />
    <x-password-strength for="reg-password" />
    <x-choice :label="__('Kampanya ve yeniliklerden e-posta ve SMS ile haberdar olmak istiyorum.')" name="marketing_consent" :tip="__('İleti Yönetim Sistemine kaydedilir; istediğiniz zaman vazgeçebilirsiniz.')" />
    <div class="field consent">
      <p class="text-sm">{{ tagged(__('Hesap oluşturmadan önce <0>üyelik sözleşmesini</0> okuyun. Kişisel verileriniz <1>KVKK Aydınlatma Metni</1> kapsamında işlenir.'), ['<a href="'.e(route('membership-agreement')).'">', '<a href="'.e(route('privacy')).'">']) }}</p>
      <x-choice :label="__('Üyelik sözleşmesini okudum, kabul ediyorum.')" name="accept_terms" value="1" required />
@error('accept_terms')
      <span class="field__message field__message--error" id="accept-terms-error"><x-icon name="alert" />{{ $message }}</span>
@enderror
    </div>
    <x-button variant="primary" type="submit" block>{{ __('Hesap Oluştur') }}</x-button>
  </form>
  <p class="form-alt">{{ tagged(__('Zaten üye misiniz? <0>Giriş Yapın</0>'), ['<a href="'.e(route('login')).'">']) }}</p>
  <x-slot:aside>
    <h2 class="title-md">{{ __('Üye Olunca') }}</h2>
    <x-value-list stacked :items="$perks" />
    <div class="card stack stack--md">
      <h3 class="title-sm">{{ __('Üyelik Seviyeleri') }}</h3>
      <x-tier-ladder />
      <a class="link-arrow text-sm" href="{{ route('loyalty-program') }}">{{ __('Puan Programı') }}<x-icon name="arrow-right" size="sm" /></a>
    </div>
  </x-slot:aside>
</x-layouts.auth>
