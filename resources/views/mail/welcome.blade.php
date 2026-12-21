@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')

@section('body')
<x-mail.heading>{{ filled($user->first_name) ? __('Hoş Geldiniz, :name', ['name' => $user->first_name]) : __('Hoş Geldiniz') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Hesabınız hazır. Siparişlerinizi, iadelerinizi ve faturalarınızı tek yerden takip edebilir, favorilerinizi tüm cihazlarınızda görebilirsiniz.') }}</x-mail.paragraph>
<x-mail.subheading>{{ __('Hesabınızla Neler Yapabilirsiniz') }}</x-mail.subheading>
<x-mail.paragraph>{{ MailText::tagged(__('• Siparişinizi kargoya verilene kadar iptal edin.<0/>• İade talebini birkaç adımda oluşturun.<1/>• Dolum aboneliğinizi atlayın, erteleyin ya da durdurun.<2/>• Adres ve kartlarınızı kaydedin.'), ['<br>', '<br>', '<br>']) }}</x-mail.paragraph>
<x-mail.button :href="route('account')">{{ __('Hesabıma Git') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Kampanya e-postası almak isterseniz hesabınızdaki iletişim tercihlerinden izin verebilirsiniz. İzniniz olmadan kampanya e-postası göndermeyiz.') }}</x-mail.paragraph>
@endsection
