@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('İadeniz Tamamlandı') }}</x-mail.heading>
<x-mail.paragraph>{{ $intro }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
@foreach ($notes as $note)
<x-mail.paragraph muted small>{{ $note }}</x-mail.paragraph>
@endforeach
<x-mail.button :href="$detailUrl" secondary>{{ __('İade Detayını Görüntüle') }}</x-mail.button>
@endsection
