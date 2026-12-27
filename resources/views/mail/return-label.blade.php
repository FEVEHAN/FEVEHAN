@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('İade Kodunuz Hazır') }}</x-mail.heading>
<x-mail.paragraph>{{ $intro }}</x-mail.paragraph>
<x-mail.box>{{ $summary }}</x-mail.box>
@unless ($pickup)
<x-mail.paragraph>{{ __('Şubede kodu söylemeniz yeterli; etiket şubede basılır.') }}</x-mail.paragraph>
@endunless
<x-mail.rows :rows="$rows" />
@if ($exchange)
<x-mail.paragraph>{{ $pickup
    ? __('Değişim ürününüz paketiniz kuryeye verildiği gün kargoya verilir; iadenin depomuza ulaşmasını beklemezsiniz.')
    : __('Değişim ürününüz paketiniz şubede okutulduğu gün kargoya verilir; iadenin depomuza ulaşmasını beklemezsiniz.') }}</x-mail.paragraph>
@endif
<x-mail.button :href="$trackUrl">{{ __('İadeyi Takip Et') }}</x-mail.button>
@if ($hasCode && ! $pickup)
<x-mail.paragraph muted small>{{ $hasAccount
    ? __('Son gönderim tarihi geçerse hesabınızdan yeni kod alabilirsiniz.')
    : __('Son gönderim tarihi geçerse bu e-postayı yanıtlayın; size yeni kod gönderelim.') }}</x-mail.paragraph>
@endif
@endsection
