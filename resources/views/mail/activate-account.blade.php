@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')
@use('App\Mail\Support\SignedLinks')

@section('body')
<x-mail.heading>{{ __('Hesabınız Açıldı: Şifrenizi Belirleyin') }}</x-mail.heading>
<x-mail.paragraph>{{ filled($user->first_name)
    ? __('Merhaba :name, :number numaralı siparişinizle birlikte hesabınız açıldı. Adresiniz ve siparişiniz hesabınızda; puanlarınız da işledi. Giriş için bir şifre belirlemeniz yeterli.', ['name' => $user->first_name, 'number' => $order->number])
    : __(':number numaralı siparişinizle birlikte hesabınız açıldı. Adresiniz ve siparişiniz hesabınızda; puanlarınız da işledi. Giriş için bir şifre belirlemeniz yeterli.', ['number' => $order->number]) }}</x-mail.paragraph>
<x-mail.paragraph>{{ MailText::tagged(__('• Sipariş ve kargo durumunu takip edin.<0/>• İade talebini birkaç adımda oluşturun.<1/>• Faturalarınızı indirin.<2/>• Puanlarınızı sonraki alışverişte kullanın.'), ['<br>', '<br>', '<br>']) }}</x-mail.paragraph>
<x-mail.button :href="SignedLinks::activateAccount($user)">{{ __('Şifremi Belirle') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Bağlantı :count gün geçerlidir ve bir kez kullanılır; aynı bağlantı SMS ile de gönderildi. Süresi dolarsa giriş sayfasındaki “Şifremi Unuttum” ile yenisini alın. Hesap istemiyorsanız Hesap Bilgilerim sayfasından silebilirsiniz; siparişiniz etkilenmez.', ['count' => SignedLinks::ACTIVATION_DAYS]) }}</x-mail.paragraph>
@endsection
