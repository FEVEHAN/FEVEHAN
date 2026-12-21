@php
    /*
     * E-mail preferences (pages_system.py › unsubscribe): opened from the
     * link at the foot of a marketing e-mail, no login needed. Campaigns
     * and how often, the reminders, then everything off in one step; order
     * e-mails go on whatever is chosen (İYS note). Personal: the route is
     * private, never indexed.
     *
     * email: the address the signed link names; preferences: what the
     * switches show (marketing_email, marketing_frequency, back_in_stock,
     * price_drop, refill, abandoned_cart); action: the signed address the
     * forms post to.
     */
@endphp
<x-layouts.store :title="__('E-posta Tercihleri')" :newsletter="false">
<x-page-header :title="__('E-posta Tercihleri')" :description="tagged(__('<0>:email</0> adresine hangi e-postaların geleceğini seçin. Giriş yapmanız gerekmez.', ['email' => $email]), ['<strong>'])" :crumbs="[[__('Ana Sayfa'), route('home')], [__('E-posta Tercihleri'), null]]" />
<div class="container container--narrow">
  <div class="stack stack--lg">
@if (session('status'))
    <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
    <form class="form" action="{{ $action }}" method="post" data-submit-once>
      @csrf
      <div class="grid grid--2">
        <div class="card">
          <fieldset class="fieldset">
            <legend class="fieldset__legend fieldset__legend--title">{{ __('Kampanya ve Yenilikler') }}</legend>
            <div class="choice-list"><x-switch :label="__('Yeni ürünler ve kampanyalar')" name="marketing_email" :hint="__('Yeni kokular, sezon koleksiyonları ve indirimler.')" :checked="$preferences['marketing_email']" /></div>
            <x-segmented name="marketing_frequency" :legend="__('Ne Sıklıkla?')" :value="$preferences['marketing_frequency']" :options="['twice' => __('Ayda En Fazla İki'), 'once' => __('Ayda Bir')]" />
          </fieldset>
        </div>
        <div class="card">
          <fieldset class="fieldset">
            <legend class="fieldset__legend fieldset__legend--title">{{ __('Hatırlatmalar') }}</legend>
            <div class="choice-list"><x-switch :label="__('Stoka giren favoriler')" name="notify_back_in_stock" :hint="__('Favorinizdeki ürün yeniden satışa çıkınca.')" :checked="$preferences['back_in_stock']" /><x-switch :label="__('Fiyatı düşen favoriler')" name="notify_price_drop" :checked="$preferences['price_drop']" /><x-switch :label="__('Dolum zamanı hatırlatması')" name="notify_refill" :hint="__('Difüzörünüz bitmek üzereyken haber verelim.')" :checked="$preferences['refill']" /><x-switch :label="__('Yarım kalan sepet')" name="notify_abandoned_cart" :hint="__('Sepette kalan ürünler için yalnız bir kez.')" :checked="$preferences['abandoned_cart']" /></div>
          </fieldset>
        </div>
      </div>
      <div class="form-actions form-actions--block"><x-button variant="primary" type="submit">{{ __('Tercihleri Kaydet') }}</x-button></div>
    </form>
    <section class="card stack stack--sm" aria-labelledby="us-all">
      <h2 class="title-sm" id="us-all">{{ __('Hiç E-posta İstemiyor musunuz?') }}</h2>
      <p class="text-sm text-secondary">{{ __('Kampanya ve hatırlatma e-postalarının tamamı durur. Fikrinizi değiştirirseniz bu sayfadan yeniden açabilirsiniz.') }}</p>
      <form action="{{ $action }}" method="post" data-submit-once>@csrf<x-button type="submit" name="unsubscribe_all" value="1" block>{{ __('Tüm Pazarlama E-postalarından Çık') }}</x-button></form>
    </section>
    <x-alert kind="neutral" :title="__('Sipariş E-postaları Sürer')">{{ __('Sipariş, kargo, fatura ve iade e-postaları bu tercihlerden etkilenmez. Değişiklikleriniz hemen geçerli olur ve en geç 3 iş günü içinde İleti Yönetim Sistemine (İYS) kaydedilir.') }}</x-alert>
    <p class="text-sm text-secondary">{{ tagged(__('SMS ve arama izinlerinizi <0>İletişim Tercihlerim</0> sayfasından yönetin.'), ['<a href="'.e(route('communication')).'">']) }}</p>
  </div>
</div>
</x-layouts.store>
