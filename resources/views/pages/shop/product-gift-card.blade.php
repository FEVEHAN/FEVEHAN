@php
    /*
     * The digital gift card (pages_shop.py › product_gift_card; decision
     * 0123): two even columns, the form at the start, the card at the end.
     * The card is the product, so it follows the form as it is filled
     * (form[data-gift-card], js/fields.js): the amount chosen or typed, who
     * it is for, the expiry two years from the purchase day; the summary under
     * it says who gets it, when, until when, with which note. Trust sits at
     * the button (when it arrives, how long it lasts, the refund), then how
     * it works and the questions (FAQPage). Phones: the card first, the
     * form, then the summary. The form posts to the cart (amount,
     * custom_amount, delivery, recipient_*, message, send_date).
     *
     * $product, $crumbs, $schema, $faqSchema; $options:
     * App\Domain\Product\GiftCardOptions.
     */
    $lira = fn (int $amount): string => money($amount * 100, false);
    $range = \App\Domain\Catalog\CategoryListing::range($options->min, $options->max);
    $noteLimit = (int) config('shop.gift_wrap.note_chars', 200);
    $items = [...array_map($lira, $options->amounts), __('Başka Tutar')];
    $values = [...$options->amounts, 'custom'];
@endphp
<x-layouts.store :title="__('Dijital Hediye Kartı')" :description="trans_choice('{1} Dijital hediye kartı: :range, e-postayla hemen ya da seçtiğiniz gün gönderilir, :years yıl geçerlidir ve tüm ürünlerde kullanılır.|[0,*] Dijital hediye kartı: :range, e-postayla hemen ya da seçtiğiniz gün gönderilir, :years yıl geçerlidir ve tüm ürünlerde kullanılır.', (int) ($options->years), ['range' => $range, 'years' => $options->years])" current="explore/gifts/card" :back="route('gift-guide')" drawer og-type="product">
<x-slot:head>
<x-json-ld :data="$schema" />
<x-json-ld :data="$faqSchema" />
</x-slot:head>
<x-page-header :title="__('Hediye Kartı')" :description="__('Seçimi ona bırakın: tutarı siz belirleyin, kod e-postayla gitsin; tüm kokularda ve ürünlerde kullanılsın.')" :crumbs="$crumbs" />
<div class="container">
  <div class="gift-card-layout">
    <div class="gift-card-layout__buy stack stack--md">
      <div class="price price--lg"><span class="price__current" data-gc-price>{{ money($options->default * 100) }}</span>@if (money_approx($options->default * 100) !== null)<span class="price__note" data-gc-approx>{{ money_approx($options->default * 100) }}</span>@endif</div>
      <form class="buy-box gift-card-form" id="gc-form" action="{{ route('cart.add') }}" method="post" data-add-to-cart data-gift-card data-gift-card-min="{{ $options->min }}" data-gift-card-max="{{ $options->max }}">@csrf<input type="hidden" name="product" value="{{ $product->slug }}">
        <x-error-summary :title="__('Hediye kartı sepete eklenemedi')" :errors="$errors->get('product')" />
        <x-options name="amount" :legend="__('Tutar')" :legend-value="$lira($options->default)" :items="$items" :values="$values" :checked="$options->checked()" grid />
        <div class="gift-card-form__custom"><x-field :label="__('Tutar (TL)')" name="custom_amount" id="gc-amount" inputmode="numeric" data-required-if="amount=custom" pattern="[0-9]*" :hint="__(':range arasında, tam sayı.', ['range' => $range])" /></div>
        <x-segmented name="delivery" :legend="__('Gönderim')" :options="['email' => __('E-postayla Gönder'), 'self' => __('Kendime Gönder')]" value="email" class="buy-box__section" />
        <div class="gift-card-form__recipient stack stack--md">
          <x-field :label="__('Alıcının Adı')" name="recipient_name" id="gc-name" autocomplete="off" data-required-if="delivery=email" />
          <x-field :label="__('Alıcının E-posta Adresi')" name="recipient_email" id="gc-email" type="email" autocomplete="off" data-required-if="delivery=email" />
          <x-field :label="__('Alıcının Cep Telefonu')" name="recipient_phone" id="gc-phone" :hint="__('Kart gönderilince kısa bir SMS’le haber veririz.')" :error="$errors->first('recipient_phone') ?: $errors->first('recipient_phone_country')"><x-phone-input id="gc-phone" name="recipient_phone" data-required-if="delivery=email" :error="$errors->first('recipient_phone') ?: $errors->first('recipient_phone_country')" /></x-field>
          <x-field :label="__('Notunuz')" name="message" id="gc-note" optional :counter="'0 / '.$noteLimit"><x-textarea id="gc-note" name="message" rows="3" :maxlength="$noteLimit" /></x-field>
          <x-field :label="__('Gönderim Tarihi')" name="send_date" id="gc-date" optional :tip="$options->sendDateHint()"><x-date-input id="gc-date" name="send_date" :min="$options->today->toDateString()" :max="$options->lastSendDate()->toDateString()" /></x-field>
        </div>
        <div class="buy-box__actions"><x-button variant="primary" type="submit" block>{{ __('Sepete Ekle') }}</x-button></div>
      </form>
      <div class="delivery-promise">
        <p class="delivery-promise__row"><x-icon name="mail" size="sm" /><span>{{ __('Ödeme onaylanınca birkaç dakika içinde ya da seçtiğiniz gün e-postayla gider.') }}</span></p>
        <p class="delivery-promise__row"><x-icon name="calendar" size="sm" /><span>{{ trans_choice('{1} Satın alındığı günden itibaren :years yıl geçerli; kalan bakiye sonraki siparişlerde kullanılır.|[0,*] Satın alındığı günden itibaren :years yıl geçerli; kalan bakiye sonraki siparişlerde kullanılır.', (int) ($options->years), ['years' => $options->years]) }}</span></p>
        <p class="delivery-promise__row"><x-icon name="return" size="sm" /><span>{{ trans_choice('{1} Hiç kullanılmamış kartın bedeli :days gün içinde iade edilir; bize yazmanız yeterli.|[0,*] Hiç kullanılmamış kartın bedeli :days gün içinde iade edilir; bize yazmanız yeterli.', (int) config('shop.return_days', 14), ['days' => (int) config('shop.return_days', 14)]) }}</span></p>
      </div>
      <p class="text-sm text-secondary">{{ tagged(__('Hediye kartı nakde çevrilemez, başka bir hediye kartı almak için kullanılamaz. <0>Koşullar</0> · <1>Bakiye Sorgulama</1>'), ['<a href="'.e(route('gift-card-terms')).'">', '<a href="'.e(route('gift-card-balance')).'">']) }}</p>
    </div>
    <div class="gift-card-layout__stage gift-card-stage">
      <x-gift-card-visual :amount="$options->default * 100" :expires="date_text($options->expires(), 'month')" live />
    </div>
    <div class="gift-card-layout__summary">
      <section class="card stack stack--md gift-card-summary" aria-labelledby="gc-summary">
        <h2 class="title-sm" id="gc-summary">{{ __('Gönderim Özeti') }}</h2>
        <dl class="kv">
          <div class="kv__row"><dt>{{ __('Alıcı') }}</dt><dd data-gc-recipient data-empty>{{ __('Henüz yazılmadı') }}</dd></div>
          <div class="kv__row"><dt>{{ __('Gönderim') }}</dt><dd data-gc-when>{{ __('Ödeme onaylanınca, birkaç dakika içinde') }}</dd></div>
          <div class="kv__row"><dt>{{ __('Geçerlilik') }}</dt><dd data-gc-until>{{ __(':date tarihine kadar', ['date' => date_text($options->expires())]) }}</dd></div>
          <div class="kv__row" data-gc-row-note><dt>{{ __('Not') }}</dt><dd data-gc-note data-empty>{{ __('Not eklenmedi') }}</dd></div>
        </dl>
      </section>
    </div>
  </div>
</div>
<section class="section" aria-labelledby="gc-how">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="gc-how">{{ __('Nasıl Çalışır?') }}</h2>
      </div>
      <div class="cluster"></div>
    </div>
    <ol class="care-list care-list--row" role="list">
      <li class="care-list__item"><div><p class="text-semibold">{{ __('Tutarı ve Alıcıyı Seçin') }}</p><p class="text-sm text-secondary">{{ __(':range arasında; isterseniz bir not ve gönderim günü ekleyin.', ['range' => $range]) }}</p></div></li>
      <li class="care-list__item"><div><p class="text-semibold">{{ __('E-postasına Gider') }}</p><p class="text-sm text-secondary">{{ __('Kod, notunuz ve kartın kendisi, seçtiğiniz gün alıcının e-postasında.') }}</p></div></li>
      <li class="care-list__item"><div><p class="text-semibold">{{ __('Dilediği Kokuyu Seçer') }}</p><p class="text-sm text-secondary">{{ __('Ödemede kodu girer; tutar karttan düşer, kalan bakiye sonraki siparişlerde kullanılır.') }}</p></div></li>
    </ol>
  </div>
</section>
<section class="section" aria-labelledby="gc-faq">
  <div class="container">
    <section class="stack stack--md">
      <h2 class="title-md" id="gc-faq">{{ __('Sıkça Sorulanlar') }}</h2>
      <div class="accordion">
@foreach ($options->faq() as [$question, $answer])
        <x-accordion-item :title="$question" name="gc-faq"><div class="prose"><p>{{ $answer }}</p></div></x-accordion-item>
@endforeach
      </div>
    </section>
  </div>
</section>
<section class="section" aria-labelledby="gc-guide">
  <div class="container">
    <x-feature-band :title="__('Kokuyu Siz Seçmek İsterseniz')" :lead="__('Hediye rehberinde kişiye ve bütçeye göre seçilmiş kokular var; hediye paketi ve not kartı her siparişte ücretsiz.')" id="gc-guide">
      <x-slot:actions><x-button variant="inverse" icon-start="gift" :href="route('gift-guide')">{{ __('Hediye Rehberi') }}</x-button></x-slot:actions>
    </x-feature-band>
  </div>
</section>
</x-layouts.store>
