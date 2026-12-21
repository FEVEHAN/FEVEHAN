@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('İadeniz Bize Ulaştı') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':number numaralı iadenizdeki ürün bize ulaştı. Kontrol en geç :count iş günü sürer.', ['number' => $returnRequest->number, 'count' => App\Mail\ReturnArrived::INSPECTION_DAYS]) }}</x-mail.paragraph>
<x-mail.order-lines :lines="$lines" />
@if ($refund)
<x-mail.rows :rows="$rows" />
@endif
<x-mail.paragraph>{{ $next }}</x-mail.paragraph>
<x-mail.button :href="route('return-detail', $returnRequest)" secondary>{{ __('İade Detayını Görüntüle') }}</x-mail.button>
@endsection
