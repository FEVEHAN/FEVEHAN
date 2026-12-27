@use('App\Domain\ScentFinder\ScentFinder')
@use('Illuminate\Support\HtmlString')
@php
    /*
     * One scent note (pages_shop.py › scent_note; decision 0120): facts
     * first, then the products. The band: what it is in one breath; how it
     * smells beside its profile (warmth, sweetness, staying power; family,
     * layer, character, season) and where it sits in a scent; where it
     * comes from (its kinds, how it is made, ours); the products that carry
     * it (the search's list); what it goes with and why; its family; at
     * home; the questions (the last one counts the products); the finder.
     * A note without its own content (content empty) keeps the band, the
     * products, the family and the questions. Every note is indexed.
     *
     * $note: ScentNote; $family: ScentFamily|null; $familyCount, $familyUrl:
     * the family's products and their list; $content: the note's page
     * (smell, character, season, profile, sources, made, ours, pairs, home,
     * faq); $products: Product cards; $pairs: [note, why]; $kin: the
     * family's other notes; $with: the name with “ile” (Sedirle).
     */
    $name = (string) $note->name;
    $lower = ScentFinder::lower($name);
    $full = $content !== [];
    $tierIndex = $note->note_tier->index();
    $tierOne = [__('Üst nota'), __('Orta nota'), __('Alt nota')][$tierIndex];
    $tierIs = [__('üst notadır'), __('orta notadır'), __('alt notadır')][$tierIndex];
    $familyName = $family !== null ? (string) $family->name : null;
    $familyKey = $family?->key->value;
    $crumbs = [[__('Ana Sayfa'), route('home')], [__('Koku Notaları'), route('scent-notes')], [$name, null]];
    $lead = (string) $note->lead;

    if ($lead === '' && $family !== null) {
        $lead = __($products->isNotEmpty() ? ':family ailesinden bir :tier. Notalarında :lower olan ürünler ve aynı ailedeki öteki notalar bu sayfada.' : ':family ailesinden bir :tier. Aynı ailedeki öteki notalar bu sayfada.', [
            'family' => $familyName,
            'familyLower' => ScentFinder::lower($familyName),
            'tier' => ScentFinder::lower($tierOne),
            'lower' => $lower,
        ]);
    }

    $tiers = collect([
        [__('Üst Notalar · İlk 15 Dakika'), __('Uçucu ve parlak; ilk duyulan. Bergamot, limon otu, pembe biber.')],
        [__('Orta Notalar · 1–3 Saat'), __('Kokunun kalbi; üst notalar çekilince öne çıkar. Gül, lavanta, kakule.')],
        [__('Alt Notalar · Saatlerce'), __('En yavaş buharlaşan katman; ötekiler gittikten sonra odada kalan iz. Amber, sedir, vanilya.')],
    ])->map(fn (array $tier, int $index): array => [$tier[0], $tier[1], $index === $tierIndex ? 'current' : null])->all();

    $scales = [
        'warmth' => [__('Sıcaklık'), [__('Ferah'), __('Sıcak')], [1 => __('Çok ferah'), 2 => __('Ferah'), 3 => __('Dengeli'), 4 => __('Sıcak'), 5 => __('Çok sıcak')]],
        'sweetness' => [__('Tatlılık'), [__('Kuru'), __('Tatlı')], [1 => __('Kuru'), 2 => __('Az tatlı'), 3 => __('Dengeli'), 4 => __('Tatlı'), 5 => __('Çok tatlı')]],
        'lasting' => [__('Kalıcılık'), [__('Kısa'), __('Uzun')], [1 => __('Dakikalar'), 2 => __('Kısa'), 3 => __('Orta'), 4 => __('Uzun'), 5 => __('Çok uzun')]],
    ];
    $profile = (array) ($content['profile'] ?? []);

    $facts = array_values(array_filter([
        $family !== null ? [__('Koku'), new HtmlString('<span class="az-group__family swatch--'.e($familyKey).'">'.e($familyName).'</span>')] : null,
        [__('Katman'), $tierOne],
        filled($content['character'] ?? null) ? [__('Karakter'), (string) $content['character']] : null,
        filled($content['season'] ?? null) ? [__('Mevsim'), (string) $content['season']] : null,
    ]));

    $sources = collect((array) ($content['sources'] ?? []))->filter(fn ($source): bool => filled(data_get($source, 'name')))->map(fn ($source): array => [
        (string) data_get($source, 'name'),
        filled(data_get($source, 'botanical')) ? new HtmlString('<i lang="la">'.e(data_get($source, 'botanical')).'</i>') : '',
        (string) data_get($source, 'origin'),
        (string) data_get($source, 'smell'),
    ])->values()->all();

    $productList = $products->map(fn ($product): string => $product->name.' ('.ScentFinder::lower((string) $product->kind_label).')')->implode(', ');
    $count = $products->count();
    $faqs = collect((array) ($content['faq'] ?? []))
        ->filter(fn ($faq): bool => filled(data_get($faq, 'question')) && filled(data_get($faq, 'answer')))
        ->map(fn ($faq): array => [(string) data_get($faq, 'question'), (string) data_get($faq, 'answer')])
        ->values();

    if ($count > 0) {
        $words = $count <= 10 ? tr_ucfirst((string) (new \NumberFormatter(app()->getLocale(), \NumberFormatter::SPELLOUT))->format($count)) : number_text($count);
        $faqs->push([
            __('Hangi ürünlerde :lower var?', ['name' => $name, 'lower' => $lower]),
            trans_choice('Şu an :count üründe: :products. Hepsi bu sayfada ve aramada; yeni ürünler eklendikçe liste kendiliğinden güncellenir.', $count, ['count' => number_text($count), 'words' => $words, 'products' => $productList]),
        ]);
    }

    $title = filled($note->seo_title) ? (string) $note->seo_title : ($full
        ? __(':name Kokusu: Nasıl Kokar, Neyle Uyumludur?', ['name' => $name])
        : __(':name Kokusu', ['name' => $name]));
    $description = match (true) {
        filled($note->seo_description) && (string) $note->seo_description !== $lead => (string) $note->seo_description,
        $full && $family !== null && filled($content['character'] ?? null) => __(':name kokusu nasıl bir koku? :character bir :family :tier: türleri, nereden geldiği, uyumlu notalar ve :lower içeren mum, difüzör ve spreyler.', [
            'name' => $name,
            'lower' => $lower,
            'character' => (string) $content['character'],
            'trait' => ScentFinder::lower((string) $content['character']),
            'family' => ScentFinder::lower($familyName),
            'tier' => ScentFinder::lower($tierOne),
        ]),
        default => $lead,
    };

    $ld = [[
        '@context' => 'https://schema.org',
        '@type' => 'DefinedTerm',
        'name' => $name,
        'url' => shop_url((string) parse_url(route('scent-note', $note), PHP_URL_PATH)),
        'description' => $lead,
        'inDefinedTermSet' => shop_url((string) parse_url(route('scent-notes'), PHP_URL_PATH)),
    ]];

    if ($faqs->isNotEmpty()) {
        $ld[] = [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $faqs->map(fn (array $faq): array => [
                '@type' => 'Question',
                'name' => $faq[0],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq[1]],
            ])->all(),
        ];
    }
@endphp
<x-layouts.store :title="$title" :description="$description" current="explore" drawer>
<x-slot:head>@foreach ($ld as $data)<x-json-ld :data="$data" />@endforeach</x-slot:head>
<x-page-header :title="$name" :description="$lead" :crumbs="$crumbs">
@if ($full)
  <x-slot:media><x-media :shape="$note->shape ?: 'sticks'" :tone="$note->tone ?: 'clay'" ratio="3x2" :alt="$familyKey === 'woody' ? __(':name ağacı talaşları', ['name' => $name]) : $name" priority /></x-slot:media>
@endif
</x-page-header>
@if ($full)
<section class="section" aria-labelledby="nt-smell">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="nt-smell">{{ __(':name Nasıl Kokar?', ['name' => $name]) }}</h2>
      </div>
    </div>
    <div class="split">
      <div class="stack stack--xl">
@if (! empty($content['smell']))
        <div class="prose">@foreach ((array) $content['smell'] as $paragraph)<p>{{ $paragraph }}</p>@endforeach</div>
@endif
        <section class="stack stack--md" aria-labelledby="nt-tier">
          <div class="stack stack--xs">
            <h3 class="title-sm" id="nt-tier">{{ __('Kokudaki Yeri') }}</h3>
            <p class="text-sm text-secondary">{{ __('Her kokuda üç kat nota vardır; zamanla biri ötekine yer bırakır. :name :tier.', ['name' => $name, 'tier' => $tierIs]) }}</p>
          </div>
          <x-timeline :items="$tiers" stack />
        </section>
      </div>
      <aside class="card stack stack--md" aria-labelledby="nt-profile">
        <h3 class="title-sm" id="nt-profile">{{ __(':name Profili', ['name' => $name]) }}</h3>
@if ($profile !== [])
        <div class="stack stack--md">@foreach ($scales as $key => [$label, $scale, $names])@if (isset($profile[$key]))<x-meter :label="$label" :level="(int) $profile[$key]" :scale="$scale" :names="$names" />@endif @endforeach</div>
@endif
        <x-kv :items="$facts" />
      </aside>
    </div>
  </div>
</section>
@if ($sources !== [] || filled($content['made'] ?? null) || filled($content['ours'] ?? null))
<section class="section" aria-labelledby="nt-origin">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="nt-origin">{{ __('Nereden Gelir?') }}</h2>
@if ($sources !== [])
        <p class="section__description">{{ $familyKey === 'woody'
            ? __('Koku dünyasında “:lower” adı birkaç ağaç için kullanılır; kokuları birbirine yakın ama aynı değildir.', ['lower' => $lower])
            : __('Koku dünyasında “:lower” adı birkaç bitki için kullanılır; kokuları birbirine yakın ama aynı değildir.', ['lower' => $lower]) }}</p>
@endif
      </div>
      <div class="cluster"><a class="link-arrow" href="{{ route('ingredients') }}">{{ __('Malzemelerimiz') }}<x-icon name="arrow-right" size="sm" /></a></div>
    </div>
    <div class="stack stack--lg">
@if ($sources !== [])
      <x-table id="nt-sources" :caption="__(':name Türleri', ['name' => $name])" :columns="[__('Tür'), __('Bilimsel Adı'), __('Nereden?'), __('Kokusu')]" :rows="$sources" />
@endif
@if (filled($content['made'] ?? null) || filled($content['ours'] ?? null))
      <div class="grid grid--2">
@if (filled($content['made'] ?? null))
        <section class="card card--subtle stack stack--xs" aria-labelledby="nt-made">
          <h3 class="title-sm" id="nt-made">{{ __('Nasıl Elde Edilir?') }}</h3>
          <p class="text-secondary">{{ $content['made'] }}</p>
        </section>
@endif
@if (filled($content['ours'] ?? null))
        <section class="card card--subtle stack stack--xs" aria-labelledby="nt-ours">
          <h3 class="title-sm" id="nt-ours">{{ __('Kokularımızdaki :name', ['name' => $name]) }}</h3>
          <p class="text-secondary">{{ $content['ours'] }}</p>
        </section>
@endif
      </div>
@endif
    </div>
  </div>
</section>
@endif
@endif
@if ($count > 0)
<section class="section" aria-labelledby="nt-products">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="nt-products">{{ __(':name İçeren Ürünler', ['name' => $name]) }}</h2>
        <p class="section__description">{{ __('Notalarında :lower olan mum, difüzör ve spreyler.', ['lower' => $lower]) }}</p>
      </div>
      <div class="cluster"><a class="link-arrow" href="{{ route('search', ['q' => $lower]) }}">{{ __('Tümü (:count)', ['count' => number_text($count)]) }}<x-icon name="arrow-right" size="sm" /></a></div>
    </div>
    <x-product-grid :products="$products" heading="h3" />
  </div>
</section>
@endif
@if ($pairs !== [])
<section class="section" aria-labelledby="nt-pairs">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="nt-pairs">{{ __(':with İyi Gider', ['with' => $with, 'name' => $name]) }}</h2>
        <p class="section__description">{{ __('Bu notalar :with aynı kokuda sık kullanılır. Birine dokunup o notanın sayfasına geçin.', ['with' => ScentFinder::lower($with), 'lower' => $lower]) }}</p>
      </div>
    </div>
    <ul class="family-tiles" role="list">@foreach ($pairs as $pair)<li><x-family-tile :family="(object) ['key' => $pair['note']->scentFamily->key, 'name' => $pair['note']->name, 'notes' => $pair['why']]" :href="$pair['note']->url" :meta="$pair['note']->scentFamily->name" /></li>@endforeach</ul>
  </div>
</section>
@endif
@if ($family !== null)
<section class="section" aria-labelledby="nt-family">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="nt-family">{{ __(':family Ailesinden', ['family' => $familyName]) }}</h2>
        <p class="section__description">{{ __(':name seviyorsanız aynı ailedeki bu notalar da büyük olasılıkla hoşunuza gider.', ['name' => $name, 'lower' => $lower]) }}</p>
      </div>
@if ($familyCount > 0)
      <div class="cluster"><a class="link-arrow" href="{{ $familyUrl }}">{{ __(':family Kokular (:count)', ['family' => $familyName, 'count' => number_text($familyCount)]) }}<x-icon name="arrow-right" size="sm" /></a></div>
@endif
    </div>
@if ($kin->isNotEmpty())
    <ul class="chip-list" role="list">@foreach ($kin as $other)<li><x-chip :href="$other->url">{{ $other->name }}</x-chip></li>@endforeach</ul>
@endif
  </div>
</section>
@endif
@if (! empty($content['home']))
<section class="section" aria-labelledby="nt-home">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="nt-home">{{ __('Evde :name', ['name' => $name]) }}</h2>
      </div>
    </div>
    <x-value-list tiles :items="collect($content['home'])->map(fn ($item): array => [data_get($item, 'icon'), data_get($item, 'title'), data_get($item, 'text')])->all()" />
  </div>
</section>
@endif
@if ($faqs->isNotEmpty())
<section class="section" aria-labelledby="nt-faq">
  <div class="container">
    <section class="stack stack--md">
      <h2 class="title-md" id="nt-faq">{{ __('Sıkça Sorulanlar') }}</h2>
      <div class="accordion">
@foreach ($faqs as [$question, $answer])
        <x-accordion-item :title="$question" name="nt-faq"><div class="prose"><p>{{ $answer }}</p></div></x-accordion-item>
@endforeach
      </div>
    </section>
  </div>
</section>
@endif
<section class="section" aria-labelledby="nt-find">
  <div class="container">
    <x-feature-band id="nt-find" :title="__(':name Size Uyar mı?', ['name' => $name])" :lead="__('Beş soruyu yanıtlayın; Koku Bulucu odanıza ve sevdiğiniz notalara göre en uygun üç kokuyu nedenleriyle önersin.')">
      <x-slot:actions><x-button variant="inverse" :href="route('scent-finder')" icon-start="compass">{{ __('Koku Bulucu') }}</x-button></x-slot:actions>
    </x-feature-band>
  </div>
</section>
</x-layouts.store>
