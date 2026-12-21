@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')

@section('body')
<x-mail.heading>{{ __('İki Adımlı Doğrulama Açıldı') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Hesabınızda iki adımlı doğrulama açıldı. Yeni bir cihazdan girişte şifrenizden sonra doğrulama uygulamasındaki kod istenecek.') }}</x-mail.paragraph>
<x-mail.box>{{ MailText::tagged(__('<0>Yedek Kodlarınızı Saklayın</0><1/>Telefonunuzu kaybederseniz yedek kodlardan biriyle girebilirsiniz. Kodları güvenlik sayfasından yeniden görebilir ya da yenileyebilirsiniz.'), ['<strong>', '<br>']) }}</x-mail.box>
<x-mail.button :href="route('account-security')" secondary>{{ __('Güvenlik Ayarları') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Bu işlemi siz yapmadıysanız hemen şifrenizi değiştirin ve bu e-postayı yanıtlayın.') }}</x-mail.paragraph>
@endsection
