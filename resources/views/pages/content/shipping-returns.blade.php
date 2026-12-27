{{--
    Shipping and returns (design-system/src/pages_content.py ›
    shipping_returns): “İade Başlat” under the band; the numbers that
    matter; contents beside; shipping fees and delivery times, the return
    steps, what can and cannot be returned, refunds by payment method,
    exchange, damaged parcels, three questions, “Bu sayfa işinize yaradı
    mı?”; the team's hours and WhatsApp. Amounts, hours and days from
    config('shop') (ShippingReturnsPage).
--}}
@php
    $title = $record?->title ?? __('Kargo ve İade');
    $sections = [
        [__('Kargo'), 'sr-ship'],
        [__('Teslim Süreleri'), 'sr-times'],
        [__('İade'), 'sr-return'],
        [__('Neler İade Edilir?'), 'sr-what'],
        [__('Para İadesi'), 'sr-refund'],
        [__('Değişim'), 'sr-exchange'],
        [__('Hasarlı ya da Eksik Ürün'), 'sr-damage'],
        [__('Sık Sorulanlar'), 'sr-faq'],
    ];
@endphp
<x-layouts.store :title="$title" :description="$record?->description ?? __('Kargo ücretleri ve teslim süreleri, :days gün iade, para iadesi, değişim ve hasarlı ürün süreci.', ['days' => $returnDays])" current="explore" support>
<x-page-header :title="$title" :description="__('Kargo ücretleri, teslim süreleri, :days gün iade, para iadesi ve hasarlı ürün süreci tek sayfada.', ['days' => $returnDays])" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Yardım'), route('help')], [$title, null]]">
<x-slot:actions><x-button icon-start="return" :href="route('returns')">{{ __('İade Başlat') }}</x-button></x-slot:actions>
</x-page-header>
<div class="container stack stack--xl">
<div class="stat-tiles">
<x-stat-tile :label="__('Ücretsiz Kargo')" :value="__(':amount ve üzeri', ['amount' => $free])" />
<x-stat-tile :label="__('Aynı Gün Kargo')" :value="$cutoff" />
<x-stat-tile :label="__('İade Süresi')" :value="trans_choice(':count gün', $returnDays, ['count' => number_text($returnDays)])" />
<x-stat-tile :label="__('İade Kargosu')" :value="__('Ücretsiz')" />
</div>
<div class="doc-layout">
<div class="doc-layout__toc">
<x-toc :items="$sections" :title="__('İçindekiler')" id="sr-toc" />
</div>
<div class="stack stack--xl">
<x-toc :items="$sections" :title="__('İçindekiler')" mobile />
<section class="stack stack--md" aria-labelledby="sr-ship">
<div class="stack stack--xs">
<h2 class="title-md" id="sr-ship">{{ __('Kargo') }}</h2>
</div>
<x-table id="shipping-table" :caption="__('Kargo Ücretleri')" :columns="[__('Sipariş'), __('Kargo Ücreti'), __('Teslim Süresi')]" :numeric="[1]" :rows="[
    [__(':amount ve Üzeri', ['amount' => $free]), __('Ücretsiz'), __('1–3 iş günü')],
    [__(':amount Altı', ['amount' => $free]), $fee, __('1–3 iş günü')],
    [__('Kapıda Ödeme'), '+'.$codFee, __('2–4 iş günü')],
]" />
<div class="prose">
<p>{{ __('Hafta içi saat :time:suffix kadar verilen siparişler aynı gün kargoya verilir; sonrası ertesi iş günü. :carriers ile gönderiyoruz; ödeme adımında seçebilirsiniz. Takip numarası e-postanıza gelir.', ['time' => $cutoffTime, 'suffix' => tr_suffix($cutoffTime, 'dative'), 'carriers' => $carriers]) }}</p>
</div>
</section>
<section class="stack stack--md" aria-labelledby="sr-times">
<div class="stack stack--xs">
<h2 class="title-md" id="sr-times">{{ __('Teslim Süreleri') }}</h2>
<p class="text-secondary">{{ __('Süreler kargo firmalarının ortalamasıdır; resmî tatillerde bir gün uzayabilir.') }}</p>
</div>
<x-table id="times-table" :caption="__('Teslim Süreleri')" :columns="[__('Teslimat Yeri'), __('Kargoya Verildikten Sonra')]" :rows="[
    [__('İstanbul'), __('1 iş günü')],
    [__('Ankara, İzmir, Bursa'), __('1–2 iş günü')],
    [__('Diğer İller'), __('2–3 iş günü')],
    [__('Köy, Ada ve Mobil Şube Teslimatları'), __('3–5 iş günü')],
]" />
</section>
<section class="stack stack--md" aria-labelledby="sr-return">
<div class="stack stack--xs">
<h2 class="title-md" id="sr-return">{{ __('İade') }}</h2>
</div>
@include('pages.content.partials.row-steps', ['steps' => [
    [__('Talep Oluşturun'), trans_choice('{1} Hesabım › Siparişlerim’den, :days gün içinde. Şifreniz yoksa “Şifremi Unuttum” ile belirleyin.|[0,*] Hesabım › Siparişlerim’den, :days gün içinde. Şifreniz yoksa “Şifremi Unuttum” ile belirleyin.', (int) $returnDays, ['days' => $returnDays])],
    [__('Kodu Alın'), __('İade kodu e-postanıza ve SMS ile gelir; fatura ve orijinal kutu gerekmez, sağlam bir paket yeter.')],
    [__('Şubeye Bırakın'), __('Yurtiçi Kargo şubesinde kodu söyleyin; iade kargosu ücretsiz.')],
    [__('Paranız İade Edilir'), trans_choice('{1} Ürün bize ulaşınca, en geç iade bildiriminizden sonraki :days gün içinde.|[0,*] Ürün bize ulaşınca, en geç iade bildiriminizden sonraki :days gün içinde.', (int) $returnDays, ['days' => $returnDays])],
]])
<div class="cluster cluster--halves"><x-button variant="primary" icon-start="return" :href="route('returns')">{{ __('İade Başlat') }}</x-button><x-button :href="route('order-tracking')">{{ __('Siparişimi Bul') }}</x-button></div>
</section>
<section class="stack stack--md" aria-labelledby="sr-what">
<div class="stack stack--xs">
<h2 class="title-md" id="sr-what">{{ __('Neler İade Edilir?') }}</h2>
</div>
<x-contrast :yes="['title' => __('İade Edilir'), 'items' => [
    [__('Bütün Ürünler'), trans_choice('{1} Teslimden itibaren :days gün içinde, gerekçe göstermeden.|[0,*] Teslimden itibaren :days gün içinde, gerekçe göstermeden.', (int) $returnDays, ['days' => $returnDays])],
    [__('Setteki Ürünler'), __('Tek tek iade edilebilir; indirim kalan ürünlere göre yeniden hesaplanır.')],
    [__('Hediye Gelen Ürünler'), __('Hediye fişindeki kodla; para gönderene, bilgi size.')],
]]" :no="['title' => __('İade Edilemez'), 'items' => [
    [__('Ambalajı Açılmış Oda Spreyleri'), __('Hijyen nedeniyle.')],
    [__('Kişiye Özel Etiketli Ürünler'), __('Size özel üretildiği için.')],
    [__('Toptan Siparişler'), __('Kusurlu ürünü değiştiririz.')],
]]" />
</section>
<section class="stack stack--md" aria-labelledby="sr-refund">
<div class="stack stack--xs">
<h2 class="title-md" id="sr-refund">{{ __('Para İadesi') }}</h2>
<p class="text-secondary">{{ __('Para, ödediğiniz yönteme döner; yöntemi değiştiremeyiz.') }}</p>
</div>
<x-table id="refund-table" :caption="__('Para İadesi')" :columns="[__('Ödeme Yöntemi'), __('İade Nereye?'), __('Ne Zaman?')]" :rows="[
    [__('Kredi Kartı, Tek Çekim'), __('Aynı karta'), __('Onaydan sonra; ekstreye yansıması bankaya göre 2–10 iş günü')],
    [__('Kredi Kartı, Taksitli'), __('Aynı karta, kalan taksitlere yayılarak'), __('Bankanızın taksit planına göre')],
    [__('Banka Kartı'), __('Kartın bağlı olduğu hesaba'), __('Onaydan sonra 2–10 iş günü')],
    [__('Havale ve EFT'), __('Bildirdiğiniz IBAN’a'), __('Onaydan sonra 3 iş günü içinde')],
    [__('Hediye Kartı'), __('Hediye kartı bakiyesine'), __('Onayla birlikte, hemen')],
    [__('Puan'), __('Puan hesabınıza'), __('Onayla birlikte; süresi geçmişse 30 gün geçerli')],
]" />
</section>
<section class="stack stack--md" aria-labelledby="sr-exchange">
<div class="stack stack--xs">
<h2 class="title-md" id="sr-exchange">{{ __('Değişim') }}</h2>
</div>
@include('pages.content.partials.row-steps', ['steps' => [
    [__('“Değişim”i Seçin'), __('İade talebinde yeni koku ya da boyu seçin.')],
    [__('Paketi Bırakın'), __('İade paketiniz şubede okutulduğu gün yeni ürün yola çıkar.')],
    [__('Fark Varsa'), __('Fiyat farkı ödeme adımında alınır ya da iade edilir.')],
]])
</section>
<section class="stack stack--md" aria-labelledby="sr-damage">
<div class="stack stack--xs">
<h2 class="title-md" id="sr-damage">{{ __('Hasarlı ya da Eksik Ürün') }}</h2>
</div>
@include('pages.content.partials.row-steps', ['steps' => [
    [__('Teslimde Tutanak'), __('Paket hasarlıysa kargo görevlisine tutanak tutturun.')],
    [__('3 Gün İçinde Bildirin'), __('Ürünün ve kutunun fotoğrafıyla bize yazın.')],
    [__('Ücretsiz Yenileriz'), __('Yeni ürün aynı gün kargoya verilir; eskisini geri istemeyiz.')],
]])
<p class="text-sm text-secondary"><a href="{{ route('contact', ['topic' => 'order']) }}">{{ __('Hasarı Bildirin') }}</a></p>
</section>
<section class="stack stack--md" aria-labelledby="sr-faq">
<h2 class="title-md" id="sr-faq">{{ __('Sık Sorulanlar') }}</h2>
<div class="accordion">
@foreach ([
    [__('Kargo ücretini kim öder?'), __(':free ve üzeri siparişlerde biz; altında :fee. İade kargosu her zaman ücretsizdir.', ['free' => $free, 'fee' => $fee])],
    [__('Kutusunu attım, yine iade edebilir miyim?'), __('Evet; ürünü sağlam bir pakete koymanız yeterli. Orijinal kutu gerekmez.')],
    [__('Yurt dışına gönderiyor musunuz?'), __('Şimdilik yalnız Türkiye içine gönderiyoruz.')],
] as [$question, $answer])
<x-accordion-item name="sr-faq" :title="$question"><div class="prose"><p>{{ $answer }}</p></div></x-accordion-item>
@endforeach
</div>
</section>
<x-helpful id="sr-helpful" :question="__('Bu sayfa işinize yaradı mı?')" :action="route('shipping-returns.helpful')" />
</div>
</div>
</div>
<section class="section" aria-labelledby="sr-help"><div class="container"><x-feature-band id="sr-help" :title="__('Sorunuz mu Var?')" :lead="__('Ekibimiz hafta içi :hours arası burada; WhatsApp’tan genellikle 1 saat içinde yanıt veriyoruz.', ['hours' => $hours])"><x-slot:actions><x-button variant="inverse" icon-start="whatsapp" :href="$whatsapp" rel="noopener">{{ __('WhatsApp’tan Yaz') }}</x-button><x-button variant="inverse" icon-end="arrow-right" :href="route('contact')">{{ __('İletişim') }}</x-button></x-slot:actions></x-feature-band></div></section>
</x-layouts.store>
