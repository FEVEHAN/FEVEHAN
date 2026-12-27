@php
    /*
     * Scent finder (pages_shop.py › scent_finder; decision 0119), public and
     * indexed (/koku-bulucu/): the page people find asking “bana hangi koku
     * uygun”; it has to make them start and finish. The band asks the
     * question and says what it costs; the form (<livewire:scent-finder>)
     * asks one question at a time beside the profile it fills; below, how
     * it works, a sample result (the real ranking of the sample answers),
     * what people said and the questions (FAQPage).
     *
     * $answers: answers already in the address (checked by the server);
     * $sample: FinderResult|null; $testimonials: [text, author, product].
     */
    $crumbs = [[__('Ana Sayfa'), route('home')], [__('Koku Bulucu'), null]];
    $faqs = [
        [__('Üye olmam gerekir mi?'), __('Hayır. Soruları yanıtlayıp sonucu hemen görürsünüz. Sonucu koku profilinize saklamak isterseniz giriş yaparsınız.')],
        [__('Öneriler nasıl seçiliyor?'), __('Her ürünün yoğunluğu, sıcaklığı ve uyduğu odalar bellidir. Beş yanıtınızı her ürünle karşılaştırır, en çok uyandan başlayarak sıralarız; her kartta kaç yanıtınıza uyduğu yazar.')],
        [__('Sonucu beğenmezsem?'), \App\Domain\Content\Pages\DiscoveryProgramPage::onSale() ? __('Sonuç sayfasında herhangi bir yanıtı değiştirin; diğerleri seçili kalır, öneriler hemen yenilenir. Kararsızsanız Keşif Seti’yle beş kokuyu evde deneyin.') : __('Sonuç sayfasında herhangi bir yanıtı değiştirin; diğerleri seçili kalır, öneriler hemen yenilenir.')],
        [__('Başkası için kullanabilir miyim?'), tagged(__('Evet. Onun evini ve sevdiği kokuları düşünerek yanıtlayın. Hediye paketi her siparişte ücretsiz; <0>hediye rehberinde</0> kişiye göre öneriler de var.'), ['<a href="'.e(route('gift-guide')).'">'])],
        [__('Yanıtlarım kaydediliyor mu?'), __('Giriş yapmadıysanız hayır; yanıtlar yalnız sonuç sayfasının adresinde durur. Giriş yaparsanız koku profilinize eklenir.')],
    ];
    $faqLd = [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => array_map(fn (array $faq): array => [
            '@type' => 'Question',
            'name' => $faq[0],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => html_entity_decode(strip_tags((string) $faq[1]), ENT_QUOTES | ENT_HTML5)],
        ], $faqs),
    ];
@endphp
<x-layouts.store :title="__('Koku Bulucu: Size Hangi Koku Uygun?')" :description="__('Beş soruda odanıza, gününüze ve sevdiğiniz notalara uygun mum, difüzör ve tütsüyü bulun; ücretsiz, üyelik gerekmez.')" current="explore/finder">
<x-slot:head>
<x-json-ld :data="$faqLd" />
</x-slot:head>
<x-page-header :title="__('Size Hangi Koku Uygun?')" :description="__('Beş kısa soruyu yanıtlayın; odanıza, gününüze ve sevdiğiniz notalara en uygun üç kokuyu nedenleriyle önerelim. Yaklaşık bir dakika sürer, üyelik gerekmez.')" :crumbs="$crumbs" tone="accent" />
<livewire:scent-finder :answers="$answers" />
<section class="section section--band" aria-labelledby="qf-how">
  <div class="container stack stack--md">
    <h2 class="title-md" id="qf-how">{{ __('Nasıl Çalışır?') }}</h2>
    <ol class="care-list care-list--row" role="list">
@foreach ([
    [__('Beş Soruyu Yanıtlayın'), __('Oda, zaman, koku ailesi, yoğunluk ve ürün türü; yaklaşık bir dakika.')],
    [__('Size Uyanları Sıralarız'), __('Her ürünü beş yanıtınızla karşılaştırır, en uygun üçünü nedenleriyle gösteririz.')],
    [__('Evde Deneyin'), trans_choice('{1} Siparişinize iki deneme boyu ücretsiz; beğenmediğiniz ürünü :days gün içinde ücretsiz iade edebilirsiniz.|[0,*] Siparişinize iki deneme boyu ücretsiz; beğenmediğiniz ürünü :days gün içinde ücretsiz iade edebilirsiniz.', (int) config('shop.return_days'), ['days' => number_text((int) config('shop.return_days'))])],
] as [$stepTitle, $stepText])
      <li class="care-list__item">
        <div>
          <p class="text-semibold">{{ $stepTitle }}</p>
          <p class="text-sm text-secondary">{{ $stepText }}</p>
        </div>
      </li>
@endforeach
    </ol>
  </div>
</section>
@if ($sample !== null && $sample->picks->isNotEmpty())
<section class="section" aria-labelledby="qf-sample">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="qf-sample">{{ __('Örnek Sonuç') }}</h2>
        <p class="section__description">{{ __('Salon, akşam, odunsu, orta yoğunluk ve “Fark Etmez” yanıtlarıyla çıkan üç koku.') }}</p>
      </div>
      <div class="cluster"><a class="link-arrow" href="{{ route('scent-finder-result', $sample->answers->query()) }}">{{ __('Bu Sonucu Aç') }}<x-icon name="arrow-right" size="sm" /></a></div>
    </div>
    <x-product-grid :products="$sample->picks" heading="h3" :notes="$sample->notes" />
  </div>
</section>
@endif
@if ($testimonials !== [])
<section class="section" aria-labelledby="qf-quotes">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="qf-quotes">{{ __('Koku Bulucuyla Bulanlar') }}</h2>
      </div>
      <div class="cluster"></div>
    </div>
    <ul class="grid grid--3" role="list">
@foreach ($testimonials as $quote)
      <li>
        <figure class="quote">
          <blockquote>
            <p>{{ $quote['text'] }}</p>
          </blockquote>
          <figcaption>{{ $quote['author'] }} ·<a href="{{ $quote['product']->url }}">{{ $quote['product']->name }}</a></figcaption>
        </figure>
      </li>
@endforeach
    </ul>
  </div>
</section>
@endif
<section class="section" aria-labelledby="qf-faq">
  <div class="container stack stack--md">
    <h2 class="title-md" id="qf-faq">{{ __('Sıkça Sorulanlar') }}</h2>
    <div class="accordion">
@foreach ($faqs as [$question, $answer])
      <x-accordion-item :title="$question" name="qf-faq"><div class="prose"><p>{{ $answer }}</p></div></x-accordion-item>
@endforeach
    </div>
  </div>
</section>
</x-layouts.store>
