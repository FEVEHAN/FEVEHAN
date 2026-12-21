@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('İade Talebiniz Alındı') }}</x-mail.heading>
<x-mail.paragraph>{{ $intro }}</x-mail.paragraph>
<x-mail.box>{{ $summary }}</x-mail.box>
<x-mail.subheading>{{ __('İade Edilecek Ürün') }}</x-mail.subheading>
<x-mail.order-lines :lines="$lines" />
<x-mail.subheading>{{ __('Sonraki Adımlar') }}</x-mail.subheading>
<x-mail.paragraph>{{ $steps }}</x-mail.paragraph>
@if ($detailUrl)
<x-mail.button :href="$detailUrl" secondary>{{ __('İade Talebini Görüntüle') }}</x-mail.button>
@endif
@endsection
