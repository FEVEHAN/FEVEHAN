@extends('mail.layouts.email')

@section('body')
@use('App\Mail\Support\MailText')
<x-mail.heading>{{ __('Davet Bağlantınız') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Bu e-postayı arkadaşlarınıza iletebilir ya da bağlantıyı kopyalayıp gönderebilirsiniz.') }}</x-mail.paragraph>
<x-mail.box>{{ __('Davet bağlantınız:') }} {{ MailText::tagged('<0>'.e($shownUrl).'</0>', [MailText::link($url)]) }}</x-mail.box>
<x-mail.rows :rows="$rows" />
<x-mail.button :href="route('referral')" secondary>{{ __('Davetlerim') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('İndirim ilk siparişte, :amount ve üzeri sepette geçerlidir. Puanınız, sipariş teslim edilip :days günlük iade süresi bitince hesabınıza geçer.', ['amount' => $minBasket, 'days' => $returnDays]) }}</x-mail.paragraph>
@endsection
