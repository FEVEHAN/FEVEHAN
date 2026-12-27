{{--
    The shopping assistant (design-system/src/pages_content.py › assistant):
    the conversation (App\Domain\Assistant\Conversations; answers worked out
    from the shop's own pages, no outside service) with one-tap questions,
    and beside it who answers what, the hours, this conversation (e-mail it,
    delete it) and the other ways to reach us. A question posts to the page
    and comes back to the composer (PRG).
--}}
@php
    $title = $record?->title ?? __('Alışveriş Asistanı');
    $pageTitle = $errors->any() ? __('Hata: :title', ['title' => $title]) : $title;
    $sanitizer = app(\App\Domain\Content\HtmlSanitizer::class);
    $user = $storefront->user();
    $customerInitials = $user ? collect([$user->first_name, $user->last_name])->filter()->map(fn (string $name): string => mb_substr($name, 0, 1))->implode('') : null;
    $actionError = $errors->first('form') ?: $errors->first('action');
@endphp
<x-layouts.store :title="$pageTitle" :description="$record?->description ?? __('Koku seçimi ve kullanım sorularına yapay zekâ destekli yanıtlar; sipariş için canlı destek.')" current="explore" :back="route('help')">
<x-page-header :title="$title" :description="__('Koku seçimi, kullanım ve bakım sorularınıza anında yanıt; sipariş ve iade için temsilcimize bağlanırsınız.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Yardım'), route('help')], [__('Asistan'), null]]" />
<div class="container">
<div class="split split--wide-aside">
<div class="stack stack--md">
<div class="chat" @if ($waiting) data-chat data-chat-channel="private-{{ $conversation->channel() }}" @if ($socket) data-chat-socket="{{ json_encode($socket) }}" @endif @endif>
<div class="chat__header" id="temsilci">
@if ($agent)
<p class="chat__title">{{ __(':name · Müşteri Deneyimi', ['name' => \App\Domain\Assistant\LiveSupport::name($agent)]) }}</p>
<x-status tone="success">{{ __('Çevrim İçi') }}</x-status>
@elseif ($ahead !== null)
<p class="chat__title">{{ __('Müşteri Deneyimi · :number', ['number' => $conversation->contactRequest?->number]) }}</p>
<x-status tone="warning">{{ $ahead === 0 ? __('Sıradaki sizsiniz') : trans_choice('Sizden önce :count kişi var', $ahead, ['count' => $ahead]) }}</x-status>
@elseif ($handedOver)
<p class="chat__title">{{ __('Müşteri Deneyimi · :number', ['number' => $conversation->contactRequest?->number]) }}</p>
<x-status :tone="$liveOpen ? 'info' : 'warning'">{{ $liveOpen ? __('Görüşme Bitti') : __('Mesai Dışı') }}</x-status>
@else
<p class="chat__title">{{ __('Alışveriş Asistanı') }}</p>
<x-status tone="success">{{ __('Çevrim İçi') }}</x-status>
@endif
</div>
<x-conversation :label="__('Asistan ve temsilci ile konuşma')" :typing="$typing">
@foreach ($messages as $message)
@php
    $who = $message['who'] ?? 'ai';
    $at = isset($message['at']) ? \Illuminate\Support\Carbon::parse($message['at'])->setTimezone(config('app.timezone')) : null;
    $shown = collect($message['products'] ?? [])->map(fn (int $id) => $products->get($id))->filter();
@endphp
@if ($who === 'system')
<x-message who="system">{{ $sanitizer->html($message['html'] ?? '') }}@if ($at) · {{ time_text($at) }}@endif</x-message>
@elseif ($who === 'customer')
<x-message who="customer" :author="__('Siz')" :initials="$customerInitials" :time="$at">{{ $message['text'] ?? '' }}</x-message>
@elseif ($who === 'agent')
<x-message who="agent" :author="$message['author'] ?? __('Müşteri Deneyimi')" :time="$at">{{ $message['text'] ?? '' }}</x-message>
@else
<x-message who="ai" :author="__('Alışveriş Asistanı')" :time="$at">{{ $sanitizer->html($message['html'] ?? '') }}@if ($shown->isNotEmpty())<ul class="line-items message__products" role="list">@foreach ($shown as $product)<li><x-product-card :product="$product" row heading="p" :quick-add="false" :quick-view="false" /></li>@endforeach</ul>@endif @if (filled($message['note'] ?? null))<p class="message__note">{{ $message['note'] }}</p>@endif</x-message>
@endif
@endforeach
</x-conversation>
<x-composer id="chat-text" :action="route('assistant.ask')" :placeholder="$waiting ? __('Mesajınızı yazın') : __('Bir soru yazın')" :suggestions="$waiting ? [] : $suggestions" :value="(string) old('message')" />
@error('message')<x-alert kind="danger" role="alert">{{ $message }}</x-alert>@enderror
</div>
<p class="text-xs text-secondary">{{ tagged(__('Asistan yapay zekâ ile yanıt verir ve hata yapabilir; önemli kararlardan önce ürün sayfasını okuyun. <0>Aydınlatma metni</0>'), ['<a href="'.e(route('privacy')).'">']) }}</p>
</div>
<aside class="stack stack--lg split__sticky" aria-label="{{ __('Asistan hakkında') }}">
<section class="card stack stack--md" aria-labelledby="as-can">
<h2 class="title-sm" id="as-can">{{ __('Kim Neyi Yanıtlar?') }}</h2>
<x-value-list stacked :items="[
    ['sparkle', __('Asistan Yanıtlar'), __('Koku seçimi, oda büyüklüğü, yanma süresi, bakım ve kullanım.')],
    ['headset', __('Temsilci Yanıtlar'), __('Sipariş, kargo, iade, ödeme ve fatura; hesabınızı yalnız o görür.')],
    ['lock', __('Kimse Sormaz'), __('Kart numarası, şifre ya da T.C. kimlik numarası istemeyiz; yazmayın.')],
]" />
</section>
<section class="card stack stack--sm" aria-labelledby="as-hours">
<div class="cluster cluster--between cluster--baseline">
<h2 class="title-sm" id="as-hours">{{ __('Saatler') }}</h2>
@if ($liveOpen)<x-status tone="success">{{ __('Şu an açığız') }}</x-status>@else<x-status tone="warning">{{ __('Şu an kapalıyız') }}</x-status>@endif
</div>
<x-kv :items="[
    [__('Asistan'), __('Her saat')],
    [__('Canlı Destek'), $live->weekdays()],
    [__('Yanıt'), __('1 iş günü içinde')],
]" />
<p class="text-sm text-secondary">{{ __('Mesai dışında temsilci isterseniz konuşmanız e-posta talebine dönüşür; ertesi iş günü yanıt veririz.') }}</p>
</section>
<section class="card stack stack--sm" aria-labelledby="as-data">
<h2 class="title-sm" id="as-data">{{ __('Bu Konuşma') }}</h2>
<p class="text-sm text-secondary">{{ trans_choice('{1} :days gün saklanır ve yapay zekâ eğitiminde kullanılmaz.|[0,*] :days gün saklanır ve yapay zekâ eğitiminde kullanılmaz.', (int) (\App\Models\AssistantConversation::KEEP_DAYS), ['days' => \App\Models\AssistantConversation::KEEP_DAYS]) }}</p>
@if (session('status'))
<x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
@if (filled($actionError))
<x-alert kind="danger" role="alert">{{ $actionError }}</x-alert>
@endif
@if ($conversation)
<form class="cluster" action="{{ route('assistant.ask') }}" method="post">@csrf<x-button size="sm" type="submit" name="action" value="email" icon-start="mail">{{ __('E-postama Gönder') }}</x-button><x-button variant="tertiary" size="sm" type="submit" name="action" value="delete" icon-start="trash">{{ __('Konuşmayı Sil') }}</x-button></form>
@endif
</section>
<section class="stack stack--sm" aria-labelledby="as-other">
<h2 class="title-sm" id="as-other">{{ __('Başka Yoldan') }}</h2>
<x-shell.contact-channels variant="list-plain" :channels="[
    $storefront->channel('whatsapp', __('Genellikle 1 saat içinde yanıt')),
    $storefront->channel('phone'),
    $storefront->channel('mail'),
]" />
</section>
</aside>
</div>
</div>
</x-layouts.store>
