@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('İadeniz Tamamlandı') }}</x-mail.heading>
<x-mail.paragraph>{{ $intro }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
<x-mail.paragraph muted small>{{ $returnRequest->refund_to === 'store_credit'
    ? __('Bakiyeyi ödeme adımında hediye kartı koduyla kullanabilirsiniz.')
    : __('Tutarın kart ekstrenize yansıması bankanıza göre 2–10 iş günü sürebilir.') }}</x-mail.paragraph>
<x-mail.button :href="route('return-detail', $returnRequest)" secondary>{{ __('İade Detayını Görüntüle') }}</x-mail.button>
@endsection
