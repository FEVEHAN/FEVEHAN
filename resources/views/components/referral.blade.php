{{--
    Invite a friend (pages_account.referral): what both get in one line,
    the three steps, the link to copy and every way to send it (WhatsApp,
    e-mail, the share sheet with JavaScript), then each invite with its
    state. The default slot goes between the two (the stat tiles).
    link: the customer's invite address (route('referral-landing', code),
    a readable code). invites: rows with name (first name and the last
    name's initial only), status (App\Enums\ReferralStatus), opened_at,
    delivered_at (the friend's first order) and points_at (when the points
    become usable). min-basket: the friend's minimum first order, kuruş.
    The customer shares; we never message the friend (İYS, KVKK).
--}}@props([
    'link',
    'invites' => [],
    'minBasket' => 75000,
])
@php
    $loyalty = config('loyalty');
    $turkish = app()->getLocale() === 'tr';
    $locative = ['’ta', '’ta', '’ta', '’da', '’ta', '’da', '’da', '’ta', '’de', '’de', '’da', '’ta'];
    $onDay = function ($date) use ($turkish, $locative): string {
        $date = \Carbon\CarbonImmutable::parse($date);

        return date_text($date, 'day').($turkish ? $locative[$date->month - 1] : '');
    };
    $gift = money((int) $loyalty['referral_friend_discount'], false);
    $whatsapp = 'https://wa.me/?text='.rawurlencode(__('İlk siparişinde :amount indirim: :link', ['amount' => $gift, 'link' => $link]));
    $mail = 'mailto:?subject='.rawurlencode(__(':amount indirim', ['amount' => $gift])).'&body='.rawurlencode($link);
    $steps = [
        [__('Bağlantınızı paylaşın.'), __('WhatsApp, e-posta ya da istediğiniz yerden.')],
        [__('Arkadaşınız :amount indirim alır.', ['amount' => money((int) $loyalty['referral_friend_discount'])]), __('İlk siparişinde, :amount ve üzeri sepette.', ['amount' => money((int) $minBasket)])],
        [trans_choice('{1} Siz :points puan kazanırsınız.|[0,*] Siz :points puan kazanırsınız.', (int) $loyalty['referral'], ['points' => number_text((int) $loyalty['referral'])]), __('Sipariş teslim edilip :days günlük iade süresi bitince.', ['days' => $loyalty['return_window_days']])],
    ];
    $rows = collect($invites)->map(function ($invite) use ($onDay): array {
        $status = data_get($invite, 'status');
        $status = $status instanceof \App\Enums\ReferralStatus ? $status : (\App\Enums\ReferralStatus::tryFrom((string) ($status instanceof \BackedEnum ? $status->value : $status)) ?? \App\Enums\ReferralStatus::Opened);
        $name = (string) data_get($invite, 'name');
        $opened = data_get($invite, 'opened_at');
        $delivered = data_get($invite, 'delivered_at');
        $pointsAt = data_get($invite, 'points_at');
        $meta = match ($status) {
            \App\Enums\ReferralStatus::Opened => $opened
                ? __('Davetinizi :date açtı, henüz sipariş vermedi.', ['date' => $onDay($opened)])
                : __('Davetinizi açtı, henüz sipariş vermedi.'),
            \App\Enums\ReferralStatus::Pending => match (true) {
                $delivered && $pointsAt => __('İlk siparişi :date teslim edildi; puanınız :points hesabınızda.', ['date' => $onDay($delivered), 'points' => $onDay($pointsAt)]),
                (bool) $delivered => __('İlk siparişi :date teslim edildi.', ['date' => $onDay($delivered)]),
                default => __('İlk siparişini verdi; teslim edilip iade süresi bitince puanınız hesabınızda.'),
            },
            \App\Enums\ReferralStatus::Rewarded => $delivered
                ? __('İlk siparişi :date teslim edildi.', ['date' => $onDay($delivered)])
                : __('İlk siparişi teslim edildi.'),
            \App\Enums\ReferralStatus::Cancelled => __('İlk siparişi iptal ya da iade edildi; puan oluşmadı.'),
        };

        return [
            'initial' => mb_substr($name, 0, 1),
            'name' => $name,
            'meta' => $meta,
            'label' => $status->label(),
            'variant' => $status->badgeVariant(),
        ];
    });
@endphp
<section {{ $attributes->class(['card', 'stack', 'stack--lg']) }} aria-labelledby="rf-title"><div class="stack stack--xs"><h2 class="title-md" id="rf-title">{{ trans_choice('{1} Arkadaşınıza :amount, Size :points Puan|[0,*] Arkadaşınıza :amount, Size :points Puan', (int) $loyalty['referral'], ['amount' => money((int) $loyalty['referral_friend_discount']), 'points' => number_text((int) $loyalty['referral'])]) }}</h2><p class="text-secondary">{{ __('Kokularımızı sevdiğiniz birine önerin; ikiniz de kazanın.') }}</p></div><ol class="referral-steps" role="list">@foreach ($steps as [$title, $meta])<li class="referral-step"><span class="referral-step__number" aria-hidden="true">{{ $loop->iteration }}</span><span><strong>{{ $title }}</strong><span class="referral-step__meta">{{ $meta }}</span></span></li>@endforeach</ol><x-copy-field :value="$link" :label="__('Davet Bağlantısı')" url /><div class="cluster"><x-button variant="primary" icon-start="whatsapp" :href="$whatsapp">{{ __('WhatsApp ile Gönder') }}</x-button><x-button icon-start="mail" :href="$mail">{{ __('E-postayla Gönder') }}</x-button><x-button variant="tertiary" icon-start="share" class="js-only" data-share :data-share-url="$link">{{ __('Paylaş') }}</x-button><form action="{{ route('referral.send') }}" method="post" data-submit-once>@csrf<x-button type="submit" variant="tertiary" icon-start="mail">{{ __('Bana E-posta Gönder') }}</x-button></form></div></section>{{ $slot }}<section class="stack stack--md" aria-labelledby="rf-invites"><h2 class="title-md" id="rf-invites">{{ __('Davetleriniz') }}</h2>@if ($rows->isNotEmpty())<ul class="invite-list" role="list">@foreach ($rows as $row)<li class="invite"><x-avatar :initials="$row['initial']" /><span class="invite__body"><span class="invite__name">{{ $row['name'] }}</span><span class="invite__meta">{{ $row['meta'] }}</span></span><x-badge :variant="$row['variant']">{{ $row['label'] }}</x-badge></li>@endforeach</ul><p class="text-sm text-secondary">{{ __('Arkadaşlarınızı yalnız adları ve soyadlarının baş harfiyle görürsünüz; ne aldıklarını göstermeyiz.') }}</p>@else<p class="text-sm text-secondary">{{ __('Bağlantınızla üye olan arkadaşlarınız burada görünür; yalnız adları ve soyadlarının baş harfiyle.') }}</p>@endif</section>
