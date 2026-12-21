{{--
    One live conversation in the panel (AnswerLiveChat). The customer's and
    the agent's words are printed escaped; the assistant's and the system's
    HTML goes through the same sanitizer as on the storefront.
--}}
@php
    $sanitizer = app(\App\Domain\Content\HtmlSanitizer::class);
@endphp
<x-filament-panels::page>
    <div wire:poll.4s="refresh" role="log" aria-label="{{ __('Konuşma') }}" class="grid gap-3">
        @foreach ($this->conversation()->messages as $message)
            @php
                $who = $message['who'] ?? 'ai';
                $time = isset($message['at']) ? \Illuminate\Support\Carbon::parse($message['at'])->setTimezone(config('app.timezone')) : null;
                $at = $time?->format($time->isToday() ? 'H:i' : 'd.m.Y H:i');
                $products = \App\Domain\Assistant\Conversations::productNames($message);
            @endphp
            @if ($who === 'system')
                <p class="text-center text-sm text-gray-500 dark:text-gray-400">{{ $sanitizer->html($message['html'] ?? '') }} @if ($at) · {{ $at }} @endif</p>
            @else
                <div @class(['flex', 'justify-end' => $who === 'agent'])>
                    <div @class([
                        'max-w-2xl border px-3 py-2 text-sm',
                        'border-primary-200 bg-primary-50 dark:border-primary-700 dark:bg-primary-950' => $who === 'agent',
                        'border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900' => $who !== 'agent',
                    ])>
                        <p class="mb-1 text-xs text-gray-500 dark:text-gray-400">
                            {{ $who === 'customer' ? ($this->conversation()->user?->full_name ?? __('Müşteri')) : \App\Domain\Assistant\Conversations::author($message) }}@if ($at) · {{ $at }} @endif
                        </p>
                        @if (in_array($who, ['customer', 'agent'], true))
                            <p class="whitespace-pre-line break-words">{{ $message['text'] ?? '' }}</p>
                        @else
                            <div>{{ $sanitizer->html($message['html'] ?? '') }}</div>
                            @if ($products !== [])
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('Gösterilen ürünler: :products', ['products' => implode(', ', $products)]) }}</p>
                            @endif
                        @endif
                    </div>
                </div>
            @endif
        @endforeach
    </div>

    @if ($this->canReply())
        <form wire:submit="send" class="grid gap-3">
            <x-filament::input.wrapper :valid="! $errors->has('text')">
                <textarea
                    wire:model.live.debounce.800ms="text"
                    rows="3"
                    maxlength="2000"
                    required
                    aria-label="{{ __('Yanıt') }}"
                    placeholder="{{ __('Yanıtınızı yazın') }}"
                    class="block w-full border-none bg-transparent px-3 py-2 text-sm text-gray-950 outline-none placeholder:text-gray-400 focus:ring-0 dark:text-white"
                ></textarea>
            </x-filament::input.wrapper>
            @error('text')
                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
            @enderror
            <div>
                <x-filament::button type="submit">{{ __('Gönder') }}</x-filament::button>
            </div>
        </form>
    @endif
</x-filament-panels::page>
