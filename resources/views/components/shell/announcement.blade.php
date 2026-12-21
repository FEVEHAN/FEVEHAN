@php
    /*
     * Announcement bar (styleguide › Gezinme › Announcement Bar): one line
     * above the top bar, from the setting `announcement`, else free
     * shipping and the season's last order day linking to the gift guide
     * (App\View\Storefront::announcement). Nothing when the setting is off.
     */
    $announcement = $storefront->announcement();
@endphp
@if ($announcement)
<aside class="announcement-bar" aria-label="{{ __('Duyuru') }}"@if (config('shop.ga4')) data-ga-promotion="{{ json_encode(['promotion_id' => 'announcement', 'promotion_name' => (string) $announcement, 'creative_slot' => 'announcement-bar'], JSON_UNESCAPED_UNICODE) }}"@endif>
  <p>{{ $announcement }}</p>
</aside>
@endif
