@php
    /*
     * The ticket page (pages_promo.py › event_ticket, event_ticket_used): what
     * the buyer opens from the tickets e-mail (a signed link, no account
     * needed; personal, never indexed or cached). The code and its QR code
     * first, then the day, the hour and the place. Once the door has read
     * every ticket the page says so and shows no code.
     *
     * product: the event (a Product of type event_ticket); tickets: the
     * valid EventTicket rows of the order line; order: its Order; allUsed:
     * every one was checked in.
     */
    $startsAt = $product->eventStartsAt();
    $place = $product->eventPlace();
    $doors = (int) $product->detail('event.doors_minutes', 15);
    $mine = $order !== null && auth()->check() && (int) $order->user_id === (int) auth()->id();
    $crumbs = [[__('Ana Sayfa'), route('home')], [__('Etkinlik Bileti'), null]];
@endphp
<x-layouts.store :title="$allUsed ? __('Etkinlik Bileti (Kullanıldı)') : __('Etkinlik Bileti')">
@if ($allUsed)
<x-page-header :title="__('Biletiniz Kullanıldı')" :description="__(':event için bu bilet girişte okutuldu.', ['event' => $product->name])" :crumbs="$crumbs" tone="accent" center />
<div class="container container--narrow stack stack--xl">
  <x-alert kind="success" role="status" :title="__('Giriş Yapıldı')">{{ __(':moment. Bir bilet iki kez kullanılamaz.', ['moment' => date_text($tickets->max('checked_in_at')).', '.time_text($tickets->max('checked_in_at'))]) }}</x-alert>
@if ($mine)
  <div class="cluster"><x-button variant="primary" :href="route('order-detail', $order)">{{ __('Siparişi Gör') }}</x-button></div>
@endif
</div>
@else
<x-page-header :title="__('Biletiniz Hazır')" :description="__(':event için biletiniz. Girişte kodu ya da karekodu gösterin.', ['event' => $product->name])" :crumbs="$crumbs" tone="accent" center />
<div class="container container--narrow stack stack--xl">
@foreach ($tickets as $ticket)
  <section class="card stack stack--md" aria-labelledby="et-ticket-{{ $ticket->id }}">
    <h2 class="title-sm" id="et-ticket-{{ $ticket->id }}">{{ $product->name }}</h2>
@if ($ticket->checked_in_at)
    <x-alert kind="success" role="status" :title="__('Giriş Yapıldı')">{{ __(':moment. Bir bilet iki kez kullanılamaz.', ['moment' => date_text($ticket->checked_in_at).', '.time_text($ticket->checked_in_at)]) }}</x-alert>
@else
    <div class="return-code">
      <x-qr :value="str_replace('-', '', $ticket->code)" :label="__('Bilet kodunun karekodu, :code', ['code' => $ticket->code])" />
      <div class="stack stack--xs">
        <span class="text-sm text-secondary">{{ __('Bilet Kodu') }}</span>
        <strong class="title-md text-mono">{{ $ticket->code }}</strong>
      </div>
    </div>
@endif
    <x-kv :items="array_values(array_filter([
        $startsAt ? [__('Tarih'), date_text($startsAt)] : null,
        $startsAt ? [__('Saat'), $doors > 0 ? __(':time, kapı açılışı :door', ['time' => time_text($startsAt), 'door' => time_text($startsAt->copy()->subMinutes($doors))]) : time_text($startsAt)] : null,
        $place ? [__('Yer'), $place] : null,
        filled($ticket->holder_name) ? [__('Bilet Sahibi'), $ticket->holder_name] : null,
    ]))" />
    <div class="cluster">
      <x-button variant="tertiary" icon-start="printer" class="js-only" data-print>{{ __('Yazdır') }}</x-button>
@if ($mine)
      <x-button :href="route('order-detail', $order)">{{ __('Siparişi Gör') }}</x-button>
@endif
    </div>
  </section>
@endforeach
  <x-alert kind="info" :title="__('Gelemezseniz')">{{ trans_choice('{1} Etkinlikten :hours saat öncesine kadar siparişinizi iptal edebilirsiniz; ücret ödeme yönteminize iade edilir.|[0,*] Etkinlikten :hours saat öncesine kadar siparişinizi iptal edebilirsiniz; ücret ödeme yönteminize iade edilir.', (int) (\App\Domain\Tickets\Tickets::CANCEL_HOURS), ['hours' => \App\Domain\Tickets\Tickets::CANCEL_HOURS]) }}</x-alert>
</div>
@endif
</x-layouts.store>
