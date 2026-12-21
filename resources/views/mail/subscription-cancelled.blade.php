@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Aboneliğiniz İptal Edildi') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':number numaralı :product dolum aboneliğinizi iptal ettik. Sonraki gönderimler yapılmayacak ve ücret alınmayacak.', ['number' => $subscription->number, 'product' => $scent]) }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
<x-mail.paragraph>{{ __('Fikrinizi değiştirirseniz aboneliği ürün sayfasından aynı indirimle yeniden başlatabilirsiniz.') }}</x-mail.paragraph>
<x-mail.button :href="route('product', $product)" secondary>{{ __('Dolum Sayfasına Git') }}</x-mail.button>
@endsection
