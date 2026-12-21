@props([
    'amount',
    'codeEnd' => '••••',
    'expires' => null,
    'sender' => null,
    'small' => false,
    'to' => null,
    'live' => false,
])
@php
    /*
     * Gift card visual (35-component-api.md › Gift Card Visual; ui.py ›
     * gift_card_visual, decision 0096): the card itself, in the accent
     * colour: the shop's mark, who it is for, the amount (its largest
     * text), the code's last four characters and the expiry month (AA/YY),
     * or the sender's name on the recipient's page. One image to the
     * screen reader ("Hediye Kartı, 1.000,00 TL, Ayşe Yılmaz için"); the
     * code and the date are written as text beside it.
     * live: the gift card page's preview; js/fields.js rewrites the amount,
     * the recipient and the month as the form is filled (data-gc-*), and
     * "Alıcının Adı" stays quiet until a name is typed. Its amount is
     * written without kuruş ("1.000 TL"), as the form's amounts.
     */
    $shown = money((int) $amount, ! $live);

    if ($to && $sender) {
        $label = __('Hediye Kartı, :amount, :name için, :sender gönderdi', ['amount' => $shown, 'name' => $to, 'sender' => $sender]);
    } elseif ($to) {
        $label = __('Hediye Kartı, :amount, :name için', ['amount' => $shown, 'name' => $to]);
    } elseif ($sender) {
        $label = __('Hediye Kartı, :amount, :name gönderdi', ['amount' => $shown, 'name' => $sender]);
    } else {
        $label = __('Hediye Kartı, :amount', ['amount' => $shown]);
    }

    // "Ayşe’den", "Ahmet’ten", "Can’dan": the Turkish ablative follows the
    // name's last vowel and last sound.
    $from = function (string $name): string {
        if (app()->getLocale() !== 'tr') {
            return __(':name’den', ['name' => $name]);
        }

        $lower = tr_lower($name);
        preg_match_all('/[aeıioöuü]/u', $lower, $vowels);
        $vowel = end($vowels[0]) ?: 'e';
        $last = mb_substr($lower, -1);
        $consonant = in_array($last, ['f', 's', 't', 'k', 'ç', 'ş', 'h', 'p'], true) ? 't' : 'd';

        return $name.'’'.$consonant.(in_array($vowel, ['a', 'ı', 'o', 'u'], true) ? 'an' : 'en');
    };
@endphp
<div {{ $attributes->class(['gift-card-visual', 'gift-card-visual--sm' => $small]) }} role="img" aria-label="{{ $label }}"{{ $live ? ' data-gc-card' : '' }}><span class="gift-card-visual__brand" aria-hidden="true"><x-brand-mark inverse /><x-icon name="gift" /></span><span class="gift-card-visual__value" aria-hidden="true">@if ($to)<span class="gift-card-visual__to"{{ $live ? ' data-gc-to' : '' }}>{{ __(':name için', ['name' => $to]) }}</span>@elseif ($live)<span class="gift-card-visual__to" data-gc-to data-empty>{{ __('Alıcının Adı') }}</span>@endif
<span class="gift-card-visual__amount"{{ $live ? ' data-gc-amount' : '' }}>{{ $shown }}</span></span><span class="gift-card-visual__foot" aria-hidden="true"><span>•••• {{ $codeEnd }}</span><span>@if ($sender){{ $from($sender) }}@elseif ($live){{ tagged(__('SKT <0>:date</0>', ['date' => $expires]), ['<span data-gc-expires>']) }}@else{{ __('SKT :date', ['date' => $expires]) }}@endif
</span></span></div>