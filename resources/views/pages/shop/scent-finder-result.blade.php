@use('App\Domain\ScentFinder\Questions')
@use('App\Domain\ScentFinder\ScentFinder')
@use('Illuminate\Support\HtmlString')
@php
    /*
     * The result of the five questions (pages_shop.py › scent_finder_result;
     * decision 0118); private (noindex), the answers in the address
     * (/koku-bulucu/sonuc/?room=living&…), so the result opens again and can
     * be shared. The band says the result in one sentence; three picks, best
     * match first, each saying how many answers it meets and how it
     * differs; the answers with what each did and “Değiştir” (that question
     * with the others kept); not sure: the discovery set, start again, keep
     * the result in the scent profile; the neighbouring families.
     *
     * $result: FinderResult; $summary: the band's sentence; $discoverySet:
     * Product|null; $saved: the answers are in the signed-in customer's
     * profile.
     */
    $answers = $result->answers;
    $query = $answers->query();
    $familyName = (string) $result->family->name;
    $familyLower = ScentFinder::lower($familyName);
    $crumbs = [[__('Ana Sayfa'), route('home')], [__('Koku Bulucu'), route('scent-finder')], [__('Sonuç'), null]];
    $shareUrl = shop_url((string) parse_url(route('scent-finder-result'), PHP_URL_PATH)).'?'.http_build_query($query);
    $rows = [];

    foreach (Questions::NAMES as $index => $name) {
        $value = (string) $answers->get($name);
        $label = Questions::label($name);
        $title = $name === 'family' ? $familyName : Questions::title($name, $value);
        $effect = $name === 'family' ? Questions::familyEffect($result->family) : Questions::effect($name, $value);
        $rows[] = [
            'label' => $label,
            'value' => new HtmlString('<div class="stack stack--xs"><p><strong>'.e($title).'</strong></p><p class="text-sm text-secondary">'.e($effect).'</p></div>'),
            'action' => ['href' => route('scent-finder', $query).'#step-'.($index + 1), 'text' => __('Değiştir'), 'hidden' => ': '.ScentFinder::lower($label)],
        ];
    }

    $neighbourNames = $result->neighbours->map(fn ($family): string => ScentFinder::lower((string) $family->name))->implode(', ');
@endphp
<x-layouts.store :title="__('Koku Bulucu Sonucu')" :description="__('Koku bulucu sonucu: :family kokular, yanıtlarınıza göre sıralanmış üç öneri.', ['family' => $familyLower])" current="explore/finder" drawer>
<x-shell.analytics-events :events="[['name' => 'scent_finder_complete', 'params' => ['result_family' => $familyName]]]" />
<x-page-header :title="__('Size :family Kokular Uygun', ['family' => $familyName])" :description="$summary" :crumbs="$crumbs" tone="accent">
  <x-slot:actions><x-button href="#yanitlar" icon-start="edit">{{ __('Yanıtlarınız') }}</x-button><x-button class="js-only" icon-start="share" data-share :data-share-url="$shareUrl">{{ __('Paylaş') }}</x-button></x-slot:actions>
</x-page-header>
<section class="section" aria-labelledby="oneriler">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="oneriler">{{ __('Size En Uygun Üç Koku') }}</h2>
        <p class="section__description">{{ __('Her kartta yanıtlarınızdan kaçına uyduğu yazar; uymayan varsa farkı da. Sepette bu kokulardan ikisini deneme boyu olarak ücretsiz seçebilirsiniz.') }}</p>
      </div>
      <div class="cluster"></div>
    </div>
@if ($result->picks->isNotEmpty())
    <x-product-grid :products="$result->picks" heading="h3" :notes="$result->notes" />
@else
    <x-empty-state icon="compass" heading="h3" :title="__('Bu Yanıtlara Uyan Ürün Yok')">{{ __('Bir yanıtı değiştirin ya da testi yeniden çözün; size uyan kokuları yeniden sıralayalım.') }}
      <x-slot:actions><x-button variant="primary" :href="route('scent-finder')" icon-start="refresh">{{ __('Testi Yeniden Çöz') }}</x-button></x-slot:actions>
    </x-empty-state>
@endif
  </div>
</section>
<section class="section" aria-labelledby="yanitlar">
  <div class="container">
    <div class="grid grid--2">
      <div class="stack stack--md">
        <div class="stack stack--xs">
          <h2 class="title-md" id="yanitlar">{{ __('Yanıtlarınız') }}</h2>
          <p class="section__description">{{ __('Her yanıtın sonuca etkisi. Birini değiştirirseniz diğerleri seçili kalır.') }}</p>
        </div>
        <x-kv :items="$rows" />
      </div>
      <div class="stack stack--md">
        <div class="card card--subtle stack stack--sm">
          <h2 class="title-sm">{{ __('Emin Değil misiniz?') }}</h2>
@if ($discoverySet !== null)
          <p class="text-secondary">{{ __('Keşif setiyle en sevilen beş kokuyu evde deneyin; seti aldıktan sonra e-postanıza :amount indirim kodu gelir.', ['amount' => money((int) config('shop.discovery.off', 30000), false)]) }}</p>
@endif
          <div class="cluster cluster--fill">@if ($discoverySet !== null)<x-button variant="primary" :href="$discoverySet->url">{{ __('Keşif Setini Gör') }}</x-button>@endif<x-button :href="route('scent-finder')" icon-start="refresh">{{ __('Testi Yeniden Çöz') }}</x-button></div>
        </div>
@if ($saved)
        <x-alert kind="success" :title="__('Sonucunuz Koku Profilinize Eklendi')">{{ __('Sonraki önerileriniz bu yanıtlara göre seçilir.') }}<x-slot:actions><x-button size="sm" :href="route('scent-profile')">{{ __('Koku Profili') }}</x-button></x-slot:actions></x-alert>
@else
        <x-alert kind="info" :title="__('Sonucunuzu Saklayın')">{{ __('Giriş yapın; yanıtlarınız koku profilinize eklenir, sonraki önerileriniz buna göre seçilir.') }}<x-slot:actions><x-button size="sm" :href="route('login')">{{ __('Giriş Yap') }}</x-button><x-button variant="tertiary" size="sm" :href="route('scent-profile')">{{ __('Koku Profili') }}</x-button></x-slot:actions></x-alert>
@endif
      </div>
    </div>
  </div>
</section>
@if ($result->near->isNotEmpty())
<section class="section" aria-labelledby="s-bunlarıdasevebilirsiniz">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="s-bunlarıdasevebilirsiniz">{{ __('Bunları da Sevebilirsiniz') }}</h2>
        <p class="section__description">{{ __(':family kokulara yakın aileler: :families.', ['family' => $familyName, 'lower' => $familyLower, 'families' => $neighbourNames]) }}</p>
      </div>
      <div class="cluster"><a class="link-arrow" href="{{ $familyUrl }}">{{ __('Tümünü Gör') }}<x-icon name="arrow-right" size="sm" /></a></div>
    </div>
    <x-product-grid :products="$result->near" heading="h3" :notes="$result->notes" />
  </div>
</section>
@endif
</x-layouts.store>
