{{--
    Instalments (design-system/src/pages_services.py › installments; decision
    0097): the four facts first, the card programmes beside a worked example,
    the rules as boxes, questions. Programmes, counts and the example's
    amounts come from InstallmentsPage (config('shop.installments')).
--}}
<x-layouts.store :title="$record?->title ?? __('Taksit Seçenekleri')" :description="$record?->description ?? __('Kart programlarına göre taksit seçenekleri: 2 ve 3 taksit peşin fiyatına, 6 ve 9 taksit vade farkıyla.')" current="explore" support>
<x-page-header :title="$record?->title ?? __('Taksit Seçenekleri')" :description="__('2 ve 3 taksit peşin fiyatına. Kartınıza uygun seçenekler ödeme adımında, kart numaranızın ilk haneleri yazılınca gösterilir.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Yardım'), route('help')], [__('Taksit Seçenekleri'), null]]" />
<div class="container stack stack--xl">
@include('pages.content.programs.tiles', ['items' => $tiles])
<div class="grid grid--2">
<section class="stack stack--md" aria-labelledby="in-programs"><div class="stack stack--xs"><h2 class="title-md" id="in-programs">{{ __('Kart Programları') }}</h2><p class="text-secondary">{{ __('Taksit sayısı kartınızın programına göre değişir.') }}</p></div><x-table id="t-kartprogramlarnagretaksi" :caption="__('Kart Programlarına Göre Taksit')" :columns="[__('Kart Programı'), __('Peşin Fiyatına'), __('Vade Farkıyla'), __('En Fazla')]" :rows="$programs" /></section>
<section class="stack stack--md" aria-labelledby="in-example"><div class="stack stack--xs"><h2 class="title-md" id="in-example">{{ __('Örnek Ödeme Planı') }}</h2><p class="text-secondary">{{ __('6 ve 9 taksitte bankanın vade farkı eklenir; tutar ödeme adımında kesinleşir.') }}</p></div><x-table id="t-125000tliinrnekdemeplan" :caption="__(':amount İçin Örnek Ödeme Planı', ['amount' => money($example)])" :columns="[__('Taksit'), __('Aylık'), __('Toplam')]" :rows="$plan" :numeric="[1, 2]" /></section>
</div>
<section class="stack stack--md" aria-labelledby="in-rules"><div class="stack stack--xs"><h2 class="title-md" id="in-rules">{{ __('Bilmeniz Gerekenler') }}</h2></div><x-value-list tiles :items="[
    ['shield', __('Yasal Sınırlar'), __('Taksit sayısı ürün grubuna göre yasayla sınırlıdır; uygun seçenekler ödemede gösterilir.')],
    ['card', __('Ticari Kartlarda Yok'), __('Ticari kartlarda ve yurt dışında çıkarılmış kartlarda taksit yapılamaz.')],
    ['return', __('İadede Taksitler'), __('İade tutarı bankanızca kalan aylara yayılarak geri ödenir.')],
    ['wallet', __('Banka Kartı'), __('Banka kartıyla (debit) yalnız tek çekim yapılır.')],
]" /></section>
@include('pages.content.programs.faq', ['id' => 'in-faq', 'items' => [
    [__('Taksitli alışverişte ek ücret var mı?'), __('2 ve 3 taksitte yok. 6 ve 9 taksitte bankanızın uyguladığı vade farkı ödeme adımında tutarla birlikte yazar.')],
    [__('Kampanyalı ürünlerde taksit yapılabilir mi?'), __('Evet; indirimli fiyat üzerinden aynı seçenekler geçerlidir.')],
    [__('Taksit sayısını sonradan değiştirebilir miyim?'), __('Sipariş sonrası taksit değişikliği bankanızın müşteri hizmetlerinden yapılır; biz değiştiremeyiz.')],
]])
</div>
</x-layouts.store>
