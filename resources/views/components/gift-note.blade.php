{{-- ui.gift_note: the note card with ready messages. Quick picks (this season first) fill the note with the occasion's first message; “Tüm Mesajlar” opens every occasion. Each message is written once, in the dialog (drawn as it is about to open, data-lazy="open"); a quick pick reads it from there (data-fill-from). The note stays editable and the counter follows. Without JavaScript the picks are hidden and the note is a plain text area. Messages: App\Domain\Cart\GiftMessages. season: the season whose occasion comes first and is marked “Bu Dönem” (default the shop's, App\View\Storefront::season; false: none). Livewire: wire:model* (wire:model.blur="giftMessage") and form go to the text area; the picks and the dialog stay wire:ignore. --}}
@props([
    'id' => 'gift-message',
    'name' => 'gift_message',
    'value' => '',
    'rows' => 3,
    'label' => null,
    'tip' => null,
    'season' => null,
])
@php
    $dialogId = $id.'-ideas';
    $limit = (int) config('shop.gift_wrap.note_chars', 200);
    $value = (string) ($value ?? '');
    $counter = mb_strlen($value).' / '.$limit;
    $occasions = \App\Domain\Cart\GiftMessages::occasions();
    if ($season === null && app()->bound(\App\View\Storefront::class)) {
        $season = app(\App\View\Storefront::class)->season();
    }

    $season = \App\Domain\Cart\GiftMessages::season($season ?: null);
    $quick = \App\Domain\Cart\GiftMessages::quick($season);
    $controlKeys = fn (string $key): bool => $key === 'form' || str_starts_with($key, 'wire:model') || str_starts_with($key, 'x-model') || str_starts_with($key, 'wire:change');
@endphp
<div {{ $attributes->filter(fn ($value, $key) => ! $controlKeys($key))->class(['gift-note']) }}><x-field :label="$label ?? __('Not Kartı')" :name="$name" :id="$id" optional :counter="$counter" :tip="$tip"><x-textarea :id="$id" :name="$name" :rows="$rows" maxlength="{{ $limit }}" aria-describedby="{{ $id }}-counter" :value="$value" {{ $attributes->filter(fn ($value, $key) => $key === 'form' || str_starts_with($key, 'wire:model') || str_starts_with($key, 'x-model') || str_starts_with($key, 'wire:change')) }} /></x-field><div class="gift-note__ideas js-only" role="group" aria-labelledby="{{ $dialogId }}-label" wire:ignore><span class="gift-note__label" id="{{ $dialogId }}-label">{{ __('Hazır Mesajlar') }}</span><div class="gift-note__chips">@foreach ($quick as $occasion)<button class="chip" type="button" data-fill="{{ $id }}" data-fill-from="{{ $dialogId }}-{{ $occasion['key'] }}-1">{{ __($occasion['name']) }}</button>@endforeach<button class="button button--primary button--sm" type="button" command="show-modal" commandfor="{{ $dialogId }}" aria-haspopup="dialog"><x-icon name="sparkle" size="sm" />{{ __('Tüm Mesajlar') }}</button></div></div><dialog class="dialog dialog--wide" id="{{ $dialogId }}" aria-labelledby="{{ $dialogId }}-title" closedby="any" data-gift-ideas="{{ $id }}" wire:ignore><div class="overlay__header"><h2 class="overlay__title" id="{{ $dialogId }}-title">{{ __('Hazır Mesajlar') }}</h2><x-icon-button icon="close" :label="__('Kapat')" command="close" :commandfor="$dialogId" /></div><div class="overlay__bar"><p class="text-sm text-secondary">{{ __('Birini seçin, not kartınıza yazalım; sonra dilediğiniz gibi değiştirin.') }}</p><nav class="gift-ideas__nav" aria-label="{{ __('Özel Günler') }}"><div class="chip-list chip-list--scroll">@foreach ($occasions as $occasion)<a class="chip" href="#{{ $dialogId }}-{{ $occasion['key'] }}" data-gift-jump>{{ __($occasion['name']) }}</a>@endforeach</div></nav></div><div class="overlay__body stack stack--xl" data-lazy="open"><noscript>@foreach ($occasions as $occasion)<section class="gift-ideas__group" id="{{ $dialogId }}-{{ $occasion['key'] }}" aria-labelledby="{{ $dialogId }}-{{ $occasion['key'] }}-title"><div class="gift-ideas__head"><h3 class="gift-ideas__title" id="{{ $dialogId }}-{{ $occasion['key'] }}-title" tabindex="-1">{{ __($occasion['name']) }}</h3>@if ($occasion['key'] === $season)<x-badge variant="accent">{{ __('Bu Dönem') }}</x-badge>@endif</div><ul class="gift-ideas__list" role="list">@foreach ($occasion['messages'] as $message)<li><button class="gift-idea" type="button" data-fill="{{ $id }}" data-fill-close><span class="gift-idea__message" id="{{ $dialogId }}-{{ $occasion['key'] }}-{{ $loop->iteration }}" data-fill-text data-voice="customer">{{ __($message) }}</span><x-icon name="arrow-right" size="sm" class="gift-idea__go" /><x-icon name="check" size="sm" class="gift-idea__check" /></button></li>@endforeach</ul></section>@endforeach</noscript></div></dialog></div>
