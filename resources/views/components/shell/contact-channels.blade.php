@props(['channels', 'variant' => 'grid'])
@php
    /*
     * Ways to reach the shop (pages_system.py › _channels). Each channel:
     * icon, label, href, text, meta (App\View\Storefront::channel).
     * variant grid: each a card, two across (contact, launch, maintenance);
     * row: side by side from 640px (error pages); list: one boxed list
     * (offline).
     */
@endphp
<ul {{ $attributes->class(['contact-channels', 'contact-channels--'.$variant => in_array($variant, ['grid', 'row'], true)]) }} role="list">
@foreach ($channels as $channel)
  <li class="contact-channel"><span class="contact-channel__icon"><x-icon :name="$channel['icon']" /></span><span class="contact-channel__body"><span class="contact-channel__label">{{ $channel['label'] }}</span><a href="{{ $channel['href'] }}"@if (str_starts_with($channel['href'], 'https://')) rel="noopener"@endif>{{ $channel['text'] }}</a><span class="contact-channel__meta">{{ $channel['meta'] }}</span></span></li>
@endforeach
</ul>
