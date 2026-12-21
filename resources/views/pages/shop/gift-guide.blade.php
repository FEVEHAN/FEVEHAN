@php
    /*
     * Gift guide (pages_shop.py › gift_guide; decision 0117): who it is for,
     * the shelves (the first drawn, the others as they near the viewport),
     * budgets, the safe choices, what every gift gets, the questions and the
     * corporate offer. The last order day is said once, in the alert.
     *
     * season, shelves, featured, budgets, catalogue, giftCard, discoverySet,
     * card, wrap, label, tiers: GiftGuideController.
     */
    $crumbs = [[__('Ana Sayfa'), route('home')], [__('Hediye Rehberi'), null]];
    $title = __(':season Hediye Rehberi', ['season' => $season['name']]);
    // The deadlines keep day and month together (no-break space), as the design system writes them.
    $lastOrder = str_replace(' ', "\u{00A0}", date_text($season['last_order'], 'day'));
    $day = date_text($season['day'], 'day');
    $labelLast = str_replace(' ', "\u{00A0}", date_text($season['label_last'], 'day'));
    $cutoff = time_text($season['cutoff']);
    $dates = [
        'date' => $lastOrder, 'cutoff' => $cutoff, 'cutoff_suffix' => tr_suffix($cutoff, 'dative'),
        'day' => $day, 'day_suffix' => tr_suffix($day, 'ablative'), 'label' => $labelLast,
    ];
    $giftCardUrl = $giftCard?->url ?? route('home');
    $cardMin = number_text(intdiv((int) $card['min'], 100));
    $cardMax = number_text(intdiv((int) $card['max'], 100));
    $tiles = $shelves->map(fn (array $shelf): array => [$shelf['icon'], __($shelf['name']), __(':text · :amount’den', ['text' => __($shelf['short']), 'amount' => money((int) $shelf['products']->min('price'))]), '#'.$shelf['key']])->all();
    $budgetTiles = collect($budgets)->map(fn (array $band): array => ['tag', __($band['label']), __(':count ürün · :amount’den', ['count' => number_text($band['count']), 'amount' => money($band['from'])]), $catalogue ? \App\Domain\Catalog\FilterPath::url($catalogue, $band['query']) : route('home')])->all();
    $budgetTiles[] = ['gift', __('Hediye Kartı'), __(':min–:max TL · e-postayla', ['min' => $cardMin, 'max' => $cardMax]), $giftCardUrl];
    $safe = array_values(array_filter([
        $discoverySet ? ['layers', __('Beş Kokuyu Birden Verin'), __('Keşif Seti: en sevilen beş koku, 30 g’lık mumlarda. Hangisini sevdiğini kendisi bulsun; :price.', ['price' => money($discoverySet->price)]), __('Keşif Setini Gör'), $discoverySet->url] : null,
        ['gift', __('Seçimi Ona Bırakın'), __('Hediye kartı :min–:max TL arası, seçtiğiniz gün e-postayla gider; :years yıl geçerli.', ['min' => $cardMin, 'max' => $cardMax, 'years' => $card['years']]), __('Hediye Kartı Gönder'), $giftCardUrl],
        ['return', __('Beğenmezse Değiştirsin'), __('Alıcı :days gün içinde hediye fişiyle, fiyatı görmeden değiştirir; size haber verilmez.', ['days' => $wrap['exchange_days']]), __('Değişim Koşulları'), route('shipping-returns')],
        ['compass', __('Onu Tarif Edin'), __('Beş soruda evine ve zevkine uyan kokuyu önerelim; yaklaşık bir dakika.'), __('Koku Bulucuyu Dene'), route('scent-finder')],
    ]));
    $faqs = [
        [__('Hediyem :from önce gelir mi?', ['from' => $season['from_lower']]), __(':date saat :cutoff:cutoff_suffix kadar verilen siparişler :day:day_suffix önce teslim edilir; kişiye özel etiketli ürünlerde son gün :label. Yetişmeyecekse hediye kartı e-postayla hemen gider.', $dates)],
        [__('Hediyeyi doğrudan alıcıya gönderebilir miyim?'), __('Evet. Ödemede teslimat adresi olarak alıcının adresini yazın. Fatura sizin adınıza kesilir ve e-postanıza gelir; pakette fiyat yazmaz.')],
        [__('Kokuyu beğenmezse ne olur?'), __('Alıcı ürünü :days gün içinde hediye fişiyle değiştirebilir ya da iade edebilir; fiyatı görmez, size haber verilmez. Kişiye özel etiketli ürünler bunun dışındadır.', ['days' => $wrap['exchange_days']])],
        [__('Hediye paketi ücretli mi?'), __('Hayır. Kraft kutu, kurdele ve not kartı her siparişte ücretsiz. Yeniden kullanılabilir ahşap kutu :price.', ['price' => money((int) $wrap['box_price'])])],
        [__('Hediye kartı nasıl gönderilir?'), __('Tutarı (:min–:max TL) ve gönderim gününü seçersiniz; kod o gün alıcının e-postasına gider. :years yıl geçerlidir ve tüm ürünlerde kullanılır.', ['min' => $cardMin, 'max' => $cardMax, 'years' => $card['years']])],
    ];
    $corporateMin = (int) $tiers->min('min');
    $structured = [
        [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $title,
            'url' => shop_url(route('gift-guide', [], false)),
            'description' => __('Anneye, sevgiliye, yeni eve ve iş arkadaşına hediye: bütçeye göre mum, difüzör, tütsü ve hediye kartı.'),
            'mainEntity' => [
                '@type' => 'ItemList',
                'numberOfItems' => $featured->count(),
                'itemListElement' => $featured->values()->map(fn ($product, int $i): array => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => $product->url, 'name' => $product->name])->all(),
            ],
        ],
        [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => collect($faqs)->map(fn (array $faq): array => ['@type' => 'Question', 'name' => $faq[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq[1]]])->all(),
        ],
    ];
@endphp
<x-layouts.store :title="$title" :description="__('Anneye, sevgiliye, yeni eve ve iş arkadaşına :gift: bütçeye göre mum, difüzör ve tütsü. Ücretsiz hediye paketi, son sipariş :date.', ['gift' => $season['gift'], 'date' => $lastOrder])" current="explore" drawer>
<x-slot:head>@foreach ($structured as $data)<x-json-ld :data="$data" />@endforeach</x-slot:head>
<x-page-header :title="$title" :description="__('Kime alacağınızı seçin, bütçenize göre bakın. Her siparişte hediye paketi ve not kartı ücretsiz; fatura pakete konmaz.')" :crumbs="$crumbs" tone="accent">
  <x-slot:nav><nav aria-label="{{ __('Rehberde') }}"><ul class="chip-list chip-list--scroll" role="list">@foreach (array_slice([[__('Kime'), 'kime'], [__('Bütçeye Göre'), 'butce'], [__('Zevkini Bilmiyorsanız'), 'kararsiz'], [__('Sorular'), 'sorular']], $shelves->isEmpty() ? 1 : 0) as [$chipText, $anchor])<li><x-chip :href="'#'.$anchor">{{ $chipText }}</x-chip></li>@endforeach</ul></nav></x-slot:nav>
</x-page-header>
<div class="container">
  <x-alert kind="warning" :title="__(':from Önce Teslimat İçin Son Gün :date', ['from' => $season['from'], 'date' => $lastOrder])">{{ __(':date saat :cutoff:cutoff_suffix kadar verilen siparişler :day:day_suffix önce kapıda; kişiye özel etiketli ürünlerde son gün :label. Yetişmezse hediye kartı e-postayla hemen gider.', $dates) }}<x-slot:actions><x-button size="sm" icon-start="gift" :href="$giftCardUrl">{{ __('Hediye Kartı') }}</x-button></x-slot:actions></x-alert>
</div>
@if ($shelves->isNotEmpty())
<section class="section" aria-labelledby="kime">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="kime">{{ __('Kime Alıyorsunuz?') }}</h2>
      </div>
      <div class="cluster"></div>
    </div>
    <x-action-tiles :actions="$tiles" />
  </div>
</section>
@endif
@foreach ($shelves as $shelf)
<section class="section" aria-labelledby="{{ $shelf['key'] }}">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="{{ $shelf['key'] }}">{{ __($shelf['title']) }}</h2>
        <p class="section__description">{{ __($shelf['lead']) }}</p>
      </div>
      <div class="cluster">
        <x-scroller-controls />
      </div>
    </div>
@if ($loop->first)
    <x-scroller :products="$shelf['products']" :label="__($shelf['title'])" />
@else
    <div class="lazy" data-lazy>
      <noscript>
        <x-scroller :products="$shelf['products']" :label="__($shelf['title'])" />
      </noscript>
    </div>
@endif
  </div>
</section>
@endforeach
<section class="section" aria-labelledby="butce">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="butce">{{ __('Bütçeye Göre') }}</h2>
        <p class="section__description">{{ __('Tüm ürünler, fiyat aralığına göre.') }}</p>
      </div>
      <div class="cluster"></div>
    </div>
    <x-action-tiles :actions="$budgetTiles" />
  </div>
</section>
<section class="section" aria-labelledby="kararsiz">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="kararsiz">{{ __('Zevkini Bilmiyorsanız') }}</h2>
        <p class="section__description">{{ __('Koku kişiseldir; emin değilseniz bu dördünden biri işinizi görür.') }}</p>
      </div>
      <div class="cluster"></div>
    </div>
    <ul class="grid grid--2" role="list">
@foreach ($safe as [$icon, $safeTitle, $safeText, $linkText, $href])
      <li class="card stack stack--sm">
        <h3 class="title-sm cluster cluster--xs"><span class="icon-well"><x-icon :name="$icon" /></span>{{ $safeTitle }}</h3>
        <p class="text-secondary">{{ $safeText }}</p>
        <a class="link-arrow" href="{{ $href }}">{{ $linkText }}<x-icon name="arrow-right" size="sm" /></a>
      </li>
@endforeach
    </ul>
  </div>
</section>
<section class="section section--band" aria-labelledby="gift-services">
  <div class="container stack stack--md">
    <h2 class="title-md" id="gift-services">{{ __('Her Hediyede') }}</h2>
    <x-value-list :items="[
        ['gift', __('Ücretsiz Hediye Paketi'), __('Kraft kutu ve pamuk kurdele; yeniden kullanılabilir ahşap kutu :price.', ['price' => money((int) $wrap['box_price'])])],
        ['message', __('Not Kartı'), __('En fazla :count karakter; notunuz basılıp pakete konur.', ['count' => number_text((int) $wrap['note_chars'])])],
        ['lock', __('Fiyatsız Gönderim'), __('Fatura ve fiyat pakete konmaz; fatura e-postanıza gelir.')],
        ['edit', __('Kişiye Özel Etiket'), __('Bir isim ya da bir tarih; +:price, :days iş günü.', ['price' => money((int) $label['price']), 'days' => $label['days']])],
    ]" />
    <div class="cluster"><a class="link-arrow" href="{{ route('gift-wrapping') }}">{{ __('Hediye Paketleme') }}<x-icon name="arrow-right" size="sm" /></a><a class="link-arrow" href="{{ route('engraving') }}">{{ __('Kişiye Özel Etiket') }}<x-icon name="arrow-right" size="sm" /></a></div>
  </div>
</section>
<section class="section" aria-labelledby="sorular">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="sorular">{{ __('Sıkça Sorulanlar') }}</h2>
      </div>
      <div class="cluster"></div>
    </div>
    <div class="accordion">
@foreach ($faqs as [$question, $answer])
      <x-accordion-item :title="$question" name="gift-faq"><div class="prose"><p>{{ $answer }}</p></div></x-accordion-item>
@endforeach
    </div>
  </div>
</section>
<section class="section" aria-labelledby="gift-corporate">
  <div class="container">
    <x-feature-band id="gift-corporate" :title="__(':count ve Üzeri Hediye mi?', ['count' => number_text($corporateMin)])" :lead="__('Ekibinize ya da müşterilerinize :count adetten itibaren %:low–%:high kurumsal fiyat. Not kartı metni sizden; tek adrese ya da listenizdeki adreslere gönderiyoruz.', ['count' => number_text($corporateMin), 'low' => $tiers->min('discount'), 'high' => $tiers->max('discount')])">
      <x-slot:actions><x-button variant="inverse" :href="route('corporate-gifts')" icon-end="arrow-right">{{ __('Kurumsal Hediye') }}</x-button></x-slot:actions>
    </x-feature-band>
  </div>
</section>
</x-layouts.store>
