@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Hesabınız Silindi') }}</x-mail.heading>
<x-mail.paragraph>{{ __('İsteğiniz üzerine hesabınızı ve kişisel verilerinizi sildik. Kayıtlı adresleriniz, kartlarınız, favorileriniz ve iletişim izinleriniz kaldırıldı.') }}</x-mail.paragraph>
<x-mail.box>{{ __('Vergi Usul Kanunu ve Türk Ticaret Kanunu gereği sipariş ve fatura kayıtları 10 yıl saklanır; bu kayıtlar yalnızca yasal yükümlülük için kullanılır ve pazarlamada kullanılmaz.') }}</x-mail.box>
<x-mail.paragraph>{{ __('Yeniden alışveriş yaparsanız siparişinizle birlikte yeni bir hesap açılır.') }}</x-mail.paragraph>
<x-mail.paragraph muted small>{{ __('Bu isteği siz yapmadıysanız hemen bu e-postayı yanıtlayın.') }}</x-mail.paragraph>
@endsection
