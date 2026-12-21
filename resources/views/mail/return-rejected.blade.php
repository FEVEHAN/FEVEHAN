@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('İadenizi Kabul Edemedik') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':number numaralı iade talebinizdeki ürünü kontrol ettik ve iadeyi kabul edemedik.', ['number' => $returnRequest->number]) }}</x-mail.paragraph>
<x-mail.order-lines :lines="$lines" />
@if ($reasonText)
<x-mail.box tone="warning">{{ $reasonText }}</x-mail.box>
@endif
<x-mail.paragraph>{{ __('Ürünü :count iş günü içinde ücretsiz olarak adresinize geri gönderiyoruz. Karara itiraz etmek isterseniz bu e-postayı yanıtlayın ya da Tüketici Hakem Heyeti’ne başvurabilirsiniz.', ['count' => App\Mail\ReturnRejected::SEND_BACK_DAYS]) }}</x-mail.paragraph>
<x-mail.button :href="route('return-detail', $returnRequest)" secondary>{{ __('İade Detayını Görüntüle') }}</x-mail.button>
@endsection
