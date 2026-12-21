@props([
    'card',
    'note' => null,
    'sender' => null,
])
@php
    /*
     * Gift card view (35-component-api.md › Gift Card View; pages_promo.py ›
     * gift_card_view): what the recipient opens from the gift card e-mail
     * (a signed link, never indexed or cached): the card with the sender's
     * name and, when there is one, the sender's note beside it, signed.
     * card: GiftCard (initial_amount, code, expires_at, sender_name).
     * sender: the name as signed on the card and the note (the first name,
     * “Ayşe”), by default the card's sender_name.
     */
    $code = preg_replace('/[^A-Za-z0-9]/', '', (string) $card->code);
    $expires = $card->expires_at ? \Illuminate\Support\Carbon::parse($card->expires_at)->format('m/y') : null;
    $sender ??= $card->sender_name ?? null;
@endphp
<div {{ $attributes->class(['gift-card-view']) }}><x-gift-card-visual :amount="(int) ($card->initial_amount ?? $card->balance)" :code-end="mb_strtoupper(mb_substr($code, -4))" :expires="$expires" :sender="$sender" />@if (filled($note))<blockquote class="gift-card-view__note"><p>{{ $note }}</p>@if ($sender)<footer>{{ $sender }}</footer>@endif
</blockquote>@endif
</div>