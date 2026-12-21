{{--
    Partial outage (styleguide › Güven ve Akış Kalıpları › Kısmi Kesinti):
    the step whose service is slow or down says so and offers the other way;
    the rest of the shop goes on. service: a StatusBoard key. The state
    comes from the panel (Ayarlar › Sistem Durumu) and the live checks, so
    the notice leaves by itself.
--}}@props(['service'])
@php
    $health = app(\App\Domain\Status\StatusBoard::class)->health($service);
    [$title, $text] = match ($service) {
        'payment' => $health === \App\Domain\Status\Health::Outage
            ? [__('Kartla Ödeme Şu An Yapılamıyor'), __('Havaleyle ödeyebilir ya da sepetinizi koruyup sonra dönebilirsiniz.')]
            : [__('Kartla Ödeme Şu An Gecikebilir'), __('Bankalardan yanıt geç geliyor. Havaleyle ödeyebilir ya da sepetinizi koruyup sonra dönebilirsiniz.')],
        'shipping' => [__('Kargo Bilgisi Gecikebilir'), __('Kargo firmasından yeni bilgi geç geliyor; gördüğünüz son bilinen durum.')],
        'notifications' => [__('E-postanız Gecikebilir'), __('Siparişiniz alındı; onay e-postası geç gelebilir.')],
        default => [__('Canlı Destek Şu An Yanıt Veremiyor'), __('Bize formdan yazın ya da telefonla arayın.')],
    };
@endphp
@if ($health !== \App\Domain\Status\Health::Operational)
<x-alert :kind="$health->value" :title="$title" {{ $attributes }}>{{ $text }}<x-slot:actions><x-button size="sm" :href="route('status')">{{ __('Sistem Durumunu Gör') }}</x-button></x-slot:actions></x-alert>
@endif
