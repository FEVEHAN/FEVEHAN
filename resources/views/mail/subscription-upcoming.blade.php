@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Sonraki Gönderiminiz :count Gün Sonra', ['count' => App\Mail\SubscriptionUpcoming::NOTICE_DAYS]) }}</x-mail.heading>
<x-mail.paragraph>{{ __(':product dolum aboneliğinizin sonraki gönderimi :date:suffix hazırlanacak.', ['product' => $scent, 'date' => $deliveryDay, 'suffix' => $deliveryDaySuffix]) }}</x-mail.paragraph>
<x-mail.order-lines :lines="$lines" />
<x-mail.rows :rows="$rows" />
<x-mail.paragraph>{{ __('Hâlâ yeterince dolumunuz varsa bu gönderimi atlayın; abonelik bir sonraki tarihte devam eder.') }}</x-mail.paragraph>
<x-mail.button :href="route('subscription.skip', $subscription)" secondary position="first">{{ __('Bu Gönderimi Atla') }}</x-mail.button>
<x-mail.button :href="route('subscription-detail', $subscription)" secondary position="last">{{ __('Aboneliğimi Yönet') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Değişiklik için son gün :date. Sonra kartınızdan ücret alınır.', ['date' => $deadline]) }}</x-mail.paragraph>
@endsection
