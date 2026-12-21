@extends('mail.layouts.email')
@use('App\Mail\SubscriptionUpcoming')

@section('body')
<x-mail.heading>{{ __('Aboneliğiniz Başladı') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':product dolum aboneliğiniz başladı. İlk gönderim bugün kargoya verilecek.', ['product' => $scent]) }}</x-mail.paragraph>
<x-mail.order-lines :lines="$lines" />
<x-mail.rows :rows="$rows" />
<x-mail.paragraph>{{ __('Her gönderimden :count gün önce e-posta alırsınız. O tarihe kadar gönderimi atlayabilir, erteleyebilir ya da aboneliği iptal edebilirsiniz; taahhüt yok.', ['count' => SubscriptionUpcoming::NOTICE_DAYS]) }}</x-mail.paragraph>
<x-mail.button :href="route('subscriptions')">{{ __('Aboneliğimi Yönet') }}</x-mail.button>
@endsection
