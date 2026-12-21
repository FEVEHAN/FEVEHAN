{{--
    Adds the card to the phone's wallet (ui.wallet_buttons). apple, google:
    the addresses. A side shows only when its keys are set
    (config/wallet.php); without either nothing is drawn. Before launch the
    two buttons give way to Apple's and Google's official badges.
--}}@props(['apple', 'google'])
@php
    $sides = array_filter([
        'apple' => app(\App\Domain\Wallet\AppleWallet::class)->available() ? [__('Apple Cüzdan’a Ekle'), $apple] : null,
        'google' => app(\App\Domain\Wallet\GoogleWallet::class)->available() ? [__('Google Cüzdan’a Ekle'), $google] : null,
    ]);
@endphp
@if ($sides !== [])
<div {{ $attributes->class(['cluster']) }}>@foreach ($sides as [$label, $href])<x-button icon-start="wallet" :href="$href">{{ $label }}</x-button>@endforeach</div>
@endif
