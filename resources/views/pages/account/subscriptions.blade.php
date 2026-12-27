{{--
    Aboneliklerim (pages_account.subscriptions): each refill subscription
    with its next delivery and cycle (reminder, payment, shipping,
    delivery), its controls (skip, send now, how often, pause, cancel) and
    its details; how a subscription works, the past deliveries, the
    questions; beside it what the subscriptions have saved. The same view
    draws one subscription on its own page (single).
--}}
@php
    use App\Domain\Subscriptions\SubscriptionManager;
    use App\Enums\OrderStatus;
    use App\Enums\SubscriptionStatus;

    $manager = app(SubscriptionManager::class);
    $today = now()->toImmutable()->startOfDay();
    $discountPercent = (int) config('shop.subscription.discount');
    $intervals = collect((array) config('shop.subscription.intervals'))->mapWithKeys(fn ($months): array => [(int) $months => (int) $months === 1 ? __('Her Ay') : __(':count Ayda Bir', ['count' => (int) $months])])->all();
    $pauses = collect(SubscriptionManager::PAUSE_MONTHS)->mapWithKeys(fn (int $months): array => [$months => trans_choice('{1} :count Ay|[2,*] :count Ay', $months, ['count' => $months])])->all();
    $cancelReasons = collect(SubscriptionManager::CANCEL_REASONS)->map(fn (string $label): string => __($label))->all();
    $delivered = $subscriptions->flatMap(fn ($subscription) => $subscription->orders)
        ->reject(fn ($order): bool => in_array($order->status, [OrderStatus::Cancelled, OrderStatus::PendingPayment], true));
    $saved = 0;
    $shippingSaved = 0;
    $points = 0;
    foreach ($delivered as $deliveredOrder) {
        $saved += (int) $deliveredOrder->items->sum(fn ($item): int => max(0, ((int) $item->compare_at_price - (int) $item->unit_price) * (int) $item->quantity));
        $shippingSaved += (int) $deliveredOrder->subtotal < (int) config('shop.free_shipping') ? (int) config('shop.shipping_fee') : 0;
        $points += $deliveredOrder->pointsToEarn();
    }
    $tier = auth()->user()?->loyaltyAccount?->tier;
    $title = $single ? $single->number : __('Aboneliklerim');
    $helpNumber = ($single ?? $subscriptions->first())?->number;
@endphp
<x-layouts.account :title="$title" current="subscriptions" :description="$single ? null : __('Dolum aboneliğiniz: sonraki gönderim, ödeme, kazancınız; atlayın, erteleyin, duraklatın.')">
@include('pages.account.partials.flash')
@if ($subscriptions->isEmpty())
              <x-empty-state icon="refresh" :title="__('Aboneliğiniz Yok')">{{ __('Dolum ürünlerine abone olun; her gönderimde :percent indirim, kargo hep ücretsiz, taahhüt yok.', ['percent' => percent($discountPercent)]) }}<x-slot:actions><x-button variant="primary" :href="route('refill-program')">{{ __('Dolum Programı') }}</x-button></x-slot:actions></x-empty-state>
@else
              <div class="split">
                <div class="stack stack--xl">
@foreach ($subscriptions as $subscription)
@php
    $suffix = $loop->first ? '' : '-'.$loop->iteration;
    $variant = $subscription->variant;
    $product = $variant?->product;
    $price = (int) $subscription->unit_price * (int) $subscription->quantity;
    $listPrice = (int) ($variant?->price ?? 0) * (int) $subscription->quantity;
    $status = $subscription->status;
    $cycle = $manager->cycle($subscription);
    $next = $cycle['ship'];
    $daysTo = (int) $today->diffInDays($next, false);
    $card = $subscription->paymentMethod;
    $cardName = $card ? trim(\App\Models\Payment::brandName($card->brand).' •••• '.$card->last4) : null;
    $address = $subscription->address;
    $range = \App\Domain\Orders\DeliveryPlan::range($cycle['delivery_from'], $cycle['delivery_to']);
    $panel = match ($status) {
        SubscriptionStatus::Active => [
            'icon' => 'refresh',
            'tone' => 'success',
            'title' => __('Sonraki Gönderim :date', ['date' => date_text($next, 'day')]),
            'text' => ($daysTo <= 0 ? __('Bugün.') : ($daysTo === 1 ? __('Yarın.') : __(':count gün sonra.', ['count' => $daysTo]))).' '.($cycle['payment']->greaterThanOrEqualTo($today)
                ? __(':date:suffix kadar atlayabilir, erteleyebilir ya da değiştirebilirsiniz; o gün :amount kartınızdan çekilir.', ['date' => date_text($cycle['payment'], 'day'), 'suffix' => tr_suffix(date_text($cycle['payment'], 'day'), 'dative'), 'amount' => money($price)])
                : __('Ödeme alındı; gönderim hazırlanıyor.')),
        ],
        SubscriptionStatus::Paused => [
            'icon' => 'pause',
            'tone' => 'warning',
            'title' => __('Duraklatıldı'),
            'text' => $subscription->paused_until
                ? __('Gönderimler :date:suffix kendiliğinden başlar; 3 gün önce e-posta alırsınız.', ['date' => date_text($subscription->paused_until, 'day'), 'suffix' => tr_suffix(date_text($subscription->paused_until, 'day'))])
                : __('Devam ettirdiğinizde gönderimler yeniden başlar.'),
        ],
        default => [
            'icon' => 'close',
            'tone' => null,
            'title' => __('İptal Edildi'),
            'text' => $subscription->cancelled_at
                ? __(':date:suffix iptal edildi. Aynı ürüne istediğiniz zaman yeniden abone olabilirsiniz.', ['date' => date_text($subscription->cancelled_at), 'suffix' => tr_suffix(date_text($subscription->cancelled_at))])
                : __('Aynı ürüne istediğiniz zaman yeniden abone olabilirsiniz.'),
        ],
    };
    $details = [
        [__('Ürün'), implode(' · ', array_filter([$product?->name, $variant?->label, __(':count adet', ['count' => (int) $subscription->quantity])], 'filled'))],
        [__('Sıklık'), $subscription->interval_label],
        [__('Tutar'), new \Illuminate\Support\HtmlString('<strong>'.e(money($price)).'</strong><span class="text-secondary"><s>'.e(money($listPrice)).'</s> · '.e(__(':percent indirim, kargo ücretsiz', ['percent' => percent((int) $subscription->discount)])).'</span>')],
        ['label' => __('Ödeme Yöntemi'), 'value' => $cardName ?? __('Kart seçilmedi'), 'action' => ['href' => route('payment-methods'), 'text' => __('Değiştir'), 'hidden' => __(': ödeme kartı')]],
        ['label' => __('Adres'), 'value' => $address ? implode(' · ', array_filter([$address->title, trim(($address->district?->name ?? '').' / '.($address->city?->name ?? ''), ' /')], 'filled')) : __('Adres seçilmedi'), 'action' => ['href' => route('addresses'), 'text' => __('Değiştir'), 'hidden' => __(': teslimat adresi')]],
        [__('Başlangıç'), __(':date · taahhüt yok', ['date' => date_text($subscription->started_at ?? $subscription->created_at)])],
    ];
    $history = $subscription->orders->map(fn ($order): array => [
        'label' => date_text($order->placed_at),
        'href' => route('order-detail', $order),
        'meta' => $order->number.' · '.\App\Domain\Orders\OrderSummary::total($order),
        'end' => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-badge :variant="$variant">{{ $label }}</x-badge>', ['variant' => $order->status->badgeVariant(), 'label' => $order->status->label()])),
    ])->all();
@endphp
                  <x-order-status :icon="$panel['icon']" :tone="$panel['tone']" :title="$panel['title']" :text="$panel['text']" :heading-id="'os-title'.$suffix">
@if ($status === SubscriptionStatus::Active)
                    <x-order-track :stage="$cycle['stage']" labelled :labels="[
                        __(':date · Hatırlatma', ['date' => date_text($cycle['reminder'], 'day')]),
                        __(':date · Ödeme', ['date' => date_text($cycle['payment'], 'day')]),
                        __(':date · Kargo', ['date' => date_text($cycle['ship'], 'day')]),
                        __(':date · Teslim', ['date' => $range]),
                    ]" />
<x-slot:foot><form class="cluster" action="{{ route('subscription.update', $subscription) }}" method="post">@csrf<x-button size="sm" type="submit" name="skip_next" value="1">{{ __('Bu Gönderimi Atla') }}</x-button><x-button size="sm" type="submit" name="send_now" value="1">{{ __('Şimdi Gönder') }}</x-button><x-button size="sm" type="button" command="show-modal" :commandfor="'sub-interval-dialog'.$suffix" aria-haspopup="dialog">{{ __('Sıklığı Değiştir') }}</x-button><x-button size="sm" type="button" command="show-modal" :commandfor="'sub-pause-dialog'.$suffix" aria-haspopup="dialog">{{ __('Duraklat') }}</x-button></form></x-slot:foot>
@elseif ($status === SubscriptionStatus::Paused)
<x-slot:foot><form class="cluster" action="{{ route('subscription.update', $subscription) }}" method="post">@csrf<x-button variant="primary" size="sm" type="submit" name="resume" value="1">{{ __('Devam Ettir') }}</x-button><x-button size="sm" type="button" command="show-modal" :commandfor="'sub-interval-dialog'.$suffix" aria-haspopup="dialog">{{ __('Sıklığı Değiştir') }}</x-button></form></x-slot:foot>
@elseif ($product)
<x-slot:foot><x-button size="sm" icon-start="refresh" :href="$product->url">{{ __('Yeniden Abone Ol') }}</x-button></x-slot:foot>
@endif
                  </x-order-status>
                  <article class="card stack stack--md" aria-labelledby="sub-{{ $loop->iteration }}">
                    <div class="line-item">
                      <div class="line-item__media"><x-media :image="$product?->images->first()" :shape="$product?->shape" :tone="$product?->tone" place="thumb-80" alt="" /></div>
                      <div class="line-item__body">
                        <div class="line-item__top">
                          <div class="stack stack--xs">
                            <h2 class="line-item__title" id="sub-{{ $loop->iteration }}">@if ($product)<a href="{{ $product->url }}">{{ $product->name }}</a>@else{{ $subscription->number }}@endif</h2>
                            <span class="line-item__meta">{{ __('Dolum aboneliği · :interval', ['interval' => in_sentence((string) $subscription->interval_label)]) }}</span>
                          </div>
                          <x-badge :variant="$status->badgeVariant()">{{ $status->label() }}</x-badge>
                        </div>
                      </div>
                    </div>
                    <x-kv :items="$details" />
                    <div class="cluster cluster--between">
                      <p class="text-sm text-secondary">{{ __('Kokuyu değiştirmek isterseniz aynı boyuttaki her dolum seçilebilir.') }}</p>
@if ($status !== SubscriptionStatus::Cancelled)
                      <x-button variant="tertiary" size="sm" type="button" command="show-modal" :commandfor="'sub-cancel-dialog'.$suffix" aria-haspopup="dialog">{{ __('Aboneliği İptal Et') }}</x-button>
@endif
                    </div>
                  </article>
@if ($history !== [])
                  <section class="stack stack--md" aria-labelledby="sub-history{{ $suffix }}">
                    <h2 class="title-md" id="sub-history{{ $suffix }}">{{ __('Geçmiş Gönderimler') }}</h2>
                    <x-list :rows="$history" :label="__('Geçmiş Gönderimler')" />
                  </section>
@endif
@endforeach
                  <section class="stack stack--md" aria-labelledby="sub-how">
                    <h2 class="title-md" id="sub-how">{{ __('Abonelik Nasıl İşler?') }}</h2>
                    <x-value-list pair :items="[
                        ['percent', __('Her Gönderimde :percent', ['percent' => percent($discountPercent)]), __('Abonelik fiyatı, o günkü satış fiyatından hesaplanır; kampanya daha ucuzsa ucuz olan geçerli.')],
                        ['truck', __('Kargo Hep Ücretsiz'), __('Tutardan bağımsız; gönderimler 1–2 iş gününde kapınızda.')],
                        ['mail', __('3 Gün Önce Hatırlatma'), __('Ödeme alınmadan önce e-posta; atlamak ya da değiştirmek tek tık.')],
                        ['calendar', __('Atla, Ertele, Duraklat'), __('Bir gönderimi atlayın ya da 1–3 ay duraklatın; abonelik kendiliğinden devam eder.')],
                        ['bell', __('Fiyat Değişirse Önce Siz'), __('Fiyat artışını 30 gün önce yazarız; kabul etmezseniz ücretsiz iptal.')],
                        ['close', __('Taahhüt Yok'), __('İstediğiniz an iptal; iptal ücreti ve asgari süre yok.')],
                    ]" />
                  </section>
                  <section class="stack stack--md" aria-labelledby="sub-faq">
                    <h2 class="title-md" id="sub-faq">{{ __('Sık Sorulanlar') }}</h2>
                    <div class="accordion">
                      <x-accordion-item :title="__('Kartımdan ödeme alınamazsa ne olur?')"><p>{{ __('Üç gün boyunca günde bir kez yeniden deneriz ve e-postayla haber veririz. Ödeme alınamazsa o gönderim atlanır; abonelik iptal olmaz.') }}</p></x-accordion-item>
                      <x-accordion-item :title="__('Gelen ürünü iade edebilir miyim?')"><p>{{ trans_choice('{1} Evet. Her gönderim ayrı bir sipariştir; teslimden itibaren :days gün içinde ücretsiz iade edebilirsiniz.|[0,*] Evet. Her gönderim ayrı bir sipariştir; teslimden itibaren :days gün içinde ücretsiz iade edebilirsiniz.', (int) config('shop.return_days'), ['days' => (int) config('shop.return_days')]) }}</p></x-accordion-item>
                      <x-accordion-item :title="__('Tatildeyken gönderim ne olur?')"><p>{{ __('Gönderimi atlayın ya da duraklatın. Ya da yalnız bu gönderim için başka adres seçin; abonelik adresi değişmez.') }}</p></x-accordion-item>
                      <x-accordion-item :title="__('Birden fazla ürüne abone olabilir miyim?')"><p>{{ __('Evet. Aynı gün gönderilen abonelikler tek kolide gelir.') }} <a href="{{ route('refill-program') }}">{{ __('Abone olunabilen ürünler') }}</a></p></x-accordion-item>
                    </div>
                  </section>
                  <p class="text-sm text-secondary">{{ tagged(__('Abonelik koşulları <0>mesafeli satış sözleşmesinde</0>.'), ['<a href="'.e(route('legal')).'#m5">']) }}</p>
                </div>
                <aside class="stack stack--md split__sticky" aria-label="{{ __('Abonelik kazancı') }}">
                  <section class="card stack stack--md" aria-labelledby="sub-gain">
                    <h2 class="title-sm" id="sub-gain">{{ __('Aboneliğinizle') }}</h2>
                    <p class="member-card__value numeric">{{ money($saved + $shippingSaved) }}</p>
                    <x-kv :items="[
                        [__('Gönderim'), number_text($delivered->count())],
                        [__('İndirim'), money($saved)],
                        [__('Kargo'), money($shippingSaved)],
                        [__('Kazanılan Puan'), number_text($points)],
                    ]" />
                    <p class="text-sm text-secondary">{{ match (true) { $tier === null => __('Bugüne kadar tasarrufunuz.'), $tier->hasOwnName() => __('Bugüne kadar tasarrufunuz. Her gönderim, :tier üyeliğiniz için harcamaya da sayılır.', ['tier' => $tier->label()]), default => __('Bugüne kadar tasarrufunuz. Her gönderim, üyeliğiniz için harcamaya da sayılır.') } }}</p>
                  </section>
@if ($helpNumber)
                  @include('pages.account.partials.help-card', ['number' => $helpNumber])
@endif
                </aside>
              </div>
@endif
<x-slot:after>
@foreach ($subscriptions->reject(fn ($subscription): bool => $subscription->status === SubscriptionStatus::Cancelled) as $subscription)
@php($suffix = $loop->first ? '' : '-'.$loop->iteration)
<x-dialog :id="'sub-interval-dialog'.$suffix" :title="__('Gönderim Sıklığı')" split>
<x-slot:body :id="'sub-interval-form'.$suffix" class="stack stack--md" :action="route('subscription.update', $subscription)" method="post">@csrf<x-segmented name="interval" :options="$intervals" :value="$subscription->interval_months" :legend="__('Ne sıklıkla gelsin?')" /><p class="text-sm text-secondary">{{ __('Sonraki gönderim tarihi yeni sıklığa göre hesaplanır.') }}</p></x-slot:body>
<x-slot:footer><x-button command="close" :commandfor="'sub-interval-dialog'.$suffix">{{ __('Vazgeç') }}</x-button><x-button variant="primary" type="submit" :form="'sub-interval-form'.$suffix">{{ __('Kaydet') }}</x-button></x-slot:footer>
</x-dialog>
@if ($subscription->status === SubscriptionStatus::Active)
<x-dialog :id="'sub-pause-dialog'.$suffix" :title="__('Aboneliği Duraklat')" split>
<x-slot:body :id="'sub-pause-form'.$suffix" class="stack stack--md" :action="route('subscription.update', $subscription)" method="post">@csrf<x-segmented name="pause_months" :options="$pauses" :value="1" :legend="__('Ne kadar süreyle?')" /><p class="text-sm text-secondary">{{ __('Süre bitince gönderimler kendiliğinden devam eder; 3 gün önce e-posta alırsınız.') }}</p></x-slot:body>
<x-slot:footer><x-button command="close" :commandfor="'sub-pause-dialog'.$suffix">{{ __('Vazgeç') }}</x-button><x-button variant="primary" type="submit" :form="'sub-pause-form'.$suffix">{{ __('Duraklat') }}</x-button></x-slot:footer>
</x-dialog>
@endif
<x-dialog :id="'sub-cancel-dialog'.$suffix" :title="__('Aboneliği iptal etmek istiyor musunuz?')" split>
<x-slot:body :id="'sub-cancel-form'.$suffix" class="stack stack--md" :action="route('subscription.update', $subscription)" method="post">@csrf<p>{{ __('Sonraki gönderimler durur; ücret alınmaz. Gönderilmiş siparişler etkilenmez.') }}</p><x-field :label="__('Neden iptal ediyorsunuz?')" name="reason" :id="'sub-cancel-reason'.$suffix" optional><x-select name="reason" :id="'sub-cancel-reason'.$suffix" :options="$cancelReasons" :placeholder="__('Seçin')" /></x-field></x-slot:body>
<x-slot:footer><x-button command="close" :commandfor="'sub-cancel-dialog'.$suffix">{{ __('Vazgeç') }}</x-button><x-button variant="danger" type="submit" :form="'sub-cancel-form'.$suffix" name="cancel" value="1">{{ __('Aboneliği İptal Et') }}</x-button></x-slot:footer>
</x-dialog>
@endforeach
</x-slot:after>
</x-layouts.account>
