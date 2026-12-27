@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')

@section('body')
@php($brand = config('shop.brand'))
<x-mail.heading>{{ __('Size Bir Hediye Yolda') }}</x-mail.heading>
<x-mail.paragraph>{{ filled($recipientName)
    ? __('Merhaba :name, :sender size :brand:suffix bir hediye gönderdi. Paket kargoda.', ['name' => $recipientName, 'sender' => $sender, 'brand' => $brand, 'suffix' => tr_suffix($brand, 'ablative')])
    : __(':sender size :brand:suffix bir hediye gönderdi. Paket kargoda.', ['sender' => $sender, 'brand' => $brand, 'suffix' => tr_suffix($brand, 'ablative')]) }}</x-mail.paragraph>
@if (filled($order->gift_message))
<x-mail.box>{{ filled($sender)
    ? MailText::tagged(__('“:message”<0/><1>:name</1>', ['message' => $order->gift_message, 'name' => $sender]), ['<br>', MailText::muted()])
    : __('“:message”', ['message' => $order->gift_message]) }}</x-mail.box>
@endif
<x-mail.rows :rows="$rows" />
@if (filled($receiptUrl ?? null))
<x-mail.button :href="$trackingUrl" position="first">{{ __('Kargoyu Takip Et') }}</x-mail.button>
<x-mail.button :href="$receiptUrl" secondary position="last">{{ __('Hediye Fişini Aç') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Hediye fişiyle ürünü fiyatını görmeden değiştirebilir ya da iade edebilirsiniz. Fişi açarsanız hediyenin ne olduğunu görürsünüz.') }}</x-mail.paragraph>
@else
<x-mail.button :href="$trackingUrl">{{ __('Kargoyu Takip Et') }}</x-mail.button>
@endif
<x-mail.paragraph muted small>{{ __('Sürprizi bozmamak için ürün ve fiyat bilgisi bu e-postada yok. E-posta adresinizi yalnızca bu bildirim için kullandık.') }}</x-mail.paragraph>
@endsection
