@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ $heading }}</x-mail.heading>
<x-mail.paragraph>{{ $intro }}</x-mail.paragraph>
<x-mail.order-lines :lines="$lines" />
<x-mail.rows :rows="$rows" />
@foreach ($notes as $note)
<x-mail.paragraph>{{ $note }}</x-mail.paragraph>
@endforeach
<x-mail.button :href="$action[1]">{{ $action[0] }}</x-mail.button>
@if ($soldOut !== null)
<x-mail.paragraph muted small>{{ __(':product yeniden stoka girdiğinde haber almak isterseniz ürün sayfasındaki “Gelince Haber Ver” butonunu kullanın.', ['product' => $soldOut]) }}</x-mail.paragraph>
@endif
@endsection
