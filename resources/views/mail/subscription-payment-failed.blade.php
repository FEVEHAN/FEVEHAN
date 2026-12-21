@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Abonelik Ödemeniz Alınamadı') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':product dolum aboneliğinizin ödemesini kartınızdan alamadık. Gönderimi bekletiyoruz.', ['product' => $scent]) }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
<x-mail.box tone="warning">{{ __('Kartınızı :count gün içinde güncellerseniz gönderim kaldığı yerden devam eder. Güncellenmezse abonelik duraklatılır; iptal edilmez.', ['count' => App\Mail\SubscriptionPaymentFailed::GRACE_DAYS]) }}</x-mail.box>
<x-mail.button :href="route('payment-methods')">{{ __('Kartımı Güncelle') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Kart bilgilerinizi e-postayla ya da telefonla hiçbir zaman istemeyiz.') }}</x-mail.paragraph>
@endsection
